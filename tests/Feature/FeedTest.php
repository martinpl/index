<?php

use App\Facades\EntryType;
use App\Facades\Filter;
use App\Models\Entry;
use App\Models\Setting;

use function Pest\Laravel\get;

beforeEach(function (): void {
    Setting::set('active_theme', 'howdy', 'core');
    Setting::set('site_name', 'Acme', 'core');
});

test('serves the RSS feed of the latest published entries of an entry type with a feed, newest first', function () {
    EntryType::register('post', ['features' => ['feed']], 'core');
    $older = Entry::factory()->published()->create([
        'type' => 'post',
        'slug' => 'hello',
        'name' => 'Hello',
        'date' => '2026-12-01 10:00:00',
        'content' => [['type' => 'paragraph', 'data' => ['text' => 'First words']]],
    ]);
    $older->setMeta('excerpt', 'A first post.', 'core');
    Entry::factory()->published()->create(['type' => 'post', 'slug' => 'again', 'name' => 'Again', 'date' => '2026-12-02 10:00:00']);
    Entry::factory()->create(['type' => 'post', 'name' => 'Draft']);
    Entry::factory()->published()->create(['type' => 'page', 'name' => 'About']);

    $response = get('/posts.rss')->assertOk()->assertHeader('Content-Type', 'application/rss+xml; charset=UTF-8');

    $channel = simplexml_load_string($response->getContent())->channel;
    $items = $channel->item;
    $older = $items[1];
    expect((string) $channel->title)->toBe('Posts - Acme')
        ->and((string) $channel->children('http://www.w3.org/2005/Atom')->link->attributes()['href'])->toBe(url('posts.rss'))
        ->and(array_map(fn (SimpleXMLElement $item): string => (string) $item->title, iterator_to_array($items, false)))->toBe(['Again', 'Hello'])
        ->and((string) $older->link)->toBe(url('posts/hello'))
        ->and((string) $older->pubDate)->toBe('Tue, 01 Dec 2026 10:00:00 +0000')
        ->and((string) $older->description)->toBe('A first post.')
        ->and((string) $older->children('http://purl.org/rss/1.0/modules/content/')->encoded)->toContain('First words');
});

test('lists the ten latest entries by default', function () {
    EntryType::register('post', ['features' => ['feed']], 'core');
    Entry::factory()->published()->count(11)->create(['type' => 'post']);

    $response = get('/posts.rss')->assertOk();

    expect(simplexml_load_string($response->getContent())->channel->item)->toHaveCount(10);
});

test('lists as many latest entries as the limit the entry type sets', function () {
    EntryType::register('post', ['features' => ['feed' => ['limit' => 2]]], 'core');
    Entry::factory()->published()->count(3)->create(['type' => 'post']);

    $response = get('/posts.rss')->assertOk();

    expect(simplexml_load_string($response->getContent())->channel->item)->toHaveCount(2);
});

test('serves the feed under a custom entry type slug', function () {
    EntryType::register('product', ['slug' => 'shop/products', 'features' => ['feed']], 'core');

    get('/shop/products.rss')->assertOk()->assertHeader('Content-Type', 'application/rss+xml; charset=UTF-8');
    get('/products.rss')->assertNotFound();
});

test('serves the feed of an entry type at the root of the site under its plural key', function () {
    EntryType::addFeature('page', 'feed');

    get('/pages.rss')->assertOk()->assertHeader('Content-Type', 'application/rss+xml; charset=UTF-8');
});

test('escapes the names and content of the entries', function () {
    EntryType::register('post', ['features' => ['feed']], 'core');
    Entry::factory()->published()->create(['type' => 'post', 'name' => '</title><b>Tom & Jerry</b>']);

    $response = get('/posts.rss')->assertOk()->assertDontSee('<b>Tom & Jerry</b>', false);

    expect((string) simplexml_load_string($response->getContent())->channel->item->title)->toBe('</title><b>Tom & Jerry</b>');
});

test('serves no feed without an active theme', function () {
    Setting::forget('active_theme');
    EntryType::register('post', ['features' => ['feed']], 'core');

    get('/posts.rss')->assertNotFound();
});

test('links the feeds of the entry types with one from the head of the site pages', function () {
    Setting::set('site_name', 'Tom & Jerry', 'core');
    EntryType::register('post', ['features' => ['feed']], 'core');
    EntryType::register('event', [], 'core');
    Entry::factory()->published()->create(['type' => 'page', 'slug' => 'about']);

    get('/about')->assertOk()
        ->assertSee('<link rel="alternate" type="application/rss+xml" title="Posts - Tom &amp; Jerry" href="'.url('posts.rss').'" />', false)
        ->assertDontSee('/events.rss', false);
});

test('titles the feed like pages, with the title filters of plugins, in the feed and the link to it', function () {
    EntryType::register('post', ['features' => ['feed']], 'core');
    Entry::factory()->published()->create(['type' => 'page', 'slug' => 'about', 'name' => 'About']);
    Filter::add('title.separator', fn (): string => ' | ');
    Filter::add('title.parts', fn (array $parts): array => [...$parts, 'Blog']);

    $response = get('/posts.rss')->assertOk();

    expect((string) simplexml_load_string($response->getContent())->channel->title)->toBe('Posts | Acme | Blog');
    get('/about')->assertOk()
        ->assertSee('<title>About | Acme | Blog</title>', false)
        ->assertSee('title="Posts | Acme | Blog"', false);
});
