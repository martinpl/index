<?php

use App\Facades\AdminBar;
use App\Facades\DashboardMenu;
use App\Models\User;
use Illuminate\Support\HtmlString;

use function Pest\Laravel\actingAs;

test('menu items are nested, sorted and filtered for the current user', function () {
    actingAs(User::factory()->create());

    AdminBar::add('tools', ['title' => 'Tools']);
    AdminBar::add('import', [
        'title' => 'Import',
        'url' => '/import',
        'parent' => 'tools',
        'position' => 20,
    ]);
    AdminBar::add('export', [
        'title' => 'Export',
        'url' => '/export',
        'parent' => 'tools',
        'position' => 5,
    ]);
    AdminBar::add('secret', [
        'title' => 'Secret',
        'url' => '/secret',
        'parent' => 'tools',
        'can' => 'see-secrets',
    ]);
    AdminBar::add('hidden', [
        'title' => 'Hidden',
        'url' => '/hidden',
        'parent' => 'tools',
        'can' => fn (User $user) => false,
    ]);

    $tools = AdminBar::tree()->firstWhere('key', 'tools');

    expect($tools['children']->pluck('key')->all())
        ->toBe(['export', 'import']);
});

test('registering a duplicate menu item throws', function () {
    DashboardMenu::add('tools', ['title' => 'Tools']);
    DashboardMenu::add('tools', ['title' => 'Tools']);
})->throws(DomainException::class, 'Menu item [tools] is already registered.');

test('an item without a url links to its first visible child', function () {
    actingAs(User::factory()->create());
    DashboardMenu::add('reports', ['title' => 'Reports']);
    DashboardMenu::add('secret', [
        'title' => 'Secret',
        'url' => '/secret',
        'parent' => 'reports',
        'position' => 0,
        'can' => fn (User $user) => false,
    ]);
    DashboardMenu::add('import', ['title' => 'Import', 'url' => '/import', 'parent' => 'reports', 'position' => 20]);
    DashboardMenu::add('export', ['title' => 'Export', 'url' => '/export', 'parent' => 'reports', 'position' => 5]);

    $reports = DashboardMenu::tree()->firstWhere('key', 'reports');

    expect($reports['url'])->toBe('/export');
});

test('an item without a url is hidden when the user may see none of its children', function () {
    actingAs(User::factory()->create());
    DashboardMenu::add('reports', ['title' => 'Reports']);
    DashboardMenu::add('secret', ['title' => 'Secret', 'url' => '/secret', 'parent' => 'reports', 'can' => 'see-secrets']);
    DashboardMenu::add('greeting', ['title' => new HtmlString('<b>Hello</b>')]);

    expect(DashboardMenu::tree()->pluck('key'))
        ->toContain('greeting')
        ->not->toContain('reports', 'tools', 'appearance');
});
