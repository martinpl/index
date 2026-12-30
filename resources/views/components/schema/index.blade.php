@props(['schema', 'values' => [], 'path' => 'values'])

@php($lastLayout = collect($schema)->last(fn ($child): bool => $child instanceof \App\Schema\Layout))

{{--
    Fields are at most `max-w-lg` wide, unless a class like `max-w-none` says otherwise, while layout components set their own width,
    so the last of them places the slot, like the submit button, below its fields.
--}}
<x-ui.field-group {{ $attributes->class(['max-w-lg' => ! $lastLayout]) }}>
    @foreach ($schema as $child)
        @if ($child instanceof \App\Schema\Field)
            <x-dynamic-component
                :component="$child->isPopover() ? 'schema.popover' : $child->view"
                :field="$child"
                :path="$path.'.'.$child->name"
                :value="$values[$child->name] ?? null"
            />
        @else
            <x-dynamic-component
                :component="$child->view"
                :field="$child"
                :$path
                :value="$values"
                :footer="$child === $lastLayout ? $slot : null"
            />
        @endif
    @endforeach
    @unless ($lastLayout)
        {{ $slot }}
    @endunless
</x-ui.field-group>
