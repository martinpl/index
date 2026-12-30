@props(['field', 'path', 'value' => null])

@php($attributes = $attributes->merge([$field->isLive() ? 'wire:model.live' : 'wire:model' => $path]))

<x-ui.field>
    <x-ui.field-label :for="$field->id($path)">{{ $field->getLabel() }}</x-ui.field-label>
    <x-ui.input :id="$field->id($path)" type="datetime-local" :required="$field->isRequired()" {{ $attributes }} />
    @if ($field->getDescription())
        <x-ui.field-description>{{ $field->getDescription() }}</x-ui.field-description>
    @endif
    <x-ui.field-error :messages="$errors->get($path)" />
</x-ui.field>
