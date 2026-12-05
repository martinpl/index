<?php

use App\Foundation\ImageSizes;

test('scales images down to fit in sizes, or to cover cropped sizes, without scaling them up', function (array $size, array $image, ?array $expected) {
    $sizes = new ImageSizes;
    $sizes->register('size', $size, 'core');

    expect($sizes->resize('size', ...$image))->toBe($expected);
})->with([
    'landscape image fit in a box' => [['width' => 768, 'height' => 768], [1600, 1200], ['width' => 768, 'height' => 576]],
    'portrait image fit in a width' => [['width' => 500], [1000, 2000], ['width' => 500, 'height' => 1000]],
    'image smaller than the size' => [['width' => 768, 'height' => 768], [640, 480], null],
    'image cropped to a square' => [['width' => 300, 'height' => 300, 'crop' => true], [1200, 800], ['width' => 300, 'height' => 300]],
    'image narrower than the cropped size' => [['width' => 300, 'height' => 300, 'crop' => true], [200, 400], ['width' => 200, 'height' => 300]],
    'image of the cropped size' => [['width' => 300, 'height' => 300, 'crop' => true], [300, 300], null],
]);

test('refuses image sizes that cannot be resized to', function (string $key, array $config, string $message) {
    $sizes = new ImageSizes;
    $sizes->register('card', ['width' => 400], 'themes/howdy');

    expect(fn () => $sizes->register($key, $config, 'plugins/gallery'))->toThrow(Exception::class, $message);
})->with([
    'the original image' => ['full', ['width' => 400], 'Image size [full] is the original image and cannot be registered.'],
    'no dimensions' => ['banner', ['crop' => false], 'Image size [banner] needs a width or a height.'],
    'a negative dimension' => ['banner', ['width' => 400, 'height' => -1], 'Image size [banner] needs a positive width and height.'],
    'cropped with one dimension' => ['banner', ['width' => 400, 'crop' => true], 'Image size [banner] needs both a width and a height to be cropped.'],
    'already registered' => ['card', ['width' => 600], 'Image size [card] is already registered by [themes/howdy].'],
]);

test('crops the largest area of the size\'s aspect ratio around the focus point, as far as the image allows', function (array $focus, ?array $expected) {
    $sizes = new ImageSizes;
    $sizes->register('square', ['width' => 300, 'height' => 300, 'crop' => true], 'core');
    $sizes->register('medium', ['width' => 768, 'height' => 768], 'core');

    expect($sizes->cropArea('square', 1200, 800, $focus))->toBe($expected)
        ->and($sizes->cropArea('medium', 1200, 800, $focus))->toBeNull();
})->with([
    'centre' => [['x' => 50, 'y' => 50], ['x' => 200, 'y' => 0, 'width' => 800, 'height' => 800]],
    'right of the centre' => [['x' => 60, 'y' => 50], ['x' => 320, 'y' => 0, 'width' => 800, 'height' => 800]],
    'near the left edge' => [['x' => 10, 'y' => 90], ['x' => 0, 'y' => 0, 'width' => 800, 'height' => 800]],
    'near the right edge' => [['x' => 90, 'y' => 10], ['x' => 400, 'y' => 0, 'width' => 800, 'height' => 800]],
]);
