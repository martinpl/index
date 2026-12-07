<?php

use App\Actions\StoreFile;
use App\Concerns\ReceivesImageSizes;
use App\Entries\File;
use App\Terms\FileFolder;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Modelable;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Chooses a file from the file library, or uploads one there, binding its ID to the parent's `wire:model`.
 */
new class extends Component
{
    use ReceivesImageSizes;
    use WithFileUploads;

    /**
     * The ID of the chosen file.
     */
    #[Modelable]
    public ?int $value = null;

    /**
     * Only offer files of this type, one of `File::TYPES`.
     */
    #[Locked]
    public ?string $type = null;

    public string $search = '';

    /**
     * Only offer the files of this folder, given by its ID, or the files in no folder for `none`, or every file when empty.
     * Uploads are added to the folder.
     */
    public string $folder = '';

    /**
     * The number of files shown in the library, growing as more are loaded.
     */
    public int $limit = 24;

    public ?TemporaryUploadedFile $upload = null;

    #[Computed]
    public function selected(): ?File
    {
        return $this->value ? $this->query()->find($this->value) : null;
    }

    /**
     * The most recent files matching the search, with one more than shown to tell whether there are more.
     *
     * @return Collection<int, File>
     */
    #[Computed]
    public function library(): Collection
    {
        return $this->query()
            ->when($this->search !== '', fn (Builder $query) => $query->whereLike('name', '%'.trim($this->search).'%'))
            ->when($this->folder === 'none', fn (Builder $query) => $query->inFolder(null))
            ->when(is_numeric($this->folder), fn (Builder $query) => $query->inFolder((int) $this->folder))
            ->latest('date')
            ->latest('id')
            ->limit($this->limit + 1)
            ->get();
    }

    public function updatedSearch(): void
    {
        $this->limit = 24;
    }

    public function updatedFolder(): void
    {
        $this->limit = 24;
    }

    public function loadMore(): void
    {
        $this->limit += 24;
    }

    public function select(int $id): void
    {
        $this->value = $this->query()->findOrFail($id)->getKey();

        $this->dispatch("close-dialog-{$this->getId()}");
    }

    public function clear(): void
    {
        $this->value = null;
    }

    /**
     * Add the uploaded file to the file library as soon as it is uploaded, and choose it.
     */
    public function updatedUpload(StoreFile $storeFile): void
    {
        abort_unless(Gate::allows('entries.file.manage'), 403);

        $this->validate(['upload' => [...File::uploadRules(), function (string $attribute, TemporaryUploadedFile $file, Closure $fail): void {
            if ($this->type && File::typeOf($file->getMimeType()) !== $this->type) {
                $fail(__('The :attribute must be of the :type type.', ['type' => __($this->type)]));
            }
        }]], [], ['upload' => __('file')]);

        $folder = is_numeric($this->folder) ? FileFolder::find($this->folder) : null;

        $this->select($this->storeUpload($storeFile, $this->upload, $folder)->getKey());

        $this->upload = null;
    }

    /**
     * @return Builder<File>
     */
    protected function query(): Builder
    {
        return File::with('meta')->when($this->type, fn (Builder $query, string $type) => $query->ofType($type));
    }

    public function render(): View
    {
        return $this->view();
    }
};
?>

<div class="flex flex-col gap-2">
    @if ($this->selected)
        <div class="flex items-center gap-3 rounded-md border p-2">
            <x-file.thumbnail :file="$this->selected" class="size-12" />
            <div class="flex min-w-0 flex-1 flex-col text-sm">
                <span class="truncate font-medium">{{ $this->selected->name }}</span>
                <span class="text-muted-foreground truncate text-xs">{{ $this->selected->fileName() }}</span>
            </div>
            @can('entries.file.manage')
                <x-ui.button
                    :href="$this->selected->editUrl()"
                    target="_blank"
                    variant="ghost"
                    size="icon"
                    class="size-8"
                    :aria-label="__('Edit file')"
                    :title="__('Edit file')"
                >
                    <x-lucide-pencil />
                </x-ui.button>
            @endcan
            <x-ui.button
                type="button"
                variant="ghost"
                size="icon"
                class="size-8"
                wire:click="clear"
                :aria-label="__('Remove')"
            >
                <x-lucide-x />
            </x-ui.button>
        </div>
    @endif

    <x-ui.dialog :id="$this->getId()">
        <x-ui.dialog-trigger>
            <x-ui.button type="button" variant="outline" size="sm" class="w-full">
                <x-lucide-images />
                {{ $this->selected ? __('Replace') : __('Choose from library') }}
            </x-ui.button>
        </x-ui.dialog-trigger>
        <x-ui.dialog-content class="max-h-[calc(100svh-4rem)] overflow-y-auto sm:max-w-3xl">
            <x-ui.dialog-header>
                <x-ui.dialog-title>
                    {{ $type === 'image' ? __('Choose an image') : __('Choose a file') }}</x-ui.dialog-title>
            </x-ui.dialog-header>

            @can('entries.file.manage')
                <x-file.dropzone model="upload" :multiple="false" />
            @endcan

            <div class="flex flex-col gap-2 sm:flex-row">
                <x-ui.input
                    type="search"
                    size="sm"
                    class="flex-1"
                    :placeholder="__('Search')"
                    :aria-label="__('Search')"
                    wire:model.live.debounce.300ms="search"
                >
                    <x-slot:leading>
                        <x-lucide-search class="size-4" />
                    </x-slot:leading>
                </x-ui.input>
                @php($folders = FileFolder::choices())
                @if ($folders)
                    <x-ui.select
                        class="sm:w-52"
                        :options="['' => __('All folders'), 'none' => __('Uncategorized')] + $folders"
                        :value="$folder"
                        :placeholder="__('All folders')"
                        wire:model.live="folder"
                    />
                @endif
            </div>

            @if ($this->library->isEmpty())
                <x-ui.empty>
                    <x-ui.empty-header>
                        <x-ui.empty-media variant="icon"><x-lucide-images /></x-ui.empty-media>
                        <x-ui.empty-title>{{ __('No files found') }}</x-ui.empty-title>
                    </x-ui.empty-header>
                </x-ui.empty>
            @else
                <div class="grid grid-cols-3 gap-2 sm:grid-cols-4 md:grid-cols-6" wire:loading.class="opacity-60">
                    @foreach ($this->library->take($limit) as $file)
                        <button
                            type="button"
                            wire:key="file-{{ $file->id }}"
                            wire:click="select({{ $file->id }})"
                            title="{{ $file->name }}"
                            aria-label="{{ $file->name }}"
                            aria-pressed="{{ $file->id === $value ? 'true' : 'false' }}"
                            @class([
                                'focus-visible:ring-ring/50 rounded-md outline-none focus-visible:ring-[3px]',
                                'ring-primary ring-2 ring-offset-2' => $file->id === $value,
                            ])
                        >
                            <x-file.thumbnail :$file class="aspect-square h-auto w-full" />
                        </button>
                    @endforeach
                </div>
                @if ($this->library->count() > $limit)
                    <x-ui.button type="button" variant="outline" size="sm" class="self-center" wire:click="loadMore">
                        {{ __('Load more') }}
                    </x-ui.button>
                @endif
            @endif
        </x-ui.dialog-content>
    </x-ui.dialog>
</div>
