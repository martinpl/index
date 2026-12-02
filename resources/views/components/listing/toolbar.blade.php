@props(['listing'])

@php
    use App\Listing\Column;
    use App\Listing\Tab;

    ['columns' => $columns, 'tabs' => $tabs, 'state' => $state] = $listing;
    $tabs = collect($tabs)->filter(fn (Tab $tab, int $index): bool => $index === 0 || $tab->name === $state['tab'] || $state['counts'][$tab->name] > 0);
    $hideableColumns = collect($columns)->filter(fn (Column $column): bool => $column->isHideable());
    $filterableColumns = collect($columns)->filter(fn (Column $column): bool => $column->isFilterable());
    $sortableColumns = collect($columns)->filter(fn (Column $column): bool => $column->isSortable());
    $isSearchable = collect($columns)->contains(fn (Column $column): bool => $column->isSearchable());
    $isGrid = $state['layout'] === 'grid';
@endphp

<div class="flex flex-wrap items-center justify-between gap-2">
    @if ($tabs->isNotEmpty())
        <x-ui.tabs wire:key="listing-tabs-{{ $state['tab'] }}" :value="$state['tab']">
            <x-ui.tabs-list :aria-label="__('Tabs')">
                @foreach ($tabs as $tab)
                    <x-ui.tabs-trigger
                        wire:key="listing-tab-{{ $tab->name }}"
                        :value="$tab->name"
                        wire:click="$set('tab', '{{ $tab->name }}')"
                    >
                        {{ $tab->getLabel() }}
                        <x-ui.badge variant="outline" size="sm">{{ $state['counts'][$tab->name] }}</x-ui.badge>
                    </x-ui.tabs-trigger>
                @endforeach
            </x-ui.tabs-list>
        </x-ui.tabs>
    @endif
    <div class="flex w-full items-center gap-2 sm:w-auto">
        @if ($isSearchable)
            <x-ui.input
                type="search"
                size="sm"
                class="w-full sm:w-64"
                :placeholder="__('Search')"
                :aria-label="__('Search')"
                wire:model.live.debounce.300ms="search"
            >
                <x-slot:leading>
                    <x-lucide-search class="size-4" />
                </x-slot:leading>
            </x-ui.input>
        @endif

        @foreach ($filterableColumns as $column)
            <x-ui.select
                wire:key="listing-filter-{{ $column->name }}"
                class="w-44"
                :options="['' => __('All')] + $column->getOptions()"
                :value="$state['filters'][$column->name] ?? ''"
                :placeholder="$column->getLabel()"
                wire:model.live="filters.{{ $column->name }}"
            />
        @endforeach

        @if ($isGrid && $sortableColumns->isNotEmpty())
            <x-ui.dropdown-menu>
                <x-ui.dropdown-menu-trigger>
                    <x-ui.button variant="outline" size="sm" :aria-label="__('Sort')">
                        <x-lucide-arrow-down-up />
                    </x-ui.button>
                </x-ui.dropdown-menu-trigger>
                <x-ui.dropdown-menu-content align="end">
                    @foreach ($sortableColumns as $column)
                        <x-ui.dropdown-menu-item
                            wire:key="listing-sort-{{ $column->name }}"
                            wire:click="sortBy('{{ $column->name }}')"
                        >
                            {{ $column->getLabel() }}
                            @if ($state['sort'] === $column->name)
                                @if ($state['direction'] === 'asc')
                                    <x-lucide-arrow-up class="ms-auto" />
                                @else
                                    <x-lucide-arrow-down class="ms-auto" />
                                @endif
                            @endif
                        </x-ui.dropdown-menu-item>
                    @endforeach
                </x-ui.dropdown-menu-content>
            </x-ui.dropdown-menu>
        @endif

        @if (! $isGrid && $hideableColumns->isNotEmpty())
            <x-ui.dropdown-menu>
                <x-ui.dropdown-menu-trigger>
                    <x-ui.button variant="outline" size="sm" class="ms-auto" :aria-label="__('Columns')">
                        <x-lucide-columns-3 />
                    </x-ui.button>
                </x-ui.dropdown-menu-trigger>
                <x-ui.dropdown-menu-content align="end">
                    @foreach ($hideableColumns as $column)
                        <x-ui.dropdown-menu-checkbox-item
                            :checked="! in_array($column->name, $state['hiddenColumns'], true)"
                            wire:click="toggleColumn('{{ $column->name }}')"
                        >
                            {{ $column->getLabel() }}
                        </x-ui.dropdown-menu-checkbox-item>
                    @endforeach
                </x-ui.dropdown-menu-content>
            </x-ui.dropdown-menu>
        @endif

        @if (count($state['layouts']) > 1)
            <div class="flex items-center gap-0.5 rounded-md border p-0.5" role="group" aria-label="{{ __('Layout') }}">
                @foreach (['table' => ['label' => __('Table'), 'icon' => 'lucide-list'], 'grid' => ['label' => __('Grid'), 'icon' => 'lucide-layout-grid']] as $layout => $option)
                    <x-ui.button
                        wire:key="listing-layout-{{ $layout }}"
                        variant="ghost"
                        size="icon-xs"
                        @class(['bg-accent text-accent-foreground' => $state['layout'] === $layout])
                        :aria-label="$option['label']"
                        :aria-pressed="$state['layout'] === $layout ? 'true' : 'false'"
                        :title="$option['label']"
                        wire:click="$set('layout', '{{ $layout }}')"
                    >
                        <x-dynamic-component :component="$option['icon']" />
                    </x-ui.button>
                @endforeach
            </div>
        @endif
    </div>
</div>
