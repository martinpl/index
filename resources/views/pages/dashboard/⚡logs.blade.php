<?php

use App\Enums\LogLevel;
use App\Listing\Action;
use App\Listing\Column;
use App\Listing\WithListing;
use App\Support\LogReader;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Js;
use Illuminate\Support\Number;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Symfony\Component\Finder\SplFileInfo;

new class extends Component
{
    use WithListing;

    /**
     * The name of the log file whose entries are listed, the last written one by default.
     */
    #[Url]
    public ?string $file = null;

    /**
     * The key of the entry whose details are shown.
     */
    #[Locked]
    public ?int $viewing = null;

    protected LogReader $reader;

    public function boot(LogReader $reader): void
    {
        $this->reader = $reader;
    }

    public function booted(): void
    {
        abort_unless(Auth::user()?->canManageLogs(), 403);
    }

    public function mount(): void
    {
        $this->file = $this->currentFile?->getFilename();
    }

    public function updatedFile(): void
    {
        $this->viewing = null;
        $this->resetPage();
    }

    /**
     * Delete the log file with the given name, rather than the listed one, as another may have been written to since.
     */
    public function delete(string $name): void
    {
        $file = $this->files->get($name) ?? abort(404);

        if (! File::delete($file->getPathname())) {
            $this->dispatch('toast', type: 'error', title: __(':file could not be deleted.', ['file' => $name]));

            return;
        }

        unset($this->files, $this->currentFile, $this->entries);
        $this->file = $this->currentFile?->getFilename();
        $this->viewing = null;
        $this->resetPage();

        $this->dispatch('toast', type: 'success', title: __(':file deleted.', ['file' => $name]));
    }

    /**
     * @return Collection<string, SplFileInfo>
     */
    #[Computed]
    public function files(): Collection
    {
        return $this->reader->files();
    }

    #[Computed]
    public function currentFile(): ?SplFileInfo
    {
        return $this->files->get($this->file) ?? $this->files->first();
    }

    /**
     * @return Collection<int, array{logged_at: CarbonImmutable, level: LogLevel, source: string, summary: string, exception: string|null, text: string}>
     */
    #[Computed]
    public function entries(): Collection
    {
        return $this->currentFile ? $this->reader->entries($this->currentFile) : collect();
    }

    /**
     * @return Collection<int, array{logged_at: CarbonImmutable, level: LogLevel, source: string, summary: string, exception: string|null, text: string}>
     */
    protected function records(): Collection
    {
        return $this->entries;
    }

    /**
     * @return list<Column>
     */
    protected function columns(): array
    {
        return [
            // The whole text is searched, so entries are found by a class or file in their stack trace too.
            Column::make('text')
                ->label(__('Message'))
                ->searchable()
                ->hideable(false)
                ->render(fn (array $entry): Htmlable => new HtmlString('<p class="line-clamp-1 break-all whitespace-normal">'.e($entry['summary']).'</p>'))
                ->description(fn (array $entry): ?string => $entry['exception']),
            Column::make('level')
                ->label(__('Level'))
                ->options(collect(LogLevel::cases())->mapWithKeys(fn (LogLevel $level): array => [$level->value => $level->label()])->all())
                ->filterable()
                ->render(fn (array $entry): View => view('components.ui.badge', ['tone' => $entry['level']->tone(), 'slot' => $entry['level']->label()])),
            Column::make('source')
                ->label(__('Source'))
                ->options(fn (): array => $this->entries->pluck('source', 'source')->sortKeys()->all())
                ->filterable(),
            Column::make('logged_at')->label(__('Date'))->dateTime(),
        ];
    }

    /**
     * @return list<Action>
     */
    protected function actions(): array
    {
        return [
            Action::make('details')
                ->label(__('Details'))
                ->icon('lucide-info')
                ->handle(function (Collection $entries): void {
                    $this->viewing = $entries->keys()->first();

                    $this->dispatch('open-dialog-log-entry');
                }),
            Action::make('copy')
                ->label(__('Copy to clipboard'))
                ->icon('lucide-copy')
                ->handle(fn (Collection $entries) => $this->copy($entries->first()['text'])),
        ];
    }

    /**
     * Copy the text in the browser, which tells whether it could, as browsers only allow it on secure sites.
     */
    protected function copy(string $text): void
    {
        $text = Js::from($text);
        $copied = Js::from(__('Copied to clipboard.'));
        $failed = Js::from(__('Could not copy to clipboard.'));

        $this->js("(async () => navigator.clipboard.writeText($text))().then(() => toast.success($copied), () => toast.error($failed))");
    }

    public function render(): View
    {
        return $this->view()->title(__('Logs'));
    }
};
?>

<div class="flex flex-col gap-4">
    @if ($this->currentFile)
        <div class="flex flex-wrap items-center gap-2">
            <x-ui.select
                class="w-64"
                :options="$this->files->map(fn (SplFileInfo $file): string => $file->getFilename().' ('.Number::fileSize($file->getSize()).')')->all()"
                :value="$this->currentFile->getFilename()"
                :placeholder="__('Log file')"
                wire:model.live="file"
            />
            <x-ui.button variant="outline" wire:click="$refresh" wire:loading.attr="disabled" wire:target="$refresh">
                <x-lucide-refresh-cw wire:loading.class="animate-spin" wire:target="$refresh" />
                {{ __('Refresh') }}
            </x-ui.button>
            <x-ui.button
                variant="outline"
                :href="route('dashboard.logs.download', $this->currentFile->getFilename())"
                download
            >
                <x-lucide-download />
                {{ __('Download') }}
            </x-ui.button>
            <x-ui.button
                variant="outline"
                class="text-destructive"
                wire:click="delete({{ Js::from($this->currentFile->getFilename()) }})"
                :wire:confirm="__('Are you sure you want to delete :file? Its entries will be permanently deleted.', ['file' => $this->currentFile->getFilename()])"
            >
                <x-lucide-trash-2 />
                {{ __('Delete') }}
            </x-ui.button>
            @if ($this->reader->isTruncated($this->currentFile))
                <p class="text-muted-foreground text-sm">
                    {{ __('Only the entries in the last :size of the file are listed.', ['size' => Number::fileSize(LogReader::MAX_BYTES)]) }}
                </p>
            @endif
        </div>
    @endif

    <x-listing :$listing />

    <x-ui.dialog id="log-entry">
        <x-ui.dialog-content class="max-h-[calc(100svh-4rem)] overflow-y-auto sm:max-w-4xl">
            @if ($entry = $this->entries->get($viewing))
                <x-ui.dialog-header>
                    <x-ui.dialog-title class="line-clamp-3 break-all">{{ $entry['summary'] }}</x-ui.dialog-title>
                    <x-ui.dialog-description class="flex flex-wrap items-center gap-2">
                        <x-ui.badge :tone="$entry['level']->tone()">{{ $entry['level']->label() }}</x-ui.badge>
                        <span>{{ $entry['logged_at']->toDateTimeFormat() }}</span>
                        <span class="font-mono">{{ $entry['source'] }}</span>
                    </x-ui.dialog-description>
                </x-ui.dialog-header>

                <div class="flex min-w-0 flex-col gap-2" x-data="{ copied: false }" wire:key="log-entry-{{ $viewing }}">
                    <pre
                        x-ref="text"
                        class="bg-muted max-h-[60svh] overflow-auto rounded-md p-3 font-mono text-xs break-all whitespace-pre-wrap"
                    >{{ $entry['text'] }}</pre>
                    <x-ui.button
                        variant="outline"
                        size="sm"
                        class="self-start"
                        x-on:click="
                            navigator.clipboard.writeText($refs.text.textContent).then(() => {
                                copied = true;
                                setTimeout(() => (copied = false), 2000);
                            })
                        "
                    >
                        <x-lucide-check x-show="copied" x-cloak />
                        <x-lucide-copy x-show="! copied" />
                        {{ __('Copy to clipboard') }}
                    </x-ui.button>
                </div>
            @else
                <x-ui.dialog-header>
                    <x-ui.dialog-title>{{ __('Entry not found') }}</x-ui.dialog-title>
                    <x-ui.dialog-description>
                        {{ __('The log file has been cleared or has grown since.') }}
                    </x-ui.dialog-description>
                </x-ui.dialog-header>
            @endif
        </x-ui.dialog-content>
    </x-ui.dialog>
</div>
