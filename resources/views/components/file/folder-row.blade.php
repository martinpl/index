{{--
    A place of the folder sidebar of the file library, listing its files when clicked by setting the `folder` property to the
    given `value`. When `droppable`, files dragged from the listing are dropped on it, moved into the folder whose ID is `drop`,
    or out of their folder when it is null. Takes the actions of the place as its slot.
--}}
@props([
    'label',
    'icon',
    'count',
    'value' => null,
    'current' => false,
    'depth' => 0,
    'droppable' => false,
    'drop' => null,
])

<div
    @class([
        'group flex items-center gap-1 rounded-md pe-1',
        'bg-accent text-accent-foreground' => $current,
        'hover:bg-accent/50' => ! $current,
    ])
    @if ($droppable)
        x-data="listingDropTarget('dropFiles', {{ Js::from($drop) }})"
        x-on:dragenter="enter"
        x-on:dragover="move"
        x-on:dragleave="leave"
        x-on:drop="drop"
        x-bind:class="over && 'ring-primary bg-primary/10 ring-2 ring-inset'"
    @endif
    {{ $attributes }}
>
    <button
        type="button"
        wire:click="$set('folder', {{ Js::from($value) }})"
        class="focus-visible:ring-ring/50 flex min-w-0 flex-1 items-center gap-2 rounded-md py-1.5 pe-1 text-start text-sm outline-none focus-visible:ring-[3px]"
        style="padding-inline-start: {{ 0.5 + $depth }}rem"
        @if ($current) aria-current="true" @endif
    >
        <x-dynamic-component :component="$icon" class="text-muted-foreground size-4 shrink-0" />
        <span class="truncate">{{ $label }}</span>
        <span class="text-muted-foreground ms-auto text-xs tabular-nums">{{ $count }}</span>
    </button>
    {{ $slot }}
</div>
