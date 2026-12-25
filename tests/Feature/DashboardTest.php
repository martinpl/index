<?php

use App\Entries\File;
use App\Facades\DashboardMenu;
use App\Facades\EntryType;
use App\Facades\Settings;
use App\Facades\TermType;
use App\Models\Setting;
use App\Models\User;

test('guests are redirected to the login page', function () {
    $response = $this->get(route('dashboard.home'));
    $response->assertRedirect(route('login'));
});

test('authenticated users can visit the dashboard', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $response = $this->get(route('dashboard.home'));
    $response->assertOk()
        ->assertSeeText($user->name)
        ->assertSeeText($user->email)
        ->assertSee(route('profile.edit'), false)
        ->assertSee('action="'.route('logout').'"', false);
});

test('the dashboard is titled with the name of the site', function () {
    Setting::set('site_name', 'Acme & Co', 'core');
    $this->actingAs(User::factory()->create());

    $this->get(route('dashboard.home'))->assertOk()->assertSee('<title>Dashboard - Acme &amp; Co</title>', false);
});

test('the dashboard shows the icon of the site in browser tabs, beside its name and in the admin bar', function () {
    $icon = File::factory()->create();
    Setting::set('site_icon', $icon->id, 'core', autoload: true);
    $this->actingAs(User::factory()->create());

    $image = '<img src="'.$icon->url().'"';

    $this->get(route('dashboard.home'))
        ->assertOk()
        ->assertSee('<link rel="icon" href="'.$icon->url().'" type="image/jpeg" />', false)
        ->assertSeeInOrder(['id="admin-bar"', $image, 'alt=""', 'data-slot="sidebar-header"', $image, 'alt=""'], false);
});

test('the dashboard shows the logo of the site in place of its icon and name', function () {
    Setting::set('site_name', 'Acme & Co', 'core');
    Setting::set('site_icon', File::factory()->create()->id, 'core', autoload: true);
    $logo = File::factory()->create();
    Setting::set('site_logo', $logo->id, 'core', autoload: true);
    $this->actingAs(User::factory()->create());

    $this->get(route('dashboard.home'))
        ->assertOk()
        ->assertSeeInOrder(['<img', 'src="'.$logo->url().'"', 'alt="Acme &amp; Co"'], false)
        ->assertDontSee('<span class="truncate text-sm font-semibold">', false);
});

test('the login screen shows the logo of the site under its name', function () {
    Setting::set('site_name', 'Acme & Co', 'core');
    $logo = File::factory()->create();
    Setting::set('site_logo', $logo->id, 'core', autoload: true);

    $this->get(route('login'))->assertOk()->assertSeeInOrder(['<img', 'src="'.$logo->url().'"', 'alt="Acme &amp; Co"'], false);
});

test('the dashboard menu links to every entry type and its term types', function () {
    EntryType::register('post', [], 'core');
    TermType::register('category', ['entry_types' => ['post']], 'core');
    $this->actingAs(tap(User::factory()->create())->grantAbilities(['entries.manage']));

    $this->get(route('dashboard.entries', 'post'))
        ->assertOk()
        ->assertSeeInOrder(['Pages', route('dashboard.entries', 'page'), 'Posts', route('dashboard.terms', 'category'), 'Categories']);
    $this->get(route('dashboard.terms', 'category'))->assertOk();
    $this->get(route('dashboard.entries', 'missing'))->assertNotFound();
});

test('the dashboard menu links to an entry type under the item named as its menu parent', function () {
    EntryType::register('template', ['menu_parent' => 'appearance'], 'core');
    $this->actingAs(tap(User::factory()->create())->grantAbilities(['entries.manage', 'themes.manage']));

    $menu = DashboardMenu::tree();

    expect($menu->firstWhere('key', 'appearance')['children']->pluck('url', 'key')->all())->toMatchArray(['entries.template' => route('dashboard.entries', 'template')])
        ->and($menu->pluck('key')->all())->not->toContain('entries.template');
});

test('the dashboard menu shows no sub-menu with only a link to the page of its item', function () {
    $this->actingAs(tap(User::factory()->create())->grantAbilities(['settings.manage']));

    $this->get(route('dashboard.home'))
        ->assertOk()
        ->assertSee('href="'.route('dashboard.settings', 'general').'"', false)
        ->assertDontSee('data-slot="sidebar-menu-sub-button"', false);
});

test('the dashboard menu shows the sub-menu of the current item', function () {
    Settings::register('reading', ['schema' => fn (): array => []], 'plugins/reading');
    $this->actingAs(tap(User::factory()->create())->grantAbilities(['settings.manage']));

    $this->get(route('dashboard.settings', 'reading'))
        ->assertOk()
        ->assertSeeInOrder(['data-slot="sidebar-menu-sub-button"', 'General', 'data-slot="sidebar-menu-sub-button"', 'Reading'], false);
});

test('the dashboard menu collapses the sub-menus of the other items until hovered', function () {
    Settings::register('reading', ['schema' => fn (): array => []], 'plugins/reading');
    $this->actingAs(tap(User::factory()->create())->grantAbilities(['settings.manage']));

    $this->get(route('dashboard.home'))
        ->assertOk()
        ->assertSeeInOrder(['group-hover/menu-item:visible', 'data-slot="sidebar-menu-sub"', 'href="'.route('dashboard.settings', 'reading').'"'], false);
});

test('the dashboard menu links to listing and adding the entries of a type, before its term types', function () {
    EntryType::register('post', [], 'core');
    TermType::register('category', ['entry_types' => ['post']], 'core');
    $this->actingAs(tap(User::factory()->create())->grantAbilities(['entries.manage']));

    $posts = DashboardMenu::tree()->firstWhere('key', 'entries.post');

    expect($posts['children']->pluck('url', 'title')->all())->toBe([
        'All Posts' => route('dashboard.entries', 'post'),
        'Add Post' => route('dashboard.entries.create', 'post'),
        'Categories' => route('dashboard.terms', 'category'),
    ]);
});

test('the dashboard menu links only to the listing of an entry type without an editor of its own', function (?string $editor) {
    EntryType::register('review', ['listing' => 'pages::dashboard.entries', 'editor' => $editor], 'core');
    $this->actingAs(tap(User::factory()->create())->grantAbilities(['entries.manage']));

    $reviews = DashboardMenu::tree()->firstWhere('key', 'entries.review');

    expect($reviews['url'])->toBe(route('dashboard.entries', 'review'))
        ->and($reviews['children'])->toBeEmpty();
})->with([
    'without an editor' => [null],
    'listed and added on the same page' => ['pages::dashboard.entries'],
]);

test('the dashboard menu shows the badge of an entry type', function (int $count, string $badge) {
    EntryType::register('review', ['label' => 'Review', 'menu_badge' => fn (): int => $count], 'core');
    $this->actingAs(tap(User::factory()->create())->grantAbilities(['entries.manage']));

    $this->get(route('dashboard.home'))->assertOk()->assertSeeTextInOrder(['Reviews', $badge]);
})->with([
    'a few' => [37, '37'],
    'more than fit' => [120, '99+'],
]);

test('hides a badge of zero in the dashboard menu', function () {
    $this->blade('<x-menu-badge :$item />', ['item' => ['key' => 'entries.review', 'badge' => 0]])
        ->assertSee('display: none');
});

test('the dashboard menu lists the entry types by their menu position, then by key', function () {
    EntryType::register('post', ['menu_position' => 25], 'core');
    EntryType::register('book', [], 'core');
    $this->actingAs(tap(User::factory()->create())->grantAbilities(['entries.manage', 'entries.file.manage']));

    $keys = DashboardMenu::tree()->pluck('key')->filter(fn (string $key): bool => str_starts_with($key, 'entries.'))->values()->all();

    expect($keys)->toBe(['entries.book', 'entries.page', 'entries.file', 'entries.post', 'entries.section']);
});
