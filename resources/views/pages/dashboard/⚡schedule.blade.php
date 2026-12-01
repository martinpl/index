<?php

use App\Enums\ScheduledTaskStatus;
use App\Jobs\RunScheduledTask;
use App\Listing\Action;
use App\Listing\Column;
use App\Listing\Listing;
use App\Listing\WithListing;
use App\Support\Scheduler;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\HtmlString;
use Livewire\Component;

new class extends Component
{
    use WithListing;

    public function booted(): void
    {
        abort_unless(Gate::allows('schedule.manage'), 403);
    }

    /**
     * @return Collection<string, array{name: string, command: string|null, expression: string, repeat_seconds: int|null, next_run: DateTimeInterface, last_run: array<string, mixed>|null}>
     */
    protected function records(): Collection
    {
        $scheduler = app(Scheduler::class);
        $lastRuns = $scheduler->lastRuns();

        return $scheduler->tasks()->map(fn (Event $task, string $key): array => [
            'name' => $scheduler->name($task),
            'command' => $scheduler->command($task),
            'expression' => $task->getExpression(),
            'repeat_seconds' => $task->repeatSeconds,
            'next_run' => $task->nextRunDate(Date::now()),
            'last_run' => $lastRuns->get($key),
        ]);
    }

    /**
     * @return list<Column>
     */
    protected function columns(): array
    {
        return [
            Column::make('name')
                ->label(__('Task'))
                ->searchable()
                ->sortable()
                ->hideable(false)
                ->render(fn (array $task): Htmlable|string => $task['command'] && $task['command'] !== $task['name']
                    ? new HtmlString(e($task['name']).'<p class="text-muted-foreground mt-0.5 font-mono text-xs font-normal">'.e($task['command']).'</p>')
                    : $task['name']),
            Column::make('expression')
                ->label(__('Schedule'))
                ->render(fn (array $task): Htmlable => new HtmlString('<code class="font-mono text-xs">'.e($task['expression']).'</code>'
                    .($task['repeat_seconds'] ? '<p class="text-muted-foreground mt-0.5 text-xs">'.e(trans_choice('Every :count second|Every :count seconds', $task['repeat_seconds'])).'</p>' : ''))),
            Column::make('next_run')->label(__('Next run'))->sortable()->render(fn (array $task): string => $this->formatDate($task['next_run'])),
            Column::make('last_run')->label(__('Last run'))->render(fn (array $task): Htmlable|string => $this->lastRun($task['last_run'])),
        ];
    }

    /**
     * @return list<Action>
     */
    protected function actions(): array
    {
        return [
            Action::make('run')
                ->label(__('Run now'))
                ->icon('lucide-play')
                ->bulk()
                ->handle(fn (Collection $tasks) => $tasks->keys()->each(fn (string $key) => RunScheduledTask::dispatch($key)))
                ->successMessage(fn (Collection $tasks): string => trans_choice(':count task pushed onto the queue.|:count tasks pushed onto the queue.', $tasks->count())),
        ];
    }

    protected function configure(Listing $listing): void
    {
        $listing->defaultSort('next_run');
    }

    /**
     * How the last run of the task went, like when it failed and why.
     *
     * @param  array{status: ScheduledTaskStatus, started_at: DateTimeInterface, runtime: float|null, error: string|null}|null  $run
     */
    protected function lastRun(?array $run): Htmlable|string
    {
        if (is_null($run)) {
            return __('Never');
        }

        $status = match ($run['status']) {
            ScheduledTaskStatus::Running => __('Running since :date', ['date' => $this->formatDate($run['started_at'])]),
            ScheduledTaskStatus::Succeeded => __('Succeeded on :date', ['date' => $this->formatDate($run['started_at'])]),
            ScheduledTaskStatus::Failed => __('Failed on :date', ['date' => $this->formatDate($run['started_at'])]),
        };

        $details = match (true) {
            $run['status'] === ScheduledTaskStatus::Failed && $run['error'] !== null => $run['error'],
            $run['runtime'] !== null => __('Took :seconds s', ['seconds' => round($run['runtime'], 2)]),
            default => null,
        };

        if (is_null($details)) {
            return $status;
        }

        return new HtmlString(e($status).'<p class="text-muted-foreground mt-0.5 line-clamp-2 max-w-xl text-xs font-normal whitespace-normal">'.e($details).'</p>');
    }

    protected function formatDate(DateTimeInterface $date): string
    {
        return Date::instance($date)->toDateTimeFormat();
    }

    public function render(): View
    {
        return $this->view()->title(__('Scheduled tasks'));
    }
};
?>

<x-listing :$listing />
