<?php

use App\Entries\File;
use App\Entries\Layout;
use App\Entries\Menu;
use App\Facades\Theme;
use App\Models\Entry;
use App\Models\Setting;

use function Pest\Laravel\get;
use function Pest\Laravel\travelTo;

beforeEach(function () {
    Setting::set('active_theme', 'howdy', 'core');
    Theme::boot();
});

/**
 * A published page at `/about` made of the given blocks, shown in a layout of its content alone.
 *
 * @param  list<array{type: string, data?: array<string, mixed>}>  $blocks
 */
function aboutPage(array $blocks): Entry
{
    Layout::factory()->default()->create(['content' => [['type' => 'content']]]);

    return Entry::factory()->published()->create(['type' => 'page', 'slug' => 'about', 'content' => $blocks]);
}

test('the navbar and the footer show the chosen menu, or no navigation without one', function (string $type) {
    $menu = Menu::factory()->create(['content' => [['label' => 'About', 'url' => '/about', 'children' => []]]]);
    $page = aboutPage([['type' => $type, 'data' => ['menu' => $menu->slug]]]);

    get('/about')
        ->assertOk()
        ->assertSeeInOrder(["class=\"block-$type\"", '<nav aria-label=', '<a href="'.url('/about').'" aria-current="page">About</a>'], false);

    $page->update(['content' => [['type' => $type]]]);

    get('/about')->assertOk()->assertSee("class=\"block-$type\"", false)->assertDontSee('<nav', false);
})->with(['navbar', 'footer']);

test('the navbar leads home under the name of the site and the footer shows its copyright, unless given their own', function () {
    travelTo('2030-06-01');
    Setting::set('site_name', 'Acme & Co', 'core');
    $page = aboutPage([['type' => 'navbar'], ['type' => 'footer']]);

    get('/about')->assertOk()->assertSeeInOrder(['<a href="'.url('/').'" rel="home">Acme &amp; Co</a>', '<p>© 2030 Acme &amp; Co</p>'], false);

    $page->update(['content' => [['type' => 'navbar', 'data' => ['title' => 'Acme Docs']], ['type' => 'footer', 'data' => ['text' => "Made by Acme\nin Prague"]]]]);

    get('/about')->assertOk()->assertSeeInOrder(['rel="home">Acme Docs</a>', '<p>Made by Acme<br />', 'in Prague</p>'], false);
});

test('the navbar leads home with the logo of the site, unless given its own title', function () {
    Setting::set('site_name', 'Acme & Co', 'core');
    $logo = File::factory()->create();
    Setting::set('site_logo', $logo->id, 'core');
    $page = aboutPage([['type' => 'navbar']]);

    get('/about')->assertOk()->assertSeeInOrder(['rel="home"><img', 'src="'.$logo->url().'"', 'width="1200"', 'height="800"', 'alt="Acme &amp; Co"', '/></a>'], false);

    $page->update(['content' => [['type' => 'navbar', 'data' => ['title' => 'Acme Docs']]]]);

    get('/about')->assertOk()->assertSee('rel="home">Acme Docs</a>', false)->assertDontSee($logo->url(), false);
});
