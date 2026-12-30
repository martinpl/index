<?php

namespace App\Actions;

use App\Entries\File;
use App\Models\Site;
use App\Settings\General;
use App\Terms\FileFolder;
use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Rhukster\DomSanitizer\DOMSanitizer;
use Symfony\Component\HttpFoundation\File\File as HttpFile;

class StoreFile
{
    /**
     * Add the uploaded file to the file library of the current site, stored by month under a URL-friendly version of its name,
     * resizing images to the registered image sizes in the background, and storing SVG images without what could run scripts.
     *
     * @param  array{name?: string, alt?: string|null, folder?: FileFolder|null, user_id?: int|null, parent_id?: int|null, owner?: string}  $attributes
     * @param  bool  $resizedInBrowser  Whether the browser resizes the image while it uploads, so it is resized in the background
     *                                  only later, to the sizes the browser does not send by then.
     *
     * @throws DomainException When the extension guessed from the file's contents may not be added to the file library, or an SVG image is invalid.
     */
    public function __invoke(HttpFile $upload, array $attributes = [], bool $resizedInBrowser = false): File
    {
        $stored = $this->storeOnDisk($upload);

        $file = File::create(['name' => $stored['name'], 'owner' => 'core', ...Arr::except($attributes, ['alt', 'folder']), 'content' => $stored['path']]);

        $file->setMeta('mime_type', $stored['mime_type'], 'core');
        $file->setMeta('metadata', $stored['metadata'], 'core');
        $file->setMeta('alt', $attributes['alt'] ?? null, 'core');

        if ($attributes['folder'] ?? null) {
            $file->moveTo($attributes['folder']);
        }

        $file->generateMissingSizes($resizedInBrowser);

        return $file;
    }

    /**
     * Store the uploaded file on the disk of the file library, in the directory of the current site for the current month, under
     * a URL-friendly version of its name, and SVG images without what could run scripts. Images larger than the maximum image size
     * of the site have it as the `shrink_to` of their metadata, which they are shrunk to in the background.
     *
     * @return array{name: string, path: string, mime_type: string, metadata: array{filesize?: int, width?: int, height?: int, shrink_to?: int}}
     *
     * @throws DomainException When the extension guessed from the file's contents may not be added to the file library, or an SVG image is invalid.
     */
    public function storeOnDisk(HttpFile $upload): array
    {
        $extension = $upload->guessExtension();

        if (! in_array($extension, File::extensions(), true)) {
            throw new DomainException("Files of type [{$upload->getMimeType()}] may not be added to the file library.");
        }

        $originalName = pathinfo($upload instanceof UploadedFile ? $upload->getClientOriginalName() : $upload->getFilename(), PATHINFO_FILENAME);
        $directory = (Site::current()?->filesDirectory() ?? 'files').'/'.now()->format('Y/m');
        $fileName = $this->uniqueFileName($directory, Str::slug($originalName) ?: 'file', $extension);
        $mimeType = $upload->getMimeType();

        if ($mimeType === 'image/svg+xml') {
            // SVG images run their scripts when opened from the site, so only their drawing is stored.
            $svg = (new DOMSanitizer(DOMSanitizer::SVG))->sanitize($upload->getContent());

            throw_if($svg === '', DomainException::class, "The file [$originalName] is not a valid SVG image.");

            $path = Storage::disk(File::DISK)->put("$directory/$fileName", $svg) ? "$directory/$fileName" : false;
            $fileSize = strlen($svg);
            [$width, $height] = $this->svgDimensions($svg);
        } else {
            $path = Storage::disk(File::DISK)->putFileAs($directory, $upload, $fileName);
            $fileSize = $upload->getSize();
            [$width, $height] = $this->imageDimensions($upload->getRealPath(), $mimeType);
        }

        throw_unless($path, DomainException::class, "The file [$originalName] could not be stored.");

        $maxSize = in_array($mimeType, File::RESIZABLE, true) ? General::maxImageSize() : null;
        $shrinkTo = $maxSize && max($width, $height) > $maxSize ? $maxSize : null;

        return [
            'name' => $originalName,
            'path' => $path,
            'mime_type' => $mimeType,
            'metadata' => array_filter(['filesize' => $fileSize, 'width' => $width, 'height' => $height, 'shrink_to' => $shrinkTo], filled(...)),
        ];
    }

    /**
     * The width and height the image is shown with, or nulls when it is not an image.
     *
     * @return array{0: int|null, 1: int|null}
     */
    protected function imageDimensions(string $path, string $mimeType): array
    {
        $dimensions = str_starts_with($mimeType, 'image/') ? @getimagesize($path) : false;

        if (! $dimensions) {
            return [null, null];
        }

        // Photos taken sideways are stored that way, and shown turned by their EXIF orientation.
        return $this->isTurnedSideways($path, $mimeType) ? [$dimensions[1], $dimensions[0]] : [$dimensions[0], $dimensions[1]];
    }

    /**
     * The width and height of the SVG image in pixels, from its `width` and `height`, or the aspect ratio of its `viewBox`
     * for the missing ones, or nulls when they are not known, like for a size in percents.
     *
     * @return array{0: int|null, 1: int|null}
     */
    protected function svgDimensions(string $svg): array
    {
        $root = @simplexml_load_string($svg);

        if (! $root) {
            return [null, null];
        }

        $width = $this->svgPixels((string) $root['width']);
        $height = $this->svgPixels((string) $root['height']);
        $viewBox = array_map(floatval(...), preg_split('/[\s,]+/', trim((string) $root['viewBox'])) ?: []);

        if (count($viewBox) === 4 && $viewBox[2] > 0 && $viewBox[3] > 0) {
            $width ??= $height ? $height * $viewBox[2] / $viewBox[3] : $viewBox[2];
            $height ??= $width * $viewBox[3] / $viewBox[2];
        }

        return $width && $height ? [(int) round($width), (int) round($height)] : [null, null];
    }

    /**
     * The length of an SVG `width` or `height` in pixels, given without a unit or in `px`, or null for other units.
     */
    protected function svgPixels(string $length): ?float
    {
        return preg_match('/^\s*(\d+(?:\.\d+)?)\s*(?:px)?\s*$/', $length, $matches) && (float) $matches[1] > 0 ? (float) $matches[1] : null;
    }

    /**
     * Whether the EXIF orientation of the JPEG image turns it by a quarter, swapping the width and the height it is shown with.
     */
    protected function isTurnedSideways(string $path, string $mimeType): bool
    {
        if ($mimeType !== 'image/jpeg' || ! function_exists('exif_read_data')) {
            return false;
        }

        $exif = @exif_read_data($path);

        return $exif !== false && in_array($exif['Orientation'] ?? 1, [5, 6, 7, 8]);
    }

    /**
     * The file name, suffixed with the first free number when the directory has a file of that name, e.g. `photo-2.jpg`.
     */
    protected function uniqueFileName(string $directory, string $name, string $extension): string
    {
        $candidate = "$name.$extension";

        for ($number = 2; Storage::disk(File::DISK)->exists("$directory/$candidate"); $number++) {
            $candidate = "$name-$number.$extension";
        }

        return $candidate;
    }
}
