{{-- A result of a Site Health check, showing what was found and what it is about, and once opened why it matters and links to where to fix it. --}}
@props(['result'])

@php
    // Descriptions mark commands and settings like `php artisan optimize` as code.
    $description = filled($result['description'])
        ? new \Illuminate\Support\HtmlString(preg_replace('/`([^`]+)`/', '<code class="bg-muted rounded px-1 py-0.5 font-mono text-xs">$1</code>', e($result['description'])))
        : null;
@endphp

<x-ui.collapsible {{ $attributes->class('border-b last:border-b-0') }}>
    <x-ui.collapsible-trigger class="hover:bg-muted/50 flex w-full items-center gap-3 px-4 py-3 text-left text-sm font-medium">
        <span class="min-w-0 flex-1">{{ $result['title'] }}</span>
        <x-ui.badge variant="outline">{{ $result['category']->label() }}</x-ui.badge>
        <x-lucide-chevron-down
            class="text-muted-foreground size-4 shrink-0 transition-transform"
            x-bind:class="open && 'rotate-180'"
        />
    </x-ui.collapsible-trigger>
    <x-ui.collapsible-content>
        <div class="text-muted-foreground flex flex-col items-start gap-3 px-4 pb-4 text-sm">
            @if ($description)
                <p class="text-foreground">{{ $description }}</p>
            @endif
            @if ($result['links'])
                <div class="flex flex-wrap gap-2">
                    @foreach ($result['links'] as $link)
                        <x-ui.button size="sm" variant="outline" :href="$link['url']">{{ $link['label'] }}</x-ui.button>
                    @endforeach
                </div>
            @endif
            <p class="text-xs">
                {{ __($result['label']) }}
                @if ($result['owner'] !== 'core')
                    ·
                    <span class="font-mono">{{ $result['owner'] }}</span>
                @endif
            </p>
        </div>
    </x-ui.collapsible-content>
</x-ui.collapsible>
