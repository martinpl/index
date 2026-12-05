<?php

namespace App\Concerns;

use DomainException;
use Illuminate\Http\Client\HttpClientException;
use Livewire\Attributes\Locked;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Lets a Livewire component install packages, like plugins or themes, from an uploaded ZIP archive or from the HTTPS URL of one,
 * as the package installer component asks it to.
 */
trait InstallsPackages
{
    use WithFileUploads;

    /**
     * The ZIP archive of the package being installed.
     */
    public ?TemporaryUploadedFile $upload = null;

    /**
     * The HTTPS URL of the ZIP archive of the package being installed.
     */
    public string $url = '';

    /**
     * Whether the package installer starts shown, as when the page is opened at its create URL.
     */
    #[Locked]
    public bool $adding = false;

    /**
     * Install the package from the ZIP archive at the given path or URL, returning its name.
     *
     * @throws DomainException|HttpClientException
     */
    abstract protected function installPackage(string $source): string;

    /**
     * Install the package from the uploaded archive as soon as it is uploaded.
     */
    public function updatedUpload(): void
    {
        $this->validate(['upload' => ['required', 'file', 'mimes:zip']], [], ['upload' => __('archive')]);

        try {
            $this->install('upload', $this->upload->getRealPath());
        } finally {
            $this->upload->delete();
            $this->upload = null;
        }
    }

    /**
     * Install the package from the archive at the URL.
     */
    public function installFromUrl(): void
    {
        $this->validate(['url' => ['required', 'url:https']], [], ['url' => __('URL')]);

        if ($this->install('url', $this->url)) {
            $this->url = '';
        }
    }

    /**
     * Install the package from the given archive, reporting why it could not be installed as an error of the given field.
     */
    protected function install(string $field, string $source): bool
    {
        try {
            $name = $this->installPackage($source);
        } catch (DomainException $exception) {
            $this->addError($field, $exception->getMessage());

            return false;
        } catch (HttpClientException) {
            $this->addError($field, __('The archive could not be downloaded.'));

            return false;
        }

        $this->dispatch('toast', type: 'success', title: __(':package installed.', ['package' => $name]));

        return true;
    }
}
