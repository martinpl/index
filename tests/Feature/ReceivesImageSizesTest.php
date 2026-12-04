<?php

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
        ->call('storeSizes', $key)
        ->assertSet('resizing', [])
        ->assertSet('resized', []);

    expect($file->sizes())->toHaveKeys(['thumbnail', 'medium'])
        ->and($file->missingSizes())->toBe(['large']);
    Storage::disk('public')->assertExists($file->sizes()['medium']['path']);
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
        ->call('storeSizes', 'beach.jpg|'.$file->id)
        ->assertSet('resized', []);

    expect($file->sizes())->toBe([])
        ->and(Storage::disk('public')->allFiles())->toBe([]);
});
