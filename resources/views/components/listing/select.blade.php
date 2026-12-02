@props(['key'])

<x-ui.checkbox
    :aria-label="__('Select')"
    x-effect="checked = $wire.selected.includes({{ Js::from((string) $key) }})"
    x-on:click="$wire.set('selected', $wire.selected.includes({{ Js::from((string) $key) }}) ? $wire.selected.filter((key) => key !== {{ Js::from((string) $key) }}) : [...$wire.selected, {{ Js::from((string) $key) }}])"
    {{ $attributes }}
/>
