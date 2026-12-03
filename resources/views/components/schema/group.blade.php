@props(['field', 'path', 'value' => []])

<x-ui.field-set>
    <x-ui.field-legend>{{ $field->getLabel() }}</x-ui.field-legend>
    @if ($field->getDescription())
        <x-ui.field-description>{{ $field->getDescription() }}</x-ui.field-description>
    @endif
    <x-schema :schema="$field->getSchema()" :values="$value ?? []" :$path />
</x-ui.field-set>
