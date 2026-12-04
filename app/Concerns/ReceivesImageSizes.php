<?php

namespace App\Concerns;

use App\Actions\StoreFile;
use App\Actions\StoreImageSizes;
use App\Entries\File;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * Lets the file dropzone of a Livewire component resize the images it uploads in the browser, sending the resized images once the
 * component stored their image. The images are resized on the server in the background a little later, to the sizes not sent by then.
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
     * Add the uploaded file to the file library as the current user, leaving its image sizes to the browser first.
     */
    protected function storeUpload(StoreFile $storeFile, TemporaryUploadedFile $upload): File
    {
        $file = $storeFile($upload, ['user_id' => Auth::id()], resizedInBrowser: true);

        if (in_array($file->mimeType(), File::BROWSER_RESIZABLE, true)) {
            $this->resizing[$upload->getClientOriginalName().'|'.$upload->getSize()] = $file->getKey();
        }

        return $file;
    }

    /**
     * Store the images resized in the browser as the sizes of the image stored from the given upload.
     */
    public function storeSizes(string $upload, StoreImageSizes $storeImageSizes): void
    {
        abort_unless(Gate::allows('entries.file.manage'), 403);

        $id = $this->resizing[$upload] ?? null;
        unset($this->resizing[$upload]);

        $this->validate(['resized' => ['array', 'max:20'], 'resized.*' => ['file', 'max:51200']]);

        if ($id && $file = File::find($id)) {
            $images = collect($this->resized)->keyBy(fn (TemporaryUploadedFile $image): string => pathinfo($image->getClientOriginalName(), PATHINFO_FILENAME));

            $storeImageSizes($file, $images->all());
        }

        foreach ($this->resized as $image) {
            $image->delete();
        }

        $this->resized = [];
    }
}
