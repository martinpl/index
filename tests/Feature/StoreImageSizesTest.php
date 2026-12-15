<?php

use App\Actions\StoreImageSizes;
use App\Entries\File;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * A JPEG image of 1600x1200 pixels, not resized yet, as when its resizing is left to the browser.
 */
function imageToResize(): File
{
    return File::factory()->meta(['metadata' => ['width' => 1600, 'height' => 1200]])->create();
}

test('stores the resized images of the sizes the image is missing beside it, recording the sizes it is not larger than', function () {
    Storage::fake('public');
    $file = File::factory()->meta(['metadata' => ['width' => 1000, 'height' => 800]])->create();

    $stored = app(StoreImageSizes::class)($file, ['thumbnail' => UploadedFile::fake()->image('thumbnail.jpg', 300, 300), 'medium' => UploadedFile::fake()->image('medium.jpg', 768, 614)]);

    expect($stored)->toBe(['thumbnail', 'medium', 'large'])
        ->and($file->recordedSizes())->toBe([
            'thumbnail' => ['signature' => '300x300-crop', 'path' => $file->sizesDirectory().'/thumbnail-300x300.jpg', 'width' => 300, 'height' => 300],
            'medium' => ['signature' => '768x768', 'path' => $file->sizesDirectory().'/medium-768x614.jpg', 'width' => 768, 'height' => 614],
            'large' => ['signature' => '1536x1536'],
        ]);
    Storage::disk('public')->assertExists($file->recordedSizes()['medium']['path']);
});

test('leaves the sizes of resized images that do not match the image to the server', function (UploadedFile $image) {
    Storage::fake('public');
    $file = imageToResize();

    $stored = app(StoreImageSizes::class)($file, ['medium' => $image]);

    expect($stored)->toBe([])
        ->and($file->missingSizes())->toBe(['thumbnail', 'medium', 'large'])
        ->and(Storage::disk('public')->allFiles())->toBe([]);
})->with([
    'other dimensions' => fn () => UploadedFile::fake()->image('medium.jpg', 768, 500),
    'another format' => fn () => UploadedFile::fake()->image('medium.png', 768, 576),
    'not an image' => fn () => UploadedFile::fake()->createWithContent('medium.jpg', '<script>alert(1)</script>'),
]);

test('accepts resized images a pixel off the dimensions the server resizes to, for the rounding of browsers', function () {
    Storage::fake('public');
    $file = imageToResize();

    app(StoreImageSizes::class)($file, ['medium' => UploadedFile::fake()->image('medium.jpg', 767, 577)]);

    expect($file->recordedSizes()['medium'])->toMatchArray(['width' => 767, 'height' => 577]);
});

test('does not replace the sizes the image was already resized to', function () {
    Storage::fake('public');
    $file = imageToResize();
    $file->recordSizes(['medium' => ['signature' => '768x768', 'path' => 'files/sizes/medium.jpg', 'width' => 768, 'height' => 576]]);

    $stored = app(StoreImageSizes::class)($file, ['medium' => UploadedFile::fake()->image('medium.jpg', 768, 576)]);

    expect($stored)->toBe([])
        ->and($file->recordedSizes()['medium']['path'])->toBe('files/sizes/medium.jpg');
});

test('leaves the cropped sizes cropped around another focus point than the image\'s to the server', function () {
    Storage::fake('public');
    $file = File::factory()->meta(['metadata' => ['width' => 1600, 'height' => 1200], 'focus' => ['x' => 20, 'y' => 50]])->create();

    $stored = app(StoreImageSizes::class)($file, ['thumbnail' => UploadedFile::fake()->image('thumbnail.jpg', 300, 300), 'medium' => UploadedFile::fake()->image('medium.jpg', 768, 576)], ['x' => 50, 'y' => 50]);

    expect($stored)->toBe(['medium'])
        ->and($file->missingSizes())->toBe(['thumbnail', 'large']);
});
