<?php

use App\Actions\StoreFile;
use App\Entries\File;
use App\Enums\EntryStatus;
use App\Models\Entry;
use App\Models\Setting;
use App\Models\User;
use App\Terms\FileFolder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Js;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\assertModelExists;
use function Pest\Laravel\assertModelMissing;
use function Pest\Laravel\get;

beforeEach(function () {
    actingAs(tap(User::factory()->create(['name' => 'Me']))->grantAbilities(['entries.file.manage']));
});

function filesPage(): Testable
{
    return Livewire::test('pages::dashboard.files');
}

test('users without the ability cannot manage files', function () {
    get(route('dashboard.entries', 'file'))->assertOk();
    get(route('dashboard.home'))->assertSee(route('dashboard.entries', 'file'));

    actingAs(User::factory()->create());

    get(route('dashboard.entries', 'file'))->assertForbidden();
    get(route('dashboard.home'))->assertDontSee(route('dashboard.entries', 'file'));
});

test('uploads the files to the file library as the current user', function () {
    Storage::fake('public');

    filesPage()
        ->set('uploads', [
            UploadedFile::fake()->image('beach.jpg'),
            UploadedFile::fake()->create('menu.pdf', 10, 'application/pdf'),
            UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M0 0h24v24H0z"/></svg>'),
        ])
        ->assertHasNoErrors()
        ->assertDispatched('toast', title: '3 files uploaded.')
        ->assertSet('uploads', [])
        ->assertSee(['beach', 'menu.pdf', 'logo']);

    $files = File::orderBy('id')->get();

    expect($files->map->mimeType()->all())->toBe(['image/jpeg', 'application/pdf', 'image/svg+xml'])
        ->and($files->pluck('user_id')->unique()->all())->toBe([auth()->id()]);
    $files->each(fn (File $file) => Storage::disk('public')->assertExists($file->filePath()));
});

test('refuses uploads of types that may not be added to the file library', function () {
    Storage::fake('public');

    filesPage()
        ->set('uploads', [UploadedFile::fake()->create('page.html', 1, 'text/html')])
        ->assertHasErrors(['uploads.0' => 'mimes']);

    expect(File::count())->toBe(0);
});

test('lists the files newest first, with a tab for each type', function () {
    File::factory()->create(['name' => 'Old photo', 'date' => now()->subDay()]);
    File::factory()->create(['name' => 'New photo']);
    File::factory()->document()->create(['name' => 'Price list']);

    filesPage()
        ->assertSeeInOrder(['Price list', 'New photo', 'Old photo'])
        ->assertSeeText(['Images', 'Documents'])
        ->assertDontSeeText('Videos')
        ->set('tab', 'document')
        ->assertSee('Price list')
        ->assertDontSee('New photo');
});

test('escapes the names of the files', function () {
    File::factory()->create(['name' => '<script>alert(1)</script>']);

    filesPage()
        ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
        ->assertDontSee('<script>alert(1)</script>', false);
});

test('edits the name and alternative text of an image', function () {
    $file = File::factory()->create(['name' => 'IMG_0001', 'slug' => 'img_0001']);

    filesPage()
        ->call('runAction', 'edit', $file->id)
        ->assertDispatched('open-dialog-file-form')
        ->assertSet('editing', $file->id)
        ->assertSet('values', ['name' => 'IMG_0001', 'alt' => null, 'folder' => null])
        ->assertSee($file->url())
        ->set('values.name', '')
        ->call('save')
        ->assertHasErrors(['values.name' => 'required'])
        ->set('values.name', 'Beach')
        ->set('values.alt', 'Waves on a sandy beach')
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('toast', title: 'File updated.')
        ->assertDispatched('close-dialog-file-form')
        ->assertSet('editing', null);

    assertDatabaseHas('entries', ['id' => $file->id, 'name' => 'Beach', 'slug' => 'img_0001']);
    expect($file->alt())->toBe('Waves on a sandy beach');
});

test('shows the edit URL of the file being edited, so it is still edited when the page is reloaded', function () {
    $file = File::factory()->create();

    filesPage()
        ->call('runAction', 'edit', $file->id)
        ->assertJs('history.replaceState(history.state, "", '.Js::from($file->editUrl()).' + location.search)')
        ->call('resetForm')
        ->assertJs('history.replaceState(history.state, "", '.Js::from(route('dashboard.entries', 'file')).' + location.search)');
});

test('opens the edit URL of the file from the edit action in a new tab, so it can be edited there', function () {
    $file = File::factory()->create();

    filesPage()
        ->assertSeeHtml(e('window.open('.Js::from($file->editUrl()).', \'_blank\')'))
        ->assertDontSeeHtml('href="'.e($file->editUrl()).'"');
});

test('sets the focus point of an image', function () {
    Storage::fake('public');
    $file = app(StoreFile::class)(UploadedFile::fake()->image('beach.jpg', 1000, 800));

    filesPage()
        ->call('runAction', 'edit', $file->id)
        ->assertSet('focus', ['x' => 50, 'y' => 50])
        ->set('focus', ['x' => 101, 'y' => 20])
        ->call('save')
        ->assertHasErrors(['focus.x' => 'between'])
        ->set('focus.x', 30)
        ->call('save')
        ->assertHasNoErrors();

    expect(File::find($file->id)->focus())->toBe(['x' => 30, 'y' => 20]);

    filesPage()->call('runAction', 'edit', $file->id)->assertSet('focus', ['x' => 30, 'y' => 20]);
});

test('edits only the name of files other than images', function () {
    $file = File::factory()->document()->create();

    filesPage()
        ->call('runAction', 'edit', $file->id)
        ->assertSet('values', ['name' => $file->name, 'folder' => null])
        ->set('values.alt', 'Ignored')
        ->set('values.name', 'Price list')
        ->call('save')
        ->assertHasNoErrors();

    assertDatabaseHas('entries', ['id' => $file->id, 'name' => 'Price list']);
    expect($file->hasMeta('alt'))->toBeFalse();
});

test('replaces the edited file with the uploaded one, leaving its sizes to the browser first', function () {
    Storage::fake('public');
    $file = app(StoreFile::class)(UploadedFile::fake()->image('beach.jpg'));
    $upload = UploadedFile::fake()->image('sunset.png', 640, 480);

    filesPage()
        ->call('runAction', 'edit', $file->id)
        ->assertSeeHtml('accept="image/*"')
        ->set('replacement', $upload)
        ->assertHasNoErrors()
        ->assertDispatched('toast', title: 'File replaced.')
        ->assertSet('replacement', null)
        ->assertSet('resizing', ['sunset.png|'.$upload->getSize() => $file->id])
        ->assertSet('editing', $file->id);

    expect(File::find($file->id)->mimeType())->toBe('image/png');
});

test('refuses a replacement of another type than the edited file', function () {
    Storage::fake('public');
    $file = app(StoreFile::class)(UploadedFile::fake()->image('beach.jpg'));
    $path = $file->filePath();

    filesPage()
        ->call('runAction', 'edit', $file->id)
        ->set('replacement', UploadedFile::fake()->create('menu.pdf', 10, 'application/pdf'))
        ->assertHasErrors(['replacement'])
        ->assertSee('The file must be an image, like the file it replaces.');

    expect(File::find($file->id)->filePath())->toBe($path);
});

test('deletes the selected files from the disk', function () {
    Storage::fake('public');
    $storeFile = app(StoreFile::class);
    [$first, $second, $kept] = collect(['a.jpg', 'b.jpg', 'c.jpg'])->map(fn (string $name) => $storeFile(UploadedFile::fake()->image($name)));
    $paths = [$first->filePath(), $second->filePath()];

    filesPage()
        ->call('runAction', 'edit', $first->id)
        ->set('selected', [(string) $first->id, (string) $second->id])
        ->call('runAction', 'delete')
        ->assertDispatched('toast', title: '2 files deleted.')
        ->assertSet('editing', null);

    assertModelMissing($first);
    assertModelMissing($second);
    assertModelExists($kept);
    Storage::disk('public')->assertMissing($paths);
    Storage::disk('public')->assertExists($kept->filePath());
});

test('shows where the edited file is used, linking to the entries and settings choosing it, marking trashed entries', function () {
    $file = File::factory()->create();
    $about = Entry::factory()->create(['type' => 'page', 'name' => 'About us', 'content' => [['type' => 'image', 'data' => ['file' => $file->id]]]]);
    $news = Entry::factory()->create(['type' => 'page', 'name' => 'Old news', 'status' => EntryStatus::Trash->value]);
    $news->setMeta('thumbnail', $file->id, 'core');
    Setting::set('site_logo', $file->id, 'core', autoload: true);

    filesPage()
        ->call('runAction', 'edit', $file->id)
        ->assertSeeInOrder(['Used in', 'About us', 'Page', 'Content', 'Old news', 'Trash', 'Page', 'Thumbnail', 'General Settings', 'Site logo'])
        ->assertSee([$about->editUrl(), $news->editUrl(), route('dashboard.settings', 'general')]);
});

test('shows that the edited file is not used anywhere', function () {
    $file = File::factory()->create();

    filesPage()
        ->call('runAction', 'edit', $file->id)
        ->assertSee('This file is not used anywhere.');
});

test('lists the files not used anywhere in their own tab', function () {
    $logo = File::factory()->create(['name' => 'Logo']);
    File::factory()->create(['name' => 'Leftover']);
    Setting::set('site_logo', $logo->id, 'core', autoload: true);

    filesPage()
        ->assertSeeText('Not used')
        ->set('tab', 'unused')
        ->assertSee('Leftover')
        ->assertDontSee('Logo');
});

test('warns that a used file disappears from where it is used when it is deleted', function () {
    $file = File::factory()->create();
    Setting::set('site_logo', $file->id, 'core', autoload: true);

    filesPage()->assertSee('This file is used in 1 place, where it will disappear. Are you sure you want to permanently delete it?');
});

test('lists the files directly in the chosen folder, or in no folder, with the number of files of each', function () {
    $photos = FileFolder::factory()->create(['name' => 'Photos']);
    $beach = FileFolder::factory()->in($photos)->create(['name' => 'Beach']);
    File::factory()->in($photos)->create(['name' => 'Portrait']);
    File::factory()->in($beach)->create(['name' => 'Waves']);
    File::factory()->create(['name' => 'Price list']);

    filesPage()
        ->assertSeeInOrder(['All files', '3', 'Uncategorized', '1', 'Photos', '1', 'Beach', '1'])
        ->assertSee(['Portrait', 'Waves', 'Price list'])
        ->set('folder', (string) $photos->id)
        ->assertSee('Portrait')
        ->assertDontSee(['Waves', 'Price list'])
        ->set('folder', 'none')
        ->assertSee('Price list')
        ->assertDontSee(['Portrait', 'Waves']);
});

test('escapes the names of the folders', function () {
    FileFolder::factory()->create(['name' => '<script>alert(1)</script>']);

    filesPage()
        ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
        ->assertDontSee('<script>alert(1)</script>', false);
});

test('uploads the files to the folder being listed', function () {
    Storage::fake('public');
    $photos = FileFolder::factory()->create(['name' => 'Photos']);

    filesPage()
        ->set('folder', (string) $photos->id)
        ->assertSee('Files are added to the Photos folder.')
        ->set('uploads', [UploadedFile::fake()->image('beach.jpg')])
        ->assertHasNoErrors();

    expect(File::sole()->folder()->is($photos))->toBeTrue();
});

test('adds a folder in the folder being listed', function () {
    $photos = FileFolder::factory()->create();

    filesPage()
        ->set('folder', (string) $photos->id)
        ->call('addFolder')
        ->assertSet('folderName', '')
        ->assertSet('folderParent', $photos->id)
        ->assertDispatched('open-dialog-folder-form')
        ->assertSeeHtmlInOrder(['data-value=""', 'None', 'data-value="'.$photos->id.'"', $photos->name])
        ->call('saveFolder')
        ->assertHasErrors(['folderName' => 'The name field is required.'])
        ->set('folderName', 'Beach')
        ->call('saveFolder')
        ->assertHasNoErrors()
        ->assertDispatched('close-dialog-folder-form')
        ->assertDispatched('toast', title: 'Folder added.')
        ->assertSee('Beach');

    assertDatabaseHas('terms', ['type' => FileFolder::$type, 'name' => 'Beach', 'parent_id' => $photos->id]);
});

test('renames a folder and moves it into another one, but not into itself or a folder in it', function () {
    $photos = FileFolder::factory()->create(['name' => 'Photos']);
    $beach = FileFolder::factory()->in($photos)->create(['name' => 'Beach']);
    $archive = FileFolder::factory()->create(['name' => 'Archive']);

    filesPage()
        ->call('editFolder', $photos->id)
        ->assertSet('folderName', 'Photos')
        ->assertSet('folderParent', null)
        ->set('folderParent', (string) $beach->id)
        ->call('saveFolder')
        ->assertHasErrors(['folderParent' => 'The selected parent folder is invalid.'])
        ->set('folderParent', (string) $photos->id)
        ->call('saveFolder')
        ->assertHasErrors(['folderParent'])
        ->set('folderName', 'Old photos')
        ->set('folderParent', (string) $archive->id)
        ->call('saveFolder')
        ->assertHasNoErrors()
        ->assertDispatched('toast', title: 'Folder updated.');

    assertDatabaseHas('terms', ['id' => $photos->id, 'name' => 'Old photos', 'parent_id' => $archive->id]);
});

test('takes a folder out of the folder it is in', function () {
    $photos = FileFolder::factory()->create();
    $beach = FileFolder::factory()->in($photos)->create(['name' => 'Beach']);

    filesPage()
        ->call('editFolder', $beach->id)
        ->assertSet('folderParent', $photos->id)
        ->set('folderParent', '')
        ->call('saveFolder')
        ->assertHasNoErrors();

    assertDatabaseHas('terms', ['id' => $beach->id, 'parent_id' => null]);
});

test('deletes a folder, listing the folder it was in when it was listed', function () {
    $photos = FileFolder::factory()->create();
    $beach = FileFolder::factory()->in($photos)->create();

    filesPage()
        ->set('folder', (string) $beach->id)
        ->call('deleteFolder', $beach->id)
        ->assertDispatched('toast', title: 'Folder deleted.')
        ->assertSet('folder', (string) $photos->id);

    assertModelMissing($beach);
});

test('moves the selected files to the chosen folder', function () {
    $photos = FileFolder::factory()->create();
    $archive = FileFolder::factory()->create();
    [$first, $second] = File::factory(2)->in($photos)->create();
    $kept = File::factory()->in($photos)->create();

    filesPage()
        ->set('folder', (string) $photos->id)
        ->set('selected', [(string) $first->id, (string) $second->id])
        ->call('runAction', 'move')
        ->assertSet('moving', [$first->id, $second->id])
        ->assertSet('moveTarget', $photos->id)
        ->assertDispatched('open-dialog-move-files')
        ->assertSeeHtmlInOrder(['data-value=""', 'Uncategorized', 'data-value="'.$archive->id.'"', $archive->name])
        ->set('moveTarget', '999')
        ->call('moveFiles')
        ->assertHasErrors(['moveTarget' => 'The selected folder is invalid.'])
        ->set('moveTarget', (string) $archive->id)
        ->call('moveFiles')
        ->assertHasNoErrors()
        ->assertDispatched('close-dialog-move-files')
        ->assertDispatched('toast', title: '2 files moved.')
        ->assertDontSee([$first->name, $second->name]);

    expect(File::inFolder($archive)->orderBy('id')->pluck('id')->all())->toBe([$first->id, $second->id])
        ->and($kept->folder()->is($photos))->toBeTrue();
});

test('moves the edited file to the chosen folder', function () {
    $photos = FileFolder::factory()->create();
    $file = File::factory()->create();

    filesPage()
        ->call('runAction', 'edit', $file->id)
        ->set('values.folder', (string) $photos->id)
        ->call('save')
        ->assertHasNoErrors();

    expect($file->folder()->is($photos))->toBeTrue();

    filesPage()
        ->call('runAction', 'edit', $file->id)
        ->assertSet('values.folder', (string) $photos->id)
        ->set('values.folder', '')
        ->call('save')
        ->assertHasNoErrors();

    expect($file->fresh()->folder())->toBeNull();
});

test('moves the files dropped on a folder, or out of their folder when dropped on no folder', function () {
    $photos = FileFolder::factory()->create();
    [$first, $second] = File::factory(2)->create();

    filesPage()
        ->set('selected', [(string) $first->id, (string) $second->id])
        ->call('dropFiles', $photos->id, [(string) $first->id, (string) $second->id])
        ->assertHasNoErrors()
        ->assertSet('selected', [])
        ->assertDispatched('toast', title: '2 files moved.');

    expect(File::inFolder($photos)->orderBy('id')->pluck('id')->all())->toBe([$first->id, $second->id]);

    filesPage()
        ->call('dropFiles', null, [(string) $first->id])
        ->assertDispatched('toast', title: '1 file moved.');

    expect(File::inFolder(null)->pluck('id')->all())->toBe([$first->id]);
});

test('tells that the folder files are dropped on no longer exists', function () {
    $file = File::factory()->create();

    filesPage()
        ->call('dropFiles', 999, [(string) $file->id])
        ->assertDispatched('toast', type: 'error', title: 'The folder no longer exists.')
        ->assertSet('moving', []);

    expect($file->folder())->toBeNull();
});
