<?php

use App\Actions\StoreFile;
use App\Entries\File;
use App\Jobs\GenerateImageSizes;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\freezeTime;

beforeEach(function () {
    actingAs(tap(User::factory()->create())->grantAbilities(['entries.file.manage']));
});

test('stores the sizes resized in the browser, resizing the image on the server two minutes later only to the ones still missing', function () {
    Storage::fake('public');
    freezeTime();
    Queue::fake([GenerateImageSizes::class]);
    $upload = UploadedFile::fake()->image('beach.jpg', 1600, 1200);
    $key = 'beach.jpg|'.$upload->getSize();

    $page = Livewire::test('pages::dashboard.files')->set('uploads', [$upload]);

    $file = File::sole();
    $page->assertSet('resizing', [$key => $file->id]);
    Queue::assertPushed(GenerateImageSizes::class, fn (GenerateImageSizes $job): bool => $job->file->is($file) && $job->delay == now()->addMinutes(2));

    $page->set('resized', [UploadedFile::fake()->image('thumbnail.jpg', 300, 300), UploadedFile::fake()->image('medium.jpg', 768, 576)])
        ->call('storeSizes', $key, ['x' => 50, 'y' => 50])
        ->assertSet('resizing', [])
        ->assertSet('resized', []);

    expect($file->recordedSizes())->toHaveKeys(['thumbnail', 'medium'])
        ->and($file->missingSizes())->toBe(['large']);
    Storage::disk('public')->assertExists($file->recordedSizes()['medium']['path']);
});

test('resizes the images the browser cannot on the server right away', function () {
    Storage::fake('public');
    Queue::fake([GenerateImageSizes::class]);

    Livewire::test('pages::dashboard.files')
        ->set('uploads', [UploadedFile::fake()->image('dance.gif', 1600, 1200)])
        ->assertSet('resizing', []);

    Queue::assertPushed(GenerateImageSizes::class, fn (GenerateImageSizes $job): bool => $job->delay === null);
});

test('ignores resized images sent for images it did not store', function () {
    Storage::fake('public');
    Queue::fake([GenerateImageSizes::class]);
    $file = File::factory()->create();

    Livewire::test('pages::dashboard.files')
        ->set('resized', [UploadedFile::fake()->image('thumbnail.jpg', 300, 300)])
        ->call('storeSizes', 'beach.jpg|'.$file->id, ['x' => 50, 'y' => 50])
        ->assertSet('resized', []);

    expect($file->recordedSizes())->toBe([])
        ->and(Storage::disk('public')->allFiles())->toBe([]);
});

test('crops the image again around its focus point in the browser, cropping it on the server two minutes later when it does not', function () {
    Storage::fake('public');
    freezeTime();
    $file = app(StoreFile::class)(UploadedFile::fake()->image('beach.jpg', 1600, 1200));
    Queue::fake([GenerateImageSizes::class]);
    $key = "focus|$file->id";

    $page = Livewire::test('pages::dashboard.files')
        ->call('runAction', 'edit', $file->id)
        ->set('focus', ['x' => 20, 'y' => 50])
        ->call('save')
        ->assertDispatched('crop-image', key: $key, url: $file->url(), type: 'image/jpeg', focus: ['x' => 20, 'y' => 50])
        ->assertSet('resizing', [$key => $file->id]);
    Queue::assertPushed(GenerateImageSizes::class, fn (GenerateImageSizes $job): bool => $job->delay == now()->addMinutes(2));

    $page->set('resized', [UploadedFile::fake()->image('thumbnail.jpg', 300, 300)])
        ->call('storeSizes', $key, ['x' => 20, 'y' => 50]);

    expect($file->recordedSizes()['thumbnail'])->toMatchArray(['signature' => '300x300-crop@20,50', 'path' => $file->sizesDirectory().'/thumbnail-300x300-20-50.jpg'])
        ->and($file->missingSizes())->toBe([]);
});
