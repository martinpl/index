{{--
    The items of the menu editor nested under the item with the given ID, or at the top level for `root`, as cards whose fields
    are shown while expanded. Items are dragged among the items of any level, each item allowing items to be dropped under it.
--}}

@props(['branches', 'parent', 'moves', 'itemEntries'])

@php
    use App\Enums\EntryStatus;
    use App\Facades\EntryType;
@endphp

<ul
    wire:sort="moveItem"
    wire:sort:group="menu-items"
    wire:sort:group-id="{{ $parent }}"
    wire:sort:config="{ fallbackOnBody: true, swapThreshold: 0.65 }"
    {{ $attributes->twMerge('flex flex-col gap-2') }}
>
    @foreach ($branches as $branch)
        @php
            $item = $branch['item'];
            $id = $item['id'];
            $index = $item['index'];
            $entry = filled($item['entry']) ? $itemEntries[(int) $item['entry']] ?? null : null;
            $title = filled($item['label']) ? $item['label'] : ($entry?->name ?? (filled($item['entry']) ? __('Deleted entry') : __('Untitled')));
            $move = $moves[$id];
        @endphp
        <li wire:key="item-{{ $id }}" wire:sort:item="{{ $id }}">
            <div class="bg-card rounded-lg border">
                <input
                    type="checkbox"
                    id="item-{{ $id }}-expanded"
                    class="peer sr-only"
                    wire:model="expanded"
                    value="{{ $id }}"
                />
                <div class="peer-focus-visible:[&_[data-toggle]]:ring-ring/50 peer-checked:[&_[data-chevron]]:rotate-180 peer-focus-visible:[&_[data-toggle]]:ring-[3px] flex items-center gap-2 px-2 py-1.5">
                    <span
                        wire:sort:handle
                        class="text-muted-foreground cursor-grab rounded-md p-1 active:cursor-grabbing"
                        title="{{ __('Drag to move') }}"
                    >
                        <x-lucide-grip-vertical class="size-4" />
                    </span>
                    <span class="min-w-0 flex-1 truncate text-sm font-medium">{{ $title }}</span>
                    @if ($entry && $entry->status !== EntryStatus::Publish->value)
                        <x-ui.badge variant="outline" class="shrink-0">{{ __('Not published') }}</x-ui.badge>
                    @endif
                    <x-ui.badge variant="secondary" class="shrink-0">
                        {{ filled($item['entry']) ? __(EntryType::get($entry?->type ?? '')['name'] ?? 'Entry') : __('Link') }}
                    </x-ui.badge>
                    <x-ui.dropdown-menu>
                        <x-ui.dropdown-menu-trigger>
                            <x-ui.button
                                variant="ghost"
                                size="icon"
                                type="button"
                                class="size-8"
                                :aria-label="__('Actions')"
                            >
                                <x-lucide-ellipsis />
                            </x-ui.button>
                        </x-ui.dropdown-menu-trigger>
                        <x-ui.dropdown-menu-content align="end">
                            <x-ui.dropdown-menu-item :disabled="! $move['up']" wire:click="moveUp('{{ $id }}')">
                                <x-lucide-arrow-up />
                                {{ __('Move up') }}
                            </x-ui.dropdown-menu-item>
                            <x-ui.dropdown-menu-item :disabled="! $move['down']" wire:click="moveDown('{{ $id }}')">
                                <x-lucide-arrow-down />
                                {{ __('Move down') }}
                            </x-ui.dropdown-menu-item>
                            <x-ui.dropdown-menu-item :disabled="! $move['indent']" wire:click="indent('{{ $id }}')">
                                <x-lucide-indent-increase />
                                {{ __('Nest under the item above') }}
                            </x-ui.dropdown-menu-item>
                            <x-ui.dropdown-menu-item :disabled="! $move['outdent']" wire:click="outdent('{{ $id }}')">
                                <x-lucide-indent-decrease />
                                {{ __('Move out of the submenu') }}
                            </x-ui.dropdown-menu-item>
                            <x-ui.dropdown-menu-separator />
                            <x-ui.dropdown-menu-item variant="destructive" wire:click="removeItem('{{ $id }}')">
                                <x-lucide-trash-2 />
                                {{ $branch['children'] ? __('Remove with its submenu') : __('Remove') }}
                            </x-ui.dropdown-menu-item>
                        </x-ui.dropdown-menu-content>
                    </x-ui.dropdown-menu>
                    <label
                        for="item-{{ $id }}-expanded"
                        data-toggle
                        class="hover:bg-accent inline-flex size-8 shrink-0 cursor-pointer items-center justify-center rounded-md"
                        title="{{ __('Edit item') }}"
                    >
                        <span class="sr-only">{{ __('Edit item') }}</span>
                        <x-lucide-chevron-down data-chevron class="size-4 transition-transform" />
                    </label>
                </div>
                <div class="hidden gap-3 border-t p-3 peer-checked:grid sm:grid-cols-2">
                    @if (filled($item['entry']))
                        <p class="text-muted-foreground text-sm sm:col-span-2">
                            @if (! $entry)
                                {{ __('The entry was deleted, so the item is not shown.') }}
                            @elseif ($entry->status !== EntryStatus::Publish->value)
                                {{ __('Leads to :entry, shown once it is published.', ['entry' => $entry->name]) }}
                            @endif
                        </p>
                    @endif
                    <x-ui.field @class(['sm:col-span-2' => filled($item['entry'])])>
                        <x-ui.field-label for="item-{{ $id }}-label">{{ __('Label') }}</x-ui.field-label>
                        <x-ui.input
                            id="item-{{ $id }}-label"
                            wire:model="items.{{ $index }}.label"
                            :placeholder="$entry?->name"
                            class="h-8"
                        />
                        <x-ui.field-error :messages="$errors->get('items.'.$index.'.label')" />
                    </x-ui.field>
                    @if (filled($item['entry']))
                        <x-ui.field-error class="sm:col-span-2" :messages="$errors->get('items.'.$index.'.entry')" />
                    @else
                        <x-ui.field>
                            <x-ui.field-label for="item-{{ $id }}-url">{{ __('URL') }}</x-ui.field-label>
                            <x-ui.input
                                id="item-{{ $id }}-url"
                                wire:model="items.{{ $index }}.url"
                                placeholder="/about"
                                class="h-8"
                            />
                            <x-ui.field-error :messages="$errors->get('items.'.$index.'.url')" />
                        </x-ui.field>
                    @endif
                </div>
            </div>
            <x-menu-editor.items
                :branches="$branch['children']"
                :parent="$id"
                :$moves
                :$itemEntries
                class="ms-6 mt-2 min-h-2"
            />
        </li>
    @endforeach
</ul>
