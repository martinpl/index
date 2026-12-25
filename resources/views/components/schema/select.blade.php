@props(['field', 'path', 'value' => null])

@php($attributes = $attributes->merge([$field->isLive() ? 'wire:model.live' : 'wire:model' => $path]))

<x-ui.field>
    <x-ui.field-label :for="$field->id($path)">{{ $field->getLabel() }}</x-ui.field-label>
    @if ($field->isSearchable())
        <x-ui.combobox
            :id="$field->id($path)"
            :options="collect($field->getOptions())->map(fn (string $label, string $value): array => ['value' => $value, 'label' => $label])"
            :value="$value ?? ''"
            :placeholder="$field->placeholder ?? __('Select an option')"
            width="w-full"
            {{ $attributes }}
        />
    @else
        <x-ui.select :id="$field->id($path)" :value="$value ?? ''" {{ $attributes }}>
            <x-ui.select-trigger class="w-full" :aria-label="$field->getLabel()">
                <x-ui.select-value :placeholder="$field->placeholder ?? __('Select an option')" />
            </x-ui.select-trigger>
            <x-ui.select-content>
                @foreach ($field->getOptions() as $optionValue => $optionLabel)
                    <x-ui.select-item :value="(string) $optionValue">{{ $optionLabel }}</x-ui.select-item>
                @endforeach
            </x-ui.select-content>
        </x-ui.select>
    @endif
    @if ($field->getDescription())
        <x-ui.field-description>{{ $field->getDescription() }}</x-ui.field-description>
    @endif
    <x-ui.field-error :messages="$errors->get($path)" />
</x-ui.field>
