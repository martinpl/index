@props(['location', 'arguments' => [], 'values' => []])

@foreach (\App\Facades\Metabox::for($location) as $metabox)
    @php($schema = \App\Facades\Metabox::schema($metabox['key']))

    @if ($metabox['with']['seamless'])
        <div wire:key="metabox-{{ $metabox['key'] }}" class="flex flex-col gap-4">
            @if ($schema)
                <x-schema :$schema :values="$values[$metabox['key']] ?? []" :path="'metaboxes.'.$metabox['key']" />
            @endif
            @if ($metabox['render'])
                {{ $metabox['render'](...$arguments) }}
            @endif
        </div>
    @else
        <x-ui.collapsible
            wire:key="metabox-{{ $metabox['key'] }}"
            {{ $attributes->twMerge('group/collapsible -mx-4 border-t px-4 pt-4') }}
            x-bind:data-state="open ? 'open' : 'closed'"
        >
            <x-ui.sidebar-group-label
                class="group/label text-sidebar-foreground hover:bg-sidebar-accent hover:text-sidebar-accent-foreground w-full text-sm"
                x-on:click="open = ! open"
                x-bind:data-state="open ? 'open' : 'closed'"
                role="button"
            >
                {{ __($metabox['with']['title']) }}
                <x-lucide-chevron-right class="ml-auto transition-transform group-data-[state=open]/collapsible:rotate-90" />
            </x-ui.sidebar-group-label>
            <x-ui.collapsible-content class="mt-2 flex flex-col gap-4">
                @if ($schema)
                    <x-schema :$schema :values="$values[$metabox['key']] ?? []" :path="'metaboxes.'.$metabox['key']" />
                @endif
                @if ($metabox['render'])
                    {{ $metabox['render'](...$arguments) }}
                @endif
            </x-ui.collapsible-content>
        </x-ui.collapsible>
    @endif
@endforeach
