<?php

use App\Entries\File;
use App\Models\Term;
use App\Terms\FileFolder;

test('moves a file into one folder at most, keeping its other terms', function () {
    $photos = FileFolder::factory()->create();
    $archive = FileFolder::factory()->create();
    $tag = Term::factory()->create(['type' => 'tag']);
    $file = File::factory()->in($photos)->create();
    $file->terms()->attach($tag);

    $file->moveTo($archive);

    expect($file->folder()->is($archive))->toBeTrue()
        ->and($file->terms()->pluck('id')->sort()->values()->all())->toBe([$archive->id, $tag->id]);

    $file->moveTo(null);

    expect($file->folder())->toBeNull()
        ->and($file->terms()->pluck('id')->all())->toBe([$tag->id]);
});

test('scopes files to the ones directly in a folder, or in no folder', function () {
    $photos = FileFolder::factory()->create();
    $beach = FileFolder::factory()->in($photos)->create();
    $inPhotos = File::factory()->in($photos)->create();
    $inBeach = File::factory()->in($beach)->create();
    $unfiled = File::factory()->create();

    expect(File::inFolder($photos)->pluck('id')->all())->toBe([$inPhotos->id])
        ->and(File::inFolder($beach->id)->pluck('id')->all())->toBe([$inBeach->id])
        ->and(File::inFolder(null)->pluck('id')->all())->toBe([$unfiled->id]);
});

test('moves the files and folders of a deleted folder into its parent', function () {
    $photos = FileFolder::factory()->create();
    $trips = FileFolder::factory()->in($photos)->create();
    $beach = FileFolder::factory()->in($trips)->create();
    $file = File::factory()->in($trips)->create();

    $trips->delete();

    expect($beach->fresh()->parent_id)->toBe($photos->id)
        ->and($file->fresh()->folder()->is($photos))->toBeTrue();
});

test('takes the files and folders of a deleted top-level folder out of any folder', function () {
    $photos = FileFolder::factory()->create();
    $beach = FileFolder::factory()->in($photos)->create();
    $file = File::factory()->in($photos)->create();

    $photos->delete();

    expect($beach->fresh()->parent_id)->toBeNull()
        ->and($file->fresh()->folder())->toBeNull()
        ->and($file->fresh())->not->toBeNull();
});

test('offers the folders under their parents, and the ones a folder may be put in, leaving out the folders in it', function () {
    $documents = FileFolder::factory()->create(['name' => 'Documents']);
    $work = FileFolder::factory()->in($documents)->create(['name' => 'Work']);
    $photos = FileFolder::factory()->create(['name' => 'Photos']);
    $beach = FileFolder::factory()->in($photos)->create(['name' => 'Beach']);
    $sunsets = FileFolder::factory()->in($beach)->create(['name' => 'Sunsets']);
    $city = FileFolder::factory()->in($photos)->create(['name' => 'City']);

    expect(FileFolder::choices())->toBe([
        $documents->id => 'Documents',
        $work->id => '— Work',
        $photos->id => 'Photos',
        $beach->id => '— Beach',
        $sunsets->id => '— — Sunsets',
        $city->id => '— City',
    ])->and($beach->parentChoices())->toBe([
        $documents->id => 'Documents',
        $work->id => '— Work',
        $photos->id => 'Photos',
        $city->id => '— City',
    ])->and($documents->parentChoices())->toBe([
        $photos->id => 'Photos',
        $beach->id => '— Beach',
        $sunsets->id => '— — Sunsets',
        $city->id => '— City',
    ]);
});
