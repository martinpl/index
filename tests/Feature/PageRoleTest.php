<?php

use App\Entries\Page;
use App\Models\Entry;
use App\Models\Setting;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;

test('registers page roles', function () {
    Page::registerRole('shop', 'Shop page');
    Page::registerRole('cart');

    expect(Page::roles())->toBe([
        'home' => 'Home page',
        'not_found' => 'Page not found',
        'shop' => 'Shop page',
        'cart' => 'Cart',
    ]);
});

test('finds the published page assigned to a role', function () {
    $entry = Entry::factory()->published()->create(['type' => 'page', 'slug' => 'blog']);
    Setting::set('page_roles', ['posts' => $entry->id], 'core');

    expect(Page::for('posts'))->toBeInstanceOf(Page::class)
        ->and(Page::for('posts')->is($entry))->toBeTrue()
        ->and(Page::for('home'))->toBeNull()
        ->and(Page::for('posts')->role())->toBe('posts')
        ->and(page_url('posts'))->toBe(url('blog'));
});

test('links the home page to the site root', function () {
    $entry = Entry::factory()->published()->create(['type' => 'page', 'slug' => 'home']);
    Setting::set('page_roles', ['home' => $entry->id], 'core');

    expect(page_url('home'))->toBe(url('/'));
});

test('rejects a page role that is already registered', function () {
    expect(fn () => Page::registerRole('home'))
        ->toThrow(DomainException::class, 'Page role [home] is already registered.');
});

test('the page editor assigns the page to a role, taking the role from the page holding it', function () {
    actingAs(tap(User::factory()->create())->grantAbilities(['entries.manage']));
    $previous = Entry::factory()->published()->create(['type' => 'page']);
    Setting::set('page_roles', ['home' => $previous->id, 'shop' => $previous->id], 'core');

    Livewire::test('pages::dashboard.entry', ['type' => 'page'])
        ->assertSeeInOrder(['Role', 'Home page'])
        ->assertDontSee('Page role')
        ->set('name', 'Welcome')
        ->set('values.role', 'home')
        ->call('save')
        ->assertHasNoErrors();

    $page = Entry::withAnyStatus()->where('name', 'Welcome')->sole();

    expect(Setting::get('page_roles'))->toBe(['home' => $page->id, 'shop' => $previous->id]);

    Livewire::test('pages::dashboard.entry', ['type' => 'page', 'entry' => $previous->id])
        ->assertSet('values.role', null);

    Livewire::test('pages::dashboard.entry', ['type' => 'page', 'entry' => $page->id])
        ->assertSet('values.role', 'home')
        ->assertSeeInOrder(['data-value="home"', '$wire.$set(\'values.role\', null, false)', 'Clear'], false)
        ->set('values.role', 'missing')
        ->call('save')
        ->assertHasErrors('values.role')
        ->set('values.role', '')
        ->call('save')
        ->assertHasNoErrors();

    expect(Setting::get('page_roles'))->toBe(['shop' => $previous->id]);
});

test('the JSON API gives and takes the role of a page as its meta, assigning it rather than storing it', function () {
    Sanctum::actingAs(tap(User::factory()->create())->grantAbilities(['entries.manage']));
    $page = Entry::factory()->published()->create(['type' => 'page']);

    patchJson(route('api.entries.update', ['page', $page]), ['meta' => ['role' => 'missing']])->assertJsonValidationErrors('meta.role');
    patchJson(route('api.entries.update', ['page', $page]), ['meta' => ['role' => 'home']])->assertOk()->assertJsonPath('data.meta.role', 'home');

    expect(Setting::get('page_roles'))->toBe(['home' => $page->id])
        ->and($page->hasMeta('role'))->toBeFalse();

    getJson(route('api.entries.show', ['page', $page]))->assertJsonPath('data.meta.role', 'home');
});
