@props(['listing'])

@php
    use App\Listing\Action;

    ['records' => $records, 'columns' => $columns, 'actions' => $actions, 'state' => $state] = $listing;
    $primaryColumn = $columns[0] ?? null;
    $isSelectable = collect($actions)->contains(fn (Action $action): bool => $action->isBulk());
@endphp

<div class="grid grid-cols-[repeat(auto-fill,minmax(12rem,1fr))] gap-4" wire:loading.class="opacity-60">
    @forelse ($records as $key => $record)
        @php($cardActions = array_filter($actions, fn (Action $action): bool => $action->isVisibleFor($record)))
        @php($isSelected = in_array((string) $key, $state['selected'], true))
        <div
            wire:key="listing-card-{{ $key }}"
            @class([
                'group bg-card relative flex flex-col gap-2 rounded-xl border p-2 shadow-xs data-dragging:opacity-50',
                'ring-primary ring-2' => $isSelected,
            ])
            @if ($isSelected) data-state="selected" @endif
            @if ($state['isDraggable'])
                draggable="true"
                x-data="listingDrag({{ Js::from((string) $key) }}, {{ Js::from(__(':count selected')) }})"
                x-on:dragstart="start"
                x-on:dragend="end"
            @endif
        >
            <div class="bg-muted aspect-4/3 overflow-hidden rounded-lg *:size-full *:rounded-none">
                {{ $primaryColumn?->getImage($record) }}
            </div>
            @if ($isSelectable)
                <x-listing.select
                    :$key
                    @class([
                        'bg-background absolute top-4 left-4',
                        'sm:opacity-0 sm:group-focus-within:opacity-100 sm:group-hover:opacity-100' => ! $isSelected,
                    ])
                />
            @endif
            <div class="flex min-w-0 flex-col gap-1 px-1 pb-1">
                <div class="truncate text-sm font-medium">{{ $primaryColumn?->getContent($record) }}</div>
                @if (filled($description = $primaryColumn?->getDescription($record)))
                    <div class="text-muted-foreground truncate text-xs">{{ $description }}</div>
                @endif
                @if ($cardActions)
                    <x-listing.actions :actions="$cardActions" :$record :$key />
                @endif
            </div>
        </div>
    @empty
        <x-listing.empty class="col-span-full rounded-xl border" />
    @endforelse
</div>
