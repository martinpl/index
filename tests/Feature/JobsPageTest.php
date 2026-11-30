<?php

use App\Models\FailedJob;
use App\Models\Job;
use App\Models\Site;
use App\Models\User;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertModelExists;
use function Pest\Laravel\assertModelMissing;
use function Pest\Laravel\get;
use function Pest\Laravel\travelTo;

beforeEach(function () {
    actingAs(tap(User::factory()->create())->grantAbilities(['jobs.manage']));
});

function jobsPage(): Testable
{
    return Livewire::test('pages::dashboard.jobs');
}

test('users without the ability cannot manage jobs', function () {
    get(route('dashboard.jobs'))->assertOk();
    get(route('dashboard.home'))->assertSee(route('dashboard.jobs'));

    actingAs(User::factory()->create());

    get(route('dashboard.jobs'))->assertForbidden();
    get(route('dashboard.home'))->assertDontSee(route('dashboard.jobs'));
});

test('lists the pending, running and failed jobs in their tabs with their status', function () {
    travelTo(now()->setDate(2026, 11, 7)->setTime(13, 5));
    Job::factory()->named('App\Jobs\SendNewsletter')->create();
    Job::factory()->named('App\Jobs\PublishEntry')->delayed()->create();
    Job::factory()->named('App\Jobs\ResizeImage')->running()->create();
    FailedJob::factory()->named('App\Jobs\SyncFeed')->create(['exception' => "Illuminate\\Http\\Client\\ConnectionException: Feed is down in /app/Jobs/SyncFeed.php:34\n#0 {main}"]);

    jobsPage()
        ->assertSeeTextInOrder(['Pending', '2', 'Running', '1', 'Failed', '1'])
        ->assertSeeTextInOrder(['App\Jobs\PublishEntry', 'Scheduled for 2026-11-07 14:05', 'App\Jobs\SendNewsletter', 'Waiting'])
        ->assertDontSeeText(['App\Jobs\ResizeImage', 'App\Jobs\SyncFeed'])
        ->set('tab', 'running')
        ->assertSeeText(['App\Jobs\ResizeImage', 'Running since 2026-11-07 13:05'])
        ->assertDontSeeText('App\Jobs\SendNewsletter')
        ->set('tab', 'failed')
        ->assertSeeText(['App\Jobs\SyncFeed', 'ConnectionException: Feed is down', 'Failed on 2026-11-07 13:05'])
        ->assertDontSeeText(['App\Jobs\SendNewsletter', 'Illuminate\Http\Client', '/app/Jobs/SyncFeed.php:34']);
});

test('lists only the jobs of the current site', function () {
    Job::factory()->named('App\Jobs\SendNewsletter')->create();
    Site::factory()->create()->execute(fn () => Job::factory()->named('App\Jobs\PublishEntry')->create());

    jobsPage()
        ->assertSeeText('App\Jobs\SendNewsletter')
        ->assertDontSeeText('App\Jobs\PublishEntry');
});

test('searches the jobs by name', function () {
    Job::factory()->named('App\Jobs\SendNewsletter')->create();
    Job::factory()->named('App\Jobs\PublishEntry')->create();

    jobsPage()
        ->set('search', 'Newsletter')
        ->assertSeeText('App\Jobs\SendNewsletter')
        ->assertDontSeeText('App\Jobs\PublishEntry');
});

test('escapes the names and exceptions of the jobs', function () {
    $job = FailedJob::factory()->named('<script>alert(1)</script>')->create(['exception' => '<script>alert(2)</script>']);

    jobsPage()
        ->set('tab', 'failed')
        ->call('runAction', 'details', $job->id)
        ->assertSee(['&lt;script&gt;alert(1)&lt;/script&gt;', '&lt;script&gt;alert(2)&lt;/script&gt;'], false)
        ->assertDontSee(['<script>alert(1)</script>', '<script>alert(2)</script>'], false);
});

test('shows the details of a job with its payload and exception', function () {
    $job = FailedJob::factory()->named('App\Jobs\SyncFeed')->create([
        'connection' => 'database',
        'exception' => "RuntimeException: Feed is down\n#0 {main}",
    ]);

    jobsPage()
        ->set('tab', 'failed')
        ->call('runAction', 'details', $job->id)
        ->assertDispatched('open-dialog-job-details')
        ->assertSeeInOrder(['Connection', 'database', 'UUID', $job->uuid, 'Exception', 'RuntimeException: Feed is down', '#0 {main}', 'Payload', 'displayName', 'SyncFeed']);
});

test('retries the selected failed jobs by pushing them back onto the queue', function () {
    $failedJobs = FailedJob::factory(2)->create();
    $otherJob = FailedJob::factory()->create();

    jobsPage()
        ->set('tab', 'failed')
        ->set('selected', $failedJobs->map(fn (FailedJob $job): string => (string) $job->id)->all())
        ->call('runAction', 'retry')
        ->assertDispatched('toast', title: '2 jobs pushed back onto the queue.');

    $failedJobs->each(fn (FailedJob $job) => assertModelMissing($job));
    assertModelExists($otherJob);
    expect(Job::all())
        ->toHaveCount(2)
        ->each(fn ($job) => $job->attempts->toBe(0))
        ->and(Job::all()->map(fn (Job $job): string => $job->payload['uuid'])->sort()->values()->all())
        ->toBe($failedJobs->pluck('uuid')->sort()->values()->all());
});

test('deletes the selected pending jobs, but not the running ones', function () {
    $pendingJob = Job::factory()->create();
    $runningJob = Job::factory()->running()->create();

    jobsPage()
        ->set('selected', [(string) $pendingJob->id, (string) $runningJob->id])
        ->call('runAction', 'delete')
        ->assertDispatched('toast', title: '1 job deleted.');

    jobsPage()->call('runAction', 'delete', $runningJob->id)->assertNotDispatched('toast');

    assertModelMissing($pendingJob);
    assertModelExists($runningJob);
});

test('deletes the selected failed jobs', function () {
    $failedJobs = FailedJob::factory(2)->create();

    jobsPage()
        ->set('tab', 'failed')
        ->set('selected', $failedJobs->map(fn (FailedJob $job): string => (string) $job->id)->all())
        ->call('runAction', 'delete')
        ->assertDispatched('toast', title: '2 jobs deleted.');

    $failedJobs->each(fn (FailedJob $job) => assertModelMissing($job));
});
