<?php

use App\Enums\ScheduledTaskStatus;
use App\Jobs\RunScheduledTask;
use App\Support\Scheduler;
use Illuminate\Console\Events\ScheduledBackgroundTaskFinished;
use Illuminate\Console\Events\ScheduledTaskStarting;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;

use function Pest\Laravel\artisan;
use function Pest\Laravel\travelTo;

/**
 * @return array<string, mixed>|null
 */
function lastRunOf(Event $task): ?array
{
    return app(Scheduler::class)->lastRuns()->get(app(Scheduler::class)->keyOf($task));
}

test('records how the last run of every task went when the schedule runs it', function () {
    travelTo(now()->setDate(2026, 11, 7)->setTime(13, 5));
    $schedule = app(Schedule::class);
    $succeeding = $schedule->call(fn () => null)->name('Sync feeds');
    $throwing = $schedule->call(fn () => throw new RuntimeException('Feed is down'))->name('Import feeds');
    $exiting = $schedule->exec('exit 3');

    artisan('schedule:run')->assertSuccessful();

    expect(lastRunOf($succeeding))
        ->status->toBe(ScheduledTaskStatus::Succeeded)
        ->started_at->toEqual(now())
        ->finished_at->toEqual(now())
        ->runtime->toBeFloat()
        ->error->toBeNull()
        ->and(lastRunOf($throwing))
        ->status->toBe(ScheduledTaskStatus::Failed)
        ->error->toBe('RuntimeException: Feed is down')
        ->and(lastRunOf($exiting))
        ->status->toBe(ScheduledTaskStatus::Failed)
        ->error->toBe('Exception: Scheduled command [exit 3] failed with exit code [3].');
});

test('records the measured runtime of a task run in the background, or the time since it started when it was not measured', function (?float $measured, float $expected) {
    travelTo(now()->setDate(2026, 11, 7)->setTime(13, 5));
    $task = app(Schedule::class)->command('inspire')->runInBackground();
    event(new ScheduledTaskStarting($task));

    travelTo(now()->addSeconds(5));
    $task->exitCode = 0;
    event(new ScheduledBackgroundTaskFinished($task, $measured));

    expect(lastRunOf($task))
        ->status->toBe(ScheduledTaskStatus::Succeeded)
        ->runtime->toBe($expected);
})->with([
    'measured' => [4.37, 4.37],
    'not measured' => [null, 5.0],
]);

test('keeps the run in progress of a task that may not overlap when the schedule skips it', function () {
    $task = app(Schedule::class)->call(fn () => null)->name('Import feeds')->withoutOverlapping();
    event(new ScheduledTaskStarting($task));
    $task->mutex->create($task);

    artisan('schedule:run')->assertSuccessful();

    expect(lastRunOf($task)['status'])->toBe(ScheduledTaskStatus::Running);
});

test('keeps the last run of a task for three months, or until the task should have run twice more when that is later', function () {
    travelTo(now()->setDate(2026, 11, 7)->setTime(13, 5));
    $hourly = app(Schedule::class)->call(fn () => null)->name('Sync feeds')->hourly();
    $yearly = app(Schedule::class)->call(fn () => null)->name('Renew certificates')->yearly();

    event(new ScheduledTaskStarting($hourly));
    event(new ScheduledTaskStarting($yearly));

    travelTo(now()->setDate(2027, 2, 7)->setTime(13, 4));
    expect(lastRunOf($hourly))->not->toBeNull();

    travelTo(now()->setTime(13, 5));
    expect(lastRunOf($hourly))->toBeNull()
        ->and(lastRunOf($yearly))->not->toBeNull();

    travelTo(now()->setDate(2028, 1, 1)->setTime(0, 0));
    expect(lastRunOf($yearly))->toBeNull();
});

test('runs a task now, whether it is due or not, recording its run', function () {
    $ran = false;
    $task = app(Schedule::class)->call(function () use (&$ran): void {
        $ran = true;
    })->name('Monthly report')->monthly();

    RunScheduledTask::dispatch(app(Scheduler::class)->keyOf($task));

    expect($ran)->toBeTrue()
        ->and(lastRunOf($task)['status'])->toBe(ScheduledTaskStatus::Succeeded);
});

test('fails the job running a task now when the task fails or does not exist anymore', function () {
    $task = app(Schedule::class)->call(fn () => throw new RuntimeException('Report is broken'))->name('Monthly report');

    expect(fn () => RunScheduledTask::dispatch(app(Scheduler::class)->keyOf($task)))->toThrow(RuntimeException::class, 'Report is broken')
        ->and(lastRunOf($task)['error'])->toBe('RuntimeException: Report is broken')
        ->and(fn () => RunScheduledTask::dispatch('missing'))->toThrow(RuntimeException::class, 'The scheduled task [missing] does not exist anymore.');
});

test('keys the tasks the same from one process to another, telling apart the identical ones', function () {
    $keys = fn (): array => app()->make(Scheduler::class, ['schedule' => tap(new Schedule, function (Schedule $schedule): void {
        $schedule->command('inspire')->hourly();
        $schedule->command('inspire')->daily();
        $schedule->call(fn () => null)->name('Sync feeds');
        $schedule->call(fn () => null)->name('Sync feeds');
    })])->tasks()->keys()->all();

    expect($keys())->toBe($keys())
        ->and(array_unique($keys()))->toHaveCount(4);
});
