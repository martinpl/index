<?php

use App\Entries\Layout;
use App\Entries\Menu;
use App\Facades\Assets;
use App\Facades\Theme;
use App\Models\Entry;
use App\Models\Setting;

use function Pest\Laravel\get;

beforeEach(function (): void {
    Setting::set('active_theme', 'howdy', 'core');
    Theme::boot();
});

test('loads the theme styles on the site', function () {
    $entry = Entry::factory()->published()->create(['type' => 'page', 'content' => [
        ['type' => 'heading', 'data' => ['text' => 'Welcome']],
    ]]);

    get($entry->url())
        ->assertOk()
        ->assertSee(Assets::get('themes/howdy:theme')->toHtml(), false)
        ->assertSee('<h2 class="block-heading canvas-spacing canvas-container">Welcome</h2>', false);
});

test('adds a default layout with a navbar showing the main menu and a footer around the content, and a blank one with the content alone', function () {
    $page = Entry::factory()->published()->create(['type' => 'page', 'content' => [
        ['type' => 'paragraph', 'data' => ['text' => 'Hello']],
    ]]);

    get($page->url())
        ->assertOk()
        ->assertSeeInOrder(['<header class="howdy-navbar block-navbar canvas-spacing canvas-container">', '<a href="'.url('/').'">Home</a>', '<main class="block-content canvas-spacing">', 'Hello', '</main>', '<footer class="howdy-footer block-footer canvas-spacing canvas-container">'], false);

    $page->setMeta('layout', 'blank', 'core');

    expect(Layout::available()->map->name->all())->toBe(['default' => 'Default', 'blank' => 'Blank'])
        ->and(Layout::withAnyStatus()->count())->toBe(0)
        ->and(Menu::withAnyStatus()->count())->toBe(0);
    get($page->url())->assertOk()->assertSee('<main class="block-content canvas-spacing">', false)->assertDontSee(['block-navbar', 'block-footer']);
});

test('adds the page shown when a page is not found, in the default layout', function () {
    get('/missing')
        ->assertNotFound()
        ->assertSeeInOrder(['<header class="howdy-navbar block-navbar canvas-spacing canvas-container">', '<h1 class="block-heading canvas-spacing canvas-container">Page not found</h1>', 'The page you are looking for does not exist or was moved.', '<footer class="howdy-footer block-footer canvas-spacing canvas-container">'], false);
});
