<?php

use App\Facades\Theme;
use App\Models\DatabaseNotification;
use App\Models\Setting;
use App\Models\Site;
use App\Models\User;
use Howdy\HowdyServiceProvider;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\View;
use Livewire\Livewire;
use Tests\Concerns\ChangesPackages;

use function Pest\Laravel\artisan;
use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\travelTo;

pest()->use(ChangesPackages::class);

afterEach(function (): void {
    File::deleteDirectory(base_path('themes/classic'));
    File::deleteDirectory(base_path('themes/minimal'));
    File::deleteDirectory(base_path('themes/broken'));
});

function themeArchive(string $slug): string
{
    $archive = tempnam(sys_get_temp_dir(), 'index-theme-');
    $zip = new ZipArchive;
    $zip->open($archive, ZipArchive::OVERWRITE);
    $zip->addFromString("$slug/composer.json", json_encode(['name' => "index/$slug"]));
    $zip->close();

    return $archive;
}

test('manages a theme through commands', function () {
    $archive = themeArchive('classic');

    artisan('theme:install', ['source' => $archive])
        ->expectsOutput('Installed theme [classic].')
        ->assertSuccessful();

    expect(base_path('themes/classic/composer.json'))->toBeFile();

    artisan('theme:is-installed', ['theme' => 'classic'])
        ->expectsOutput('yes')
        ->assertSuccessful();

    artisan('theme:activate', ['theme' => 'classic'])
        ->expectsOutput('Activated theme [classic].')
        ->assertSuccessful();

    assertDatabaseHas('settings', ['key' => 'active_theme', 'value' => json_encode('classic')]);

    artisan('theme:is-active', ['theme' => 'classic'])
        ->expectsOutput('yes')
        ->assertSuccessful();

    artisan('theme:list')
        ->expectsTable(['name', 'status'], [
            ['classic', 'active'],
            ['howdy', 'inactive'],
        ])
        ->assertSuccessful();

    artisan('theme:deactivate', ['theme' => 'classic'])
        ->expectsOutput('Deactivated theme [classic].')
        ->assertSuccessful();

    artisan('theme:delete', ['theme' => 'classic'])
        ->expectsOutput('Deleted theme [classic].')
        ->assertSuccessful();

    expect(base_path('themes/classic'))->not->toBeDirectory();

    File::delete($archive);
});

test('installs a theme from an URL', function () {
    $archive = themeArchive('minimal');

    Http::fake(['https://themes.example.com/minimal.zip' => Http::response(File::get($archive))]);

    artisan('theme:install', ['source' => 'https://themes.example.com/minimal.zip'])
        ->expectsOutput('Installed theme [minimal].')
        ->assertSuccessful();

    expect(base_path('themes/minimal/composer.json'))->toBeFile();

    File::delete($archive);
});

test('boots the active theme', function () {
    Setting::set('active_theme', 'howdy', 'core');

    Theme::boot();

    expect(app()->getProviders(HowdyServiceProvider::class))->toHaveCount(1)
        ->and(View::getFinder()->getPaths()[0])->toBe(base_path('themes/howdy'))
        ->and(View::getFinder()->find('blocks.navbar'))->toBe(base_path('themes/howdy/blocks/navbar.blade.php'))
        ->and(View::getFinder()->find('components.menu'))->toBe(base_path('themes/howdy/components/menu.blade.php'));
});

test('offers the Livewire components of the active theme without a prefix', function () {
    File::ensureDirectoryExists(base_path('themes/classic/src'));
    File::ensureDirectoryExists(base_path('themes/classic/components'));
    File::put(base_path('themes/classic/composer.json'), json_encode([
        'name' => 'index/classic',
        'autoload' => ['psr-4' => ['Classic\\' => 'src/']],
    ]));
    File::put(base_path('themes/classic/src/ClassicServiceProvider.php'), <<<'PHP'
        <?php

        namespace Classic;

        class ClassicServiceProvider extends \Illuminate\Support\ServiceProvider {}
        PHP);
    File::put(base_path('themes/classic/components/⚡search.blade.php'), <<<'BLADE'
        <?php

        new class extends \Livewire\Component
        {
            public string $query = '';
        };
        ?>

        <div>Results for {{ $query }}</div>
        BLADE);
    Setting::set('active_theme', 'classic', 'core');

    Theme::boot();

    Livewire::test('search')->set('query', 'Ada')->assertSee('Results for Ada');
});

test('asks the queue workers to restart when a theme is activated or deactivated, as they boot the active theme once', function () {
    travelTo(now()->setDate(2026, 11, 7)->setTime(13, 5));
    Theme::activate('howdy');

    expect(Cache::get('illuminate:queue:restart'))->toBe(now()->getTimestamp());

    travelTo(now()->addMinute());
    Theme::deactivate('howdy');

    expect(Cache::get('illuminate:queue:restart'))->toBe(now()->getTimestamp());
});

test('deactivates a theme that fails to boot, telling the users who may manage themes why', function () {
    $manager = tap(User::factory()->create())->grantAbilities(['themes.manage']);
    File::ensureDirectoryExists(base_path('themes/broken/src'));
    File::put(base_path('themes/broken/composer.json'), json_encode([
        'name' => 'index/broken',
        'autoload' => ['psr-4' => ['Broken\\' => 'src/']],
    ]));
    File::put(base_path('themes/broken/src/BrokenServiceProvider.php'), <<<'PHP'
        <?php

        namespace Broken;

        class BrokenServiceProvider extends \Illuminate\Support\ServiceProvider
        {
            public function boot(): void
            {
                throw new \RuntimeException('No menu.');
            }
        }
        PHP);
    Setting::set('active_theme', 'broken', 'core', autoload: true);

    Site::sole()->makeCurrent();

    $notification = DatabaseNotification::query()->sole();
    expect(Theme::isHeadless())->toBeTrue()
        ->and($notification->notifiable_id)->toBe($manager->id)
        ->and($notification->data)->toMatchArray(['title' => 'Broken was deactivated because it failed to start', 'body' => 'No menu.']);
});

test('deactivates a theme whose directory is missing', function (bool $booted) {
    Setting::set('active_theme', 'missing', 'core', autoload: true);
    if ($booted) {
        Theme::boot();
    }

    artisan('theme:deactivate', ['theme' => 'missing'])
        ->expectsOutput('Deactivated theme [missing].')
        ->assertSuccessful();

    expect(Theme::isHeadless())->toBeTrue();
})->with(['by the command' => false, 'as the command booted' => true]);
