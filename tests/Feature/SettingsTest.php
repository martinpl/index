<?php

use App\Entries\File;
use App\Facades\Filter;
use App\Facades\Plugin;
use App\Facades\Settings;
use App\Models\Setting;
use App\Models\User;
use App\Schema\Repeater;
use App\Schema\Select;
use App\Schema\Text;
use App\Schema\Toggle;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\get;

function settingsManager(): User
{
    return tap(User::factory()->create())->grantAbilities(['settings.manage']);
}

test('guests are redirected to the login page', function () {
    get(route('dashboard.settings', 'general'))->assertRedirect(route('login'));
});

test('users without the ability of the page cannot open it', function () {
    actingAs(User::factory()->create());

    get(route('dashboard.settings', 'general'))->assertForbidden();
});

test('unknown settings pages are not found', function () {
    actingAs(settingsManager());

    get(route('dashboard.settings', 'missing'))->assertNotFound();
});

test('the settings page shows the stored settings', function () {
    Setting::set('site_name', 'Index', 'core');
    actingAs(settingsManager());

    get(route('dashboard.settings', 'general'))
        ->assertOk()
        ->assertSee('wire:model="values.site_name"', false)
        ->assertSeeInOrder([route('dashboard.settings', 'general'), 'General']);

    Livewire::test('pages::dashboard.settings', ['page' => 'general'])
        ->assertSet('values', ['site_name' => 'Index', 'site_tagline' => null, 'site_logo' => null, 'site_icon' => null, 'users_can_register' => false, 'default_role' => null, 'locale' => 'en', 'timezone' => 'UTC', 'date_format' => 'Y-m-d', 'time_format' => 'H:i', 'week_starts_on' => '1', 'shrink_images' => true, 'max_image_size' => 3840]);
});

test('the settings page validates the values', function () {
    actingAs(settingsManager());

    Livewire::test('pages::dashboard.settings', ['page' => 'general'])
        ->set('values.site_name', '')
        ->call('save')
        ->assertHasErrors(['values.site_name' => 'The site name field is required.'])
        ->assertSee('The site name field is required.');

    expect(Setting::exists('site_name'))->toBeFalse();
});

test('the settings page stores cast values as settings owned by the page owner', function () {
    Settings::register('reading', [
        'schema' => fn (): array => [
            Toggle::make('comments_open'),
            Select::make('order')->options(['asc' => 'Oldest first', 'desc' => 'Newest first'])->default('desc'),
            Repeater::make('links')->schema([Text::make('url')->required()]),
        ],
    ], 'plugins/reading');
    actingAs(User::factory()->create());

    Livewire::test('pages::dashboard.settings', ['page' => 'reading'])
        ->set('values.comments_open', '1')
        ->set('values.links', [['url' => '/about'], ['url' => '/contact']])
        ->set('values.injected', 'ignored')
        ->call('save')
        ->assertHasNoErrors();

    expect(Setting::get('comments_open'))->toBeTrue()
        ->and(Setting::get('order'))->toBe('desc')
        ->and(Setting::get('links'))->toBe([['url' => '/about'], ['url' => '/contact']])
        ->and(Setting::query()->where('key', 'links')->value('owner'))->toBe('plugins/reading')
        ->and(Setting::exists('injected'))->toBeFalse();
});

test('settings pages store the fields of layout components as settings', function () {
    Settings::register('reading', ['schema' => fn (): array => [layout([Toggle::make('comments_open')])]], 'plugins/reading');

    Settings::save('reading', ['comments_open' => '1']);

    expect(Setting::get('comments_open'))->toBeTrue()
        ->and(Settings::values('reading'))->toBe(['comments_open' => true]);
});

test('plugins can add fields to a settings page', function () {
    Filter::add('settings.general.schema', fn (array $schema): array => [...$schema, Text::make('tagline')]);
    actingAs(settingsManager());

    Livewire::test('pages::dashboard.settings', ['page' => 'general'])
        ->set('values.site_name', 'Index')
        ->set('values.tagline', 'Just another Index site')
        ->call('save')
        ->assertHasNoErrors();

    expect(Setting::get('tagline'))->toBe('Just another Index site');
});

test('fields added to a settings page are stored as owned by their owner and deleted with its data', function () {
    Settings::register('reading', ['schema' => fn (): array => [Text::make('order')]], 'plugins/reading');
    Filter::add('settings.reading.schema', fn (array $schema): array => [
        ...$schema,
        layout([Text::make('tagline')->owner('plugins/seo')]),
    ]);
    Setting::set('tagline', 'Stored before', 'plugins/reading');

    Settings::save('reading', ['order' => 'asc', 'tagline' => 'Just another Index site']);

    expect(Setting::query()->pluck('owner', 'key')->only(['order', 'tagline'])->all())
        ->toEqual(['order' => 'plugins/reading', 'tagline' => 'plugins/seo']);

    Plugin::purge('seo');

    expect(Setting::get('tagline'))->toBeNull()
        ->and(Setting::get('order'))->toBe('asc');
});

test('the settings page leaves out hidden fields, keeping their stored settings', function () {
    Filter::add('settings.general.schema', fn (array $schema): array => [...$schema, Text::make('tagline')->visible(false)]);
    Setting::set('tagline', 'Just another Index site', 'core');
    actingAs(settingsManager());

    Livewire::test('pages::dashboard.settings', ['page' => 'general'])
        ->assertDontSee('values.tagline')
        ->set('values.site_name', 'Index')
        ->call('save')
        ->assertHasNoErrors();

    expect(Setting::get('tagline'))->toBe('Just another Index site');
});

test('turning off "Shrink large images" hides the maximum image size without losing the saved number', function () {
    Setting::set('site_name', 'Index', 'core');
    Setting::set('max_image_size', 2000, 'core');
    actingAs(settingsManager());
    $isShown = fn (Testable $page): bool => ! preg_match('/<fieldset[^>]*max-image-size-show-when[^>]* disabled/', $page->html());

    $page = Livewire::test('pages::dashboard.settings', ['page' => 'general']);
    expect($isShown($page))->toBeTrue();

    $page->set('values.shrink_images', false)->call('save')->assertHasNoErrors();
    expect($isShown($page))->toBeFalse()
        ->and(Setting::get('max_image_size'))->toBe(2000);

    $page->set('values.max_image_size', 5)->call('save')->assertHasErrors('values.max_image_size');
    expect($isShown($page))->toBeTrue();
});

test('the general settings page stores a custom date format', function () {
    $this->travelTo(now()->setDate(2026, 11, 7));
    actingAs(settingsManager());

    Livewire::test('pages::dashboard.settings', ['page' => 'general'])
        ->set('values.site_name', 'Index')
        ->set('values.date_format', 'j F Y')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee('Preview: 7 November 2026', false)
        ->set('values.date_format', str_repeat('Y', 256))
        ->call('save')
        ->assertHasErrors(['values.date_format' => 'max']);

    expect(Setting::get('date_format'))->toBe('j F Y');
});

test('the general settings page previews only custom date formats', function () {
    $this->travelTo(now()->setDate(2026, 11, 7)->setTime(13, 5));
    actingAs(settingsManager());

    Livewire::test('pages::dashboard.settings', ['page' => 'general'])
        ->assertDontSee('Preview:')
        ->set('values.date_format', 'j F Y')
        ->assertSee('Preview: 7 November 2026')
        ->set('values.time_format', 'H:i:s')
        ->assertSee('Preview: 13:05:00');
});

test('the general settings page groups its fields in tabs, showing the first one', function () {
    actingAs(settingsManager());

    Livewire::test('pages::dashboard.settings', ['page' => 'general'])
        ->assertSeeInOrder(['Identity', 'Sign up', 'Localization', 'Site tagline', 'Anyone can register', 'Week starts on'])
        ->assertSeeHtml("tab: 'identity'");
});

test('the general settings page stores the site identity', function () {
    $logo = File::factory()->create();
    $icon = File::factory()->create();
    actingAs(settingsManager());

    Livewire::test('pages::dashboard.settings', ['page' => 'general'])
        ->set('values.site_name', 'Index')
        ->set('values.site_tagline', 'Just another Index site')
        ->set('values.site_logo', (string) $logo->id)
        ->set('values.site_icon', $icon->id)
        ->call('save')
        ->assertHasNoErrors();

    expect(Setting::get('site_tagline'))->toBe('Just another Index site')
        ->and(Setting::get('site_logo'))->toBe($logo->id)
        ->and(Setting::get('site_icon'))->toBe($icon->id);
});

test('the settings page marks the tabs holding invalid fields', function () {
    actingAs(settingsManager());

    $component = Livewire::test('pages::dashboard.settings', ['page' => 'general'])
        ->assertSeeHtml('data-invalid-tabs=""')
        ->set('values.site_name', '')
        ->set('values.date_format', str_repeat('Y', 256))
        ->call('save')
        ->assertHasErrors(['values.site_name', 'values.date_format']);

    expect($component->html())->toContain('data-invalid-tabs="identity localization"');
});

test('the settings page shows fields outside of tabs after them', function () {
    Filter::add('settings.general.schema', fn (array $schema): array => [...$schema, Text::make('tagline')]);
    actingAs(settingsManager());

    Livewire::test('pages::dashboard.settings', ['page' => 'general'])
        ->assertSeeInOrder(['Week starts on', 'wire:model="values.tagline"'], false)
        ->assertDontSee('Other');
});

test('registering a duplicate settings page throws', function () {
    Settings::register('general', ['schema' => fn (): array => []], 'plugins/blog');
})->throws(DomainException::class, 'Settings page [general] is already registered by [core].');

test('settings pages may autoload their settings', function () {
    Settings::register('archive', [
        'schema' => fn (): array => [Text::make('archive_title')],
        'autoload' => true,
    ], 'plugins/archive');
    actingAs(User::factory()->create());

    Livewire::test('pages::dashboard.settings', ['page' => 'archive'])
        ->set('values.archive_title', 'Archive')
        ->call('save')
        ->assertHasNoErrors();

    assertDatabaseHas('settings', ['key' => 'archive_title', 'value' => json_encode('Archive'), 'autoload' => true]);
});
