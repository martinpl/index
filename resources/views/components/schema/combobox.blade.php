@props(['field', 'path', 'value' => null])

@php($attributes = $attributes->merge([$field->isLive() ? 'wire:model.live' : 'wire:model' => $path]))

<x-ui.field>
    <x-ui.field-label :for="$field->id($path)">{{ $field->getLabel() }}</x-ui.field-label>
    {{-- The list is placed in the body, so clicks in it would close a popover the field is in, as ones outside of it. --}}
    <x-ui.combobox
        :id="$field->id($path)"
        :options="collect($field->getChoices())->map(fn (string $label, int|string $value): array => compact('value', 'label'))"
        :value="$value ?? ''"
        :placeholder="$field->placeholder ?? __('Select an option')"
        width="w-full"
        x-init="
            $nextTick(
                () => ($refs.list.closest('[data-slot=combobox-content]').onclick = (event) => event.stopPropagation()),
            )
        "
        {{ $attributes }}
    />
    @if ($field->getDescription())
        <x-ui.field-description>{{ $field->getDescription() }}</x-ui.field-description>
    @endif
    <x-ui.field-error :messages="$errors->get($path)" />
</x-ui.field>
