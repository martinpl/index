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
     * The sizes the image is not larger than are recorded without an image, and the others are left to resize on the server, like the
     * cropped sizes the browser cropped around another focus point than the image's, as when it changed meanwhile.
     *
     * @param  array<string, UploadedFile>  $images
     * @param  array{x: int, y: int}  $focus  The focus point the browser cropped the image around.
     * @return list<string> The sizes recorded.
     */
    public function __invoke(File $file, array $images, array $focus = File::CENTRE): array
    {
        $width = $file->width();
        $height = $file->height();
        $missing = ImageSizes::list()->only($file->missingSizes());

        if (! $width || ! $height || $missing->isEmpty()) {
            return [];
        }

        $resized = [];

        foreach ($missing as $key => $size) {
            if (! $resize = ImageSizes::resize($key, $width, $height)) {
                $resized[$key] = ['signature' => $file->sizeSignature($size)];

                continue;
            }

            if ($size['crop'] && [$focus['x'], $focus['y']] !== [$file->focus()['x'], $file->focus()['y']]) {
                continue;
            }

            $dimensions = isset($images[$key]) ? @getimagesize($images[$key]->getRealPath()) : false;

            if (! $dimensions
                || $dimensions['mime'] !== $file->mimeType()
                || abs($dimensions[0] - $resize['width']) > 1
                || abs($dimensions[1] - $resize['height']) > 1) {
                continue;
            }

            $path = $file->sizePath($size, $dimensions[0], $dimensions[1]);

            if (Storage::disk(File::DISK)->putFileAs(dirname($path), $images[$key], basename($path))) {
                $resized[$key] = ['signature' => $file->sizeSignature($size), 'path' => $path, 'width' => $dimensions[0], 'height' => $dimensions[1]];
            }
        }

        if ($resized) {
            $file->recordSizes($resized);
        }

        return array_keys($resized);
    }
}
