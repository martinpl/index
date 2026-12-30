<?php

namespace App\Support;

use App\Enums\ScheduledTaskStatus;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Console\Application;
use Illuminate\Console\Events\ScheduledBackgroundTaskFinished;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Events\ScheduledTaskStarting;
use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;
use ReflectionFunction;
use ReflectionProperty;
use RuntimeException;
use Throwable;

/**
 * The tasks of the current site's schedule, which `index:schedule` runs every minute, and their last runs, kept in the
 * site's cache as they only tell how the tasks are doing.
 *
 * @phpstan-type LastRun array{status: ScheduledTaskStatus, started_at: CarbonInterface, finished_at: CarbonInterface|null, runtime: float|null, error: string|null}
 */
class Scheduler
{
    public function __construct(
        protected Schedule $schedule,
        protected Dispatcher $events,
        protected Container $container,
        protected Cache $cache,
    ) {}

    /**
     * The tasks of the schedule, keyed by a key telling them apart from one process to another, like the dashboard
     * pushing a task onto the queue and the worker running it, made of what the task runs and when.
     *
     * @return Collection<string, Event>
     */
    public function tasks(): Collection
    {
        $occurrences = [];

        return collect($this->schedule->events())->mapWithKeys(function (Event $task) use (&$occurrences): array {
            $identity = implode("\0", [$task::class, $task->getExpression(), $task->repeatSeconds, $task->description, $this->command($task) ?? $this->callback($task)]);
            $occurrences[$identity] = ($occurrences[$identity] ?? -1) + 1;

            return [sha1($identity."\0".$occurrences[$identity]) => $task];
        });
    }

    public function find(string $key): ?Event
    {
        return $this->tasks()->get($key);
    }

    public function keyOf(Event $task): ?string
    {
        $key = $this->tasks()->search(fn (Event $registered): bool => $registered === $task, true);

        return is_string($key) ? $key : null;
    }

    /**
     * The name of the task, like its description, or the command or callback it runs.
     */
    public function name(Event $task): string
    {
        return $task->description ?: $this->command($task) ?? $this->callback($task);
    }

    /**
     * The command the task runs, leaving out the PHP binary and `artisan` for Artisan commands, or null for callbacks.
     */
    public function command(Event $task): ?string
    {
        if ($task instanceof CallbackEvent || ! is_string($task->command)) {
            return null;
        }

        $artisan = Application::formatCommandString('');

        return str_starts_with($task->command, $artisan) ? substr($task->command, strlen($artisan)) : $task->command;
    }

    /**
     * The last run of every task of the schedule that has run, keyed by task key, with its `runtime` in seconds.
     *
     * @return Collection<string, LastRun>
     */
    public function lastRuns(): Collection
    {
        $keys = $this->tasks()->keys();
        $runs = $this->cache->many($keys->map($this->cacheKey(...))->all());

        return $keys
            ->mapWithKeys(fn (string $key): array => [$key => $this->hydrate($runs[$this->cacheKey($key)] ?? null)])
            ->filter();
    }

    /**
     * Run the task now, whether it is due or not, like `schedule:run` does when it is, recording its run.
     *
     * @throws Throwable When the task fails.
     */
    public function run(Event $task): void
    {
        $this->events->dispatch(new ScheduledTaskStarting($task));

        $start = microtime(true);

        try {
            $task->run($this->container);

            $this->events->dispatch(new ScheduledTaskFinished($task, round(microtime(true) - $start, 2)));

            if ($task->exitCode != 0 && ! $task->runInBackground) {
                throw new RuntimeException("Scheduled command [{$this->command($task)}] failed with exit code [{$task->exitCode}].");
            }
        } catch (Throwable $exception) {
            $this->events->dispatch(new ScheduledTaskFailed($task, $exception, round(microtime(true) - $start, 2)));

            throw $exception;
        }
    }

    public function recordStarting(ScheduledTaskStarting $event): void
    {
        $task = $event->task;

        // A task that may not overlap is skipped while it runs, so its run in progress is kept.
        if ($task->withoutOverlapping && $task->mutex->exists($task)) {
            return;
        }

        $this->record($task, [
            'status' => ScheduledTaskStatus::Running->value,
            'started_at' => Date::now()->getTimestamp(),
            'finished_at' => null,
            'runtime' => null,
            'error' => null,
        ]);
    }

    public function recordFinished(ScheduledTaskFinished $event): void
    {
        $task = $event->task;

        // A task running in the background finishes with its process, when `schedule:finish` reports it.
        if ($task->skippedBecauseOverlapping || $task->runInBackground) {
            return;
        }

        $this->recordExitCode($task, $event->runtime);
    }

    public function recordBackgroundFinished(ScheduledBackgroundTaskFinished $event): void
    {
        $key = $this->keyOf($event->task);
        $startedAt = $key ? $this->cache->get($this->cacheKey($key))['started_at'] ?? null : null;

        $this->recordExitCode($event->task, $event->runtime ?? (is_int($startedAt) ? (float) (Date::now()->getTimestamp() - $startedAt) : null));
    }

    public function recordFailed(ScheduledTaskFailed $event): void
    {
        $this->record($event->task, [
            'status' => ScheduledTaskStatus::Failed->value,
            'finished_at' => Date::now()->getTimestamp(),
            'runtime' => $event->runtime,
            'error' => class_basename($event->exception).': '.$event->exception->getMessage(),
        ]);
    }

    protected function recordExitCode(Event $task, ?float $runtime): void
    {
        $this->record($task, [
            'status' => ($task->exitCode == 0 ? ScheduledTaskStatus::Succeeded : ScheduledTaskStatus::Failed)->value,
            'finished_at' => Date::now()->getTimestamp(),
            'runtime' => $runtime,
            'error' => $task->exitCode == 0 ? null : __('Exited with code :code.', ['code' => $task->exitCode]),
        ]);
    }

    /**
     * Store the last run of the task, under its own cache key so tasks finishing together don't overwrite each other's,
     * starting it when it finished without having started, like a task that ran before the cache was cleared. It is kept
     * for at least three months, or until the task should have run twice more when that's later, like for a yearly task,
     * so the next run replaces it even when one is missed, while the runs of tasks that left the schedule don't stay.
     * Failing to store it is reported, without keeping the schedule from running its tasks.
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function record(Event $task, array $attributes): void
    {
        if (! $key = $this->keyOf($task)) {
            return;
        }

        rescue(function () use ($task, $key, $attributes): void {
            $run = [...(array) $this->cache->get($this->cacheKey($key), []), ...$attributes];
            $run['started_at'] ??= Date::now()->getTimestamp() - (int) round($run['runtime'] ?? 0);

            $this->cache->put($this->cacheKey($key), $run, max(Date::now()->addMonthsNoOverflow(3), $task->nextRunDate(Date::now(), 1)));
        });
    }

    /**
     * The last run of the task as the cache stores it, with plain values as the cache doesn't unserialize objects.
     *
     * @return LastRun|null
     */
    protected function hydrate(mixed $run): ?array
    {
        if (! is_array($run) || ! is_int($run['started_at'] ?? null) || ! $status = ScheduledTaskStatus::tryFrom($run['status'] ?? '')) {
            return null;
        }

        return [
            'status' => $status,
            'started_at' => Date::createFromTimestamp($run['started_at']),
            'finished_at' => is_int($run['finished_at'] ?? null) ? Date::createFromTimestamp($run['finished_at']) : null,
            'runtime' => is_numeric($run['runtime'] ?? null) ? (float) $run['runtime'] : null,
            'error' => is_string($run['error'] ?? null) ? $run['error'] : null,
        ];
    }

    protected function cacheKey(string $key): string
    {
        return "schedule:last-run:$key";
    }

    /**
     * Where the callback the task runs is defined, like `Closure at plugins/blog/src/BlogServiceProvider.php:42`.
     */
    protected function callback(Event $task): string
    {
        if (! $task instanceof CallbackEvent) {
            return (string) $task->command;
        }

        $callback = (new ReflectionProperty($task, 'callback'))->getValue($task);

        if ($callback instanceof Closure) {
            $function = new ReflectionFunction($callback);

            return 'Closure at '.str_replace(base_path().DIRECTORY_SEPARATOR, '', (string) $function->getFileName()).':'.$function->getStartLine();
        }

        return match (true) {
            is_string($callback) => $callback,
            is_array($callback) => (is_string($callback[0]) ? $callback[0] : $callback[0]::class).'::'.$callback[1],
            default => $callback::class.'::__invoke',
        };
    }

    /**
     * When the scheduler last ran the schedule of the site, due tasks or not, telling whether it still runs every minute.
     */
    public function lastHeartbeat(): ?CarbonInterface
    {
        $timestamp = $this->cache->get('schedule:heartbeat');

        return is_int($timestamp) ? Date::createFromTimestamp($timestamp) : null;
    }

    /**
     * Record that the scheduler runs the schedule of the site, as it starts `schedule:run` every minute.
     */
    public function recordHeartbeat(): void
    {
        rescue(fn () => $this->cache->forever('schedule:heartbeat', Date::now()->getTimestamp()));
    }
}
