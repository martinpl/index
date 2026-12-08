<?php

use App\Entries\File;
use App\Enums\EntryStatus;
use App\Models\Entry;
use App\Models\Term;

test('the thumbnail is the ID of the chosen image, or none when none is chosen', function () {
    $image = File::factory()->create();
    $entry = Entry::factory()->create(['type' => 'page']);

    expect($entry->thumbnail())->toBeNull();

    $entry->setMeta('thumbnail', $image->id, 'core');

    expect($entry->thumbnail())->toBe($image->id);
});

test('the excerpt is the written one, or none when none is written', function () {
    $entry = Entry::factory()->create(['type' => 'page']);

    expect($entry->excerpt())->toBeNull();

    $entry->setMeta('excerpt', 'Who we are, in short.', 'core');

    expect($entry->excerpt())->toBe('Who we are, in short.');
});

test('duplicates the entry as a draft with its content, meta and terms', function () {
    $category = Term::factory()->create(['type' => 'category']);
    $entry = Entry::factory()->published()->create(['type' => 'page', 'name' => 'About us', 'slug' => 'about-us', 'order' => 3, 'owner' => 'plugins/blog']);
    $entry->setMeta('excerpt', 'Who we are, in short.', 'plugins/seo');
    $entry->terms()->attach($category);

    $copy = $entry->duplicate(['user_id' => null]);

    expect($copy->only(['type', 'name', 'slug', 'status', 'order', 'owner']))->toBe([
        'type' => 'page',
        'name' => 'About us (copy)',
        'slug' => 'about-us-copy',
        'status' => EntryStatus::Draft->value,
        'order' => 3,
        'owner' => 'core',
    ])
        ->and($copy->content->toArray())->toBe($entry->content->toArray())
        ->and($copy->excerpt())->toBe('Who we are, in short.')
        ->and($copy->meta->first()->owner)->toBe('plugins/seo')
        ->and($copy->terms()->pluck('terms.id')->all())->toBe([$category->id])
        ->and($entry->fresh()->status)->toBe(EntryStatus::Publish->value);
});
