@props(['actions', 'record', 'key'])

<div {{ $attributes->twMerge('text-muted-foreground flex flex-wrap items-center gap-x-1.5 text-xs font-normal') }}>
    @foreach ($actions as $action)
        @if (! $loop->first)
            <span aria-hidden="true">|</span>
        @endif
        <x-ui.button
            variant="link"
            size="xs"
            @class(['h-auto p-0', 'text-destructive' => $action->isDestructive()])
            :href="$action->getUrl($record)"
            :wire:click="$action->getUrl($record) ? null : 'runAction('.Js::from($action->name).', '.Js::from($key).')'"
            :wire:confirm="$action->getConfirmation($record)"
        >
            {{ $action->getLabel() }}
        </x-ui.button>
    @endforeach
</div>
