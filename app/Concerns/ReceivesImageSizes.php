<?php

namespace App\Concerns;

use App\Actions\ReplaceFile;
use App\Actions\StoreFile;
use App\Actions\StoreImageSizes;
use App\Entries\File;
use App\Terms\FileFolder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * Lets the file dropzone of a Livewire component resize the images it uploads in the browser, sending the resized images once the
 * component stored their image, and crop images again around their focus point once the component set it. The images are resized on
 * the server in the background a little later, to the sizes not sent by then.
 */
trait ReceivesImageSizes
{
    /**
     * The images resized in the browser, named after their image size, like `thumbnail.jpg`.
     *
     * @var list<TemporaryUploadedFile>
     */
    public array $resized = [];

    /**
     * The IDs of the stored images the browser is resizing, keyed by the name and size of their upload, like `beach.jpg|52811`.
     *
     * @var array<string, int>
     */
    #[Locked]
    public array $resizing = [];

    /**
     * Add the uploaded file to the file library as the current user, in the given folder, leaving its image sizes to the browser first.
     */
    protected function storeUpload(StoreFile $storeFile, TemporaryUploadedFile $upload, ?FileFolder $folder = null): File
    {
        $file = $storeFile($upload, ['user_id' => Auth::id(), 'folder' => $folder], resizedInBrowser: true);

        $this->resizeInBrowser($file, $upload);

        return $file;
    }

    /**
     * Replace the file of the file library with the uploaded one, leaving its image sizes to the browser first.
     */
    protected function replaceWithUpload(ReplaceFile $replaceFile, File $file, TemporaryUploadedFile $upload): File
    {
        $file = $replaceFile($file, $upload, resizedInBrowser: true);

        $this->resizeInBrowser($file, $upload);

        return $file;
    }

    /**
     * Let the browser send the sizes of the image stored from the upload, unless it cannot resize images of its format.
     */
    protected function resizeInBrowser(File $file, TemporaryUploadedFile $upload): void
    {
        if ($file->isBrowserResizable()) {
            $this->resizing[$upload->getClientOriginalName().'|'.$upload->getSize()] = $file->getKey();
        }
    }

    /**
     * Set the focus point of the image, cropping its cropped sizes again around it in the browser when it can, which sends them like
     * the sizes of an upload, or on the server a little later for the sizes it does not send by then.
     */
    protected function setFocus(File $file, int $x, int $y): void
    {
        if (! $file->setFocus($x, $y, resizedInBrowser: true) || ! $file->isBrowserResizable()) {
            return;
        }

        $key = "focus|{$file->getKey()}";
        $this->resizing[$key] = $file->getKey();

        $this->dispatch('crop-image', componentId: $this->getId(), key: $key, url: $file->url(), name: $file->fileName(), type: $file->mimeType(), focus: $file->focus());
    }

    /**
     * Store the images resized in the browser as the sizes of the image stored from the given upload, or of the image cropped again
     * around its focus point, cropped around the given focus point.
     *
     * @param  array{x: int, y: int}  $focus
     */
    public function storeSizes(string $upload, array $focus, StoreImageSizes $storeImageSizes): void
    {
        abort_unless(Gate::allows('entries.file.manage'), 403);

        $id = $this->resizing[$upload] ?? null;
        unset($this->resizing[$upload]);

        $this->validate([
            'resized' => ['array', 'max:20'],
            'resized.*' => ['file', 'max:51200'],
        ]);

        validator(['focus' => $focus], [
            'focus.x' => ['required', 'integer', 'between:0,100'],
            'focus.y' => ['required', 'integer', 'between:0,100'],
        ])->validate();

        if ($id && $file = File::find($id)) {
            $images = collect($this->resized)->keyBy(fn (TemporaryUploadedFile $image): string => pathinfo($image->getClientOriginalName(), PATHINFO_FILENAME));

            $storeImageSizes($file, $images->all(), $focus);
        }

        foreach ($this->resized as $image) {
            $image->delete();
        }

        $this->resized = [];
    }
}
