<?php

use App\Entries\File;
use App\Enums\FileUsageSource;
use App\Facades\EntryType;
use App\Facades\Meta;
use App\Models\Entry;
use App\Models\FileUsage;
use App\Models\Setting;
use App\Schema\FilePicker;
use App\Schema\Group;
use App\Schema\Repeater;

use function Pest\Laravel\artisan;

/**
 * The usages recorded for the files, as `[file ID, source, entry ID, key]`, ordered by file.
 *
 * @return list<array{int, string, int|null, string|null}>
 */
function fileUsages(): array
{
    return FileUsage::query()
        ->orderBy('file_id')
        ->get()
        ->map(fn (FileUsage $usage): array => [$usage->file_id, $usage->source->value, $usage->entry_id, $usage->key])
        ->all();
}

/**
 * @param  list<int>  $fileIds
 * @return list<array{type: string, data: array{file: int}}>
 */
function imageBlocks(array $fileIds): array
{
    return array_map(fn (int $id): array => ['type' => 'image', 'data' => ['file' => $id]], $fileIds);
}

test('records the files chosen in the blocks of an entry, replacing them when its content changes', function () {
    [$beach, $forest] = File::factory()->count(2)->create();

    $entry = Entry::factory()->create(['content' => imageBlocks([$beach->id, $forest->id, $beach->id])]);

    expect(fileUsages())->toBe([[$beach->id, 'content', $entry->id, null], [$forest->id, 'content', $entry->id, null]]);

    $entry->update(['content' => imageBlocks([$forest->id])]);

    expect(fileUsages())->toBe([[$forest->id, 'content', $entry->id, null]]);
});

test('records the files chosen in the meta of an entry, forgetting them with the meta', function () {
    EntryType::register('post', [], 'core');
    $file = File::factory()->create();
    $entry = Entry::factory()->create();

    $entry->setMeta('thumbnail', $file->id, 'core');

    expect(fileUsages())->toBe([[$file->id, 'meta', $entry->id, 'thumbnail']]);

    $entry->forgetMeta('thumbnail');

    expect(fileUsages())->toBe([]);
});

test('records the files chosen in groups and repeaters of the meta schema', function () {
    [$cover, $first, $second] = File::factory()->count(3)->create();
    EntryType::register('post', [], 'core');
    Meta::register('gallery', ['schema' => fn (): array => [
        Group::make('gallery')->schema([
            FilePicker::make('cover'),
            Repeater::make('images')->schema([FilePicker::make('image')]),
        ]),
    ]], 'plugins/gallery');
    $entry = Entry::factory()->create();

    $entry->setMeta('gallery', ['cover' => $cover->id, 'images' => [['image' => $first->id], ['image' => $second->id]]], 'plugins/gallery');

    expect(fileUsages())->toBe([
        [$cover->id, 'meta', $entry->id, 'gallery'],
        [$first->id, 'meta', $entry->id, 'gallery'],
        [$second->id, 'meta', $entry->id, 'gallery'],
    ]);
});

test('does not record meta of the same name as fields of the meta schema of other entry types', function () {
    $file = File::factory()->create();
    EntryType::register('post', [], 'core');
    Meta::register('cover', ['schema' => fn (): array => [FilePicker::make('cover')], 'location' => 'entry.page'], 'plugins/covers');

    Entry::factory()->create()->setMeta('cover', $file->id, 'plugins/covers');

    expect(fileUsages())->toBe([]);
});

test('records the files chosen in settings, forgetting them with the setting', function () {
    $file = File::factory()->create();

    Setting::set('site_logo', $file->id, 'core', autoload: true);

    expect(fileUsages())->toBe([[$file->id, 'setting', null, 'site_logo']]);

    Setting::forget('site_logo');

    expect(fileUsages())->toBe([]);
});

test('records only the IDs of files of the file library', function () {
    $page = Entry::factory()->create();

    Setting::set('site_logo', $page->id, 'core', autoload: true);
    Setting::set('site_icon', 999, 'core', autoload: true);

    expect(fileUsages())->toBe([]);
});

test('keeps the usages of trashed entries, forgetting them with the entry or the file deleted permanently', function () {
    [$beach, $forest] = File::factory()->count(2)->create();
    $entry = Entry::factory()->create(['content' => imageBlocks([$beach->id])]);
    Setting::set('site_logo', $forest->id, 'core', autoload: true);

    $entry->delete();

    expect(fileUsages())->toBe([[$beach->id, 'content', $entry->id, null], [$forest->id, 'setting', null, 'site_logo']]);

    $entry->forceDelete();
    $forest->delete();

    expect(fileUsages())->toBe([]);
});

test('file:scan-usages records again where the files are used, like after a plugin adding fields choosing files is activated', function () {
    [$beach, $forest] = File::factory()->count(2)->create();
    $entry = Entry::factory()->create(['content' => imageBlocks([$beach->id])]);
    $entry->setMeta('cover', $forest->id, 'plugins/covers');
    FileUsage::record(FileUsageSource::Meta, $entry->id, 'removed', [$forest->id]);
    EntryType::register('post', [], 'core');
    Meta::register('cover', ['schema' => fn (): array => [FilePicker::make('cover')]], 'plugins/covers');

    artisan('file:scan-usages')->expectsOutput('Recorded 2 file usages.')->assertSuccessful();

    expect(fileUsages())->toBe([[$beach->id, 'content', $entry->id, null], [$forest->id, 'meta', $entry->id, 'cover']]);
});
