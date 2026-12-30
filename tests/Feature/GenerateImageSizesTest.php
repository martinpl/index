<?php

use App\Actions\StoreFile;
use App\Entries\File;
use App\Facades\ImageSizes;
use App\Foundation\ImageSizes as ImageSizesRegistry;
use App\Jobs\GenerateImageSizes;
use App\Models\Setting;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Intervention\Gif\Builder;
use Intervention\Gif\Decoder;
use Intervention\Gif\Splitter;

use function Pest\Laravel\freezeTime;

/**
 * A JPEG image with the given EXIF orientation, as cameras store photos taken sideways.
 */
function jpegWithOrientation(int $width, int $height, int $orientation): UploadedFile
{
    $jpeg = UploadedFile::fake()->image('photo.jpg', $width, $height)->getContent();
    $tiff = "II\x2A\x00\x08\x00\x00\x00\x01\x00\x12\x01\x03\x00\x01\x00\x00\x00".pack('v', $orientation)."\x00\x00\x00\x00\x00\x00";
    $exif = "\xFF\xE1".pack('n', 2 + 6 + strlen($tiff))."Exif\x00\x00".$tiff;

    $path = tempnam(sys_get_temp_dir(), 'jpeg');
    file_put_contents($path, substr($jpeg, 0, 2).$exif.substr($jpeg, 2));

    return new UploadedFile($path, 'photo.jpg', test: true);
}

test('resizes uploaded images to the registered sizes beside them, keeping their format, and skipping the sizes they are not larger than', function () {
    Storage::fake('public');
    freezeTime();

    $file = app(StoreFile::class)(UploadedFile::fake()->image('beach.png', 1000, 800));

    $directory = 'files/'.now()->format('Y/m').'/sizes/beach.png';
    expect($file->recordedSizes())->toBe([
        'thumbnail' => ['signature' => '300x300-crop', 'path' => "$directory/thumbnail-300x300.png", 'width' => 300, 'height' => 300],
        'medium' => ['signature' => '768x768', 'path' => "$directory/medium-768x614.png", 'width' => 768, 'height' => 614],
        'large' => ['signature' => '1536x1536'],
    ]);
    expect(getimagesizefromstring(Storage::disk('public')->get("$directory/medium-768x614.png")))
        ->toMatchArray([0 => 768, 1 => 614, 'mime' => 'image/png']);
});

test('turns photos the way their EXIF orientation shows them', function () {
    Storage::fake('public');

    $file = app(StoreFile::class)(jpegWithOrientation(400, 200, 6));

    expect([$file->width(), $file->height()])->toBe([200, 400])
        ->and(getimagesizefromstring(Storage::disk('public')->get($file->recordedSizes()['thumbnail']['path'])))->toMatchArray([0 => 200, 1 => 300]);
});

test('resizes images again to the sizes that changed, deleting the images resized before', function () {
    Storage::fake('public');
    $file = app(StoreFile::class)(UploadedFile::fake()->image('beach.jpg', 1000, 800));
    $previous = $file->recordedSizes()['medium']['path'];
    ImageSizes::swap(new ImageSizesRegistry);
    ImageSizes::register('thumbnail', ['width' => 300, 'height' => 300, 'crop' => true], 'core');
    ImageSizes::register('medium', ['width' => 500], 'core');

    GenerateImageSizes::dispatch($file);

    $sizes = File::find($file->id)->recordedSizes();
    expect($sizes['thumbnail'])->toBe($file->recordedSizes()['thumbnail'])
        ->and($sizes['medium'])->toMatchArray(['signature' => '500x0', 'width' => 500, 'height' => 400]);
    Storage::disk('public')->assertMissing($previous);
    Storage::disk('public')->assertExists($sizes['medium']['path']);
});

test('records the sizes of images that cannot be decoded without resized images, not to try them again', function () {
    Storage::fake('public');
    $file = File::factory()->create();
    Storage::disk('public')->put($file->filePath(), 'not an image');

    GenerateImageSizes::dispatch($file);

    expect(File::find($file->id)->recordedSizes())->toBe([
        'thumbnail' => ['signature' => '300x300-crop'],
        'medium' => ['signature' => '768x768'],
        'large' => ['signature' => '1536x1536'],
    ])
        ->and(File::find($file->id)->missingSizes())->toBe([]);
});

test('resizes GIFs keeping their animation', function () {
    Storage::fake('public');
    $gif = Builder::canvas(1000, 800);
    foreach ([[255, 0, 0], [0, 0, 255]] as [$red, $green, $blue]) {
        $frame = imagecreate(1000, 800);
        imagecolorallocate($frame, $red, $green, $blue);
        ob_start();
        imagegif($frame);
        $gif->addFrame(ob_get_clean(), 0.5);
    }
    $path = tempnam(sys_get_temp_dir(), 'gif');
    file_put_contents($path, $gif->setLoops(0)->encode());

    $file = app(StoreFile::class)(new UploadedFile($path, 'dance.gif', test: true));

    $medium = Storage::disk('public')->get($file->recordedSizes()['medium']['path']);
    expect(getimagesizefromstring($medium))->toMatchArray([0 => 768, 1 => 614, 'mime' => 'image/gif'])
        ->and(Splitter::create(Decoder::decode($medium))->split()->frames())->toHaveCount(2);
});

test('deletes the resized images with the file', function () {
    Storage::fake('public');
    $file = app(StoreFile::class)(UploadedFile::fake()->image('beach.jpg', 1000, 800));
    $directory = $file->sizesDirectory();

    $file->delete();

    Storage::disk('public')->assertMissing($directory);
});

test('crops the cropped sizes again around the focus point of the image, keeping its other sizes', function () {
    Storage::fake('public');
    // Red on the left half, blue on the right one.
    $image = imagecreatetruecolor(1000, 500);
    imagefilledrectangle($image, 0, 0, 499, 499, imagecolorallocate($image, 255, 0, 0));
    imagefilledrectangle($image, 500, 0, 999, 499, imagecolorallocate($image, 0, 0, 255));
    $path = tempnam(sys_get_temp_dir(), 'png');
    imagepng($image, $path);
    $file = app(StoreFile::class)(new UploadedFile($path, 'flag.png', test: true));
    [$thumbnail, $medium] = [$file->recordedSizes()['thumbnail'], $file->recordedSizes()['medium']];

    $file->setFocus(0, 50);

    $sizes = File::find($file->id)->recordedSizes();
    expect($sizes['thumbnail'])->toBe(['signature' => '300x300-crop@0,50', 'path' => $file->sizesDirectory().'/thumbnail-300x300-0-50.png', 'width' => 300, 'height' => 300])
        ->and($sizes['medium'])->toBe($medium);
    $cropped = imagecreatefromstring(Storage::disk('public')->get($sizes['thumbnail']['path']));
    expect(imagecolorsforindex($cropped, imagecolorat($cropped, 250, 150)))->toMatchArray(['red' => 255, 'blue' => 0]);
    Storage::disk('public')->assertMissing($thumbnail['path']);
});

test('shrinks uploaded images larger than the maximum image size, turned the way they are shown', function () {
    Storage::fake('public');
    Setting::set('max_image_size', 1000, 'core');

    $file = app(StoreFile::class)(jpegWithOrientation(2000, 1200, 6));

    $contents = Storage::disk('public')->get($file->filePath());
    expect(getimagesizefromstring($contents))->toMatchArray([0 => 600, 1 => 1000, 'mime' => 'image/jpeg'])
        ->and([$file->width(), $file->height(), $file->fileSize()])->toBe([600, 1000, strlen($contents)])
        ->and($file->shrinkTo())->toBeNull()
        ->and($file->recordedSizes()['medium'])->toMatchArray(['width' => 461, 'height' => 768]);
});

test('shrinks images the browser sent all the sizes of', function () {
    Storage::fake('public');
    Setting::set('max_image_size', 1000, 'core');
    Queue::fake([GenerateImageSizes::class]);
    $file = app(StoreFile::class)(UploadedFile::fake()->image('beach.jpg', 2000, 1200));
    $file->recordSizes(ImageSizes::list()->map(fn (array $size): array => ['signature' => $size['signature']])->all());

    (new GenerateImageSizes($file))->handle();

    expect([$file->width(), $file->height()])->toBe([1000, 600])
        ->and($file->missingSizes())->toBe([]);
});

test('keeps images as uploaded when shrinking is off, and the ones added before it was turned on', function () {
    Storage::fake('public');
    Setting::set('shrink_images', false, 'core');
    Setting::set('max_image_size', 1000, 'core');
    $upload = UploadedFile::fake()->image('beach.jpg', 2000, 1200);
    $contents = $upload->getContent();

    $file = app(StoreFile::class)($upload);
    Setting::set('shrink_images', true, 'core');
    GenerateImageSizes::dispatch($file);

    expect(Storage::disk('public')->get($file->filePath()))->toBe($contents)
        ->and(File::find($file->id)->width())->toBe(2000);
});

test('keeps images that cannot be decoded as uploaded, not to try shrinking them again', function () {
    Storage::fake('public');
    $file = File::factory()->create();
    $file->setMeta('metadata', ['width' => 5000, 'height' => 4000, 'shrink_to' => 1000], 'core');
    Storage::disk('public')->put($file->filePath(), 'not an image');

    GenerateImageSizes::dispatch($file);

    $file = File::find($file->id);
    expect(Storage::disk('public')->get($file->filePath()))->toBe('not an image')
        ->and([$file->width(), $file->shrinkTo()])->toBe([5000, null]);
});
