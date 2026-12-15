<?php

use App\Entries\Menu;
use App\Enums\EntryStatus;
use App\Facades\Menus;
use App\Models\Entry;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;

function actingAsMenuManager(): User
{
    return Sanctum::actingAs(tap(User::factory()->create())->grantAbilities(['themes.manage']));
}

test('shows menus with their items as the site shows them, or as stored when asked for', function () {
    actingAsMenuManager();
    $about = Entry::factory()->published()->create(['type' => 'page', 'name' => 'About']);
    $draft = Entry::factory()->create(['type' => 'page', 'status' => EntryStatus::Draft]);
    $stored = [
        ['entry' => $about->id, 'label' => null, 'children' => [['label' => 'Blog', 'url' => '/blog', 'children' => []]]],
        ['entry' => $draft->id, 'label' => 'Soon', 'children' => []],
    ];
    $menu = Menu::factory()->create(['content' => $stored]);

    getJson(route('api.entries.show', [Menu::$type, $menu]))
        ->assertOk()
        ->assertJsonPath('data.url', null)
        ->assertJsonPath('data.content', [
            ['label' => 'About', 'url' => $about->url(), 'children' => [['label' => 'Blog', 'url' => '/blog', 'children' => []]]],
        ]);

    getJson(route('api.entries.show', [Menu::$type, $menu, 'content' => 'structure']))->assertJsonPath('data.content', $stored);
});

test('requires the ability to manage menus to read or write them', function () {
    $menu = Menu::factory()->create();

    Sanctum::actingAs(tap(User::factory()->create())->grantAbilities(['entries.manage']));

    getJson(route('api.entries.index', Menu::$type))->assertNotFound();
    postJson(route('api.entries.store', Menu::$type), ['name' => 'Footer'])->assertForbidden();
    patchJson(route('api.entries.update', [Menu::$type, $menu]), ['name' => 'Footer'])->assertForbidden();
    deleteJson(route('api.entries.destroy', [Menu::$type, $menu]))->assertForbidden();

    expect(Menu::count())->toBe(1);
});

test('adds a menu with its nested items, authored by the user of the token', function () {
    $user = actingAsMenuManager();
    $about = Entry::factory()->published()->create(['type' => 'page']);

    $response = postJson(route('api.entries.store', Menu::$type), [
        'name' => 'Footer',
        'items' => [
            ['entry' => $about->id, 'url' => '/ignored', 'children' => [
                ['label' => 'Team', 'url' => '/team'],
            ]],
            ['label' => 'Contact', 'url' => 'mailto:hello@example.com'],
        ],
    ])
        ->assertCreated()
        ->assertJsonPath('data.slug', 'footer');

    $menu = Menu::findOrFail($response->json('data.id'));

    expect($menu->user_id)->toBe($user->id)
        ->and($menu->content)->toBe([
            ['entry' => $about->id, 'label' => null, 'children' => [['label' => 'Team', 'url' => '/team', 'children' => []]]],
            ['label' => 'Contact', 'url' => 'mailto:hello@example.com', 'children' => []],
        ]);
});

test('validates menus and their items like the menu editor, however deep they are nested', function () {
    actingAsMenuManager();
    Menu::factory()->create(['slug' => 'taken']);
    $trashed = Entry::factory()->create(['type' => 'page', 'status' => EntryStatus::Trash]);

    postJson(route('api.entries.store', Menu::$type), [
        'slug' => 'taken',
        'items' => [
            ['label' => 'Home', 'url' => '/', 'children' => [
                ['label' => 'Deep', 'children' => [
                    ['label' => 'Unsafe', 'url' => 'javascript:alert(1)'],
                ]],
            ]],
            ['entry' => $trashed->id],
            ['label' => 'Extra', 'url' => '/', 'icon' => 'star'],
        ],
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors([
            'name' => 'The name field is required.',
            'slug' => 'The slug has already been taken.',
            'items.0.children.0.url' => 'The URL field is required when entry is not present.',
            'items.0.children.0.children.0.url',
            'items.1.entry' => 'The selected entry is invalid.',
            'items.2',
        ]);

    expect(Menu::count())->toBe(1);
});

test('updates only the given values of a menu', function () {
    actingAsMenuManager();
    $items = [['label' => 'Home', 'url' => '/', 'children' => []]];
    $menu = Menu::factory()->create(['name' => 'Header', 'content' => $items]);

    patchJson(route('api.entries.update', [Menu::$type, $menu]), ['name' => 'Main'])->assertOk();

    expect($menu->fresh())->name->toBe('Main')->content->toBe($items);

    patchJson(route('api.entries.update', [Menu::$type, $menu]), ['items' => []])->assertOk();

    expect($menu->fresh()->content)->toBe([]);
});

test('edits a menu added by the theme by saving it under its slug, and resets it by deleting it', function () {
    Menus::register('header', ['name' => 'Header', 'items' => [['label' => 'Added', 'url' => '/added']]], 'plugins/acme');
    actingAsMenuManager();

    $id = postJson(route('api.entries.store', Menu::$type), ['name' => 'Header', 'slug' => 'header', 'items' => [['label' => 'Edited', 'url' => '/edited']]])
        ->assertCreated()
        ->json('data.id');

    expect(Menu::named('header')->items())->toBe([['label' => 'Edited', 'url' => '/edited', 'children' => []]]);

    deleteJson(route('api.entries.destroy', [Menu::$type, $id]))->assertNoContent();

    expect(Menu::withAnyStatus()->find($id))->toBeNull()
        ->and(Menu::named('header')->items())->toBe([['label' => 'Added', 'url' => '/added', 'children' => []]]);
});
