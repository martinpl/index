<?php

use App\Facades\DashboardMenu;
use App\Facades\Plugin;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\Concerns\ChangesPackages;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

pest()->use(ChangesPackages::class);

afterEach(function (): void {
    File::deleteDirectory(base_path('plugins/seo'));
});

function pluginManager(): User
{
    return tap(User::factory()->create())->grantAbilities(['plugins.manage']);
}

test('users without the ability cannot manage plugins', function () {
    actingAs(User::factory()->create());

    get(route('dashboard.plugins'))->assertForbidden();
    get(route('dashboard.home'))->assertDontSee(route('dashboard.plugins'));
});

test('the dashboard menu links to listing and adding plugins', function () {
    actingAs(pluginManager());

    $plugins = DashboardMenu::tree()->firstWhere('key', 'plugins');

    expect($plugins['children']->pluck('url', 'title')->all())->toBe([
        'All Plugins' => route('dashboard.plugins'),
        'Add Plugin' => route('dashboard.plugins.create'),
    ]);
});

test('shows the plugin installer only once asked to, or at the create URL', function () {
    actingAs(pluginManager());

    $installerState = fn (string $html): ?string => preg_match('/id="plugin-installer"\s+x-data="\{ open: (\w+) \}"/', $html, $matches) ? $matches[1] : null;

    expect($installerState(get(route('dashboard.plugins'))->assertOk()->getContent()))->toBe('false')
        ->and($installerState(get(route('dashboard.plugins.create'))->assertOk()->getContent()))->toBe('true');
});

test('lists the installed plugins', function () {
    actingAs(pluginManager());

    get(route('dashboard.home'))->assertSee(route('dashboard.plugins'));
    get(route('dashboard.plugins'))
        ->assertOk()
        ->assertSeeInOrder(['Blog', 'Adds posts with categories and tags to Index.', '1.0.0', 'Hello Index']);
});

test('activates and deactivates plugins, reloading the page for the changes they make to the dashboard', function () {
    actingAs(pluginManager());

    Livewire::test('pages::dashboard.plugins')
        ->set('selected', ['blog', 'hello-index'])
        ->call('runAction', 'activate')
        ->assertDispatched('toast', title: '2 plugins activated.')
        ->assertJs('Livewire.navigate(window.location.href, { preserveScroll: true })')
        ->set('tab', 'active')
        ->assertSee(['Blog', 'Hello Index'])
        ->call('runAction', 'deactivate', 'blog')
        ->assertDispatched('toast', title: '1 plugin deactivated.')
        ->assertJs('Livewire.navigate(window.location.href, { preserveScroll: true })');

    expect(Plugin::isActive('blog'))->toBeFalse()
        ->and(Plugin::isActive('hello-index'))->toBeTrue();
});

test('installs a plugin from an uploaded archive', function () {
    actingAs(pluginManager());

    $archive = tempnam(sys_get_temp_dir(), 'index-plugin-');
    $zip = new ZipArchive;
    $zip->open($archive, ZipArchive::OVERWRITE);
    $zip->addFromString('seo/composer.json', json_encode(['name' => 'index/seo']));
    $zip->close();

    Livewire::test('pages::dashboard.plugins')
        ->set('upload', UploadedFile::fake()->createWithContent('seo.zip', File::get($archive)))
        ->assertHasNoErrors()
        ->assertDispatched('toast', title: 'Seo installed.')
        ->assertSet('upload', null)
        ->assertSee('Seo');

    expect(base_path('plugins/seo/composer.json'))->toBeFile();

    File::delete($archive);
});

test('refuses to install an invalid archive', function () {
    actingAs(pluginManager());

    Livewire::test('pages::dashboard.plugins')
        ->set('upload', UploadedFile::fake()->createWithContent('seo.zip', 'not a zip'))
        ->assertHasErrors('upload')
        ->assertNotDispatched('toast');
});

test('installs a plugin from an URL', function () {
    actingAs(pluginManager());

    $archive = tempnam(sys_get_temp_dir(), 'index-plugin-');
    $zip = new ZipArchive;
    $zip->open($archive, ZipArchive::OVERWRITE);
    $zip->addFromString('seo/composer.json', json_encode(['name' => 'index/seo']));
    $zip->close();

    Http::fake(['https://plugins.example.com/seo.zip' => Http::response(File::get($archive))]);

    Livewire::test('pages::dashboard.plugins')
        ->set('url', 'https://plugins.example.com/seo.zip')
        ->call('installFromUrl')
        ->assertHasNoErrors()
        ->assertDispatched('toast', title: 'Seo installed.')
        ->assertSet('url', '')
        ->assertSee('Seo');

    expect(base_path('plugins/seo/composer.json'))->toBeFile();

    File::delete($archive);
});

test('refuses to install from a URL that is not HTTPS or cannot be downloaded', function () {
    actingAs(pluginManager());

    Http::fake(['https://plugins.example.com/missing.zip' => Http::response(status: 404)]);

    Livewire::test('pages::dashboard.plugins')
        ->set('url', base_path('plugins/blog'))
        ->call('installFromUrl')
        ->assertHasErrors(['url' => 'url'])
        ->set('url', 'http://plugins.example.com/seo.zip')
        ->call('installFromUrl')
        ->assertHasErrors(['url' => 'url'])
        ->set('url', 'https://plugins.example.com/missing.zip')
        ->call('installFromUrl')
        ->assertHasErrors('url')
        ->assertSet('url', 'https://plugins.example.com/missing.zip')
        ->assertNotDispatched('toast');
});
