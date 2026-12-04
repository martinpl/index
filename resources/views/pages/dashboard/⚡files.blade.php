<?php

use App\Actions\StoreFile;
use App\Concerns\ReceivesImageSizes;
use App\Entries\File;
use App\Facades\EntryType;
use App\Listing\Action;
use App\Listing\Column;
use App\Listing\Listing;
use App\Listing\Tab;
use App\Listing\WithListing;
use App\Schema\Component as SchemaComponent;
use App\Schema\Text;
use App\Schema\WithSchema;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Number;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

new class extends Component
{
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
     * The ID of the file being edited, or null when editing none.
     */
    public ?int $editing = null;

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
            $this->storeUpload($storeFile, $upload);
        }

        $this->dispatch('toast', type: 'success', title: trans_choice(':count file uploaded.|:count files uploaded.', count($this->uploads)));

        $this->uploads = [];
    }

    /**
     * Validate and store the details of the file being edited.
     */
    public function save(): void
    {
        $file = $this->editedFile ?? abort(404);

        $values = $this->validateValues();

        $file->update(['name' => $values['name']]);

        if ($file->isImage()) {
            $file->setMeta('alt', $values['alt'], 'core');
        }

        $this->dispatch('toast', type: 'success', title: __('File updated.'));

        $this->resetForm();
    }

    /**
     * Stop editing the file.
     */
    public function resetForm(): void
    {
        $this->fillForm();
        $this->resetValidation();
    }

    /**
     * Fill the form with the details of the given file, or empty it when editing none.
     */
    protected function fillForm(?File $file = null): void
    {
        $this->editing = $file?->getKey();
        unset($this->editedFile);
        $this->fillValues($file ? ['name' => $file->name, 'alt' => $file->alt()] : []);
    }

    #[Computed]
    public function editedFile(): ?File
    {
        return $this->editing ? File::with(['meta', 'user'])->findOrFail($this->editing) : null;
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
        ];
    }

    /**
     * @return Builder<File>
     */
    protected function records(): Builder
    {
        return File::with(['meta', 'user']);
    }

    /**
     * @return list<Tab>
     */
    protected function tabs(): array
    {
        $labels = ['image' => __('Images'), 'video' => __('Videos'), 'audio' => __('Audio'), 'document' => __('Documents')];

        return [
            Tab::make('all')->label(__('All')),
            ...array_map(fn (string $type): Tab => Tab::make($type)
                ->label($labels[$type])
                ->query(fn (Builder $query) => $query->ofType($type)), File::TYPES),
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
                ->handle(fn (Collection $files) => $this->fillForm($files->first())),
            Action::make('view')
                ->label(__('View'))
                ->icon('lucide-external-link')
                ->url(fn (File $file): string => $file->url()),
            Action::make('delete')
                ->label(__('Delete permanently'))
                ->icon('lucide-trash-2')
                ->destructive()
                ->bulk()
                ->confirm(__('Are you sure you want to permanently delete the selected files?'))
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
        $listing->defaultSort('date', 'desc')->layouts(['grid', 'table']);
    }

    public function render(): View
    {
        return $this->view(['file' => $this->editedFile])->title($this->editing ? __('Edit File') : __('Files'));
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
    <x-file.dropzone
        model="uploads"
        id="file-dropzone"
        x-data="{ open: {{ Js::from($adding) }} }"
        x-on:toggle-file-dropzone.window="open = ! open"
        x-show="open"
        :x-cloak="! $adding"
    />
    <div @class(['grid items-start gap-8', 'lg:grid-cols-[minmax(0,2fr)_minmax(0,4fr)]' => $file])>
        @if ($file)
            <form wire:submit="save" wire:key="file-form-{{ $file->id }}" class="flex flex-col gap-6">
                <x-file.thumbnail :$file class="aspect-video h-auto w-full" />
                <dl class="grid grid-cols-[auto_minmax(0,1fr)] gap-x-4 gap-y-1 text-sm">
                    <dt class="text-muted-foreground">{{ __('File name') }}</dt>
                    <dd class="truncate">{{ $file->fileName() }}</dd>
                    <dt class="text-muted-foreground">{{ __('Type') }}</dt>
                    <dd>{{ $file->mimeType() }}</dd>
                    @if ($file->fileSize() !== null)
                        <dt class="text-muted-foreground">{{ __('Size') }}</dt>
                        <dd>{{ Number::fileSize($file->fileSize(), 1) }}</dd>
                    @endif
                    @if ($file->width() && $file->height())
                        <dt class="text-muted-foreground">{{ __('Dimensions') }}</dt>
                        <dd>{{ $file->width() }} × {{ $file->height() }}</dd>
                    @endif
                    <dt class="text-muted-foreground">{{ __('Uploaded') }}</dt>
                    <dd>
                        {{ $file->date->toDateFormat() }}
                        @if ($file->user)
                            {{ __('by :name', ['name' => $file->user->name]) }}
                        @endif
                    </dd>
                </dl>
                <x-ui.field>
                    <x-ui.field-label for="file-url">{{ __('File URL') }}</x-ui.field-label>
                    <div class="flex gap-2" x-data="{ copied: false }">
                        <x-ui.input
                            id="file-url"
                            :value="$file->url()"
                            readonly
                            class="flex-1"
                            x-on:focus="$el.select()"
                        />
                        <x-ui.button
                            type="button"
                            variant="outline"
                            size="icon"
                            :aria-label="__('Copy URL')"
                            x-on:click="navigator.clipboard.writeText({{ Js::from($file->url()) }}).then(() => { copied = true; setTimeout(() => copied = false, 2000) })"
                        >
                            <x-lucide-check x-show="copied" x-cloak />
                            <x-lucide-copy x-show="! copied" />
                        </x-ui.button>
                    </div>
                </x-ui.field>
                <x-schema :$schema :$values />
                <div class="flex gap-2">
                    <x-ui.button type="submit">{{ __('Update') }}</x-ui.button>
                    <x-ui.button type="button" variant="outline" wire:click="resetForm">{{ __('Cancel') }}</x-ui.button>
                </div>
            </form>
        @endif
        <x-listing :$listing />
    </div>
</div>
