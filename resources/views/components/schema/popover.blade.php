@props(['field', 'path', 'value' => null])

@php
    $id = $field->id($path);
    $labels = $field instanceof \App\Schema\Select ? $field->getOptions() : null;
    $placeholder = $field->placeholder ?? __('None');
    $messages = $errors->get($path);
    $valueExpression = $labels === null ? '$wire.$get('.Js::from($path).')' : '('.Js::from($labels).')[$wire.$get('.Js::from($path).')]';
@endphp

{{--
    Livewire leaves the content of the popover as it is, so the key changes along with the errors, showing them in the
    field too. Alpine writes the value, as it is chosen before it is sent. The popover is modal, as it keeps the focus, which
    lets the list of a combobox in it take the focus.
--}}
<div wire:key="{{ $id }}-popover-{{ md5(json_encode($messages)) }}" data-slot="schema-popover">
    <x-ui.popover class="block">
        <x-ui.popover-trigger class="flex items-center gap-2">
            <span id="{{ $id }}-popover-label" class="text-muted-foreground w-20 shrink-0 text-sm">
                {{ $field->getLabel() }}
            </span>
            <x-ui.button
                variant="ghost"
                size="sm"
                class="aria-invalid:text-destructive min-w-0 shrink justify-start px-2"
                aria-labelledby="{{ $id }}-popover-label {{ $id }}-popover-value"
                :aria-invalid="$messages ? 'true' : null"
            >
                <span
                    id="{{ $id }}-popover-value"
                    class="truncate"
                    {{-- The server writes dates, in the format of the site, as soon as they are chosen when they are live. --}}
                    @unless ($field instanceof \App\Schema\DateTime)
                        x-text="{{ $valueExpression }} || {{ Js::from($placeholder) }}"
                    @endunless
                >{{ $field->format($value) ?? $placeholder }}</span>
            </x-ui.button>
        </x-ui.popover-trigger>
        <x-ui.popover-content
            side="left"
            align="start"
            :side-offset="24"
            :label="$field->getLabel()"
            aria-modal="true"
            class="max-h-96 w-80 overflow-y-auto"
        >
            <x-dynamic-component :component="$field->view" :$field :$path :$value />
        </x-ui.popover-content>
    </x-ui.popover>
    <x-ui.field-error :$messages class="mt-1" />
</div>
