<?php

use App\Entries\Layout;
use App\Entries\Menu;
use App\Facades\Menus;
use App\Facades\Theme;
use App\Models\Entry;
use App\Models\Setting;
use App\Models\User;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

/**
 * A published page at `/about` showing the menu with the given slug in the navbar of the Howdy theme, in a layout of its
 * content alone.
 */
function pageShowingMenu(string $menu): Entry
{
    Layout::factory()->default()->create(['content' => [['type' => 'content']]]);

    return Entry::factory()->published()->create(['type' => 'page', 'slug' => 'about', 'content' => [
        ['type' => 'navbar', 'data' => ['menu' => $menu]],
    ]]);
}

describe('on the site', function () {
    beforeEach(function () {
        Setting::set('active_theme', 'howdy', 'core');
    });

    test('the current items of the menu are shown, nesting the children of each', function () {
        $menu = Menu::factory()->create(['name' => 'Main', 'content' => [
            ['label' => 'About', 'url' => '/about', 'children' => [
                ['label' => 'Team', 'url' => '/about#team', 'children' => []],
            ]],
            ['label' => 'Docs', 'url' => 'https://example.com/docs'],
        ]]);
        pageShowingMenu($menu->slug);

        get('/about')->assertOk()->assertSeeInOrder([
            '<nav aria-label="Main">',
            '<ul>', '<li>', '<a href="'.url('/about').'" aria-current="page">About</a>',
            '<ul>', '<li>', '<a href="'.url('/about#team').'">Team</a>', '</li>', '</ul>',
            '</li>', '<li>', '<a href="https://example.com/docs">Docs</a>',
        ], false);

        $menu->update(['content' => [['label' => 'Contact', 'url' => '/contact']]]);

        get('/about')->assertOk()->assertSee('>Contact</a>', false)->assertDontSee('>About</a>', false);
    });

    test('items leading to an entry follow its URL and show its name unless given a label, while unpublished entries are left out with their children', function () {
        $team = Entry::factory()->published()->create(['type' => 'page', 'slug' => 'team', 'name' => 'Our team']);
        $draft = Entry::factory()->create(['type' => 'page', 'name' => 'Careers']);
        $menu = Menu::factory()->create(['content' => [
            ['entry' => $team->id, 'label' => null, 'children' => [
                ['entry' => $team->id, 'label' => 'People'],
            ]],
            ['entry' => $draft->id, 'children' => [['label' => 'Open roles', 'url' => '/roles']]],
            ['entry' => 999_999],
        ]]);
        pageShowingMenu($menu->slug);

        get('/about')
            ->assertOk()
            ->assertSeeInOrder(['<a href="'.url('/team').'">Our team</a>', '<a href="'.url('/team').'">People</a>'], false)
            ->assertDontSee(['Careers', 'Open roles']);

        $team->update(['slug' => 'people']);

        get('/about')->assertOk()->assertSee('<a href="'.url('/people').'">Our team</a>', false);
    });

    test('links missing a label or leading to a URL the site may not link to are left out with their children', function () {
        $menu = Menu::factory()->create(['content' => [
            ['label' => 'Script', 'url' => 'javascript:alert(1)', 'children' => [['label' => 'Child of script', 'url' => '/child']]],
            ['label' => '', 'url' => '/unlabeled'],
            ['label' => 'Contact', 'url' => '/contact'],
        ]]);
        pageShowingMenu($menu->slug);

        get('/about')->assertOk()->assertSee('>Contact</a>', false)->assertDontSee(['Script', 'javascript:', 'Child of script', '/unlabeled'], false);
    });

    test('nothing is shown for a menu without items to show, or once it is trashed or deleted', function (Closure $change) {
        $menu = Menu::factory()->create(['content' => [['label' => 'Contact', 'url' => '/contact']]]);
        pageShowingMenu($menu->slug);

        $change($menu);

        get('/about')->assertOk()->assertDontSee(['<nav', 'Contact'], false);
    })->with([
        'without items' => [fn (Menu $menu) => $menu->update(['content' => []])],
        'trashed' => [fn (Menu $menu) => $menu->delete()],
        'deleted' => [fn (Menu $menu) => $menu->forceDelete()],
    ]);

    test('a menu added by a package is shown as it was added, until it is saved with edits', function () {
        Menus::register('header', ['name' => 'Header', 'items' => [['label' => 'Added', 'url' => '/added']]], 'plugins/acme');
        pageShowingMenu('header');

        get('/about')->assertOk()->assertSee('<a href="'.url('/added').'">Added</a>', false);

        Menu::factory()->create(['slug' => 'header', 'content' => [['label' => 'Edited', 'url' => '/edited']]]);

        get('/about')->assertOk()->assertSee('>Edited</a>', false)->assertDontSee('Added');
    });

    test('menus are internal entries, not served as pages', function () {
        Menu::factory()->create(['slug' => 'main']);

        expect(Entry::count())->toBe(0);
        get('/menus/main')->assertNotFound();
    });
});

test('the menus of the site are the ones added by packages, unless saved with edits, followed by the ones of users', function () {
    Menus::register('main', ['name' => 'Main', 'items' => [['label' => 'Home', 'url' => '/']]], 'themes/acme');
    Menus::register('footer', [], 'themes/acme');
    Menu::factory()->create(['slug' => 'footer', 'name' => 'My footer']);
    Menu::factory()->create(['slug' => 'social', 'name' => 'Social']);
    Menu::factory()->trashed()->create(['slug' => 'old']);

    $menus = Menu::available();

    expect($menus->map(fn (Menu $menu): array => [$menu->name, $menu->exists])->all())->toBe([
        'main' => ['Main', false],
        'footer' => ['My footer', true],
        'social' => ['Social', true],
    ])->and($menus['main']->items())->toBe([['label' => 'Home', 'url' => '/', 'children' => []]])
        ->and(Menu::withAnyStatus()->count())->toBe(3);
});

test('registering a duplicate menu throws', function () {
    Menus::register('main', [], 'themes/acme');
    Menus::register('main', [], 'plugins/shop');
})->throws(DomainException::class, 'Menu [main] is already registered by [themes/acme].');

describe('in the entry editor', function () {
    beforeEach(function () {
        Setting::set('active_theme', 'howdy', 'core');
        Theme::boot();
        actingAs(tap(User::factory()->create())->grantAbilities(['entries.manage', 'themes.manage']));
    });

    test('menu pickers offer the menus of the site, linking to editing the chosen one', function () {
        Menus::register('header', ['name' => 'Header'], 'plugins/acme');
        $social = Menu::factory()->create(['name' => 'Social']);

        Livewire::test('pages::dashboard.entry', ['type' => 'page'])
            ->call('addBlock', 'navbar')
            ->assertSee(['Header', 'Social'])
            ->set('blocks.0.data.menu', 'header')
            ->assertSee(route('dashboard.entries.create', ['type' => 'menu', 'from' => 'header']))
            ->set('blocks.0.data.menu', $social->slug)
            ->assertSee(route('dashboard.entries.edit', ['menu', $social]));
    });

    test('menu pickers only accept the menus of the site', function () {
        Livewire::test('pages::dashboard.entry', ['type' => 'page'])
            ->set('name', 'About')
            ->call('addBlock', 'navbar')
            ->set('blocks.0.data.menu', Menu::factory()->trashed()->create()->slug)
            ->call('save')
            ->assertHasErrors(['blocks.0.data.menu' => 'The selected menu is invalid.']);
    });

    test('links to editing the chosen menu only for users who can manage themes', function () {
        $menu = Menu::factory()->create();
        $page = Entry::factory()->create(['type' => 'page', 'content' => [['type' => 'navbar', 'data' => ['menu' => $menu->slug]]]]);
        $block = $page->content->first()->id;

        actingAs(tap(User::factory()->create())->grantAbilities(['entries.manage']));

        Livewire::test('pages::dashboard.entry', ['type' => 'page', 'entry' => $page->id])
            ->call('selectBlock', $block)
            ->assertSee($menu->name)
            ->assertDontSee(route('dashboard.entries.edit', ['menu', $menu]));
    });
});

describe('in the dashboard', function () {
    beforeEach(function () {
        actingAs(tap(User::factory()->create())->grantAbilities(['themes.manage']));
    });

    test('the menus page opens the first menu of the site, as added by a package until saved with edits', function () {
        Menus::register('main', ['name' => 'Main', 'items' => [['label' => 'Added link', 'url' => '/']]], 'themes/acme');
        Menu::factory()->create(['name' => 'Another', 'content' => [['label' => 'Another link', 'url' => '/']]]);

        get(route('dashboard.entries', 'menu'))
            ->assertOk()
            ->assertSeeLivewire('pages::dashboard.menu')
            ->assertSee('Added link')
            ->assertDontSee(['Another link', 'Reset menu']);

        Menu::factory()->create(['slug' => 'main', 'name' => 'Main', 'content' => [['label' => 'Edited link', 'url' => '/']]]);

        get(route('dashboard.entries', 'menu'))->assertOk()->assertSee(['Edited link', 'Reset menu'])->assertDontSee(['Added link', 'Another link']);
    });

    test('the menus page starts adding a menu when the site has none', function () {
        get(route('dashboard.entries', 'menu'))->assertOk()->assertSee('No menu items yet')->assertDontSee('Delete menu');
    });

    test('users who cannot manage themes cannot open the menus page', function () {
        actingAs(tap(User::factory()->create())->grantAbilities(['entries.manage']));

        get(route('dashboard.entries', 'menu'))->assertForbidden();
    });
});
