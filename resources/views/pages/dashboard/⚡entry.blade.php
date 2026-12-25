<?php

use App\Actions\SaveEntry;
use App\Blocks\WithBlocks;
use App\Enums\EntryStatus;
use App\Facades\BlockType;
use App\Facades\EntryType;
use App\Facades\Filter;
use App\Facades\Meta;
use App\Facades\TermType;
use App\Models\Entry;
use App\Models\Term;
use App\Schema\Component as SchemaComponent;
use App\Schema\Select;
use App\Schema\Text;
use App\Schema\WithSchema;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

new class extends Component
{
    use WithBlocks;
    use WithSchema;

    public string $type;

    /**
     * The entry being edited, or null when adding a new one.
     */
    public ?Entry $record = null;

    public string $name = '';

    /**
     * The IDs of the chosen terms, keyed by the term types of the entry type.
     *
     * @var array<string, list<string>>
     */
    public array $terms = [];

    public function mount(string $type, ?string $entry = null): void
    {
        abort_unless(EntryType::has($type), 404);
        // Authorized before `booted()` too, which runs after mounting, so the hooks only run for users who may edit the entry.
        abort_unless(Gate::allows(EntryType::get($type)['can']), 403);

        $this->type = $type;
        $this->record = $entry ? Entry::withAnyStatus()->whereType($type)->findOrFail($entry) : null;

        $filled = $this->record ?? Filter::apply(['entry.new', "entry.$type.new"], new ($this->model())(['type' => $type]), request()->query());

        $this->name = $filled->name ?? '';
        $this->fillEntryValues($filled);
        $this->fillBlocks($filled->content ?? []);
        $this->fillTerms();
    }

    public function booted(): void
    {
        abort_unless(Gate::allows(EntryType::get($this->type)['can']), 403);
    }

    /**
     * Validate and store the entry, going on to edit it when it was just added.
     */
    public function save(SaveEntry $saveEntry): void
    {
        $form = $this->form();

        try {
            $this->validate(
                Filter::apply(['entry.rules', "entry.{$this->type}.rules"], ['name' => ['required', 'string', 'max:255'], ...$form->getRules('values'), ...$this->blockRules(), ...$this->termRules()], $this->record, $this->blocks),
                [],
                ['name' => __('title'), ...$form->getValidationAttributes('values'), ...$this->blockValidationAttributes(), ...$this->termValidationAttributes()],
            );
        } catch (ValidationException $exception) {
            $this->selectInvalidBlock(array_keys($exception->errors()));

            throw $exception;
        }

        $values = $form->cast($this->values);
        $entry = $saveEntry($this->record ?? new ($this->model())(['type' => $this->type, 'user_id' => Auth::id(), 'owner' => 'core']), [
            'name' => $this->name,
            ...Arr::only($values, ['slug', 'status']),
            'meta' => Arr::except($values, ['slug', 'status']),
            'blocks' => $this->blocks,
            'terms' => $this->termTypes()->map(fn (array $termType): array => array_map(intval(...), $this->terms[$termType['key']] ?? []))->all(),
        ]);
        $typeName = __(EntryType::get($this->type)['name']);

        if ($this->record) {
            $this->fillEntryValues($this->record);
            $this->fillBlocks($this->record->content);
            $this->fillTerms();

            $this->dispatch('toast', type: 'success', title: __(':type updated.', ['type' => $typeName]));

            return;
        }

        $this->dispatch('toast', type: 'success', title: __(':type added.', ['type' => $typeName]));

        $this->redirectRoute('dashboard.entries.edit', ['type' => $this->type, 'entry' => $entry], navigate: true);
    }

    /**
     * The class of the entries of the type, which new entries are made as.
     *
     * @return class-string<Entry>
     */
    protected function model(): string
    {
        return EntryType::get($this->type)['model'];
    }

    /**
     * Determine if the entries of the type are internal, used by the site without being its content, like sections.
     */
    protected function isInternal(): bool
    {
        return (new ($this->model()))->isInternal();
    }

    /**
     * The block types the editor of the entry type offers, like the content block in the editor of layouts.
     */
    protected function blockTypes(): Collection
    {
        return BlockType::for($this->type);
    }

    /**
     * The term types the entry type belongs to.
     *
     * @return Collection<string, array{key: string, name: string, entry_types: list<string>}>
     */
    protected function termTypes(): Collection
    {
        return TermType::list()->filter(fn (array $termType): bool => in_array($this->type, $termType['entry_types']));
    }

    protected function fillTerms(): void
    {
        $this->terms = $this->termTypes()
            ->map(fn (array $termType): array => $this->record?->terms()->whereType($termType['key'])->pluck('id')->map(fn (int $id): string => (string) $id)->all() ?? [])
            ->all();
    }

    /**
     * @return array<string, list<mixed>>
     */
    protected function termRules(): array
    {
        return $this->termTypes()->flatMap(fn (array $termType): array => [
            "terms.{$termType['key']}" => ['array'],
            "terms.{$termType['key']}.*" => ['integer', Rule::exists(Term::class, 'id')->where('type', $termType['key'])],
        ])->all();
    }

    /**
     * @return array<string, string>
     */
    protected function termValidationAttributes(): array
    {
        return $this->termTypes()
            ->mapWithKeys(fn (array $termType): array => ["terms.{$termType['key']}.*" => Str::lower(__($termType['name']))])
            ->all();
    }

    /**
     * Fill the status, slug and meta from the entry being edited, or from the new one being added.
     */
    protected function fillEntryValues(Entry $entry): void
    {
        $this->fillValues([...$entry->metaValues(), ...$entry->only(['slug', 'status'])]);
    }

    /**
     * @return list<SchemaComponent>
     */
    protected function schema(): array
    {
        return [
            Select::make('status')
                ->label(__('Status'))
                ->options([EntryStatus::Draft->value => __('Draft'), EntryStatus::Publish->value => __('Published')])
                ->default(EntryStatus::Draft->value)
                ->required()
                ->visible(fn (): bool => ! $this->isInternal()),
            Text::make('slug')
                ->label(__('Slug'))
                ->rules('alpha_dash', 'lowercase', 'max:255', Rule::unique(Entry::class, 'slug')->where('type', $this->type)->ignore($this->record)),
            ...Meta::group(EntryType::metaLocations($this->type))->getSchema(),
        ];
    }

    public function render(): View
    {
        $typeName = __(EntryType::get($this->type)['name']);

        return $this->view()->title($this->record ? __('Edit :type', ['type' => $typeName]) : __('Add :type', ['type' => $typeName]));
    }
};
?>

<form wire:submit="save" class="-m-4 grid flex-1 xl:grid-cols-[15rem_minmax(0,1fr)_20rem]">
    @assets
        {!! \App\Facades\Assets::render('editor') !!}
    @endassets
    @teleport('#actions')
        <div class="flex flex-1 items-center justify-end gap-2">
            <x-ui.field class="flex-1 md:absolute md:left-1/2 md:w-md md:-translate-x-1/2">
                <x-ui.input
                    wire:model="name"
                    :placeholder="__('Add title')"
                    :aria-label="__('Title')"
                    class="text-center font-medium"
                />
                <x-ui.field-error :messages="$errors->get('name')" />
            </x-ui.field>
            <div class="flex shrink-0 gap-2">
                @if ($url = $record?->url())
                    <x-ui.button :href="$url" variant="outline" size="sm" target="_blank">
                        <x-lucide-external-link />
                        {{ __('View') }}
                    </x-ui.button>
                @endif
                <x-ui.button size="sm" wire:click="save" wire:loading.attr="disabled" wire:target="save">
                    {{ $record ? __('Update') : __('Save') }}
                </x-ui.button>
            </div>
        </div>
    @endteleport

    <aside class="border-r">
        <div class="p-3 xl:sticky xl:top-26 xl:max-h-[calc(100svh-6.5rem)] xl:overflow-y-auto">
            <x-block-editor.structure :$blocks :$blockTypes :$selectedBlock />
        </div>
    </aside>

    <x-block-editor.preview :$blocks :$blockTypes :$selectedBlock :$values class="mx-auto w-full" />

    <aside class="border-l">
        <div class="flex flex-col gap-4 p-4 xl:sticky xl:top-26 xl:max-h-[calc(100svh-4rem)] xl:overflow-y-auto">
            <x-ui.tabs
                wire:key="settings-tabs-{{ $selectedBlock ? 'block' : 'entry' }}"
                :value="$selectedBlock ? 'block' : 'entry'"
            >
                <x-ui.tabs-list class="w-full">
                    <x-ui.tabs-trigger value="entry" class="flex-1" wire:click="selectBlock(null)">
                        {{ __(\App\Facades\EntryType::get($type)['name']) }}
                    </x-ui.tabs-trigger>
                    <x-ui.tabs-trigger value="block" class="flex-1" :disabled="! $selectedBlock">
                        {{ __('Block') }}
                    </x-ui.tabs-trigger>
                </x-ui.tabs-list>
            </x-ui.tabs>

            @if ($selectedBlock)
                <x-block-editor.settings :$blocks :$blockTypes :$selectedBlock />
            @else
                <x-schema :$schema :$values />
            @endif
        </div>
    </aside>
</form>
