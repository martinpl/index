<?php

namespace App\Foundation;

use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * The sizes images of the file library are resized to, like a cropped `thumbnail` or a `large` one, keyed by their slug.
 * The original image is the `full` size, so `full` cannot be registered.
 */
class ImageSizes
{
    /**
     * @var array<string, array{key: string, name: string, width: int|null, height: int|null, crop: bool, signature: string, owner: string}>
     */
    protected array $sizes = [];

    /**
     * Register a size images are scaled down to fit in, or cropped to when `crop` is true, which needs both a `width` and a `height`.
     * A size without a `width` or a `height` fits images in the other dimension only.
     *
     * @param  array{name?: string, width?: int|null, height?: int|null, crop?: bool}  $config
     * @param  string  $owner  Same format as the data owner column, e.g. `core` or `themes/howdy`.
     */
    public function register(string $key, array $config, string $owner): void
    {
        if ($key === 'full') {
            throw new InvalidArgumentException('Image size [full] is the original image and cannot be registered.');
        }

        if ($existing = $this->get($key)) {
            throw new DomainException("Image size [$key] is already registered by [{$existing['owner']}].");
        }

        $width = $config['width'] ?? null;
        $height = $config['height'] ?? null;
        $crop = $config['crop'] ?? false;

        if ($width === null && $height === null) {
            throw new InvalidArgumentException("Image size [$key] needs a width or a height.");
        }

        if ($width !== null && $width < 1) {
            throw new InvalidArgumentException("Image size [$key] needs a positive width and height.");
        }

        if ($height !== null && $height < 1) {
            throw new InvalidArgumentException("Image size [$key] needs a positive width and height.");
        }

        if ($crop && ($width === null || $height === null)) {
            throw new InvalidArgumentException("Image size [$key] needs both a width and a height to be cropped.");
        }

        $this->sizes[$key] = [
            'key' => $key,
            'name' => $config['name'] ?? Str::headline($key),
            'width' => $width,
            'height' => $height,
            'crop' => $crop,
            // Tells the images resized to the size before it changed, like `300x300-crop` or `768x0`.
            'signature' => ($width ?? 0).'x'.($height ?? 0).($crop ? '-crop' : ''),
            'owner' => $owner,
        ];
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->sizes);
    }

    /**
     * @return array{key: string, name: string, width: int|null, height: int|null, crop: bool, signature: string, owner: string}|null
     */
    public function get(string $key): ?array
    {
        return $this->sizes[$key] ?? null;
    }

    /**
     * The sizes in the order they were registered.
     *
     * @return Collection<string, array{key: string, name: string, width: int|null, height: int|null, crop: bool, signature: string, owner: string}>
     */
    public function list(): Collection
    {
        return collect($this->sizes);
    }

    /**
     * The dimensions an image of the given dimensions is resized to for the size, scaled down to fit in it, or to cover it for cropped sizes,
     * or null when the image is not larger than the size, as images are never scaled up.
     *
     * @return array{width: int<1, max>, height: int<1, max>}|null
     */
    public function resize(string $key, int $width, int $height): ?array
    {
        $size = $this->get($key);

        if (! $size || $width < 1 || $height < 1) {
            return null;
        }

        if ($size['crop']) {
            // Images smaller than the size in one dimension keep it, only cropped in the other.
            $targetWidth = max(1, min($size['width'] ?? $width, $width));
            $targetHeight = max(1, min($size['height'] ?? $height, $height));
        } else {
            $scale = min(($size['width'] ?? INF) / $width, ($size['height'] ?? INF) / $height, 1);
            $targetWidth = max(1, (int) round($width * $scale));
            $targetHeight = max(1, (int) round($height * $scale));
        }

        if ($targetWidth === $width && $targetHeight === $height) {
            return null;
        }

        return ['width' => $targetWidth, 'height' => $targetHeight];
    }

    /**
     * The area of an image of the given dimensions that a cropped size keeps, the largest one of the size's aspect ratio that fits in the
     * image, centred on the given focus point as far as the image allows, or null when the size is not cropped or the image is not resized.
     *
     * @param  array{x: float|int, y: float|int}  $focus  The point of the image to keep in view, in percents of its width and height.
     * @return array{x: int, y: int, width: int<1, max>, height: int<1, max>}|null
     */
    public function cropArea(string $key, int $width, int $height, array $focus = ['x' => 50, 'y' => 50]): ?array
    {
        $size = $this->get($key);

        if (! $size || ! $size['crop'] || ! $resize = $this->resize($key, $width, $height)) {
            return null;
        }

        $scale = max($resize['width'] / $width, $resize['height'] / $height);
        $areaWidth = max(1, min($width, (int) round($resize['width'] / $scale)));
        $areaHeight = max(1, min($height, (int) round($resize['height'] / $scale)));

        return [
            'x' => (int) round(min(max($width * $focus['x'] / 100 - $areaWidth / 2, 0), $width - $areaWidth)),
            'y' => (int) round(min(max($height * $focus['y'] / 100 - $areaHeight / 2, 0), $height - $areaHeight)),
            'width' => $areaWidth,
            'height' => $areaHeight,
        ];
    }
}
