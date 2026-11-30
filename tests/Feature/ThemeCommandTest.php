<?php

use App\Facades\Theme;
use App\Models\Setting;
use Howdy\HowdyServiceProvider;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\View;

use function Pest\Laravel\artisan;
use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\travelTo;

afterEach(function (): void {
    File::deleteDirectory(base_path('themes/classic'));
    File::deleteDirectory(base_path('themes/minimal'));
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
        ->and(View::getFinder()->getPaths()[0])->toBe(base_path('themes/howdy/resources/views'));
});

test('asks the queue workers to restart when a theme is activated or deactivated, as they boot the active theme once', function () {
    travelTo(now()->setDate(2026, 11, 7)->setTime(13, 5));
    Theme::activate('howdy');

    expect(Cache::get('illuminate:queue:restart'))->toBe(now()->getTimestamp());

    travelTo(now()->addMinute());
    Theme::deactivate('howdy');

    expect(Cache::get('illuminate:queue:restart'))->toBe(now()->getTimestamp());
});
