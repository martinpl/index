@props([
    'sidebar' => false,
])

<a {{ $attributes->class(['flex items-center gap-2 font-medium', 'rounded-md p-2 hover:bg-sidebar-accent hover:text-sidebar-accent-foreground' => $sidebar]) }}>
    @if ($logo = \App\Settings\General::logo())
        @image($logo, 'medium', ['alt' => setting('site_name'), 'class' => 'max-h-8 w-auto max-w-full', 'srcset' => false])
    @else
        @if ($icon = \App\Settings\General::icon())
            @image($icon, 'thumbnail', ['alt' => '', 'sizes' => '2rem', 'class' => 'size-8 shrink-0 rounded-md object-cover'])
        @else
            <span class="bg-primary text-primary-foreground flex aspect-square size-8 shrink-0 items-center justify-center rounded-md">
                <x-app-logo-icon class="size-5 fill-current" />
            </span>
        @endif
        <span class="truncate text-sm font-semibold">{{ setting('site_name') }}</span>
    @endif
</a>
