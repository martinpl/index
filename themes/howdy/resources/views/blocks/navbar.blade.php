<header {{ $attributes }}>
    <x-link href="/" rel="home">{{ $title ?: setting('site_name') }}</x-link>
    @if ($items = $block->menu()?->items())
        <nav aria-label="{{ __('Main') }}">
            <x-menu :$items />
        </nav>
    @endif
</header>
