<?php

use App\Facades\Plugin;
use App\Models\DatabaseNotification;
use App\Models\Setting;
use App\Models\Site;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\Concerns\ChangesPackages;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\travelTo;

pest()->use(ChangesPackages::class);

/**
 * Install a plugin whose provider's `bootstrap()` method marks the config with its slug.
 */
function bootstrappingPlugin(string $slug, bool $declared = true): void
{
    $namespace = Str::studly($slug);

    File::ensureDirectoryExists(base_path("plugins/$slug/src"));
    File::put(base_path("plugins/$slug/composer.json"), json_encode([
        'name' => "index/$slug",
        'autoload' => ['psr-4' => ["$namespace\\" => 'src/']],
        'extra' => ['index' => $declared ? ['bootstrap' => true] : []],
    ]));
    File::put(base_path("plugins/$slug/src/{$namespace}ServiceProvider.php"), <<<PHP
        <?php

        namespace $namespace;

        use Illuminate\Support\ServiceProvider;

        class {$namespace}ServiceProvider extends ServiceProvider
        {
            public static function bootstrap(): void
            {
                config(['bootstrapped.$slug' => true]);
            }
        }
        PHP);
}

/**
 * Install a plugin with the given code as the body of its service provider. Classes stay loaded between tests, so each needs
 * its own slug, starting with `broken-` to be deleted after the test.
 */
function brokenPlugin(string $slug, string $body): void
{
    $namespace = Str::studly($slug);

    File::ensureDirectoryExists(base_path("plugins/$slug/src"));
    File::put(base_path("plugins/$slug/composer.json"), json_encode([
        'name' => "index/$slug",
        'autoload' => ['psr-4' => ["$namespace\\" => 'src/']],
        'extra' => ['index' => ['bootstrap' => str_contains($body, 'bootstrap()')]],
    ]));
    File::put(base_path("plugins/$slug/src/{$namespace}ServiceProvider.php"), <<<PHP
        <?php

        namespace $namespace;

        class {$namespace}ServiceProvider extends \Illuminate\Support\ServiceProvider
        {
            $body
        }
        PHP);
}

afterEach(function (): void {
    File::deleteDirectory(base_path('plugins/early-bird'));
    File::deleteDirectory(base_path('plugins/late-bird'));

    foreach (File::glob(base_path('plugins/broken-*')) as $path) {
        File::deleteDirectory($path);
    }
});

test('calls the bootstrap method of installed plugins declaring it, even when they are not active', function () {
    bootstrappingPlugin('early-bird');

    Plugin::bootstrap();

    expect(Plugin::isActive('early-bird'))->toBeFalse()
        ->and(config('bootstrapped.early-bird'))->toBeTrue();
});

test('does not load plugins that do not declare a bootstrap method', function () {
    bootstrappingPlugin('late-bird', declared: false);

    Plugin::bootstrap();

    expect(config('bootstrapped.late-bird'))->toBeNull()
        ->and(class_exists('LateBird\\LateBirdServiceProvider', false))->toBeFalse();
});

test('does not call the bootstrap method of plugins when they are skipped', function () {
    bootstrappingPlugin('early-bird');
    Plugin::skip();

    Plugin::bootstrap();

    expect(config('bootstrapped.early-bird'))->toBeNull();
});

test('asks the queue workers to restart when a plugin is activated or deactivated, as they boot the active plugins once', function () {
    travelTo(now()->setDate(2026, 11, 7)->setTime(13, 5));
    Plugin::activate('blog');

    expect(Cache::get('illuminate:queue:restart'))->toBe(now()->getTimestamp());

    travelTo(now()->addMinute());
    Plugin::deactivate('blog');

    expect(Cache::get('illuminate:queue:restart'))->toBe(now()->getTimestamp());
});

describe('a plugin that fails to boot', function () {
    test('is deactivated, telling the users who may manage plugins why, while the other plugins boot', function (string $slug, ?string $body, string $reason) {
        Exceptions::fake();
        $manager = tap(User::factory()->create())->grantAbilities(['plugins.manage']);
        User::factory()->create();
        if ($body !== null) {
            brokenPlugin($slug, $body);
        }
        Setting::set('active_plugins', [$slug, 'hello-index'], 'core', autoload: true);

        Site::sole()->makeCurrent();

        get('/hello-index')->assertOk();
        Exceptions::assertReportedCount(1);
        $notification = DatabaseNotification::query()->sole();
        expect(Plugin::isActive($slug))->toBeFalse()
            ->and(Plugin::isActive('hello-index'))->toBeTrue()
            ->and($notification->notifiable_id)->toBe($manager->id)
            ->and($notification->owner)->toBe('core')
            ->and($notification->data['title'])->toBe(Str::headline($slug).' was deactivated because it failed to start')
            ->and($notification->data['body'])->toContain($reason);
    })->with([
        'its directory is missing' => ['broken-missing', null, 'Manifest [plugins/broken-missing/composer.json] is missing.'],
        'its code does not parse' => ['broken-syntax', 'public function {', 'syntax error'],
        'its provider fails to register' => ['broken-register', 'public function register(): void { throw new \RuntimeException("No API key."); }', 'No API key.'],
        'its provider fails to boot' => ['broken-boot', 'public function boot(): void { missing_function(); }', 'missing_function()'],
    ]);

    test('is deactivated when the app boots its provider later, as while the app itself boots', function (string $slug, string $method) {
        Exceptions::fake();
        brokenPlugin($slug, "public function $method(\Illuminate\Http\Request \$request): void { throw new \RuntimeException(\$request->method()); }");
        Setting::set('active_plugins', [$slug], 'core', autoload: true);
        $setBooted = fn (bool $booted) => (function () use ($booted): void {
            $this->booted = $booted;
        })->call(app());

        $setBooted(false);
        Plugin::boot();
        $setBooted(true);
        expect(Plugin::isActive($slug))->toBeTrue();
        app()->call([app()->getProvider(Str::studly($slug).'\\'.Str::studly($slug).'ServiceProvider'), $method]);

        expect(Plugin::isActive($slug))->toBeFalse();
        Exceptions::assertReported(fn (RuntimeException $exception): bool => $exception->getMessage() === 'GET');
    })->with([
        'boot' => ['broken-later', 'boot'],
        'bootConsole' => ['broken-later-console', 'bootConsole'],
    ]);

    test('is not booted for the console once it failed to boot', function () {
        Exceptions::fake();
        brokenPlugin('broken-early', 'public function boot(): void { throw new \RuntimeException("Boot failed."); } public function bootConsole(): void { config(["booted-console" => true]); }');
        Setting::set('active_plugins', ['broken-early'], 'core', autoload: true);

        Plugin::boot();

        expect(Plugin::isActive('broken-early'))->toBeFalse()
            ->and(config('booted-console'))->toBeNull();
    });

    test('is deactivated when a fatal error, which cannot be caught, is reported while it boots', function () {
        brokenPlugin('broken-fatal', 'public function boot(): void { report(new \Symfony\Component\ErrorHandler\Error\FatalError("Out of memory", 0, ["type" => E_ERROR, "message" => "", "file" => __FILE__, "line" => 1])); }');
        Setting::set('active_plugins', ['broken-fatal', 'hello-index'], 'core', autoload: true);

        Plugin::boot();

        expect(Plugin::isActive('broken-fatal'))->toBeFalse()
            ->and(Plugin::isActive('hello-index'))->toBeTrue();
    });
});

test('reports a plugin whose bootstrap method fails, calling those of the others', function () {
    Exceptions::fake();
    brokenPlugin('broken-bootstrap', 'public static function bootstrap(): void { throw new \RuntimeException("Too early."); }');
    bootstrappingPlugin('early-bird');

    Plugin::bootstrap();

    Exceptions::assertReported(fn (RuntimeException $exception): bool => $exception->getMessage() === 'Too early.');
    expect(config('bootstrapped.early-bird'))->toBeTrue();
});

test('leaves out a directory without a valid manifest from the installed plugins, keeping the dashboard working', function () {
    File::ensureDirectoryExists(base_path('plugins/broken-manifest'));
    actingAs(tap(User::factory()->create())->grantAbilities(['plugins.manage']));

    get(route('dashboard.plugins'))->assertOk()->assertSee('Hello Index');

    expect(Plugin::isInstalled('broken-manifest'))->toBeFalse();
});
