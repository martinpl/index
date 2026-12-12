<?php

use App\Enums\HealthCategory;
use App\Enums\HealthStatus;
use App\Facades\Filter;
use App\Facades\SiteHealth as SiteHealthFacade;
use App\Foundation\SiteHealth;
use App\Health\Result;
use App\Models\DatabaseNotification;
use App\Models\FailedJob;
use App\Models\Job;
use App\Models\User;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskStarting;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\URL;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;

use function Pest\Laravel\travel;

/**
 * Site Health with only the given checks in place of the core ones, as the app uses it.
 *
 * @param  array<string, Closure(): ?Result>  $checks
 */
function siteHealthWith(array $checks): SiteHealth
{
    $health = new SiteHealth(app());

    foreach ($checks as $key => $check) {
        $health->register($key, ['check' => $check], 'core');
    }

    SiteHealthFacade::swap($health);

    return $health;
}

/**
 * The result of the core check of the given key, or null when it does not apply.
 *
 * @return array<string, mixed>|null
 */
function coreCheck(string $key): ?array
{
    return SiteHealthFacade::run()->get($key);
}

function runScheduler(string $command = 'schedule:run'): void
{
    event(new CommandStarting($command, new ArrayInput([]), new NullOutput));
}

test('lists the critical issues first, then the recommended improvements, then the passed checks, leaving out the checks that do not apply', function () {
    $health = siteHealthWith([
        'https' => fn (): Result => Result::good('Your site uses HTTPS'),
        'mail' => fn (): Result => Result::recommended('Emails are not sent')->description('Configure a mailer.')->link('Settings', '/dashboard/settings/mail')->link('Mailers', 'https://laravel.com/docs/mail'),
        'queue_worker' => fn (): ?Result => null,
        'scheduler' => fn (): Result => Result::critical('The scheduler does not run'),
    ]);
    $health->register('feeds', ['label' => 'Blog feeds', 'category' => HealthCategory::Performance, 'check' => fn (): Result => Result::good('Every feed is imported'), 'position' => 0], 'plugins/blog');

    expect($health->run()->all())->toBe([
        'scheduler' => ['key' => 'scheduler', 'label' => 'Scheduler', 'category' => HealthCategory::Reliability, 'owner' => 'core', 'status' => HealthStatus::Critical, 'title' => 'The scheduler does not run', 'description' => null, 'links' => []],
        'mail' => ['key' => 'mail', 'label' => 'Mail', 'category' => HealthCategory::Reliability, 'owner' => 'core', 'status' => HealthStatus::Recommended, 'title' => 'Emails are not sent', 'description' => 'Configure a mailer.', 'links' => [['label' => 'Settings', 'url' => '/dashboard/settings/mail'], ['label' => 'Mailers', 'url' => 'https://laravel.com/docs/mail']]],
        'feeds' => ['key' => 'feeds', 'label' => 'Blog feeds', 'category' => HealthCategory::Performance, 'owner' => 'plugins/blog', 'status' => HealthStatus::Good, 'title' => 'Every feed is imported', 'description' => null, 'links' => []],
        'https' => ['key' => 'https', 'label' => 'Https', 'category' => HealthCategory::Reliability, 'owner' => 'core', 'status' => HealthStatus::Good, 'title' => 'Your site uses HTTPS', 'description' => null, 'links' => []],
    ]);
});

test('runs the async checks unless asked to leave them out', function () {
    $health = siteHealthWith(['https' => fn (): Result => Result::good('Your site uses HTTPS')]);
    $health->register('license', ['async' => true, 'check' => fn (): Result => Result::critical('The license expired')], 'plugins/example');

    expect($health->run()->keys()->all())->toBe(['license', 'https'])
        ->and($health->run(withAsync: false)->keys()->all())->toBe(['https']);
});

test('lists a check that fails to run as a recommended improvement telling why, and reports its exception', function () {
    Exceptions::fake();
    $health = siteHealthWith(['feeds' => fn () => throw new RuntimeException('Feed API is down')]);

    expect($health->run()->get('feeds'))->toMatchArray([
        'status' => HealthStatus::Recommended,
        'title' => 'The Feeds check could not run',
        'description' => 'RuntimeException: Feed API is down',
    ]);
    Exceptions::assertReported(fn (RuntimeException $exception): bool => $exception->getMessage() === 'Feed API is down');
});

test('refuses checks and sections of information registered twice', function () {
    $health = siteHealthWith(['feeds' => fn (): Result => Result::good('Every feed is imported')]);
    $health->registerInfo('blog', ['values' => fn (): array => []], 'plugins/blog');

    expect(fn () => $health->register('feeds', ['check' => fn () => null], 'plugins/news'))
        ->toThrow(DomainException::class, 'Site health check [feeds] is already registered by [core].')
        ->and(fn () => $health->registerInfo('blog', ['values' => fn (): array => []], 'plugins/news'))
        ->toThrow(DomainException::class, 'Site health info [blog] is already registered by [plugins/blog].');
});

test('shows the sections of information in their order, as plugins change them, as text to share', function () {
    Exceptions::fake();
    $health = siteHealthWith([]);
    $health->registerInfo('server', ['values' => fn (): array => ['PHP version' => '8.5.0', 'Secret path' => '/home/acme', 'OPcache' => true, 'Web server' => null], 'position' => 2], 'core');
    $health->registerInfo('blog', ['label' => 'Blog', 'values' => fn (): array => ['Feeds' => 12], 'position' => 1], 'plugins/blog');
    $health->registerInfo('feeds', ['values' => fn () => throw new RuntimeException('Feed API is down'), 'position' => 3], 'plugins/feeds');
    Filter::add('site-health.info', function (array $sections): array {
        unset($sections['server']['values']['Secret path']);

        return $sections;
    });

    expect($health->info()->map(fn (array $section): array => $section['values'])->all())->toBe([
        'blog' => ['Feeds' => 12],
        'server' => ['PHP version' => '8.5.0', 'OPcache' => true, 'Web server' => null],
        'feeds' => ['Error' => 'RuntimeException: Feed API is down'],
    ])->and($health->report())->toBe(implode("\n", [
        '### Blog', '', 'Feeds: 12', '',
        '### Server', '', 'PHP version: 8.5.0', 'OPcache: Yes', 'Web server: —', '',
        '### Feeds', '', 'Error: RuntimeException: Feed API is down',
    ]));
});

test('notifies the users who may manage the site\'s health of each critical issue once, and again once it comes back', function () {
    $schedulerRuns = false;
    $health = siteHealthWith([
        'scheduler' => function () use (&$schedulerRuns): Result {
            return $schedulerRuns
                ? Result::good('The scheduler runs every minute')
                : Result::critical('The scheduler does not run')->description('Add a crontab entry.');
        },
        'mail' => fn (): Result => Result::recommended('Emails are not sent'),
    ]);
    $admin = tap(User::factory()->create())->grantAbilities(['health.manage']);
    $other = User::factory()->create();

    expect($health->notifyNewIssues())->toBe(1)
        ->and($admin->notifications()->sole()->data)->toBe([
            'title' => 'The scheduler does not run',
            'body' => 'Add a crontab entry.',
            'buttons' => [['label' => 'Review', 'url' => route('dashboard.health'), 'action' => null, 'arguments' => [], 'variant' => 'default']],
        ])
        ->and($other->notifications()->count())->toBe(0)
        ->and($health->notifyNewIssues())->toBe(0);

    $schedulerRuns = true;
    expect($health->notifyNewIssues())->toBe(0);

    $schedulerRuns = false;
    expect($health->notifyNewIssues())->toBe(1)
        ->and(DatabaseNotification::query()->count())->toBe(2);
});

test('notices of a plugin\'s check belong to the plugin', function () {
    $health = siteHealthWith([]);
    $health->register('feeds', ['check' => fn (): Result => Result::critical('Feeds cannot be imported')], 'plugins/blog');
    tap(User::factory()->create())->grantAbilities(['health.manage']);

    $health->notifyNewIssues();

    expect(DatabaseNotification::query()->sole()->owner)->toBe('plugins/blog');
});

test('tells whether the scheduler runs every minute', function () {
    expect(coreCheck('scheduler'))->toMatchArray(['status' => HealthStatus::Critical, 'title' => 'The scheduler does not run']);

    runScheduler('inspire');
    expect(coreCheck('scheduler'))->toMatchArray(['status' => HealthStatus::Critical, 'title' => 'The scheduler does not run']);

    runScheduler();
    expect(coreCheck('scheduler'))->toMatchArray(['status' => HealthStatus::Good]);

    travel(11)->minutes();
    expect(coreCheck('scheduler'))->toMatchArray(['status' => HealthStatus::Critical, 'title' => 'The scheduler stopped running']);
});

test('tells when scheduled tasks failed on their last run', function () {
    $task = app(Schedule::class)->command('inspire')->hourly();
    expect(coreCheck('scheduled_tasks'))->toMatchArray(['status' => HealthStatus::Good]);

    event(new ScheduledTaskStarting($task));
    event(new ScheduledTaskFailed($task, new RuntimeException('Quote API is down')));

    expect(coreCheck('scheduled_tasks'))->toMatchArray(['status' => HealthStatus::Recommended, 'title' => '1 scheduled task failed on its last run']);
});

test('tells whether jobs run in the background', function (string $connection, HealthStatus $status, string $title) {
    config(['queue.default' => $connection, 'queue.connections.null' => ['driver' => 'null']]);

    expect(coreCheck('queue_connection'))->toMatchArray(['status' => $status, 'title' => $title]);
})->with([
    'database' => ['database', HealthStatus::Good, 'Jobs run in the background'],
    'sync' => ['sync', HealthStatus::Recommended, 'Jobs run while pages load'],
    'null' => ['null', HealthStatus::Critical, 'Jobs are thrown away'],
]);

test('tells when jobs of the database queue wait for a worker', function () {
    config(['queue.default' => 'database']);
    Job::factory()->create(['available_at' => now()->subMinutes(9)]);
    Job::factory()->running()->create(['available_at' => now()->subHour()]);
    expect(coreCheck('queue_worker'))->toMatchArray(['status' => HealthStatus::Good]);

    Job::factory()->create(['available_at' => now()->subMinutes(11)]);
    expect(coreCheck('queue_worker'))->toMatchArray(['status' => HealthStatus::Critical, 'title' => '1 job is waiting to run']);

    config(['queue.default' => 'sync']);
    expect(coreCheck('queue_worker'))->toBeNull();
});

test('tells when jobs failed in the last week', function () {
    FailedJob::factory()->create(['failed_at' => now()->subDays(8)]);
    expect(coreCheck('failed_jobs'))->toMatchArray(['status' => HealthStatus::Good]);

    FailedJob::factory()->count(2)->create();
    expect(coreCheck('failed_jobs'))->toMatchArray([
        'status' => HealthStatus::Recommended,
        'title' => '2 jobs failed in the last week',
        'links' => [['label' => 'View failed jobs', 'url' => route('dashboard.jobs', ['tab' => 'failed'])]],
    ]);
});

test('tells when debug mode is on, a critical issue in production', function (bool $debug, string $environment, HealthStatus $status) {
    config(['app.debug' => $debug]);
    app()->detectEnvironment(fn (): string => $environment);

    expect(coreCheck('debug_mode')['status'])->toBe($status);
})->with([
    'off' => [false, 'production', HealthStatus::Good],
    'on while developing' => [true, 'local', HealthStatus::Recommended],
    'on in production' => [true, 'production', HealthStatus::Critical],
]);

test('tells whether the site uses HTTPS', function () {
    expect(coreCheck('https')['status'])->toBe(HealthStatus::Recommended);

    URL::forceScheme('https');

    expect(coreCheck('https')['status'])->toBe(HealthStatus::Good);
});

test('tells when uploaded files are not served, for want of their link', function () {
    config(['filesystems.links' => [public_path('missing-storage') => storage_path('app/public')]]);

    expect(coreCheck('storage_links'))->toMatchArray([
        'status' => HealthStatus::Critical,
        'description' => 'Run `php artisan storage:link` to link public/missing-storage.',
    ]);
});

test('tells when the PHP extension of the image driver is missing', function () {
    config(['images.default' => 'imagick']);

    expect(coreCheck('php_extensions'))->toMatchArray([
        'status' => HealthStatus::Critical,
        'description' => 'Install imagick, which parts of the site need to work.',
    ]);
})->skip(extension_loaded('imagick'), 'The imagick extension is installed.');

test('checks emails in production only', function () {
    config(['mail.default' => 'log']);

    expect(coreCheck('mail'))->toBeNull();

    app()->detectEnvironment(fn (): string => 'production');

    expect(coreCheck('mail'))->toMatchArray(['status' => HealthStatus::Recommended, 'title' => 'Emails are not sent']);
});
