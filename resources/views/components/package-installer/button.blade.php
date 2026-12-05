{{--
    Shows and hides the package installer panel with the given `for` id.
--}}
@props(['for', 'open' => false])

<x-ui.button
    type="button"
    size="sm"
    x-data="{ open: {{ Js::from($open) }} }"
    x-on:toggle-{{ $for }}.window="open = ! open"
    x-on:click="$dispatch('toggle-{{ $for }}')"
    x-bind:aria-expanded="open"
    aria-controls="{{ $for }}"
>
    <x-lucide-plus />
    {{ $slot }}
</x-ui.button>
