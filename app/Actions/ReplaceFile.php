<?php

namespace App\Actions;

use App\Entries\File;
use DomainException;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\File\File as HttpFile;

class ReplaceFile
{
    public function __construct(protected StoreFile $storeFile) {}

    /**
     * Replace the file of the file library with the uploaded one, keeping its entry, so it is replaced wherever it is used, with its name,
     * alternative text, folder and focus point. The upload is stored like a new file, under a URL of its own, so browsers do not keep
     * showing the previous file, which is deleted with its resized images, and images are resized again in the background.
     *
     * @param  bool  $resizedInBrowser  Whether the browser resizes the image while it uploads, so it is resized in the background
     *                                  only later, to the sizes the browser does not send by then.
     *
     * @throws DomainException When the upload is not of the same type as the file, like a document replacing an image, or may not be
     *                         added to the file library.
     */
    public function __invoke(File $file, HttpFile $upload, bool $resizedInBrowser = false): File
    {
        $mimeType = $upload->getMimeType();

        if (File::typeOf($mimeType) !== $file->fileType()) {
            throw new DomainException("Files of type [$mimeType] may not replace files of type [{$file->mimeType()}].");
        }

        $previousPath = $file->filePath();
        $previousSizes = $file->sizesDirectory();
        $stored = $this->storeFile->storeOnDisk($upload);

        $file->update(['content' => $stored['path']]);
        $file->setMeta('mime_type', $stored['mime_type'], 'core');
        $file->setMeta('metadata', $stored['metadata'], 'core');

        if ($previousPath) {
            Storage::disk(File::DISK)->delete($previousPath);
            Storage::disk(File::DISK)->deleteDirectory($previousSizes);
        }

        $file->generateMissingSizes($resizedInBrowser);

        return $file;
    }
}
