@props(['field', 'path', 'value' => [], 'footer' => null])

@php($invalid = $field->hasErrors($errors->getBag('default'), $path))

{{-- Opens whenever fields in it become invalid, so their errors are seen. --}}
<x-ui.collapsible
    data-slot="schema-collapsible"
    wire:key="{{ Str::slug(str_replace('.', '-', $path).'-collapsible-'.$field->label) }}"
    :open="$invalid"
    data-invalid="{{ $invalid ? 'true' : 'false' }}"
    class="group/collapsible border-t pt-4"
    x-bind:data-state="open ? 'open' : 'closed'"
    x-init="
        new MutationObserver(() => {
            if ($el.dataset.invalid === 'true') open = true;
        }).observe($el, { attributes: true, attributeFilter: ['data-invalid'] })
    "
>
    <x-ui.sidebar-group-label
        class="group/label text-sidebar-foreground hover:bg-sidebar-accent hover:text-sidebar-accent-foreground w-full text-sm"
        x-on:click="open = ! open"
        x-bind:data-state="open ? 'open' : 'closed'"
        role="button"
    >
        {{ $field->label }}
        <x-lucide-chevron-right class="ml-auto transition-transform group-data-[state=open]/collapsible:rotate-90" />
    </x-ui.sidebar-group-label>
    <x-ui.collapsible-content class="mt-2">
        <x-schema :schema="$field->getSchema()" :values="$value ?? []" :$path class="gap-4" />
    </x-ui.collapsible-content>
</x-ui.collapsible>
{{ $footer }}
