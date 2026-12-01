<?php

use App\Jobs\RunScheduledTask;
use App\Models\User;
use App\Support\Scheduler;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Events\ScheduledTaskStarting;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Queue;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\travelTo;

beforeEach(function () {
    actingAs(tap(User::factory()->create())->grantAbilities(['schedule.manage']));
    travelTo(now()->setDate(2026, 11, 7)->setTime(13, 5));
});

function schedulePage(): Testable
{
    return Livewire::test('pages::dashboard.schedule');
}

function taskKey(Event $task): string
{
    return app(Scheduler::class)->keyOf($task);
}

test('users without the ability cannot manage the scheduled tasks', function () {
    get(route('dashboard.schedule'))->assertOk();
    get(route('dashboard.home'))->assertSee(route('dashboard.schedule'));

    actingAs(User::factory()->create());

    get(route('dashboard.schedule'))->assertForbidden();
    get(route('dashboard.home'))->assertDontSee(route('dashboard.schedule'));
});

test('lists the tasks by when they run next, with how their last run went', function () {
    $schedule = app(Schedule::class);
    $schedule->command('inspire')->hourly();
    $publish = $schedule->command('blog:publish')->daily()->description('Publish scheduled posts');
    $sync = $schedule->call(fn () => null)->everyTenSeconds()->name('Sync feeds');
    $running = $schedule->call(fn () => null)->everyThirtyMinutes()->name('Import feeds');
    travelTo(now()->subDay());
    event(new ScheduledTaskStarting($publish));
    event(new ScheduledTaskFinished($publish, 1.5));
    travelTo(now()->addDay()->subMinute());
    event(new ScheduledTaskStarting($sync));
    event(new ScheduledTaskFailed($sync, new RuntimeException('Feed is down')));
    travelTo(now()->addMinute());
    event(new ScheduledTaskStarting($running));

    schedulePage()->assertSeeTextInOrder([
        'Sync feeds', '* * * * *', 'Every 10 seconds', '2026-11-07 13:06', 'Failed on 2026-11-07 13:04', 'RuntimeException: Feed is down',
        'Import feeds', '*/30 * * * *', '2026-11-07 13:30', 'Running since 2026-11-07 13:05',
        'inspire', '0 * * * *', '2026-11-07 14:00', 'Never',
        'Publish scheduled posts', 'blog:publish', '0 0 * * *', '2026-11-08 00:00', 'Succeeded on 2026-11-06 13:05', 'Took 1.5 s',
    ]);
});

test('searches the tasks by name', function () {
    app(Schedule::class)->command('inspire')->hourly();
    app(Schedule::class)->call(fn () => null)->name('Sync feeds');

    schedulePage()
        ->set('search', 'sync')
        ->assertSeeText('Sync feeds')
        ->assertDontSeeText('inspire');
});

test('escapes the names of the tasks and the errors of their runs', function () {
    $task = app(Schedule::class)->call(fn () => null)->name('<script>alert(1)</script>');
    event(new ScheduledTaskFailed($task, new RuntimeException('<script>alert(2)</script>')));

    schedulePage()
        ->assertSeeHtml(['&lt;script&gt;alert(1)&lt;/script&gt;', '&lt;script&gt;alert(2)&lt;/script&gt;'])
        ->assertDontSeeHtml(['<script>alert(1)</script>', '<script>alert(2)</script>']);
});

test('pushes the selected tasks onto the queue to run them now', function () {
    Queue::fake();
    $inspire = app(Schedule::class)->command('inspire')->hourly();
    $sync = app(Schedule::class)->call(fn () => null)->name('Sync feeds');
    app(Schedule::class)->call(fn () => null)->name('Import feeds');

    schedulePage()
        ->set('selected', [taskKey($inspire), taskKey($sync)])
        ->call('runAction', 'run')
        ->assertDispatched('toast', title: '2 tasks pushed onto the queue.');

    Queue::assertCount(2);
    Queue::assertPushed(RunScheduledTask::class, fn (RunScheduledTask $job): bool => $job->task === taskKey($inspire));
    Queue::assertPushed(RunScheduledTask::class, fn (RunScheduledTask $job): bool => $job->task === taskKey($sync));
});
