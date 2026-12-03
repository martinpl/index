<header {{ $attributes }}>
    @if (! $title && ($logo = \App\Settings\General::logo()))
        <x-link href="/" rel="home"
            ><img
                src="{{ $logo->url() }}"
                alt="{{ setting('site_name') }}"
                width="{{ $logo->width() }}"
                height="{{ $logo->height() }}"
        /></x-link>
    @else
        <x-link href="/" rel="home">{{ $title ?: setting('site_name') }}</x-link>
    @endif
    @if ($items = $block->menu()?->items())
        <nav aria-label="{{ __('Main') }}">
            <x-menu :$items />
        </nav>
    @endif
</header>
