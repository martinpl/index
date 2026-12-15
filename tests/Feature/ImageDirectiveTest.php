<?php

use App\Actions\StoreFile;
use App\Entries\File;
use App\Facades\ImageSizes;
use App\Jobs\GenerateImageSizes;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

test('renders the image resized to the size with the srcset of its sizes of the same aspect ratio', function () {
    Storage::fake('public');
    $file = app(StoreFile::class)(UploadedFile::fake()->image('beach.jpg', 1600, 1200), ['alt' => 'A sandy beach']);
    [$medium, $large] = [Storage::disk('public')->url($file->recordedSizes()['medium']['path']), Storage::disk('public')->url($file->recordedSizes()['large']['path'])];

    $html = Blade::render("@image(\$file, 'medium')", ['file' => $file]);

    expect($html)->toBe(
        "<img src=\"$medium\" srcset=\"$medium 768w, $large 1536w, {$file->url()} 1600w\" sizes=\"(max-width: 768px) 100vw, 768px\""
        .' width="768" height="576" loading="lazy" decoding="async" alt="A sandy beach" />'
    );
});

test('renders the large size by default, without the sizes when told not to render the srcset', function () {
    Storage::fake('public');
    $file = app(StoreFile::class)(UploadedFile::fake()->image('beach.jpg', 1600, 1200));

    $html = Blade::render("@image(\$file, attributes: ['srcset' => false])", ['file' => $file]);

    expect($html)->toBe('<img src="'.Storage::disk('public')->url($file->recordedSizes()['large']['path']).'" width="1536" height="1152" loading="lazy" decoding="async" alt="" />');
});

test('renders cropped sizes without a srcset when no other size has their aspect ratio', function () {
    Storage::fake('public');
    $file = app(StoreFile::class)(UploadedFile::fake()->image('beach.jpg', 1600, 1200));

    $html = Blade::render("@image(\$file, 'thumbnail')", ['file' => $file]);

    expect($html)->toBe('<img src="'.Storage::disk('public')->url($file->recordedSizes()['thumbnail']['path']).'" width="300" height="300" loading="lazy" decoding="async" alt="" />');
});

test('replaces the attributes of the image with the given ones, escaping them', function () {
    Storage::fake('public');
    $file = app(StoreFile::class)(UploadedFile::fake()->image('beach.jpg', 200, 100), ['alt' => 'A sandy beach']);

    $html = Blade::render("@image(\$file->id, 'full', ['alt' => '\"><script>', 'class' => 'rounded', 'loading' => 'eager', 'decoding' => false, 'hidden' => true])", ['file' => $file]);

    expect($html)->toBe('<img src="'.$file->url().'" width="200" height="100" loading="eager" alt="&quot;&gt;&lt;script&gt;" class="rounded" hidden />');
});

test('renders the original image until it is resized in the background to a size registered after it was added', function () {
    Storage::fake('public');
    $file = app(StoreFile::class)(UploadedFile::fake()->image('beach.jpg', 1600, 1200));
    ImageSizes::register('card', ['width' => 400, 'height' => 300, 'crop' => true], 'themes/howdy');
    Queue::fake([GenerateImageSizes::class]);

    $html = Blade::render("@image(\$file, 'card')", ['file' => $file]);

    expect($html)->toContain('src="'.$file->url().'"');
    Queue::assertPushed(GenerateImageSizes::class, fn (GenerateImageSizes $job): bool => $job->file->is($file));
});

test('renders nothing for files that are not images, deleted files, and no file', function (File|int|null $file) {
    expect(Blade::render('@image($file)', ['file' => $file]))->toBe('');
})->with([
    'a document' => fn () => File::factory()->document()->create(),
    'the ID of a document' => fn () => File::factory()->document()->create()->id,
    'the ID of a deleted file' => fn () => 999,
    'no file' => fn () => null,
]);

test('positions images covering their box on the focus point, within the area kept by cropped sizes', function () {
    Storage::fake('public');
    $file = app(StoreFile::class)(UploadedFile::fake()->image('beach.jpg', 1600, 1200));
    $file->setFocus(25, 50);

    expect(Blade::render("@image(\$file, 'medium')", ['file' => $file]))->toContain('style="object-position: 25% 50%"')
        ->and(Blade::render("@image(\$file, 'thumbnail')", ['file' => $file]))->toContain('style="object-position: 33.3% 50%"');
});
