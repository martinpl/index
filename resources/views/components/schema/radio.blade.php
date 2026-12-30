@props(['field', 'path', 'value' => null])

@php($attributes = $attributes->merge([$field->isLive() ? 'wire:model.live' : 'wire:model' => $path]))

<x-ui.field-set>
    <x-ui.field-legend variant="label">{{ $field->getLabel() }}</x-ui.field-legend>
    @if ($field->getDescription())
        <x-ui.field-description>{{ $field->getDescription() }}</x-ui.field-description>
    @endif
    <x-ui.radio-group :$value {{ $attributes }}>
        @foreach ($field->getOptions() as $optionValue => $optionLabel)
            <x-ui.field orientation="horizontal">
                <x-ui.radio-group-item :id="$field->id($path).'-'.$optionValue" :value="(string) $optionValue" />
                <x-ui.field-label :for="$field->id($path).'-'.$optionValue" class="font-normal">
                    {{ $optionLabel }}
                </x-ui.field-label>
            </x-ui.field>
        @endforeach
    </x-ui.radio-group>
    @if ($field->isClearable())
        <x-ui.button
            variant="outline"
            size="sm"
            x-on:click="$wire.$set({{ Js::from($path) }}, null, {{ Js::from($field->isLive()) }})"
        >
            {{ __('Clear') }}
        </x-ui.button>
    @endif
    <x-ui.field-error :messages="$errors->get($path)" />
</x-ui.field-set>
