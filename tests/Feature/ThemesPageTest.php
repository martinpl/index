<?php

use App\Facades\Theme;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\Concerns\ChangesPackages;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

pest()->use(ChangesPackages::class);

beforeEach(function () {
    File::ensureDirectoryExists(base_path('themes/classic'));
    File::put(base_path('themes/classic/composer.json'), json_encode([
        'name' => 'index/classic',
        'description' => 'A <b>timeless</b> theme.',
        'version' => '2.1.0',
    ]));

    Theme::activate('howdy');

    actingAs(tap(User::factory()->create())->grantAbilities(['themes.manage']));
});

afterEach(function () {
    File::deleteDirectory(base_path('themes/classic'));
    File::deleteDirectory(base_path('themes/modern'));
});

function uploadedThemeArchive(string $slug): string
{
    $archive = tempnam(sys_get_temp_dir(), 'index-theme-');
    $zip = new ZipArchive;
    $zip->open($archive, ZipArchive::OVERWRITE);
    $zip->addFromString("$slug/composer.json", json_encode(['name' => "index/$slug"]));
    $zip->close();

    return $archive;
}

test('users without the ability cannot manage themes', function () {
    get(route('dashboard.home'))->assertSee(route('dashboard.themes'));

    actingAs(User::factory()->create());

    get(route('dashboard.themes'))->assertForbidden();
    get(route('dashboard.home'))->assertDontSee(route('dashboard.themes'));
});

test('lists the installed themes, marking the active one', function () {
    get(route('dashboard.themes', ['layout' => 'table']))
        ->assertOk()
        ->assertSeeInOrder(['Classic', 'A &lt;b&gt;timeless&lt;/b&gt; theme.', '2.1.0', 'Howdy', '— Active', 'The default theme.', '1.0.0'], false);
});

test('shows the themes as a grid of cards by default, previewed by their screenshot', function () {
    File::ensureDirectoryExists(base_path('themes/classic/public'));
    File::put(base_path('themes/classic/public/screenshot.png'), '');

    get(route('dashboard.themes'))
        ->assertOk()
        ->assertSee('wire:key="listing-card-classic"', false)
        ->assertSee('src="'.asset('themes/classic/screenshot.png').'"', false)
        ->assertDontSee(asset('themes/howdy/screenshot.png'))
        ->assertSeeInOrder(['Classic', 'Howdy', '— Active']);
});

test('activates a theme, replacing the active one, and reloads the page for the changes it makes to the dashboard', function () {
    Livewire::test('pages::dashboard.themes')
        ->call('runAction', 'activate', 'classic')
        ->assertDispatched('toast', title: 'Classic activated.')
        ->assertJs('Livewire.navigate(window.location.href, { preserveScroll: true })')
        ->assertSeeText('Classic — Active')
        ->assertDontSeeText('Howdy — Active');

    expect(Theme::isActive('classic'))->toBeTrue()
        ->and(Theme::isActive('howdy'))->toBeFalse();
});

test('deactivates the active theme, leaving no theme active, and reloads the page', function () {
    Livewire::test('pages::dashboard.themes')
        ->call('runAction', 'deactivate', 'howdy')
        ->assertDispatched('toast', title: 'Howdy deactivated.')
        ->assertJs('Livewire.navigate(window.location.href, { preserveScroll: true })')
        ->assertDontSeeText('— Active');

    expect(Theme::list()->where('status', 'active'))->toBeEmpty();
});

test('does not activate a missing theme', function () {
    Livewire::test('pages::dashboard.themes')
        ->call('runAction', 'activate', 'missing')
        ->assertNotDispatched('toast');

    expect(Theme::isActive('howdy'))->toBeTrue();
});

test('installs a theme from an uploaded archive', function () {
    $archive = uploadedThemeArchive('modern');

    Livewire::test('pages::dashboard.themes')
        ->set('upload', UploadedFile::fake()->createWithContent('modern.zip', File::get($archive)))
        ->assertHasNoErrors()
        ->assertDispatched('toast', title: 'Modern installed.')
        ->assertSet('upload', null)
        ->assertSee('Modern');

    expect(base_path('themes/modern/composer.json'))->toBeFile()
        ->and(Theme::isActive('howdy'))->toBeTrue();

    File::delete($archive);
});

test('installs a theme from an URL', function () {
    $archive = uploadedThemeArchive('modern');
    Http::fake(['https://themes.example.com/modern.zip' => Http::response(File::get($archive))]);

    Livewire::test('pages::dashboard.themes')
        ->set('url', 'https://themes.example.com/modern.zip')
        ->call('installFromUrl')
        ->assertHasNoErrors()
        ->assertDispatched('toast', title: 'Modern installed.')
        ->assertSet('url', '');

    expect(base_path('themes/modern/composer.json'))->toBeFile();

    File::delete($archive);
});

test('refuses to install a theme that is already installed', function () {
    $archive = uploadedThemeArchive('classic');

    Livewire::test('pages::dashboard.themes')
        ->set('upload', UploadedFile::fake()->createWithContent('classic.zip', File::get($archive)))
        ->assertHasErrors(['upload' => 'Theme [classic] is already installed.'])
        ->assertNotDispatched('toast');

    File::delete($archive);
});
