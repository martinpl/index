<?php

namespace App\Actions;

use App\Entries\File;
use App\Models\Site;
use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\File\File as HttpFile;

class StoreFile
{
    /**
     * Add the uploaded file to the file library of the current site, stored by month under a URL-friendly version of its name.
     *
     * @param  array{name?: string, alt?: string|null, user_id?: int|null, parent_id?: int|null, owner?: string}  $attributes
     *
     * @throws DomainException When the extension guessed from the file's contents may not be added to the file library.
     */
    public function __invoke(HttpFile $upload, array $attributes = []): File
    {
        $extension = $upload->guessExtension();

        if (! in_array($extension, File::extensions(), true)) {
            throw new DomainException("Files of type [{$upload->getMimeType()}] may not be added to the file library.");
        }

        $originalName = pathinfo($upload instanceof UploadedFile ? $upload->getClientOriginalName() : $upload->getFilename(), PATHINFO_FILENAME);
        $directory = (Site::current()?->filesDirectory() ?? 'files').'/'.now()->format('Y/m');
        $path = Storage::disk(File::DISK)->putFileAs($directory, $upload, $this->uniqueFileName($directory, Str::slug($originalName) ?: 'file', $extension));

        throw_unless($path, DomainException::class, "The file [$originalName] could not be stored.");

        $mimeType = $upload->getMimeType();
        $dimensions = str_starts_with($mimeType, 'image/') ? getimagesize($upload->getRealPath()) : false;
        [$width, $height] = $dimensions ?: [null, null];

        $file = File::create(['name' => $originalName, 'owner' => 'core', ...Arr::except($attributes, 'alt'), 'content' => $path]);

        $file->setMeta('mime_type', $mimeType, 'core');
        $file->setMeta('metadata', array_filter(['filesize' => $upload->getSize(), 'width' => $width, 'height' => $height], filled(...)), 'core');
        $file->setMeta('alt', $attributes['alt'] ?? null, 'core');

        return $file;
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
