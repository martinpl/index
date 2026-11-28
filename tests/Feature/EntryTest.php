<?php

use App\Entries\Media;
use App\Models\Entry;

test('the thumbnail is the ID of the chosen image, or none when none is chosen', function () {
    $image = Media::factory()->create();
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
