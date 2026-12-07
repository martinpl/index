<?php

use App\Entries\File;
use App\Entries\Page;
use App\Enums\EntryStatus;
use App\Models\Entry;
use App\Models\Setting;
use App\Models\User;
use App\Terms\FileFolder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

beforeEach(function () {
    actingAs(tap(User::factory()->create())->grantAbilities(['entries.manage', 'entries.file.manage']));
});

test('chooses files of the type from the library, searching it', function () {
    $beach = File::factory()->create(['name' => 'Beach']);
    File::factory()->create(['name' => 'Mountains']);
    $document = File::factory()->document()->create(['name' => 'Beach rules']);

    $picker = Livewire::test('file-picker', ['type' => 'image']);

    $picker->assertSee(['Beach', 'Mountains'])
        ->assertDontSee('Beach rules')
        ->set('search', 'bea')
        ->assertSee('Beach')
        ->assertDontSee('Mountains')
        ->call('select', $beach->id)
        ->assertSet('value', $beach->id)
        ->assertDispatched("close-dialog-{$picker->id()}")
        ->call('clear')
        ->assertSet('value', null)
        ->call('select', $document->id)
        ->assertNotFound();
});

test('uploads a file of the type to the library and chooses it', function () {
    Storage::fake('public');
    $image = UploadedFile::fake()->image('beach.jpg');

    $picker = Livewire::test('file-picker', ['type' => 'image'])
        ->set('upload', UploadedFile::fake()->create('menu.pdf', 10, 'application/pdf'))
        ->assertHasErrors(['upload' => 'The file must be of the image type.'])
        ->set('upload', $image)
        ->assertHasNoErrors();

    expect(File::sole()->name)->toBe('beach');
    $picker->assertSet('value', File::sole()->id)
        ->assertSet('upload', null)
        ->assertSet('resizing', ['beach.jpg|'.$image->getSize() => File::sole()->id]);
});

test('offers the files of the chosen folder, uploading files to it', function () {
    Storage::fake('public');
    $photos = FileFolder::factory()->create(['name' => 'Photos']);
    File::factory()->in($photos)->create(['name' => 'Portrait']);
    File::factory()->create(['name' => 'Landscape']);

    Livewire::test('file-picker')
        ->assertSee(['Portrait', 'Landscape'])
        ->set('folder', (string) $photos->id)
        ->assertSee('Portrait')
        ->assertDontSee('Landscape')
        ->set('folder', 'none')
        ->assertSee('Landscape')
        ->assertDontSee('Portrait')
        ->set('folder', (string) $photos->id)
        ->set('upload', UploadedFile::fake()->image('beach.jpg'))
        ->assertHasNoErrors();

    expect(File::firstWhere('name', 'beach')->folder()->is($photos))->toBeTrue();
});

test('only users who manage files can upload to the library', function () {
    Storage::fake('public');
    actingAs(tap(User::factory()->create())->grantAbilities(['entries.manage']));

    Livewire::test('file-picker')
        ->assertDontSee('Drop a file to upload')
        ->set('upload', UploadedFile::fake()->image('beach.jpg'))
        ->assertForbidden();

    expect(File::count())->toBe(0);
});

test('links the chosen file to its edit page for users who manage files', function () {
    $file = File::factory()->create();

    Livewire::test('file-picker', ['value' => $file->id])->assertSee($file->editUrl());

    actingAs(tap(User::factory()->create())->grantAbilities(['entries.manage']));
    Livewire::test('file-picker', ['value' => $file->id])->assertDontSee($file->editUrl());
});

test('image blocks show the chosen image of the library', function () {
    Setting::set('active_theme', 'howdy', 'core');
    $file = File::factory()->meta(['alt' => 'Waves on a sandy beach', 'metadata' => ['width' => 640, 'height' => 480]])->create();

    Livewire::test('pages::dashboard.entry', ['type' => 'page'])
        ->set('name', 'About')
        ->call('addBlock', 'image')
        ->assertSeeLivewire('file-picker')
        ->set('blocks.0.data.file', $file->id)
        ->set('values.status', EntryStatus::Publish->value)
        ->call('save')
        ->assertHasNoErrors();

    $entry = Page::sole();

    expect($entry->content->sole()->data['file'])->toBe($file->id);
    get($entry->url())->assertOk()->assertSeeInOrder(['<img', 'src="'.e($file->url()).'"', 'width="640" height="480"', 'alt="Waves on a sandy beach"'], false);

    $entry->update(['content' => [['type' => 'image', 'data' => ['file' => $file->id, 'alt' => 'Our beach']]]]);

    get($entry->url())->assertSee('alt="Our beach"', false);
});

test('image blocks only accept images of the library', function (int $file) {
    Livewire::test('pages::dashboard.entry', ['type' => 'page'])
        ->set('name', 'About')
        ->call('addBlock', 'image')
        ->set('blocks.0.data.file', $file)
        ->call('save')
        ->assertHasErrors(['blocks.0.data.file' => 'The selected image is invalid.']);
})->with([
    'missing file' => fn (): int => 999,
    'a document' => fn (): int => File::factory()->document()->create()->id,
]);

test('image blocks show nothing once their image was deleted', function () {
    Setting::set('active_theme', 'howdy', 'core');
    $file = File::factory()->create();
    $entry = Entry::factory()->published()->create(['type' => 'page', 'content' => [['type' => 'image', 'data' => ['file' => $file->id, 'caption' => 'Our beach']]]]);

    $file->deleteQuietly();

    get($entry->url())->assertOk()->assertDontSee(['<figure', 'Our beach'], false);
});
