<?php

namespace App\Actions;

use App\Entries\File;
use App\Facades\ImageSizes;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class StoreImageSizes
{
    /**
     * Store the images resized in the browser as the sizes of the image they were resized from, keyed by their size, keeping only
     * the ones of the sizes it is missing, in its format, and of the dimensions it is resized to for the size, give or take a pixel.
     * The sizes the image is not larger than are recorded without an image, and the others are left to resize on the server.
     *
     * @param  array<string, UploadedFile>  $images
     * @return list<string> The sizes recorded.
     */
    public function __invoke(File $file, array $images): array
    {
        $width = $file->width();
        $height = $file->height();
        $missing = ImageSizes::list()->only($file->missingSizes());

        if (! $width || ! $height || $missing->isEmpty()) {
            return [];
        }

        $extension = pathinfo((string) $file->filePath(), PATHINFO_EXTENSION);
        $resized = [];

        foreach ($missing as $key => $size) {
            if (! $resize = ImageSizes::resize($key, $width, $height)) {
                $resized[$key] = ['signature' => $size['signature']];

                continue;
            }

            $dimensions = isset($images[$key]) ? @getimagesize($images[$key]->getRealPath()) : false;

            if (! $dimensions
                || $dimensions['mime'] !== $file->mimeType()
                || abs($dimensions[0] - $resize['width']) > 1
                || abs($dimensions[1] - $resize['height']) > 1) {
                continue;
            }

            $path = Storage::disk(File::DISK)->putFileAs($file->sizesDirectory(), $images[$key], "$key-{$dimensions[0]}x{$dimensions[1]}.$extension");

            if ($path) {
                $resized[$key] = ['signature' => $size['signature'], 'path' => $path, 'width' => $dimensions[0], 'height' => $dimensions[1]];
            }
        }

        if ($resized) {
            $file->recordSizes($resized);
        }

        return array_keys($resized);
    }
}
