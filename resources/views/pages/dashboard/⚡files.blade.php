<?php

use App\Actions\ReplaceFile;
use App\Actions\StoreFile;
use App\Concerns\ManagesFolders;
use App\Concerns\ReceivesImageSizes;
use App\Entries\File;
use App\Facades\EntryType;
use App\Listing\Action;
use App\Listing\Column;
use App\Listing\Listing;
use App\Listing\Tab;
use App\Listing\WithListing;
use App\Schema\Component as SchemaComponent;
use App\Schema\Select;
use App\Schema\Text;
use App\Schema\WithSchema;
use App\Terms\FileFolder;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Js;
use Illuminate\Support\Number;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

new class extends Component
{
    use ManagesFolders;
    use ReceivesImageSizes;
    use WithFileUploads;
    use WithListing;
    use WithSchema;

    /**
     * The files being added to the file library.
     *
     * @var list<TemporaryUploadedFile>
     */
    public array $uploads = [];

    /**
     * The file replacing the file being edited.
     */
    public ?TemporaryUploadedFile $replacement = null;

    /**
     * The ID of the file being edited, or null when editing none.
     */
    public ?int $editing = null;

    /**
     * The focus point of the image being edited, in percents of its width and height.
     *
     * @var array{x: int, y: int}
     */
    public array $focus = File::CENTRE;

    /**
     * Whether the dropzone starts shown, as when the file library is opened at its create URL.
     */
    #[Locked]
    public bool $adding = false;

    /**
     * Mount the file library, showing the dropzone at its create URL, or editing the given file at its edit URL.
     */
    public function mount(?string $entry = null): void
    {
        $this->adding = request()->routeIs('dashboard.entries.create');

        if ($entry) {
            $this->fillForm(File::findOrFail($entry));
        }
    }

    public function booted(): void
    {
        abort_unless(Gate::allows(EntryType::get(File::$type)['can']), 403);
    }

    /**
     * Add the uploaded files to the file library as soon as they are uploaded.
     */
    public function updatedUploads(StoreFile $storeFile): void
    {
        $this->validate(['uploads.*' => File::uploadRules()], [], ['uploads.*' => __('file')]);

        foreach ($this->uploads as $upload) {
            $this->storeUpload($storeFile, $upload, $this->currentFolder);
        }

        $this->dispatch('toast', type: 'success', title: trans_choice(':count file uploaded.|:count files uploaded.', count($this->uploads)));

        $this->uploads = [];
    }

    /**
     * Replace the file being edited with the uploaded one as soon as it is uploaded, keeping its details and where it is used.
     */
    public function updatedReplacement(ReplaceFile $replaceFile): void
    {
        $file = $this->editedFile ?? abort(404);

        $this->validate([
            'replacement' => [...File::uploadRules(), function (string $attribute, TemporaryUploadedFile $value, \Closure $fail) use ($file): void {
                if (File::typeOf($value->getMimeType()) !== $file->fileType()) {
                    $fail(__('The file must be :type, like the file it replaces.', ['type' => $this->typeArticles()[$file->fileType()]]));
                }
            }],
        ], [], ['replacement' => __('file')]);

        $this->replaceWithUpload($replaceFile, $file, $this->replacement);

        $this->dispatch('toast', type: 'success', title: __('File replaced.'));

        $this->replacement = null;
        unset($this->editedFile);
    }

    /**
     * The types of files with their indefinite article, like "an image".
     *
     * @return array<string, string>
     */
    protected function typeArticles(): array
    {
        return ['image' => __('an image'), 'video' => __('a video'), 'audio' => __('an audio file'), 'document' => __('a document'), 'archive' => __('an archive')];
    }

    /**
     * Validate and store the details of the file being edited.
     */
    public function save(): void
    {
        $file = $this->editedFile ?? abort(404);

        $values = $this->validateValues();

        $file->update(['name' => $values['name']]);
        $file->moveTo($values['folder'] ? FileFolder::find($values['folder']) : null);

        if ($file->isImage()) {
            $file->setMeta('alt', $values['alt'], 'core');

            $focus = $this->validate([
                'focus.x' => ['required', 'integer', 'between:0,100'],
                'focus.y' => ['required', 'integer', 'between:0,100'],
            ])['focus'];

            $this->setFocus($file, $focus['x'], $focus['y']);
        }

        $this->dispatch('toast', type: 'success', title: __('File updated.'));

        $this->resetForm();
    }

    /**
     * Start editing the file in its dialog, showing its edit URL, so it is still edited when the page is reloaded.
     */
    protected function editFile(File $file): void
    {
        $this->fillForm($file);
        $this->replaceUrl($file->editUrl());
        $this->dispatch('open-dialog-file-form');
    }

    /**
     * Stop editing the file, closing its dialog and showing the URL of the file library again.
     */
    public function resetForm(): void
    {
        $this->fillForm();
        $this->resetValidation();
        $this->replaceUrl(route('dashboard.entries', File::$type));
        $this->dispatch('close-dialog-file-form');
    }

    /**
     * Show the given URL in the browser without loading it, keeping the query string of the listing's filters.
     */
    protected function replaceUrl(string $url): void
    {
        $this->js('history.replaceState(history.state, "", '.Js::from($url).' + location.search)');
    }

    /**
     * Fill the form with the details of the given file, or empty it when editing none.
     */
    protected function fillForm(?File $file = null): void
    {
        $this->editing = $file?->getKey();
        $this->replacement = null;
        $this->focus = $file?->focus() ?? File::CENTRE;
        unset($this->editedFile);
        $this->fillValues($file ? ['name' => $file->name, 'alt' => $file->alt(), 'folder' => $file->folder()?->getKey()] : []);
    }

    #[Computed]
    public function editedFile(): ?File
    {
        return $this->editing ? File::with(['meta', 'user', 'usages.entry', 'folders'])->findOrFail($this->editing) : null;
    }

    /**
     * @return list<SchemaComponent>
     */
    protected function schema(): array
    {
        return [
            Text::make('name')
                ->label(__('Name'))
                ->required()
                ->rules('string', 'max:255'),
            Text::make('alt')
                ->label(__('Alternative text'))
                ->description(__('Describes the image for people who cannot see it.'))
                ->rules('string', 'max:255')
                ->visible(fn (): bool => (bool) $this->editedFile?->isImage()),
            Select::make('folder')
                ->label(__('Folder'))
                ->options(fn (): array => ['' => __('Uncategorized')] + FileFolder::choices())
                ->placeholder(__('Uncategorized')),
        ];
    }

    /**
     * @return Builder<File>
     */
    protected function records(): Builder
    {
        return $this->inCurrentFolder(File::with(['meta', 'user'])->withCount('usages'));
    }

    /**
     * @return list<Tab>
     */
    protected function tabs(): array
    {
        $labels = ['image' => __('Images'), 'video' => __('Videos'), 'audio' => __('Audio'), 'archive' => __('Archives'), 'document' => __('Documents')];

        return [
            Tab::make('all')->label(__('All')),
            ...array_map(fn (string $type): Tab => Tab::make($type)
                ->label($labels[$type])
                ->query(fn (Builder $query) => $query->ofType($type)), File::TYPES),
            Tab::make('unused')->label(__('Not used'))->query(fn (Builder $query) => $query->doesntHave('usages')),
        ];
    }

    /**
     * @return list<Column>
     */
    protected function columns(): array
    {
        return [
            Column::make('name')
                ->label(__('File'))
                ->sortable()
                ->searchable()
                ->hideable(false)
                ->image(fn (File $file): View => view('components.file.thumbnail', ['file' => $file]))
                ->description(fn (File $file): string => $file->fileName()),
            Column::make('mime_type')->label(__('Type'))->render(fn (File $file): string => $file->mimeType()),
            Column::make('user')->label(__('Author'))->render(fn (File $file): ?string => $file->user?->name),
            Column::make('size')->label(__('Size'))->render(fn (File $file): ?string => $file->fileSize() === null ? null : Number::fileSize($file->fileSize(), 1)),
            Column::make('date')->label(__('Uploaded'))->sortable()->date(),
        ];
    }

    /**
     * @return list<Action>
     */
    protected function actions(): array
    {
        return [
            Action::make('edit')
                ->label(__('Edit'))
                ->icon('lucide-pencil')
                ->url(fn (File $file): string => $file->editUrl())
                ->handle(fn (Collection $files) => $this->editFile($files->first())),
            Action::make('move')
                ->label(__('Move'))
                ->icon('lucide-folder-input')
                ->bulk()
                ->handle(fn (Collection $files) => $this->chooseFolderFor($files)),
            Action::make('view')
                ->label(__('View'))
                ->icon('lucide-external-link')
                ->url(fn (File $file): string => $file->url()),
            Action::make('delete')
                ->label(__('Delete permanently'))
                ->icon('lucide-trash-2')
                ->destructive()
                ->bulk()
                ->confirm(fn (?File $file): string => $file?->usages_count
                    ? trans_choice(
                        'This file is used in :count place, where it will disappear. Are you sure you want to permanently delete it?|This file is used in :count places, where it will disappear. Are you sure you want to permanently delete it?',
                        $file->usages_count,
                    )
                    : __('Are you sure you want to permanently delete the selected files?'))
                ->handle(function (Collection $files): void {
                    $files->each->delete();

                    if ($this->editing && $files->has($this->editing)) {
                        $this->resetForm();
                    }
                })
                ->successMessage(fn (Collection $files): string => trans_choice(':count file deleted.|:count files deleted.', $files->count())),
        ];
    }

    protected function configure(Listing $listing): void
    {
        $listing->defaultSort('date', 'desc')->layouts(['grid', 'table'])->draggable();
    }

    public function render(): View
    {
        return $this->view([
            'file' => $this->editedFile,
            'fileCount' => File::count(),
            'unfiledCount' => File::inFolder(null)->count(),
        ])->title($this->editing ? __('Edit File') : __('Files'));
    }
};
?>

<x-slot:actions>
    <x-ui.button
        type="button"
        size="sm"
        x-data="{ open: {{ Js::from($adding) }} }"
        x-on:toggle-file-dropzone.window="open = ! open"
        x-on:click="$dispatch('toggle-file-dropzone')"
        x-bind:aria-expanded="open"
        aria-controls="file-dropzone"
    >
        <x-lucide-plus />
        {{ __('Add :type', ['type' => __(EntryType::get(File::$type)['name'])]) }}
    </x-ui.button>
</x-slot:actions>

<div class="flex flex-col gap-8">
    <div
        id="file-dropzone"
        class="flex flex-col gap-2"
        x-data="{ open: {{ Js::from($adding) }} }"
        x-on:toggle-file-dropzone.window="open = ! open"
        x-show="open"
        @if (! $adding) x-cloak @endif
    >
        <x-file.dropzone model="uploads" />
        @if ($this->currentFolder)
            <p class="text-muted-foreground flex items-center gap-1.5 text-sm">
                <x-lucide-folder class="size-4" />
                {{ __('Files are added to the :folder folder.', ['folder' => $this->currentFolder->name]) }}
            </p>
        @endif
    </div>
    <div class="grid items-start gap-8 lg:grid-cols-[14rem_minmax(0,1fr)]">
        <x-file.folders
            :tree="$this->folderTree"
            :current="$this->currentFolder"
            :unfiled="$this->listsUnfiled()"
            :$fileCount
            :$unfiledCount
        />
        <x-listing :$listing />
    </div>

    <x-file.edit-dialog :$file :$schema :$values />
    <x-file.folder-dialog :folder="$this->editedFolder" :parent="$folderParent" />
    <x-file.move-dialog :$moving :target="$moveTarget" />
</div>
