<?php

use App\Entries\Menu;
use App\Enums\EntryStatus;
use App\Facades\EntryType;
use App\Facades\Filter;
use App\Models\Entry;
use App\Rules\SafeUrl;
use App\Schema\Component as SchemaComponent;
use App\Schema\Text;
use App\Schema\WithSchema;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

new class extends Component
{
    use WithSchema;

    /**
     * The menu being edited, or null when adding a new one.
     */
    public ?Menu $record = null;

    /**
     * The items of the menu in the order they are shown, each nested under the closest item above it of a lower depth.
     * Items leading to an entry hold its ID as `entry`, and the others their `url`.
     *
     * @var list<array{id: string, label: string, url: string|null, entry: string|null, depth: int}>
     */
    public array $items = [];

    /**
     * The IDs of the items whose fields are shown in the structure.
     *
     * @var list<string>
     */
    public array $expanded = [];

    /**
     * What the entries that may be added as items are searched for by name.
     */
    public string $search = '';

    /**
     * The IDs of the entries chosen to be added as items.
     *
     * @var list<string>
     */
    public array $selectedEntries = [];

    /**
     * The link being added as an item.
     *
     * @var array{label: string, url: string}
     */
    public array $link = ['label' => '', 'url' => ''];

    /**
     * The slug of the menu the switcher opens, or `new` for adding one.
     */
    public string $switchTo = '';

    /**
     * Open the given menu, or the one with the slug the editor is opened `from`, like a menu added by the theme
     * that is not saved yet, so saving it keeps the edits as a menu of its slug. On the page listing the menus, open the first
     * menu of the site, or else start adding a new one.
     */
    public function mount(?string $entry = null): void
    {
        // Authorized before `booted()` too, which runs after mounting, so the hooks only run for users who may edit the menu.
        abort_unless(Gate::allows(EntryType::get(Menu::$type)['can']), 403);

        $menu = match (true) {
            filled($entry) => Menu::withAnyStatus()->findOrFail($entry),
            request()->has('from') => Menu::named(request()->query('from')),
            request()->routeIs('dashboard.entries') => Menu::available()->first(),
            default => null,
        };

        $this->record = $menu?->exists ? $menu : null;

        $this->fillForm($menu ?? Filter::apply(['entry.new', 'entry.'.Menu::$type.'.new'], new Menu, request()->query()));
    }

    public function booted(): void
    {
        abort_unless(Gate::allows(EntryType::get(Menu::$type)['can']), 403);
    }

    /**
     * Open the menu chosen in the switcher, or start adding a new one.
     */
    public function updatedSwitchTo(string $slug): void
    {
        $url = $slug === 'new' ? route('dashboard.entries.create', Menu::$type) : Menu::available()->get($slug)?->editUrl();

        if ($url) {
            $this->redirect($url, navigate: true);
        }
    }

    /**
     * Add the link at the end of the menu.
     */
    public function addLink(): void
    {
        $this->validate([
            'link.label' => ['required', 'string', 'max:255'],
            'link.url' => ['required', 'string', 'max:2048', new SafeUrl],
        ], [], ['link.label' => __('label'), 'link.url' => __('URL')]);

        $this->items[] = ['id' => $this->newItemId(), 'label' => $this->link['label'], 'url' => $this->link['url'], 'entry' => null, 'depth' => 0];
        $this->reset('link');
    }

    /**
     * Add items leading to the chosen entries at the end of the menu.
     */
    public function addEntries(): void
    {
        $types = EntryType::withoutInternal()->keys();

        $this->validate([
            'selectedEntries' => ['required', 'array'],
            'selectedEntries.*' => [Rule::exists(Entry::class, 'id')->whereIn('status', Entry::publicStatuses())->whereIn('type', $types->all())],
        ], [], ['selectedEntries' => __('entries'), 'selectedEntries.*' => __('entry')]);

        foreach ($this->selectedEntries as $id) {
            $this->items[] = ['id' => $this->newItemId(), 'label' => '', 'url' => null, 'entry' => (string) $id, 'depth' => 0];
        }

        $this->reset('selectedEntries');
    }

    /**
     * Remove the item along with the items nested under it.
     */
    public function removeItem(string $id): void
    {
        $index = $this->indexOf($id);

        array_splice($this->items, $index, $this->branchEnd($index) - $index);
    }

    /**
     * Move the item, with the items nested under it, to the given position among the items nested under the given one,
     * or at the top level for `root`, as when it is dragged there, unless the given one is in its branch.
     */
    public function moveItem(string $id, int $position, string $parent = 'root'): void
    {
        $index = $this->indexOf($id);
        $branch = array_slice($this->items, $index, $this->branchEnd($index) - $index);

        if ($parent !== 'root' && in_array($parent, array_column($branch, 'id'), true)) {
            return;
        }

        $depth = $parent === 'root' ? 0 : $this->items[$this->indexOf($parent)]['depth'] + 1;
        $shift = $depth - $branch[0]['depth'];

        array_splice($this->items, $index, count($branch));

        // The items nested right under the parent once the branch is taken out, before which the branch goes.
        $start = $parent === 'root' ? 0 : $this->indexOf($parent) + 1;
        $end = $parent === 'root' ? count($this->items) : $this->branchEnd($start - 1);
        $siblings = array_values(array_filter(
            $end > $start ? range($start, $end - 1) : [],
            fn (int $sibling): bool => $this->items[$sibling]['depth'] === $depth,
        ));

        array_splice($this->items, $siblings[max(0, $position)] ?? $end, 0, array_map(fn (array $item): array => [...$item, 'depth' => $item['depth'] + $shift], $branch));
    }

    /**
     * Move the item, with the items nested under it, above the item above it of the same depth.
     */
    public function moveUp(string $id): void
    {
        $index = $this->indexOf($id);

        if (is_null($previous = $this->previousSibling($index))) {
            return;
        }

        $this->swapBranches($previous, $index);
    }

    /**
     * Move the item, with the items nested under it, below the item below it of the same depth.
     */
    public function moveDown(string $id): void
    {
        $index = $this->indexOf($id);

        if (is_null($next = $this->nextSibling($index))) {
            return;
        }

        $this->swapBranches($index, $next);
    }

    /**
     * Nest the item, with the items nested under it, under the item above it of the same depth, as its last child.
     */
    public function indent(string $id): void
    {
        $index = $this->indexOf($id);

        if (! $this->canIndent($index)) {
            return;
        }

        for ($nested = $index, $end = $this->branchEnd($index); $nested < $end; $nested++) {
            $this->items[$nested]['depth']++;
        }
    }

    /**
     * Move the item, with the items nested under it, out of the item it is nested under, right below that item's branch.
     */
    public function outdent(string $id): void
    {
        $index = $this->indexOf($id);

        if ($this->items[$index]['depth'] === 0) {
            return;
        }

        $parent = $index;
        while ($this->items[$parent]['depth'] >= $this->items[$index]['depth']) {
            $parent--;
        }

        $parentEnd = $this->branchEnd($parent);
        $branch = array_map(fn (array $item): array => [...$item, 'depth' => $item['depth'] - 1], array_slice($this->items, $index, $this->branchEnd($index) - $index));

        array_splice($this->items, $index, count($branch));
        array_splice($this->items, $parentEnd - count($branch), 0, $branch);
    }

    /**
     * Validate and store the menu, going on to edit it when it was just added, showing the fields of the invalid items.
     */
    public function save(): void
    {
        $form = $this->form();

        try {
            $this->validate(
                [...$form->getRules('values'), ...$this->itemRules()],
                [],
                [...$form->getValidationAttributes('values'), 'items.*.label' => __('label'), 'items.*.url' => __('URL'), 'items.*.entry' => __('entry')],
            );
        } catch (ValidationException $exception) {
            $this->expandInvalidItems(array_keys($exception->errors()));

            throw $exception;
        }

        $attributes = [...$form->cast($this->values), 'content' => $this->nest($this->depthsWithinBounds($this->items))];

        if ($this->record) {
            $this->record->update($attributes);

            $this->fillForm($this->record);

            $this->dispatch('toast', type: 'success', title: __(':type updated.', ['type' => __('Menu')]));

            return;
        }

        $menu = Menu::create([...$attributes, 'user_id' => Auth::id(), 'owner' => 'core']);

        $this->dispatch('toast', type: 'success', title: __(':type added.', ['type' => __('Menu')]));

        $this->redirectRoute('dashboard.entries.edit', ['type' => Menu::$type, 'entry' => $menu], navigate: true);
    }

    /**
     * Delete the menu, or for an edited menu added by the theme or a plugin, discard its edits, showing it as it was added
     * again, and go back to the menus.
     */
    public function deleteMenu(): void
    {
        abort_unless($this->record, 404);

        $isEdited = $this->record->isEdited();

        $this->record->forceDelete();

        $this->dispatch('toast', type: 'success', title: $isEdited ? __('Menu reset.') : __('Menu deleted.'));

        $this->redirectRoute('dashboard.entries', Menu::$type, navigate: true);
    }

    /**
     * Fill the form with the given menu, the one being edited or the new one being added, unsaved, as the `entry.new`
     * filters fill it, like a menu started from one the theme added.
     */
    protected function fillForm(Menu $menu): void
    {
        $this->fillValues($menu->only(['name', 'slug']));
        $this->items = $this->flatten(is_array($menu->content) ? $menu->content : []);
        $this->expanded = [];
        $this->switchTo = $menu->slug && Menu::available()->has($menu->slug) ? $menu->slug : '';
    }

    /**
     * @return array<string, list<mixed>>
     */
    protected function itemRules(): array
    {
        return [
            'items' => ['array'],
            'items.*.label' => ['required_without:items.*.entry', 'nullable', 'string', 'max:255'],
            'items.*.url' => ['required_without:items.*.entry', 'nullable', 'string', 'max:2048', new SafeUrl],
            // Entries that are drafts stay in the menu, shown once they are published.
            'items.*.entry' => ['nullable', Rule::exists(Entry::class, 'id')->whereNot('status', EntryStatus::Trash)->whereNotIn('type', EntryType::internal()->keys()->all())],
        ];
    }

    /**
     * Show the fields of the items with errors among the given error keys, like `items.2.url`.
     *
     * @param  list<string>  $keys
     */
    protected function expandInvalidItems(array $keys): void
    {
        foreach ($keys as $key) {
            if (preg_match('/^items\.(\d+)\./', $key, $matches) && isset($this->items[(int) $matches[1]])) {
                $this->expanded[] = $this->items[(int) $matches[1]]['id'];
            }
        }

        $this->expanded = array_values(array_unique($this->expanded));
    }

    /**
     * The given stored items as the items of the editor, with the items nested under each following it.
     *
     * @param  array<mixed>  $items
     * @return list<array{id: string, label: string, url: string|null, entry: string|null, depth: int}>
     */
    protected function flatten(array $items, int $depth = 0): array
    {
        return collect($items)
            ->filter(fn (mixed $item): bool => is_array($item))
            ->flatMap(fn (array $item): array => [
                [
                    'id' => $this->newItemId(),
                    'label' => is_string($item['label'] ?? null) ? $item['label'] : '',
                    'url' => array_key_exists('entry', $item) ? null : (is_string($item['url'] ?? null) ? $item['url'] : ''),
                    'entry' => array_key_exists('entry', $item) ? (string) $item['entry'] : null,
                    'depth' => $depth,
                ],
                ...$this->flatten(is_array($item['children'] ?? null) ? $item['children'] : [], $depth + 1),
            ])
            ->values()
            ->all();
    }

    /**
     * The given items of the editor with their depths kept to at most one more than the item above them.
     *
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    protected function depthsWithinBounds(array $items): array
    {
        $previous = -1;

        foreach ($items as $index => $item) {
            $items[$index]['depth'] = $previous = max(0, min((int) $item['depth'], $previous + 1));
        }

        return $items;
    }

    /**
     * The given items of the editor of the given depth, each with the branches of the items nested under it.
     *
     * @param  list<array<string, mixed>>  $items
     * @return list<array{item: array<string, mixed>, children: list<array<string, mixed>>}>
     */
    protected function branches(array $items, int $depth = 0): array
    {
        $branches = [];

        foreach ($items as $item) {
            if ($item['depth'] <= $depth || $branches === []) {
                $branches[] = ['item' => $item, 'children' => []];
            } else {
                $branches[array_key_last($branches)]['children'][] = $item;
            }
        }

        return array_map(fn (array $branch): array => [
            'item' => $branch['item'],
            'children' => $this->branches($branch['children'], $depth + 1),
        ], $branches);
    }

    /**
     * The given branches, or the branches of the items of the editor, as stored items nesting their children.
     *
     * @param  list<array<string, mixed>>  $items
     * @return list<array{label: string|null, url?: string, entry?: int, children: list<array<string, mixed>>}>
     */
    protected function nest(array $items): array
    {
        return array_map(fn (array $branch): array => $this->stored($branch), $this->branches($items));
    }

    /**
     * @param  array{item: array<string, mixed>, children: list<array<string, mixed>>}  $branch
     * @return array{label: string|null, url?: string, entry?: int, children: list<array<string, mixed>>}
     */
    protected function stored(array $branch): array
    {
        $item = $branch['item'];

        return [
            ...filled($item['entry'])
                ? ['entry' => (int) $item['entry'], 'label' => filled($item['label']) ? $item['label'] : null]
                : ['label' => $item['label'], 'url' => $item['url']],
            'children' => array_map(fn (array $child): array => $this->stored($child), $branch['children']),
        ];
    }

    protected function newItemId(): string
    {
        return Str::lower((string) Str::ulid());
    }

    protected function indexOf(string $id): int
    {
        $index = array_search($id, array_column($this->items, 'id'), true);

        abort_if($index === false, 404);

        return $index;
    }

    /**
     * The index right after the item and the items nested under it.
     */
    protected function branchEnd(int $index): int
    {
        $end = $index + 1;
        while ($end < count($this->items) && $this->items[$end]['depth'] > $this->items[$index]['depth']) {
            $end++;
        }

        return $end;
    }

    /**
     * The index of the closest item above the item of the same depth, nested under the same item, or null when it is the first.
     */
    protected function previousSibling(int $index): ?int
    {
        $previous = $index - 1;
        while ($previous >= 0 && $this->items[$previous]['depth'] > $this->items[$index]['depth']) {
            $previous--;
        }

        return $previous >= 0 && $this->items[$previous]['depth'] === $this->items[$index]['depth'] ? $previous : null;
    }

    /**
     * The index of the closest item below the item of the same depth, nested under the same item, or null when it is the last.
     */
    protected function nextSibling(int $index): ?int
    {
        $next = $this->branchEnd($index);

        return $next < count($this->items) && $this->items[$next]['depth'] === $this->items[$index]['depth'] ? $next : null;
    }

    /**
     * Determine if the item may be nested under the item above it of the same depth, which the first item of a level may not.
     */
    protected function canIndent(int $index): bool
    {
        return ! is_null($this->previousSibling($index));
    }

    /**
     * Swap the branch of the item at the first index with the branch of the item at the second, which follows it right after.
     */
    protected function swapBranches(int $first, int $second): void
    {
        $firstBranch = array_slice($this->items, $first, $second - $first);
        $secondBranch = array_slice($this->items, $second, $this->branchEnd($second) - $second);

        array_splice($this->items, $first, count($firstBranch) + count($secondBranch), [...$secondBranch, ...$firstBranch]);
    }

    /**
     * Which moves each item allows, keyed by its ID.
     *
     * @return array<string, array{up: bool, down: bool, indent: bool, outdent: bool}>
     */
    protected function moves(): array
    {
        return collect($this->items)->mapWithKeys(fn (array $item, int $index): array => [$item['id'] => [
            'up' => ! is_null($this->previousSibling($index)),
            'down' => ! is_null($this->nextSibling($index)),
            'indent' => $this->canIndent($index),
            'outdent' => $item['depth'] > 0,
        ]])->all();
    }

    /**
     * The published entries served on the site whose name matches the search, the latest ones without a search.
     *
     * @return Collection<int, Entry>
     */
    protected function searchResults(): Collection
    {
        return Entry::query()
            ->whereIn('type', EntryType::withoutInternal()->keys())
            ->when(
                filled($this->search),
                fn (Builder $query) => $query->whereLike('name', '%'.trim($this->search).'%')->orderBy('name'),
                fn (Builder $query) => $query->latest('date'),
            )
            ->limit(10)
            ->get(['id', 'type', 'name']);
    }

    /**
     * The entries the items lead to, keyed by ID, so the editor shows their names, and warns about the unpublished ones.
     *
     * @return Collection<int, Entry>
     */
    protected function itemEntries(): Collection
    {
        $ids = array_filter(array_column($this->items, 'entry'), filled(...));

        return $ids === [] ? collect() : Entry::withAnyStatus()->whereKey($ids)->get(['id', 'type', 'status', 'name'])->keyBy('id');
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
            Text::make('slug')
                ->label(__('Slug'))
                ->description(__('Blocks showing the menu refer to it by its slug.'))
                ->rules('alpha_dash', 'lowercase', 'max:255', Rule::unique(Entry::class, 'slug')->where('type', Menu::$type)->ignore($this->record)),
        ];
    }

    public function render(): View
    {
        $indexed = array_map(fn (array $item, int $index): array => [...$item, 'index' => $index], $this->items, array_keys($this->items));

        return $this->view()
            ->with([
                'tree' => $this->branches($this->depthsWithinBounds($indexed)),
                'moves' => $this->moves(),
                'itemEntries' => $this->itemEntries(),
                'searchResults' => $this->searchResults(),
                'menus' => Menu::available(),
            ])
            ->title(__('Menus'));
    }
};
?>

<form wire:submit="save" class="-m-4 grid flex-1 lg:grid-cols-[20rem_minmax(0,1fr)]">
    @teleport('#actions')
        <div class="flex flex-1 items-center justify-end gap-2">
            <x-ui.select
                :value="$switchTo"
                wire:model.live="switchTo"
                class="flex-1 md:absolute md:left-1/2 md:w-64 md:flex-none md:-translate-x-1/2"
            >
                <x-ui.select-trigger class="h-8 w-full" :aria-label="__('Switch menu')">
                    <x-ui.select-value :placeholder="__('New menu')" />
                </x-ui.select-trigger>
                <x-ui.select-content>
                    @foreach ($menus as $slug => $menu)
                        <x-ui.select-item :value="$slug">{{ $menu->name }}</x-ui.select-item>
                    @endforeach
                    <x-ui.select-separator />
                    <x-ui.select-item value="new">{{ __('New menu') }}</x-ui.select-item>
                </x-ui.select-content>
            </x-ui.select>
            <x-ui.button size="sm" wire:click="save" wire:loading.attr="disabled" wire:target="save">
                {{ $record ? __('Update') : __('Save') }}
            </x-ui.button>
        </div>
    @endteleport

    <aside class="border-b lg:border-r lg:border-b-0">
        <div class="flex flex-col gap-6 p-4 lg:sticky lg:top-26 lg:max-h-[calc(100svh-6.5rem)] lg:overflow-y-auto">
            <x-ui.tabs value="entries" class="gap-3">
                <x-ui.tabs-list class="w-full">
                    <x-ui.tabs-trigger value="entries" class="flex-1">{{ __('Add entries') }}</x-ui.tabs-trigger>
                    <x-ui.tabs-trigger value="link" class="flex-1">{{ __('Add link') }}</x-ui.tabs-trigger>
                </x-ui.tabs-list>

                <x-ui.tabs-content value="entries" class="flex flex-col gap-3">
                    <x-ui.input
                        type="search"
                        wire:model.live.debounce.300ms="search"
                        :placeholder="__('Search entries')"
                        :aria-label="__('Search entries')"
                        class="h-8"
                    />
                    <div class="flex flex-col gap-0.5" wire:loading.class="opacity-60" wire:target="search">
                        @forelse ($searchResults as $result)
                            <label
                                wire:key="result-{{ $result->id }}"
                                x-data="{ entry: {{ Js::from((string) $result->id) }} }"
                                class="hover:bg-accent flex cursor-pointer items-center gap-2 rounded-md px-2 py-1.5 text-sm"
                            >
                                <x-ui.checkbox
                                    x-effect="checked = $wire.selectedEntries.includes(entry)"
                                    x-on:click="
                                        $wire.$set(
                                            'selectedEntries',
                                            $wire.selectedEntries.includes(entry)
                                                ? $wire.selectedEntries.filter((selected) => selected !== entry)
                                                : [...$wire.selectedEntries, entry],
                                            false,
                                        )
                                    "
                                />
                                <span class="min-w-0 flex-1 truncate">{{ $result->name }}</span>
                                <x-ui.badge variant="secondary" class="shrink-0">
                                    {{ __(\App\Facades\EntryType::get($result->type)['name']) }}</x-ui.badge>
                            </label>
                        @empty
                            <p class="text-muted-foreground px-2 py-1.5 text-sm">{{ __('No entries found.') }}</p>
                        @endforelse
                    </div>
                    <x-ui.field-error :messages="[...$errors->get('selectedEntries'), ...$errors->get('selectedEntries.*')]" />
                    <div>
                        <x-ui.button variant="outline" size="sm" type="button" wire:click="addEntries">
                            <x-lucide-plus />
                            {{ __('Add to menu') }}
                        </x-ui.button>
                    </div>
                </x-ui.tabs-content>

                <x-ui.tabs-content value="link" class="flex flex-col gap-3">
                    <x-ui.field>
                        <x-ui.field-label for="menu-link-label">{{ __('Label') }}</x-ui.field-label>
                        <x-ui.input id="menu-link-label" wire:model="link.label" class="h-8" />
                        <x-ui.field-error :messages="$errors->get('link.label')" />
                    </x-ui.field>
                    <x-ui.field>
                        <x-ui.field-label for="menu-link-url">{{ __('URL') }}</x-ui.field-label>
                        <x-ui.input id="menu-link-url" wire:model="link.url" placeholder="/about" class="h-8" />
                        <x-ui.field-error :messages="$errors->get('link.url')" />
                    </x-ui.field>
                    <div>
                        <x-ui.button variant="outline" size="sm" type="button" wire:click="addLink">
                            <x-lucide-link />
                            {{ __('Add to menu') }}
                        </x-ui.button>
                    </div>
                </x-ui.tabs-content>
            </x-ui.tabs>

            <x-ui.separator />

            <section class="flex flex-col gap-4" aria-labelledby="menu-settings">
                <h2 id="menu-settings" class="text-sm font-medium">{{ __('Menu settings') }}</h2>
                <x-schema :$schema :$values />
                @if ($record)
                    <x-ui.button
                        variant="outline"
                        size="sm"
                        type="button"
                        @class(['text-destructive hover:text-destructive' => ! $record->isEdited()])
                        wire:click="deleteMenu"
                        wire:confirm="{{
                            $record->isEdited()
                            ? __('Are you sure you want to reset the menu? Your edits are discarded, showing the menu as it was added.')
                            : __('Are you sure you want to delete the menu? It is no longer shown wherever it was.')
                        }}"
                    >
                        @if ($record->isEdited())
                            <x-lucide-rotate-ccw />
                            {{ __('Reset menu') }}
                        @else
                            <x-lucide-trash-2 />
                            {{ __('Delete menu') }}
                        @endif
                    </x-ui.button>
                @endif
            </section>
        </div>
    </aside>

    <section class="min-w-0" aria-labelledby="menu-structure">
        <div class="flex items-center gap-2.5 border-b px-4 py-3">
            <x-lucide-menu class="text-muted-foreground size-4" />
            <h2 id="menu-structure" class="text-sm font-semibold">{{ __('Structure') }}</h2>
            <x-ui.badge variant="secondary">{{ trans_choice(':count item|:count items', count($items)) }}</x-ui.badge>
        </div>
        <div class="p-4">
            @if ($tree === [])
                <x-ui.empty>
                    <x-ui.empty-header>
                        <x-ui.empty-media variant="icon"><x-lucide-menu /></x-ui.empty-media>
                        <x-ui.empty-title>{{ __('No menu items yet') }}</x-ui.empty-title>
                        <x-ui.empty-description>
                            {{ __('Add entries or links from the panel on the left to build your menu.') }}</x-ui.empty-description>
                    </x-ui.empty-header>
                </x-ui.empty>
            @else
                <x-menu-editor.items :branches="$tree" parent="root" :$moves :$itemEntries />
            @endif
        </div>
    </section>
</form>
