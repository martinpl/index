@props(['keys'])

<x-ui.checkbox
    :disabled="$keys->isEmpty()"
    :aria-label="__('Select all')"
    x-effect="checked = {{ Js::from($keys) }}.length > 0 && {{ Js::from($keys) }}.every((key) => $wire.selected.includes(key)); indeterminate = ! checked && {{ Js::from($keys) }}.some((key) => $wire.selected.includes(key))"
    x-on:click="$wire.set('selected', {{ Js::from($keys) }}.every((key) => $wire.selected.includes(key)) ? [] : {{ Js::from($keys) }})"
    {{ $attributes }}
/>
