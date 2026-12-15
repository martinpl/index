<?php

use App\Actions\StoreFile;
use App\Entries\File;
use App\Models\Term;
use App\Models\User;
use App\Terms\FileFolder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;

function actingAsFileManager(): User
{
    return Sanctum::actingAs(tap(User::factory()->create())->grantAbilities(['entries.file.manage']));
}

test('lists files with their details to users who may manage them', function () {
    $file = File::factory()->create();

    Sanctum::actingAs(User::factory()->create());

    getJson(route('api.entries.index', File::$type))->assertNotFound();

    actingAsFileManager();

    getJson(route('api.entries.show', [File::$type, $file]))
        ->assertOk()
        ->assertJsonPath('data.url', $file->url())
        ->assertJsonPath('data.mime_type', 'image/jpeg')
        ->assertJsonPath('data.file_type', 'image')
        ->assertJsonPath('data.file_size', $file->fileSize())
        ->assertJsonPath('data.width', 1200)
        ->assertJsonPath('data.height', 800)
        ->assertJsonPath('data.content', $file->img()->toHtml());
});

test('gives images their img tag as content, or their sizes when asked for, and other files no content', function () {
    Storage::fake('public');
    actingAsFileManager();
    $image = app(StoreFile::class)(UploadedFile::fake()->image('beach.jpg', 1600, 1200));
    $document = File::factory()->document()->create();
    $medium = ['url' => Storage::disk('public')->url($image->recordedSizes()['medium']['path']), 'width' => 768, 'height' => 576];

    $html = getJson(route('api.entries.show', [File::$type, $image]))->assertJsonPath('data.content', $image->img()->toHtml())->json('data.content');

    expect($html)->toContain('srcset="'.$medium['url'].' 768w');

    getJson(route('api.entries.show', [File::$type, $image, 'content' => 'structure']))->assertJsonPath('data.content.medium', $medium);
    getJson(route('api.entries.show', [File::$type, $document]))->assertJsonPath('data.content', null);
});

test('requires the ability to manage files to add or update them', function () {
    $file = File::factory()->create();

    Sanctum::actingAs(tap(User::factory()->create())->grantAbilities(['entries.manage']));

    postJson(route('api.entries.store', File::$type), ['file' => UploadedFile::fake()->image('beach.jpg')])->assertForbidden();
    patchJson(route('api.entries.update', [File::$type, $file]), ['name' => 'Beach'])->assertForbidden();

    expect(File::count())->toBe(1);
});

test('adds the uploaded file in the folder, authored by the user of the token', function () {
    Storage::fake('public');
    $user = actingAsFileManager();
    $folder = FileFolder::factory()->create();

    $response = postJson(route('api.entries.store', File::$type), [
        'file' => UploadedFile::fake()->image('beach.jpg', 640, 480),
        'name' => 'Sunny beach',
        'alt' => 'Waves on the sand.',
        'folder' => $folder->id,
    ])
        ->assertCreated()
        ->assertJsonPath('data.name', 'Sunny beach')
        ->assertJsonPath('data.alt', 'Waves on the sand.')
        ->assertJsonPath('data.width', 640)
        ->assertJsonPath('data.terms.0.id', $folder->id);

    $file = File::findOrFail($response->json('data.id'));

    expect($file->user_id)->toBe($user->id)
        ->and($file->folder()->is($folder))->toBeTrue();
    Storage::disk('public')->assertExists($file->filePath());
});

test('validates uploads like the file library', function () {
    actingAsFileManager();
    $category = Term::factory()->create(['type' => 'category']);

    postJson(route('api.entries.store', File::$type), ['folder' => $category->id])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['file' => 'required', 'folder' => 'invalid']);

    postJson(route('api.entries.store', File::$type), ['file' => UploadedFile::fake()->create('run.exe', 10, 'application/x-msdownload')])
        ->assertJsonValidationErrors(['file' => 'must be a file of type']);

    expect(File::count())->toBe(0);
});

test('updates only the given details of a file', function () {
    actingAsFileManager();
    $folder = FileFolder::factory()->create();
    $file = File::factory()->in($folder)->create(['name' => 'Beach']);
    $file->setMeta('alt', 'Waves.', 'core');

    patchJson(route('api.entries.update', [File::$type, $file]), ['alt' => 'Sand.'])
        ->assertOk()
        ->assertJsonPath('data.name', 'Beach')
        ->assertJsonPath('data.alt', 'Sand.')
        ->assertJsonPath('data.terms.0.id', $folder->id);

    patchJson(route('api.entries.update', [File::$type, $file]), ['name' => 'Sunny beach', 'folder' => null])
        ->assertOk()
        ->assertJsonPath('data.terms', []);

    expect($file->fresh())->name->toBe('Sunny beach')->alt()->toBe('Sand.')->folder()->toBeNull();
});

test('replaces the file with an upload, keeping its details', function () {
    Storage::fake('public');
    actingAsFileManager();
    $folder = FileFolder::factory()->create();
    $file = File::factory()->in($folder)->create(['name' => 'Beach']);
    $file->setMeta('alt', 'Waves.', 'core');
    $previousPath = $file->filePath();
    Storage::disk('public')->put($previousPath, 'previous');

    patchJson(route('api.entries.update', [File::$type, $file]), ['file' => UploadedFile::fake()->image('sunset.png', 300, 200)])
        ->assertOk()
        ->assertJsonPath('data.id', $file->id)
        ->assertJsonPath('data.name', 'Beach')
        ->assertJsonPath('data.alt', 'Waves.')
        ->assertJsonPath('data.mime_type', 'image/png')
        ->assertJsonPath('data.width', 300)
        ->assertJsonPath('data.terms.0.id', $folder->id);

    $file->refresh();

    expect($file->filePath())->not->toBe($previousPath);
    Storage::disk('public')->assertExists($file->filePath());
    Storage::disk('public')->assertMissing($previousPath);
});

test('replaces a file only with an upload of its type, and describes only images', function () {
    Storage::fake('public');
    actingAsFileManager();
    $document = File::factory()->document()->create(['name' => 'Menu']);
    $path = $document->filePath();

    patchJson(route('api.entries.update', [File::$type, $document]), ['file' => UploadedFile::fake()->image('beach.jpg'), 'name' => 'Beach'])
        ->assertJsonValidationErrors(['file' => 'may not replace files of type [application/pdf]']);
    patchJson(route('api.entries.update', [File::$type, $document]), ['alt' => 'Waves.'])
        ->assertJsonValidationErrors(['alt' => 'must be missing']);

    expect($document->fresh())->filePath()->toBe($path)->name->toBe('Menu');
});

test('deletes a file permanently, like the file library', function () {
    actingAsFileManager();
    $file = File::factory()->create();

    deleteJson(route('api.entries.destroy', [File::$type, $file]))->assertNoContent();

    expect(File::find($file->id))->toBeNull();
});
