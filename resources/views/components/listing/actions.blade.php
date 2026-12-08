@props(['actions', 'record', 'key'])

<div {{ $attributes->twMerge('text-muted-foreground flex flex-wrap items-center gap-x-1.5 text-xs font-normal') }}>
    @foreach ($actions as $action)
        @if (! $loop->first)
            <span aria-hidden="true">|</span>
        @endif
        @php
            $url = $action->getUrl($record);
            $run = 'runAction('.Js::from($action->name).', '.Js::from($key).')';
            $confirmation = $action->getConfirmation($record);

            // Handled actions with a URL are buttons rather than links, so Tab reaches them in browsers skipping links, like Safari,
            // and open their URL in a new tab when clicked with the middle button or a modifier key, like links do.
            $opensUrl = $url && $action->isHandled();
            $open = 'window.open('.Js::from($url).', \'_blank\')';
        @endphp
        <x-ui.button
            variant="link"
            size="xs"
            @class(['h-auto p-0', 'text-destructive' => $action->isDestructive()])
            :href="$opensUrl ? null : $url"
            :wire:click="$url ? null : $run"
            :wire:confirm="$url ? null : $confirmation"
            :x-on:click="$opensUrl
                ? 'if ($event.ctrlKey || $event.metaKey || $event.shiftKey) '.$open.'; else '.($confirmation ? 'if (confirm('.Js::from($confirmation).')) ' : '').'$wire.'.$run
                : null"
            :x-on:mousedown="$opensUrl ? 'if ($event.button === 1) $event.preventDefault()' : null"
            :x-on:auxclick="$opensUrl ? 'if ($event.button === 1) '.$open : null"
        >
            {{ $action->getLabel() }}
        </x-ui.button>
    @endforeach
</div>
