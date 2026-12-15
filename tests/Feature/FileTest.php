<?php

use App\Actions\ReplaceFile;
use App\Actions\StoreFile;
use App\Entries\File;
use App\Enums\EntryStatus;
use App\Facades\Filter;
use App\Models\Entry;
use App\Models\Setting;
use App\Models\Site;
use App\Models\User;
use App\Terms\FileFolder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\artisan;
use function Pest\Laravel\assertDatabaseMissing;
use function Pest\Laravel\assertModelMissing;
use function Pest\Laravel\freezeTime;
use function Pest\Laravel\get;
use function Pest\Laravel\travelTo;

test('stores files in the file library by month under a URL-friendly version of their name, with their details as meta', function () {
    Storage::fake('public');
    travelTo(now()->setDate(2026, 11, 5));
    $user = User::factory()->create();

    $file = app(StoreFile::class)(UploadedFile::fake()->image('My Holiday Photo.jpg', 640, 480), ['alt' => 'Waves on a sandy beach', 'user_id' => $user->id]);

    expect($file->only(['type', 'status', 'slug', 'name', 'user_id', 'owner']))->toBe([
        'type' => 'file',
        'status' => EntryStatus::Internal->value,
        'slug' => 'my-holiday-photo',
        'name' => 'My Holiday Photo',
        'user_id' => $user->id,
        'owner' => 'core',
    ])
        ->and($file->filePath())->toBe('files/2026/11/my-holiday-photo.jpg')
        ->and($file->getMeta('mime_type'))->toBe('image/jpeg')
        ->and(Arr::except($file->getMeta('metadata'), 'sizes'))->toBe(['filesize' => Storage::disk('public')->size('files/2026/11/my-holiday-photo.jpg'), 'width' => 640, 'height' => 480])
        ->and($file->getMeta('alt'))->toBe('Waves on a sandy beach')
        ->and($file->url())->toBe(Storage::disk('public')->url('files/2026/11/my-holiday-photo.jpg'))
        ->and($file->isImage())->toBeTrue();
});

test('stores SVG images without what could run scripts, as images without sizes', function () {
    Storage::fake('public');
    $svg = '<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg" width="120" height="60" onload="alert(1)">'
        .'<script>alert(2)</script><a href="javascript:alert(3)"><rect width="120" height="60" onclick="alert(4)"/></a>'
        .'<foreignObject><iframe src="javascript:alert(5)"></iframe></foreignObject></svg>';

    $file = app(StoreFile::class)(UploadedFile::fake()->createWithContent('logo.svg', $svg));

    $stored = Storage::disk('public')->get($file->filePath());
    expect($stored)->toBe('<svg xmlns="http://www.w3.org/2000/svg" width="120" height="60"><a><rect width="120" height="60"/></a></svg>')
        ->and($file->fileName())->toBe('logo.svg')
        ->and($file->getMeta('metadata'))->toBe(['filesize' => strlen($stored), 'width' => 120, 'height' => 60])
        ->and($file->isImage())->toBeTrue()
        ->and($file->hasSizes())->toBeFalse()
        ->and($file->img()->toHtml())->toBe('<img src="'.$file->url().'" width="120" height="60" loading="lazy" decoding="async" alt="" />');
});

test('reads the dimensions of SVG images from their width and height, or the aspect ratio of their viewBox', function (string $attributes, ?array $dimensions) {
    Storage::fake('public');

    $file = app(StoreFile::class)(UploadedFile::fake()->createWithContent('icon.svg', "<svg xmlns=\"http://www.w3.org/2000/svg\" $attributes><path d=\"M0 0h1v1H0z\"/></svg>"));

    expect([$file->width(), $file->height()])->toBe($dimensions ?? [null, null]);
})->with([
    'width and height in pixels' => ['width="120px" height="60.4"', [120, 60]],
    'a viewBox' => ['viewBox="0 0 24 12"', [24, 12]],
    'a width and a viewBox' => ['width="48" viewBox="0,0,24,12"', [48, 24]],
    'a height and a viewBox' => ['height="48" viewBox="0 0 24 12"', [96, 48]],
    'a width in percents' => ['width="100%" height="50%"', null],
]);

test('refuses SVG images that are not valid', function () {
    Storage::fake('public');

    expect(fn () => app(StoreFile::class)(UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><rect></svg>')))
        ->toThrow(DomainException::class, 'The file [logo] is not a valid SVG image.');

    expect(File::count())->toBe(0)
        ->and(Storage::disk('public')->allFiles())->toBe([]);
});

test('suffixes the file name with the first free number when it is taken', function () {
    Storage::fake('public');
    freezeTime();
    $storeFile = app(StoreFile::class);

    $fileNames = collect(range(1, 3))->map(fn () => $storeFile(UploadedFile::fake()->image('photo.png'))->fileName());

    expect($fileNames->all())->toBe(['photo.png', 'photo-2.png', 'photo-3.png']);
});

test('stores files with the extension of their contents instead of the uploaded one', function () {
    Storage::fake('public');
    $image = UploadedFile::fake()->image('photo.jpg');
    $path = tempnam(sys_get_temp_dir(), 'file');
    file_put_contents($path, file_get_contents($image->getRealPath()));

    $file = app(StoreFile::class)(new UploadedFile($path, 'shell.php', test: true));

    expect($file->fileName())->toBe('shell.jpg')
        ->and($file->mimeType())->toBe('image/jpeg');
});

test('refuses files of types that may not be added to the file library', function () {
    Storage::fake('public');

    expect(fn () => app(StoreFile::class)(UploadedFile::fake()->create('page.html', 1, 'text/html')))
        ->toThrow(DomainException::class, 'Files of type [text/html] may not be added to the file library.');

    expect(File::count())->toBe(0)
        ->and(Storage::disk('public')->allFiles())->toBe([]);
});

test('plugins can allow more file types through the file.extensions filter', function () {
    Storage::fake('public');
    Filter::add('file.extensions', fn (array $extensions): array => [...$extensions, 'html']);

    $file = app(StoreFile::class)(UploadedFile::fake()->create('page.html', 1, 'text/html'));

    expect($file->fileName())->toBe('page.html');
});

test('replaces the file of an entry with the upload under a URL of its own, keeping its details, deleting the previous file and its resized images', function () {
    Storage::fake('public');
    travelTo(now()->setDate(2026, 11, 5));
    $folder = FileFolder::factory()->create();
    $file = app(StoreFile::class)(UploadedFile::fake()->image('beach.jpg', 1000, 800), ['alt' => 'Waves on a sandy beach', 'folder' => $folder]);
    $file->setFocus(30, 20);
    $previousSizes = $file->sizesDirectory();
    Storage::disk('public')->assertExists($previousSizes);

    travelTo(now()->setDate(2026, 12, 1));
    $replaced = app(ReplaceFile::class)($file, UploadedFile::fake()->image('beach.png', 640, 480));

    $file = File::find($file->id);
    expect($replaced->is($file))->toBeTrue()
        ->and($file->filePath())->toBe('files/2026/12/beach.png')
        ->and($file->mimeType())->toBe('image/png')
        ->and([$file->width(), $file->height()])->toBe([640, 480])
        ->and($file->only(['name', 'slug']))->toBe(['name' => 'beach', 'slug' => 'beach'])
        ->and($file->alt())->toBe('Waves on a sandy beach')
        ->and($file->focus())->toBe(['x' => 30, 'y' => 20])
        ->and($file->folder()->is($folder))->toBeTrue()
        ->and($file->missingSizes())->toBe([])
        ->and(collect($file->recordedSizes())->pluck('path')->filter()->all())->each->toStartWith($file->sizesDirectory().'/');
    Storage::disk('public')->assertMissing(['files/2026/11/beach.jpg', $previousSizes]);
    Storage::disk('public')->assertExists($file->filePath());
});

test('refuses replacing a file with one of another type', function () {
    Storage::fake('public');
    $file = app(StoreFile::class)(UploadedFile::fake()->image('beach.jpg'));
    $path = $file->filePath();

    expect(fn () => app(ReplaceFile::class)($file, UploadedFile::fake()->create('menu.pdf', 10, 'application/pdf')))
        ->toThrow(DomainException::class, 'Files of type [application/pdf] may not replace files of type [image/jpeg].');

    expect(File::find($file->id)->filePath())->toBe($path)
        ->and(Storage::disk('public')->allFiles())->not->toContain(fn (string $stored) => str_ends_with($stored, '.pdf'));
});

test('deletes files permanently with their meta and file instead of trashing them', function () {
    Storage::fake('public');
    $file = app(StoreFile::class)(UploadedFile::fake()->image('photo.jpg'));
    $path = $file->filePath();

    $file->delete();

    assertModelMissing($file);
    assertDatabaseMissing('entry_meta', ['entry_id' => $file->id]);
    Storage::disk('public')->assertMissing($path);
});

test('entry:delete deletes files permanently', function () {
    Storage::fake('public');
    $file = app(StoreFile::class)(UploadedFile::fake()->image('photo.jpg'));
    $path = $file->filePath();

    artisan('entry:delete', ['entry' => $file->id])
        ->expectsOutput("Deleted entry [$file->id].")
        ->assertSuccessful();

    assertModelMissing($file);
    Storage::disk('public')->assertMissing($path);
});

test('groups files into types by their MIME type', function (string $mimeType, string $type) {
    $file = File::factory()->meta(['mime_type' => $mimeType])->create();
    File::factory()->meta(['mime_type' => $type === 'image' ? 'video/mp4' : 'image/png'])->create();

    expect($file->fileType())->toBe($type)
        ->and(File::ofType($type)->sole()->is($file))->toBeTrue();
})->with([
    ['image/webp', 'image'],
    ['video/mp4', 'video'],
    ['audio/mpeg', 'audio'],
    ['application/zip', 'archive'],
    ['application/pdf', 'document'],
]);

test('files are internal entries, left out of the published entries and not served as pages', function () {
    Setting::set('active_theme', 'howdy', 'core');
    $file = File::factory()->create(['slug' => 'beach']);

    expect(Entry::count())->toBe(0)
        ->and(File::sole()->is($file))->toBeTrue();
    get('/files/beach')->assertNotFound();
});

test('the entry pages of files are the file library, showing the dropzone at its create URL and editing the file at its edit URL', function () {
    actingAs(tap(User::factory()->create())->grantAbilities(['entries.file.manage']));
    $file = File::factory()->create(['name' => 'Beach']);

    get(route('dashboard.entries', 'file'))
        ->assertOk()
        ->assertSeeLivewire('pages::dashboard.files')
        ->assertDontSeeLivewire('pages::dashboard.entries')
        ->assertSee(['Files', 'Add File'])
        ->assertSeeHtml('x-data="{ open: false }"');
    get(route('dashboard.entries.create', 'file'))
        ->assertOk()
        ->assertSeeLivewire('pages::dashboard.files')
        ->assertSeeHtml('x-data="{ open: true }"');
    get(route('dashboard.entries.edit', ['type' => 'file', 'entry' => $file->id]))
        ->assertOk()
        ->assertSee(['Edit File', $file->url()]);
    get(route('dashboard.entries.edit', ['type' => 'file', 'entry' => 999]))->assertNotFound();
    get(route('dashboard.home'))->assertSeeInOrder(['Files', route('dashboard.entries', 'file')]);
});

test('stores the files of other sites in their own directory, deleting it with the site', function () {
    Storage::fake('public');
    freezeTime();
    $site = Site::create(['domain' => 'blog.example.com'])->makeCurrent();

    $file = app(StoreFile::class)(UploadedFile::fake()->image('photo.jpg'));

    expect($file->filePath())->toBe("sites/{$site->id}/files/".now()->format('Y/m').'/photo.jpg');

    Site::find(1)->makeCurrent();
    $site->delete();

    Storage::disk('public')->assertMissing($site->filesDirectory());
});
