<?php

namespace App\Jobs;

use App\Entries\File;
use App\Facades\ImageSizes;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Image\ImageException;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;
use Illuminate\Queue\Attributes\UniqueFor;
use Illuminate\Support\Facades\Image;
use Illuminate\Support\Facades\Storage;

/**
 * Resize an image of the file library to the registered sizes it was not resized to yet, or since they changed, recording them in its `metadata`.
 * Sizes the image is not larger than, and the sizes it could not be resized to, like when it cannot be decoded, are recorded without
 * an image, so they are not tried again.
 */
#[DeleteWhenMissingModels]
#[UniqueFor(3600)]
class GenerateImageSizes implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    /**
     * The quality resized images are encoded with, from 1 to 100.
     */
    const QUALITY = 82;

    public function __construct(public File $file) {}

    public function uniqueId(): int
    {
        return $this->file->id;
    }

    public function handle(): void
    {
        $path = $this->file->filePath();
        $width = $this->file->width();
        $height = $this->file->height();
        $missing = ImageSizes::list()->only($this->file->missingSizes());

        if (! $path || ! $width || ! $height || $missing->isEmpty()) {
            return;
        }

        $disk = Storage::disk(File::DISK);
        $original = Image::fromStorage($path, File::DISK)->orient()->quality(self::QUALITY);
        $extension = pathinfo($path, PATHINFO_EXTENSION);
        $sizes = $this->file->sizes();

        foreach ($missing as $key => $size) {
            $previous = $sizes[$key]['path'] ?? null;
            $sizes[$key] = ['signature' => $size['signature']];

            if ($resize = ImageSizes::resize($key, $width, $height)) {
                try {
                    $resized = $size['crop']
                        ? $original->cover($resize['width'], $resize['height'])
                        : $original->scale($resize['width'], $resize['height']);

                    [$resizedWidth, $resizedHeight] = $resized->dimensions();
                    $resizedPath = $this->file->sizesDirectory()."/$key-{$resizedWidth}x{$resizedHeight}.$extension";
                    $disk->put($resizedPath, $resized->toBytes());

                    $sizes[$key] += ['path' => $resizedPath, 'width' => $resizedWidth, 'height' => $resizedHeight];
                } catch (ImageException) {
                    // Recorded without an image, as the image cannot be resized.
                }
            }

            if ($previous && $previous !== ($sizes[$key]['path'] ?? null)) {
                $disk->delete($previous);
            }
        }

        $this->file->setMeta('metadata', [...$this->file->getMeta('metadata', []), 'sizes' => $sizes], 'core');
    }
}
