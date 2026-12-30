@props(['field', 'path', 'values' => []])

@php
    $fieldPath = $path.'.'.$field->name;
    $invalid = $errors->hasAny([$fieldPath, $fieldPath.'.*']);
    $shown = $invalid || filled($values[$field->getShowWhen()] ?? null) && $values[$field->getShowWhen()] !== false;
    $expression = $invalid ? 'true' : '!! $wire.$get('.Js::from($path.'.'.$field->getShowWhen()).')';
@endphp

{{--
    Disabled while hidden, as the browser would refuse to submit the form for an invalid control it cannot show. The key
    changes with the validity, as Alpine reads the expressions once.
--}}
<fieldset
    data-slot="schema-show-when"
    wire:key="{{ $field->id($fieldPath) }}-show-when-{{ $invalid ? 'invalid' : 'valid' }}"
    class="contents"
    x-data
    x-show="{{ $expression }}"
    x-bind:disabled="! ({{ $expression }})"
    @style(['display: none' => ! $shown])
    @disabled(! $shown)
>
    {{ $slot }}
</fieldset>
