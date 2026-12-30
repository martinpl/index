<?php

use App\Entries\File as LibraryFile;
use App\Facades\EntryType;
use App\Facades\Filter;
use App\Models\Entry;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Vite;
use Illuminate\View\ComponentAttributeBag;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

beforeEach(function (): void {
    Setting::set('active_theme', 'howdy', 'core');
});

test('returns not found without a home entry', function () {
    get('/')->assertNotFound();
});

test('renders the home entry', function () {
    $entry = Entry::factory()->published()->create(['type' => 'page', 'name' => 'Home']);
    Setting::set('page_roles', ['home' => $entry->id], 'core');

    get('/')->assertOk()->assertViewIs('index')->assertSee('Home');
});

test('escapes the title of the page, made of the name of the entry and of the site', function () {
    Setting::set('site_name', 'Acme & Co', 'core');
    $entry = Entry::factory()->published()->create(['type' => 'page', 'name' => '</title><script>alert(1)</script>']);
    Setting::set('page_roles', ['home' => $entry->id], 'core');

    get('/')
        ->assertOk()
        ->assertSee('<title>&lt;/title&gt;&lt;script&gt;alert(1)&lt;/script&gt; - Acme &amp; Co</title>', false)
        ->assertDontSee('<script>alert(1)</script>', false);
});

test('pages of other routes set their own title, leaving the titles of feeds alone', function () {
    Setting::set('site_name', 'Acme', 'core');
    EntryType::register('post', ['features' => ['feed']], 'core');
    Route::middleware('web')->get('search', function (): string {
        Filter::add('document.title', fn (): string => 'Search results');

        return Blade::render("@action('head')");
    });

    get('/search')->assertOk()
        ->assertSee('<title>Search results - Acme</title>', false)
        ->assertSee('title="Posts - Acme"', false);
});

test('describes the page with the escaped tagline of the site, or not at all without one', function () {
    $entry = Entry::factory()->published()->create(['type' => 'page', 'name' => 'Home']);
    Setting::set('page_roles', ['home' => $entry->id], 'core');

    get('/')->assertOk()->assertDontSee('<meta name="description"', false);

    Setting::set('site_tagline', 'Tools & <b>tips</b>', 'core', autoload: true);

    get('/')->assertOk()->assertSee('<meta name="description" content="Tools &amp; &lt;b&gt;tips&lt;/b&gt;" />', false);
});

test('shows the icon of the site in browser tabs, or the default icon when it is not an image', function () {
    $entry = Entry::factory()->published()->create(['type' => 'page', 'name' => 'Home']);
    Setting::set('page_roles', ['home' => $entry->id], 'core');
    $icon = LibraryFile::factory()->create();
    Setting::set('site_icon', $icon->id, 'core', autoload: true);

    get('/')->assertOk()
        ->assertSee('<link rel="icon" href="'.$icon->url().'" type="image/jpeg" />', false)
        ->assertDontSee('/favicon.ico', false);

    Setting::set('site_icon', LibraryFile::factory()->document()->create()->id, 'core', autoload: true);

    get('/')->assertOk()->assertSee('<link rel="icon" href="/favicon.ico" sizes="any" />', false);
});

test('themes and plugins can change the attributes of the body', function () {
    $entry = Entry::factory()->published()->create(['type' => 'page', 'name' => 'Home']);
    Setting::set('page_roles', ['home' => $entry->id], 'core');
    Filter::add('body.attributes', fn (ComponentAttributeBag $attributes): ComponentAttributeBag => $attributes->class('dark')->merge(['data-page' => 'home']));

    get('/')->assertOk()->assertSee('<body data-page="home" class="dark canvas">', false);
});

test('the site marks its markup, so the dashboard styles of the admin bar reach only the bar and its menus', function () {
    $entry = Entry::factory()->published()->create(['type' => 'page', 'name' => 'Home']);
    Setting::set('page_roles', ['home' => $entry->id], 'core');
    File::put($hotFile = storage_path('framework/testing/hot'), 'http://localhost:5173');
    Vite::useHotFile($hotFile);
    actingAs(User::factory()->create());

    get('/')->assertOk()
        ->assertSee('<html lang="en" data-canvas>', false)
        ->assertSee('http://localhost:5173/resources/css/app.css', false)
        ->assertSee('id="admin-bar"', false)
        ->assertSee('data-admin-bar', false);

    File::delete($hotFile);
});

test('redirects the path of the home page to the root of the site', function () {
    $home = Entry::factory()->published()->create(['type' => 'page', 'slug' => 'home']);
    Entry::factory()->published()->create(['type' => 'page', 'slug' => 'about', 'parent_id' => $home->id]);
    Setting::set('page_roles', ['home' => $home->id], 'core');

    $response = get('/home')->assertMovedPermanently()->assertRedirect('/');
    expect($response->headers->get('Cache-Control'))->toContain('no-cache');

    get('/home?page=2')->assertRedirect('/?page=2');
    get('/home/about')->assertOk();

    Setting::set('page_roles', [], 'core');
    get('/home')->assertOk();
});

test('serves no frontend without an active theme', function () {
    Setting::forget('active_theme');
    $entry = Entry::factory()->published()->create(['type' => 'page', 'slug' => 'home']);
    Setting::set('page_roles', ['home' => $entry->id], 'core');

    get('/')->assertNotFound();
    get('/home')->assertNotFound();
});

test('returns not found when entry is not published', function () {
    $entry = Entry::factory()->create(['type' => 'page', 'status' => 'draft']);
    Setting::set('page_roles', ['home' => $entry->id], 'core');

    get('/')->assertNotFound();
});

test('renders an entry under its entry type slug', function () {
    EntryType::register('post', [], 'core');
    Entry::factory()->published()->create(['type' => 'page', 'slug' => 'about', 'name' => 'About']);
    Entry::factory()->published()->create(['type' => 'post', 'slug' => 'hello', 'name' => 'Hello']);

    get('/about')->assertOk()->assertSee('About');
    get('/posts/hello')->assertOk()->assertSee('Hello');
    get('/hello')->assertNotFound();
    get('/posts/about')->assertNotFound();
});

test('renders an entry under a custom entry type slug', function () {
    EntryType::register('product', ['slug' => 'shop/products'], 'core');
    Entry::factory()->published()->create(['type' => 'product', 'slug' => 'chair', 'name' => 'Chair']);

    get('/shop/products/chair')->assertOk()->assertSee('Chair');
    get('/products/chair')->assertNotFound();
});

test('renders a nested entry under its parents', function () {
    $parent = Entry::factory()->published()->create(['type' => 'page', 'slug' => 'company']);
    $child = Entry::factory()->published()->create(['type' => 'page', 'slug' => 'team', 'parent_id' => $parent->id]);
    Entry::factory()->published()->create(['type' => 'page', 'slug' => 'history', 'name' => 'History', 'parent_id' => $child->id]);

    get('/company/team/history')->assertOk()->assertSee('History');
    get('/history')->assertNotFound();
    get('/team/history')->assertNotFound();
});

test('returns not found when a parent is not published', function () {
    $parent = Entry::factory()->create(['type' => 'page', 'slug' => 'company', 'status' => 'draft']);
    Entry::factory()->published()->create(['type' => 'page', 'slug' => 'team', 'parent_id' => $parent->id]);

    get('/company/team')->assertNotFound();
});

test('redirects non-canonical urls permanently', function () {
    get('/Posts/Hello?Ref=X')
        ->assertMovedPermanently()
        ->assertRedirect('/posts/hello?Ref=X');

    get('http://localhost/posts/hello/?page=2')
        ->assertMovedPermanently()
        ->assertRedirect('http://localhost/posts/hello?page=2');

    get('http://localhost/Posts/Hello/')
        ->assertMovedPermanently()
        ->assertRedirect('http://localhost/posts/hello');
});
