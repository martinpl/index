@props(['field', 'path', 'value' => [], 'footer' => null])

@php
    $tabs = $field->getTabs();
    $invalid = collect($tabs)
        ->filter(fn (\App\Schema\Tab $tab): bool => $tab->hasErrors($errors->getBag('default'), $path))
        ->map(fn (\App\Schema\Tab $tab): string => $tab->key)
        ->values();
    $initial = $invalid->first() ?? $tabs[0]->key;
@endphp

{{-- Shows the tab of a control the browser finds invalid, and the first invalid tab whenever the invalid tabs change, unless the shown one is invalid. --}}
<div
    data-slot="schema-tabs"
    x-data="{
        tab: {{ Js::from($initial) }},
        panels: {{ Js::from(collect($tabs)->mapWithKeys(fn (\App\Schema\Tab $tab): array => [$tab->key => $tab->id($path).'-panel'])) }},
        reporting: false,
        showInvalid(invalid) {
            if (invalid.length && ! invalid.includes(this.tab)) this.tab = invalid[0]
        },
        showControl(control) {
            if (this.reporting) return
            this.reporting = true
            setTimeout(() => (this.reporting = false))
            const tab = Object.keys(this.panels).find((key) => document.getElementById(this.panels[key])?.contains(control))
            if (! tab || tab === this.tab) return
            this.tab = tab
            this.$nextTick(() => control.reportValidity())
        },
    }"
    x-init="
        new MutationObserver(() => showInvalid($el.dataset.invalidTabs.split(' ').filter(Boolean))).observe($el, {
            attributes: true,
            attributeFilter: ['data-invalid-tabs'],
        })
    "
    x-on:invalid.capture="showControl($event.target)"
    data-invalid-tabs="{{ $invalid->join(' ') }}"
>
    <div class="flex flex-col @2xl/field-group:flex-row @2xl/field-group:items-start">
        <div class="w-full pb-4 @2xl/field-group:me-10 @2xl/field-group:w-[220px] @2xl/field-group:shrink-0">
            <div role="tablist" aria-orientation="vertical" class="flex flex-col gap-1">
                @foreach ($tabs as $tab)
                    <x-ui.button
                        variant="ghost"
                        role="tab"
                        :id="$tab->id($path)"
                        :aria-controls="$tab->id($path).'-panel'"
                        wire:key="{{ $tab->id($path) }}"
                        aria-selected="{{ $tab->key === $initial ? 'true' : 'false' }}"
                        class="aria-selected:bg-accent aria-selected:text-accent-foreground justify-start"
                        x-on:click="tab = {{ Js::from($tab->key) }}"
                        x-bind:aria-selected="tab === {{ Js::from($tab->key) }} ? 'true' : 'false'"
                    >
                        {{ $tab->getLabel() }}
                        @if ($invalid->contains($tab->key))
                            <span class="bg-destructive ms-auto size-2 rounded-full">
                                <span class="sr-only">{{ __('Has errors') }}</span>
                            </span>
                        @endif
                    </x-ui.button>
                @endforeach
            </div>
        </div>

        <x-ui.separator class="@2xl/field-group:hidden" />

        <div class="flex max-w-lg min-w-0 flex-1 flex-col gap-6 self-stretch @max-2xl/field-group:pt-6">
            @foreach ($tabs as $tab)
                <div
                    role="tabpanel"
                    id="{{ $tab->id($path) }}-panel"
                    aria-labelledby="{{ $tab->id($path) }}"
                    wire:key="{{ $tab->id($path) }}-panel"
                    x-show="tab === {{ Js::from($tab->key) }}"
                    @style(['display: none' => $tab->key !== $initial])
                >
                    <x-dynamic-component :component="$tab->view" :field="$tab" :$path :value="$value" />
                </div>
            @endforeach
            {{ $footer }}
        </div>
    </div>
</div>
