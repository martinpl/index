<?php

use App\Models\Site;
use App\Models\User;
use App\Support\LogReader;
use App\Support\PackageServiceProvider;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

beforeEach(function () {
    config(['logging.default' => 'single', 'logging.channels.single.path' => logPath()]);
    File::ensureDirectoryExists(dirname(logPath()));
    Site::find(1)->makeCurrent();
    actingAs(tap(User::factory()->create())->grantAbilities(['logs.manage']));
});

afterEach(function () {
    File::deleteDirectory(dirname(logPath()));
});

function logPath(string $name = 'laravel.log'): string
{
    return storage_path("framework/testing/logs/$name");
}

function logsPage(): Testable
{
    return Livewire::test('pages::dashboard.logs');
}

/**
 * An entry of an exception thrown at the first of the given paths, relative to the app, the others being its stack trace.
 */
function loggedException(string $message, string ...$paths): string
{
    $paths = array_map(base_path(...), $paths);
    $trace = collect($paths)->map(fn (string $path, int $index): string => "#$index $path(12): run()")->implode("\n");

    return "[2026-11-07 13:05:09] production.ERROR: $message {\"exception\":\"[object] (Acme\\\\Feeds\\\\FeedException(code: 0): $message at {$paths[0]}:34)\n[stacktrace]\n$trace\n#9 {main}\n\"} \n";
}

test('users without the ability cannot see the logs', function () {
    File::put(logPath(), loggedException('Feed is down', 'app/Feed.php'));

    get(route('dashboard.logs'))->assertOk();
    get(route('dashboard.home'))->assertSee(route('dashboard.logs'));

    actingAs(User::factory()->create());

    get(route('dashboard.logs'))->assertForbidden();
    get(route('dashboard.logs.download', 'laravel.log'))->assertForbidden();
    get(route('dashboard.home'))->assertDontSee(route('dashboard.logs'));
});

test('only the main site shows the logs, as every site shares them', function () {
    $site = Site::factory()->create(['domain' => 'other.test']);
    $user = $site->execute(fn (): User => tap(User::factory()->create())->grantAbilities(['logs.manage', 'jobs.manage']));
    actingAs($user);

    File::put(logPath(), loggedException('Feed is down', 'app/Feed.php'));

    get('http://other.test/dashboard/logs')->assertForbidden();
    get('http://other.test/dashboard/logs/laravel.log/download')->assertForbidden();
    get('http://other.test/dashboard')->assertOk()->assertSee('dashboard/jobs')->assertDontSee('dashboard/logs');
});

test('lists the entries of the log, latest first, with their level, source and date', function () {
    File::put(logPath(), "[2026-11-07 13:05:08] production.INFO: Feed imported {\"count\":3} \n".loggedException('Feed is down', 'app/Feed.php'));

    logsPage()
        ->assertSeeTextInOrder(['Feed is down', 'FeedException', 'Details', 'Error', 'core', '2026-11-07 13:05', 'Feed imported', 'Info', '2026-11-07 13:05'])
        ->assertDontSeeText(['Acme', '[stacktrace]', '"count"']);
});

test('shows an empty list without any log file', function () {
    logsPage()->assertOk()->assertSeeText('No results');
});

test('tells which package an exception comes from', function (string $source, array $paths) {
    File::put(logPath(), loggedException('Feed is down', ...$paths));

    logsPage()->assertViewHas('listing', fn (array $listing): bool => $listing['records']->first()['source'] === $source);
})->with([
    'thrown by the package' => ['plugins/feeds', ['plugins/feeds/src/Feed.php', 'app/Foundation/Hook.php']],
    'thrown by a library of the package' => ['plugins/feeds', ['plugins/feeds/vendor-prefixed/http/Client.php', 'app/Foundation/Hook.php']],
    'thrown by the app called by the package' => ['themes/howdy', ['app/Foundation/EntryType.php', 'themes/howdy/src/ThemeServiceProvider.php', 'plugins/feeds/src/Feed.php']],
    'passing through a library of a package' => ['core', ['app/Feed.php', 'plugins/debugbar/vendor-prefixed/debugbar/Middleware.php']],
]);

test('packages log as themselves without marking the entries of others', function () {
    $provider = new class(app()) extends PackageServiceProvider
    {
        public static function owner(): string
        {
            return 'plugins/feeds';
        }
    };

    $provider::log()->warning('Feed is slow', ['seconds' => 9]);
    Log::warning('Disk is slow');

    logsPage()
        ->set('filters.source', 'plugins/feeds')
        ->assertSeeText('Feed is slow')
        ->assertDontSeeText('Disk is slow')
        ->set('filters.source', 'core')
        ->assertSeeText('Disk is slow')
        ->assertDontSeeText('Feed is slow');
});

test('filters the entries by level and searches their stack traces', function () {
    File::put(logPath(), loggedException('Feed is down', 'app/Feed.php')
        .loggedException('Mail is down', 'app/Mail.php')
        ."[2026-11-07 13:05:10] production.INFO: Feed imported\n");

    logsPage()
        ->set('filters.level', 'error')
        ->assertSeeText(['Feed is down', 'Mail is down'])
        ->assertDontSeeText('Feed imported')
        ->set('search', 'app/mail.php')
        ->assertSeeText('Mail is down')
        ->assertDontSeeText('Feed is down');
});

test('shows the whole entry, escaped', function () {
    File::put(logPath(), loggedException('<script>alert(1)</script>', 'app/Feed.php'));

    logsPage()
        ->call('runAction', 'details', 0)
        ->assertDispatched('open-dialog-log-entry')
        ->assertSeeText(['[stacktrace]', base_path('app/Feed.php').'(12): run()'])
        ->assertSeeHtml('&lt;script&gt;alert(1)&lt;/script&gt;')
        ->assertDontSeeHtml('<script>alert(1)</script>');
});

test('switches between the log files, but reads no other file', function () {
    File::put(logPath('worker.log'), "[2026-11-07 13:05:08] production.INFO: Worker started\n");
    File::put(logPath('secret.txt'), "[2026-11-07 13:05:08] production.INFO: Secret\n");
    File::put(logPath(), "[2026-11-07 13:05:08] production.INFO: Feed imported\n");
    touch(logPath('worker.log'), now()->subDay()->getTimestamp());

    logsPage()
        ->assertSet('file', 'laravel.log')
        ->assertSeeText('Feed imported')
        ->set('file', 'worker.log')
        ->assertSeeText('Worker started')
        ->assertDontSeeText('Feed imported')
        ->set('file', '../logs/secret.txt')
        ->assertDontSeeText('Secret')
        ->set('file', 'secret.txt')
        ->assertDontSeeText('Secret');
});

test('reads only the end of a large file, leaving out the entry it starts in', function () {
    $line = "[2026-11-07 13:05:08] production.INFO: Feed imported\n";
    File::put(logPath(), "[2026-11-07 13:05:07] production.INFO: Oldest\n".str_repeat('x', LogReader::MAX_BYTES)."\n".$line);

    $page = logsPage()
        ->assertSeeText(['Feed imported', 'Only the entries in the last 5 MB of the file are listed.'])
        ->assertDontSeeText('Oldest');

    expect($page->viewData('listing')['records']->total())->toBe(1);
});

test('downloads the whole log file, but no other file', function () {
    File::put(logPath(), $content = loggedException('Feed is down', 'app/Feed.php'));
    File::put(logPath('secret.txt'), 'Secret');

    $response = get(route('dashboard.logs.download', 'laravel.log'))->assertDownload('laravel.log');

    expect($response->streamedContent())->toBe($content);
    get(route('dashboard.logs.download', 'secret.txt'))->assertNotFound();
    get('/dashboard/logs/..%2Flogs%2Fsecret.txt/download')->assertNotFound();
});

test('deletes the log file and lists the entries of another', function () {
    File::put(logPath('laravel-2026-11-06.log'), "[2026-11-06 13:05:08] production.INFO: Feed imported\n");
    File::put(logPath(), loggedException('Feed is down', 'app/Feed.php'));

    logsPage()
        ->set('file', 'laravel.log')
        ->call('delete', 'laravel.log')
        ->assertDispatched('toast', title: 'laravel.log deleted.')
        ->assertSet('file', 'laravel-2026-11-06.log')
        ->assertSeeText('Feed imported')
        ->assertDontSeeText('Feed is down');

    expect(File::exists(logPath()))->toBeFalse()
        ->and(File::exists(logPath('laravel-2026-11-06.log')))->toBeTrue();
});

test('deletes no file other than the logs', function (string $name) {
    File::put(logPath('secret.txt'), 'Secret');

    logsPage()->call('delete', $name)->assertNotFound();

    expect(File::exists(logPath('secret.txt')))->toBeTrue();
})->with(['secret.txt', '../logs/secret.txt']);

test('copies the whole entry to the clipboard', function () {
    File::put(logPath(), loggedException('Feed is down', 'app/Feed.php'));

    $page = logsPage()->call('runAction', 'copy', 0);

    expect($page->effects['xjs'][0]['expression'])
        ->toContain('navigator.clipboard.writeText', '[2026-11-07 13:05:09] production.ERROR: Feed is down', '#9 {main}');
});

test('takes a line that only looks like the start of an entry as part of the one it is in', function () {
    File::put(logPath(), "[2026-11-07 13:05:08] production.INFO: Feed imported\n[2026-99-99 13:05:08] production.INFO: Fake\n");

    logsPage()->assertViewHas('listing', fn (array $listing): bool => $listing['records']->total() === 1);
});
