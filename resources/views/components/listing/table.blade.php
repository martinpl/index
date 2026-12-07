@props(['listing'])

@php
    use App\Listing\Action;
    use App\Listing\Column;

    ['records' => $records, 'columns' => $columns, 'actions' => $actions, 'state' => $state] = $listing;
    $columns = collect($columns)->reject(fn (Column $column): bool => in_array($column->name, $state['hiddenColumns'], true));
    $isSelectable = collect($actions)->contains(fn (Action $action): bool => $action->isBulk());
    $keys = collect($records->items())->keys()->map(fn (int|string $key): string => (string) $key);
@endphp

<x-ui.table variant="card" wire:loading.class="opacity-60">
    <x-ui.table-header>
        <x-ui.table-row class="bg-muted/40">
            @if ($state['reorderColumn'])
                <x-ui.table-head class="w-8 ps-3 pe-0" :aria-sort="$state['isReorderable'] ? 'ascending' : null">
                    <button
                        @class([
                            'hover:text-foreground flex items-center',
                            'text-muted-foreground' => ! $state['isReorderable'],
                        ])
                        title="{{ __('Custom order') }}"
                        aria-label="{{ __('Custom order') }}"
                        wire:click="sortBy({{ Js::from($state['reorderColumn']) }}, 'asc')"
                    >
                        <x-lucide-arrow-down-up class="size-4" />
                    </button>
                </x-ui.table-head>
            @endif
            @if ($isSelectable)
                <x-ui.table-head class="w-10 ps-3">
                    <x-listing.select-all :$keys />
                </x-ui.table-head>
            @endif
            @foreach ($columns as $column)
                <x-ui.table-head
                    wire:key="listing-head-{{ $column->name }}"
                    :aria-sort="$state['sort'] === $column->name ? ($state['direction'] === 'asc' ? 'ascending' : 'descending') : null"
                >
                    @if ($column->isSortable())
                        <button
                            type="button"
                            class="hover:text-foreground -ms-1 inline-flex items-center gap-1 rounded px-1"
                            wire:click="sortBy('{{ $column->name }}')"
                        >
                            {{ $column->getLabel() }}
                            @if ($state['sort'] === $column->name)
                                @if ($state['direction'] === 'asc')
                                    <x-lucide-arrow-up class="size-3.5" />
                                @else
                                    <x-lucide-arrow-down class="size-3.5" />
                                @endif
                            @else
                                <x-lucide-chevrons-up-down class="text-muted-foreground size-3.5" />
                            @endif
                        </button>
                    @else
                        {{ $column->getLabel() }}
                    @endif
                </x-ui.table-head>
            @endforeach
        </x-ui.table-row>
    </x-ui.table-header>
    <x-ui.table-body :wire:sort="$state['isReorderable'] ? 'reorder' : null">
        @forelse ($records as $key => $record)
            @php($rowActions = array_filter($actions, fn (Action $action): bool => $action->isVisibleFor($record)))
            <x-ui.table-row
                class="group data-dragging:opacity-50"
                wire:key="listing-row-{{ $key }}"
                :data-state="in_array((string) $key, $state['selected'], true) ? 'selected' : null"
                :wire:sort:item="$state['isReorderable'] ? $key : null"
                :draggable="$state['isDraggable'] ? 'true' : null"
                :x-data="$state['isDraggable'] ? 'listingDrag('.Js::from((string) $key).', '.Js::from(__(':count selected')).')' : null"
                :x-on:dragstart="$state['isDraggable'] ? 'start' : null"
                :x-on:dragend="$state['isDraggable'] ? 'end' : null"
            >
                @if ($state['reorderColumn'])
                    <x-ui.table-cell class="ps-3 pe-0">
                        @if ($state['isReorderable'])
                            <button
                                type="button"
                                class="text-muted-foreground hover:text-foreground flex cursor-grab items-center active:cursor-grabbing"
                                aria-label="{{ __('Reorder') }}"
                                wire:sort:handle
                            >
                                <x-lucide-grip-vertical class="size-4" />
                            </button>
                        @endif
                    </x-ui.table-cell>
                @endif
                @if ($isSelectable)
                    <x-ui.table-cell class="ps-3">
                        <x-listing.select :$key />
                    </x-ui.table-cell>
                @endif
                @foreach ($columns as $column)
                    <x-ui.table-cell
                        wire:key="listing-cell-{{ $key }}-{{ $column->name }}"
                        @class(['font-medium' => $loop->first])
                    >
                        @php($image = $column->getImage($record))
                        <div @class(['flex items-center gap-3' => $image])>
                            @if ($image)
                                <div class="bg-muted size-12 shrink-0 overflow-hidden rounded-md *:size-full">
                                    {{ $image }}
                                </div>
                            @endif
                            <div class="min-w-0">
                                {{ $column->getContent($record) }}
                                @if (filled($description = $column->getDescription($record)))
                                    <div class="text-muted-foreground truncate text-xs font-normal">
                                        {{ $description }}
                                    </div>
                                @endif
                                @if ($loop->first && $rowActions)
                                    <x-listing.actions
                                        :actions="$rowActions"
                                        :$record
                                        :$key
                                        class="mt-1 sm:opacity-0 sm:group-focus-within:opacity-100 sm:group-hover:opacity-100"
                                    />
                                @endif
                            </div>
                        </div>
                    </x-ui.table-cell>
                @endforeach
            </x-ui.table-row>
        @empty
            <x-ui.table-row class="hover:bg-transparent">
                <x-ui.table-cell :colspan="$columns->count() + ($isSelectable ? 1 : 0) + ($state['reorderColumn'] ? 1 : 0)">
                    <x-listing.empty />
                </x-ui.table-cell>
            </x-ui.table-row>
        @endforelse
    </x-ui.table-body>
</x-ui.table>
