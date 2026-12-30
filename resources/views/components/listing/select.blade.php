@props(['key'])

<x-ui.checkbox :aria-label="__('Select')" :value="$key" wire:model.live="selected" {{ $attributes }} />
