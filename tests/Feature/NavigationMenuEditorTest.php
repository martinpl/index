<?php

use App\Entries\Menu;
use App\Entries\Section;
use App\Enums\EntryStatus;
use App\Facades\DashboardMenu;
use App\Facades\Menus;
use App\Models\Entry;
use App\Models\User;
use Illuminate\Support\Arr;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

beforeEach(function () {
    actingAs(tap(User::factory()->create())->grantAbilities(['themes.manage']));
});

function menuEditor(?Menu $menu = null): Testable
{
    return Livewire::test('pages::dashboard.menu', ['entry' => $menu?->id]);
}

/**
 * The labels of the items of the editor, indented by their depth, like `- Team` for an item nested under the one above it.
 *
 * @return list<string>
 */
function menuOutline(Testable $editor): array
{
    return array_map(fn (array $item): string => str_repeat('- ', $item['depth']).$item['label'], $editor->get('items'));
}

/**
 * A menu of links with the given labels, nesting the given children under them.
 *
 * @param  array<string, array<string, mixed>>  $tree  Children keyed by label.
 */
function menuOf(array $tree): Menu
{
    return Menu::factory()->create(['content' => menuLinks($tree)]);
}

/**
 * @param  array<string, array<string, mixed>>  $tree  Children keyed by label.
 * @return list<array{label: string, url: string, children: list<array<string, mixed>>}>
 */
function menuLinks(array $tree): array
{
    return array_map(
        fn (string $label, array $children): array => ['label' => $label, 'url' => '/'.strtolower($label), 'children' => menuLinks($children)],
        array_keys($tree),
        $tree,
    );
}

test('users who cannot manage themes cannot open the menu editor', function () {
    $menu = Menu::factory()->create();

    actingAs(tap(User::factory()->create())->grantAbilities(['entries.manage']));

    get(route('dashboard.entries.create', 'menu'))->assertForbidden();
    get(route('dashboard.entries.edit', ['menu', $menu]))->assertForbidden();
});

test('menus are edited in the menu editor', function () {
    $menu = Menu::factory()->create(['name' => 'Main']);

    get(route('dashboard.entries.edit', ['menu', $menu]))
        ->assertOk()
        ->assertSeeLivewire('pages::dashboard.menu')
        ->assertSee(['Menus', 'Delete menu']);
});

test('the dashboard menu links to the menus at its top level, without a sub-menu', function () {
    $menus = DashboardMenu::tree()->firstWhere('key', 'entries.menu');

    expect($menus['url'])->toBe(route('dashboard.entries', 'menu'))
        ->and($menus['children'])->toBeEmpty();
});

test('adds a menu of links and entries, nesting items under the item above them, and goes on to edit it', function () {
    $about = Entry::factory()->published()->create(['type' => 'page', 'name' => 'About']);

    $editor = menuEditor()
        ->set('values.name', 'Main menu')
        ->set('link', ['label' => 'Home', 'url' => '/'])
        ->call('addLink')
        ->assertSet('link', ['label' => '', 'url' => ''])
        ->set('selectedEntries', [(string) $about->id])
        ->call('addEntries')
        ->assertSet('selectedEntries', [])
        ->set('link', ['label' => 'Team', 'url' => '/about#team'])
        ->call('addLink');

    $editor->call('indent', $editor->get('items.2.id'))
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('toast', title: 'Menu added.');

    $menu = Menu::sole();

    $editor->assertRedirect(route('dashboard.entries.edit', ['menu', $menu]));
    expect($menu->only(['status', 'name', 'slug', 'user_id', 'owner']))->toBe([
        'status' => EntryStatus::Internal->value,
        'name' => 'Main menu',
        'slug' => 'main-menu',
        'user_id' => auth()->id(),
        'owner' => 'core',
    ])->and($menu->content)->toBe([
        ['label' => 'Home', 'url' => '/', 'children' => []],
        ['entry' => $about->id, 'label' => null, 'children' => [
            ['label' => 'Team', 'url' => '/about#team', 'children' => []],
        ]],
    ]);
});

test('edits the items of a menu, showing the entries they lead to', function () {
    $about = Entry::factory()->create(['type' => 'page', 'name' => 'About us']);
    $menu = Menu::factory()->create(['content' => [
        ['entry' => $about->id, 'label' => 'About', 'children' => [['label' => 'Team', 'url' => '/team']]],
    ]]);

    $editor = menuEditor($menu)->assertSee(['About us', 'Not published', 'Leads to About us, shown once it is published.']);

    expect(array_map(fn (array $item): array => Arr::only($item, ['label', 'url', 'entry', 'depth']), $editor->get('items')))->toBe([
        ['label' => 'About', 'url' => null, 'entry' => (string) $about->id, 'depth' => 0],
        ['label' => 'Team', 'url' => '/team', 'entry' => null, 'depth' => 1],
    ]);

    $editor->set('items.1.label', 'People')
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('toast', title: 'Menu updated.')
        ->assertNoRedirect();

    expect($menu->fresh()->content)->toBe([
        ['entry' => $about->id, 'label' => 'About', 'children' => [['label' => 'People', 'url' => '/team', 'children' => []]]],
    ]);
});

test('moves items with the items nested under them among the items of the same depth', function () {
    $editor = menuEditor(menuOf(['Home' => [], 'About' => ['Team' => []], 'Contact' => []]));
    $id = fn (string $label): string => collect($editor->get('items'))->firstWhere('label', $label)['id'];

    $editor->call('moveUp', $id('About'));
    expect(menuOutline($editor))->toBe(['About', '- Team', 'Home', 'Contact']);

    $editor->call('moveDown', $id('About'))->call('moveDown', $id('About'));
    expect(menuOutline($editor))->toBe(['Home', 'Contact', 'About', '- Team']);

    // Neither past the ends of the menu nor out of the item they are nested under.
    $editor->call('moveDown', $id('About'))->call('moveUp', $id('Team'))->call('moveDown', $id('Team'));
    expect(menuOutline($editor))->toBe(['Home', 'Contact', 'About', '- Team']);
});

test('nests items under the item above them of the same depth, as deep as needed, and moves them out after its branch', function () {
    $editor = menuEditor(menuOf(['Home' => [], 'About' => ['Team' => [], 'Jobs' => []], 'Contact' => []]));
    $id = fn (string $label): string => collect($editor->get('items'))->firstWhere('label', $label)['id'];

    // The first item of the menu or of a submenu has no item above it to be nested under.
    $editor->call('indent', $id('Home'))->call('indent', $id('Team'));
    expect(menuOutline($editor))->toBe(['Home', 'About', '- Team', '- Jobs', 'Contact']);

    $editor->call('indent', $id('Jobs'))->call('indent', $id('About'))->call('indent', $id('Contact'));
    expect(menuOutline($editor))->toBe(['Home', '- About', '- - Team', '- - - Jobs', '- Contact']);

    // Each time out of the item it is nested under, right after that item's branch, until it is at the top level.
    $editor->call('outdent', $id('Jobs'))->call('outdent', $id('Jobs'));
    expect(menuOutline($editor))->toBe(['Home', '- About', '- - Team', '- Jobs', '- Contact']);

    $editor->call('outdent', $id('Jobs'))->call('outdent', $id('Jobs'));
    expect(menuOutline($editor))->toBe(['Home', '- About', '- - Team', '- Contact', 'Jobs']);
});

test('moves items out of the item they are nested under right after its branch, keeping the items below them in it', function () {
    $editor = menuEditor(menuOf(['About' => ['Team' => ['People' => []], 'Jobs' => []], 'Contact' => []]));

    $editor->call('outdent', collect($editor->get('items'))->firstWhere('label', 'Team')['id']);

    expect(menuOutline($editor))->toBe(['About', '- Jobs', 'Team', '- People', 'Contact']);
});

test('removes items with the items nested under them', function () {
    $editor = menuEditor(menuOf(['Home' => [], 'About' => ['Team' => []], 'Contact' => []]));

    $editor->call('removeItem', $editor->get('items.1.id'));

    expect(menuOutline($editor))->toBe(['Home', 'Contact']);
    $editor->call('removeItem', 'missing')->assertNotFound();
});

test('validates the name and the items, which link to a URL the site may link to or to an entry served on the site', function () {
    $section = Section::factory()->create();
    $trashed = Entry::factory()->create(['type' => 'page', 'status' => EntryStatus::Trash->value]);

    menuEditor()
        ->set('items', [
            ['id' => 'empty', 'label' => '', 'url' => '', 'entry' => null, 'depth' => 0],
            ['id' => 'section', 'label' => '', 'url' => null, 'entry' => (string) $section->id, 'depth' => 0],
            ['id' => 'trashed', 'label' => '', 'url' => null, 'entry' => (string) $trashed->id, 'depth' => 0],
            ['id' => 'script', 'label' => 'Script', 'url' => 'javascript:alert(1)', 'entry' => null, 'depth' => 0],
        ])
        ->call('save')
        ->assertHasErrors([
            'values.name' => 'The name field is required.',
            'items.0.label' => 'The label field is required when entry is not present.',
            'items.0.url' => 'The URL field is required when entry is not present.',
            'items.1.entry' => 'The selected entry is invalid.',
            'items.2.entry' => 'The selected entry is invalid.',
            'items.3.url' => 'The URL field must be a path on the site, like /about, or a web, email or phone address.',
        ]);

    expect(Menu::withAnyStatus()->count())->toBe(0);
});

test('adds links with a label and a URL the site may link to', function () {
    menuEditor()
        ->set('link', ['label' => '', 'url' => 'javascript:alert(1)'])
        ->call('addLink')
        ->assertHasErrors([
            'link.label' => 'The label field is required.',
            'link.url' => 'The URL field must be a path on the site, like /about, or a web, email or phone address.',
        ])
        ->assertSet('items', []);
});

test('searches the published entries served on the site by name, offering the latest ones without a search', function () {
    Entry::factory()->published()->create(['type' => 'page', 'name' => 'About', 'date' => now()->subDay()]);
    Entry::factory()->published()->create(['type' => 'page', 'name' => 'Contact']);
    Entry::factory()->create(['type' => 'page', 'name' => 'Draft about']);
    Section::factory()->create(['name' => 'About section']);

    menuEditor()
        ->assertSeeInOrder(['Contact', 'About'])
        ->set('search', 'abo')
        ->assertSee('About')
        ->assertDontSee(['Contact', 'Draft about', 'About section']);
});

test('adds items leading to the chosen published entries served on the site only', function (Closure $entry) {
    menuEditor()
        ->set('selectedEntries', [(string) $entry()->id])
        ->call('addEntries')
        ->assertHasErrors(['selectedEntries.0' => 'The selected entry is invalid.'])
        ->assertSet('items', []);
})->with([
    'a draft' => [fn (): Entry => Entry::factory()->create(['type' => 'page'])],
    'an internal entry' => [fn (): Section => Section::factory()->create()],
]);

test('shows the fields of the invalid items when saving', function () {
    $editor = menuEditor(menuOf(['Home' => [], 'About' => []]))->set('items.1.url', '');

    $editor->call('save')->assertHasErrors(['items.1.url'])->assertSet('expanded', [$editor->get('items.1.id')]);
});

test('drags items with the items nested under them to a position among the items of any level', function () {
    $editor = menuEditor(menuOf(['Home' => [], 'About' => ['Team' => ['People' => []]], 'Contact' => []]));
    $id = fn (string $label): string => collect($editor->get('items'))->firstWhere('label', $label)['id'];

    $editor->call('moveItem', $id('Contact'), 1, $id('About'));
    expect(menuOutline($editor))->toBe(['Home', 'About', '- Team', '- - People', '- Contact']);

    $editor->call('moveItem', $id('About'), 0, 'root');
    expect(menuOutline($editor))->toBe(['About', '- Team', '- - People', '- Contact', 'Home']);

    $editor->call('moveItem', $id('Home'), 0, $id('Contact'));
    expect(menuOutline($editor))->toBe(['About', '- Team', '- - People', '- Contact', '- - Home']);

    // Not under an item of its own branch.
    $editor->call('moveItem', $id('About'), 0, $id('People'));
    expect(menuOutline($editor))->toBe(['About', '- Team', '- - People', '- Contact', '- - Home']);

    $editor->call('moveItem', $id('Team'), 0, $id('Home'));
    expect(menuOutline($editor))->toBe(['About', '- Contact', '- - Home', '- - - Team', '- - - - People']);

    $editor->call('moveItem', $id('Team'), 5, 'root');
    expect(menuOutline($editor))->toBe(['About', '- Contact', '- - Home', 'Team', '- People']);
});

test('deletes a menu added by a user, and resets an edited menu added by a package, going back to the menus', function () {
    Menus::register('header', ['items' => [['label' => 'Home', 'url' => '/']]], 'plugins/acme');
    $social = Menu::factory()->create();
    $header = Menu::factory()->create(['slug' => 'header', 'content' => [['label' => 'Edited', 'url' => '/']]]);

    menuEditor($social)
        ->assertSee('Delete menu')
        ->call('deleteMenu')
        ->assertDispatched('toast', title: 'Menu deleted.')
        ->assertRedirect(route('dashboard.entries', 'menu'));
    menuEditor($header)
        ->assertSee('Reset menu')
        ->call('deleteMenu')
        ->assertDispatched('toast', title: 'Menu reset.')
        ->assertRedirect(route('dashboard.entries', 'menu'));

    expect(Menu::withAnyStatus()->count())->toBe(0)
        ->and(Menu::named('header')->items())->toBe([['label' => 'Home', 'url' => '/', 'children' => []]]);
    menuEditor()->call('deleteMenu')->assertNotFound();
});

test('switches to editing another menu of the site, or adding one', function () {
    Menus::register('header', ['name' => 'Header'], 'plugins/acme');
    $social = Menu::factory()->create(['name' => 'Social']);

    $editor = menuEditor($social)->assertSet('switchTo', $social->slug)->assertSee(['Header', 'Social', 'New menu']);

    $editor->set('switchTo', 'header')->assertRedirect(route('dashboard.entries.create', ['type' => 'menu', 'from' => 'header']));
    menuEditor($social)->set('switchTo', 'new')->assertRedirect(route('dashboard.entries.create', 'menu'));
});

test('keeps the items nested at most one level deeper than the item above them when saved', function () {
    $editor = menuEditor()->set('values.name', 'Main')->set('items', [
        ['id' => 'a', 'label' => 'A', 'url' => '/a', 'entry' => null, 'depth' => 1],
        ['id' => 'b', 'label' => 'B', 'url' => '/b', 'entry' => null, 'depth' => 3],
        ['id' => 'c', 'label' => 'C', 'url' => '/c', 'entry' => null, 'depth' => 9],
    ])->call('save')->assertHasNoErrors();

    expect(Menu::sole()->content)->toBe([
        ['label' => 'A', 'url' => '/a', 'children' => [
            ['label' => 'B', 'url' => '/b', 'children' => [
                ['label' => 'C', 'url' => '/c', 'children' => []],
            ]],
        ]],
    ]);
});

test('edits a menu added by a package as a new menu of its slug, starting from the items it was added with, then the saved one', function () {
    Menus::register('header', ['name' => 'Header', 'items' => [['label' => 'Home', 'url' => '/', 'children' => [['label' => 'News', 'url' => '/news']]]]], 'plugins/acme');

    $editor = Livewire::withQueryParams(['from' => 'header'])
        ->test('pages::dashboard.menu')
        ->assertSet('values', ['name' => 'Header', 'slug' => 'header']);

    expect(menuOutline($editor))->toBe(['Home', '- News']);

    $editor->set('items.1.label', 'Blog')->call('save')->assertHasNoErrors();

    $menu = Menu::sole();
    expect($menu->slug)->toBe('header')
        ->and(Menu::named('header')->is($menu))->toBeTrue()
        ->and(menuOutline(menuEditor($menu)))->toBe(['Home', '- Blog'])
        ->and(Livewire::withQueryParams(['from' => 'header'])->test('pages::dashboard.menu')->get('record')->is($menu))->toBeTrue();
});
