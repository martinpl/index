<?php

use App\Entries\Layout;
use App\Facades\EntryFeature;
use App\Facades\EntryType;
use App\Facades\Meta;
use App\Models\Entry;

class FeedOnlyNote extends Entry
{
    public static string $type = 'note';

    public static function defaultFeatures(): array
    {
        return ['feed'];
    }
}

test('registers a feature named after its key, without options', function () {
    EntryFeature::register('comments', [], 'plugins/comments');

    expect(EntryFeature::get('comments'))->toBe([
        'key' => 'comments',
        'name' => 'Comments',
        'options' => [],
        'owner' => 'plugins/comments',
    ]);
});

test('rejects a duplicate key naming its owner', function () {
    EntryFeature::register('comments', [], 'plugins/comments');

    expect(fn () => EntryFeature::register('comments', [], 'core'))
        ->toThrow(DomainException::class, 'Entry feature [comments] is already registered by [plugins/comments].');
});

test('rejects a key that is not lowercase words joined by dashes', function (string $key) {
    expect(fn () => EntryFeature::register($key, [], 'core'))
        ->toThrow(DomainException::class, "Entry feature [$key] must be lowercase words of letters and digits joined by dashes, like [page-attributes].");
})->with(['page_attributes', 'Comments', '']);

test('entry types support the features they turn on, with the default options under their own', function () {
    EntryFeature::register('comments', ['options' => ['threaded' => true, 'moderated' => true]], 'plugins/comments');
    EntryType::register('post', ['features' => ['comments' => ['moderated' => false]]], 'core');
    EntryType::register('note', ['features' => ['comments']], 'core');
    EntryType::register('event', [], 'core');

    expect(EntryType::feature('post', 'comments'))->toBe(['threaded' => true, 'moderated' => false])
        ->and(EntryType::feature('note', 'comments'))->toBe(['threaded' => true, 'moderated' => true])
        ->and(EntryType::hasFeature('event', 'comments'))->toBeFalse()
        ->and(EntryType::withFeature('comments')->keys()->all())->toBe(['note', 'post']);
});

test('entry types have the default features of their model, a layout, a thumbnail and an excerpt for content, unless they turn them off', function () {
    EntryType::register('post', [], 'core');
    EntryType::register('event', ['features' => ['thumbnail' => false]], 'core');

    expect(EntryType::features('post'))->toBe(['excerpt' => [], 'layout' => [], 'thumbnail' => []])
        ->and(EntryType::hasFeature('event', 'thumbnail'))->toBeFalse()
        ->and(EntryType::features(Layout::$type))->toBe([]);
});

test('models choose the default features of their entry type', function () {
    EntryType::register(FeedOnlyNote::class, [], 'core');

    expect(EntryType::features('note'))->toBe(['feed' => ['limit' => 10]]);
});

test('features added to or removed from an entry type replace its config, even before it is registered', function () {
    EntryType::addFeature('post', 'feed', ['limit' => 5]);
    EntryType::removeFeature('post', 'excerpt');
    EntryType::register('post', ['features' => ['feed' => ['limit' => 20], 'excerpt']], 'core');

    expect(EntryType::features('post'))->toBe([
        'feed' => ['limit' => 5],
        'layout' => [],
        'thumbnail' => [],
    ]);
});

test('entries support the features of their entry type', function () {
    EntryType::register('post', ['features' => ['feed']], 'core');

    expect(Entry::factory()->make(['type' => 'post'])->hasFeature('feed'))->toBeTrue()
        ->and(Entry::factory()->make(['type' => 'page'])->hasFeature('feed'))->toBeFalse();
});

test('entry types have the layout, thumbnail and excerpt meta of the features they support', function () {
    EntryType::register('note', ['features' => ['excerpt' => false]], 'core');

    expect(array_keys(Meta::holders(EntryType::metaLocations('note'))))->toBe(['layout', 'thumbnail'])
        ->and(array_keys(Meta::holders(EntryType::metaLocations('page'))))->toBe(['role', 'layout', 'thumbnail', 'excerpt']);
});

test('entries of the types without the layout feature are rendered without a layout', function () {
    EntryType::register('note', ['features' => ['layout' => false]], 'core');
    Layout::factory()->default()->create(['content' => [['type' => 'heading', 'data' => ['text' => 'Around']], ['type' => 'content']]]);
    $note = Entry::factory()->published()->create(['type' => 'note', 'content' => [['type' => 'paragraph', 'data' => ['text' => 'Note text']]]]);

    expect($note->layout())->toBeNull()
        ->and($note->render()->toHtml())->toBe('<p class="block-paragraph canvas-spacing canvas-container">Note text</p>');
});
