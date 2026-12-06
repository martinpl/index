<?php

use App\Actions\StoreFile;
use App\Entries\File;
use App\Enums\EntryStatus;
use App\Models\Entry;
use App\Models\Setting;
use App\Models\User;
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
        ->assertSet('editing', $file->id)
        ->assertSet('values', ['name' => 'IMG_0001', 'alt' => null])
        ->assertSee($file->url())
        ->set('values.name', '')
        ->call('save')
        ->assertHasErrors(['values.name' => 'required'])
        ->set('values.name', 'Beach')
        ->set('values.alt', 'Waves on a sandy beach')
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('toast', title: 'File updated.')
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
        ->assertSet('values', ['name' => $file->name])
        ->set('values.alt', 'Ignored')
        ->set('values.name', 'Price list')
        ->call('save')
        ->assertHasNoErrors();

    assertDatabaseHas('entries', ['id' => $file->id, 'name' => 'Price list']);
    expect($file->hasMeta('alt'))->toBeFalse();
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
    Setting::set('site_logo', $file->id, 'core');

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
    Setting::set('site_logo', $logo->id, 'core');

    filesPage()
        ->assertSeeText('Not used')
        ->set('tab', 'unused')
        ->assertSee('Leftover')
        ->assertDontSee('Logo');
});

test('warns that a used file disappears from where it is used when it is deleted', function () {
    $file = File::factory()->create();
    Setting::set('site_logo', $file->id, 'core');

    filesPage()->assertSee('This file is used in 1 place, where it will disappear. Are you sure you want to permanently delete it?');
});
