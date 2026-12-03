@props(['field', 'path', 'value' => [], 'footer' => null])

<div class="flex flex-col gap-5">
    <div>
        <h2 class="font-medium">{{ $field->getLabel() }}</h2>
        @if ($field->getDescription())
            <x-ui.typography variant="muted">{{ $field->getDescription() }}</x-ui.typography>
        @endif
    </div>
    <x-schema :schema="$field->getSchema()" :values="$value ?? []" :$path>{{ $footer }}</x-schema>
</div>
