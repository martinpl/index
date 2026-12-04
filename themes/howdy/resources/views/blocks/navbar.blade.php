<header {{ $attributes }}>
    @if (! $title && ($logo = \App\Settings\General::logo()))
        <x-link href="/" rel="home">@image($logo, 'medium', ['alt' => setting('site_name'), 'srcset' => false])</x-link>
    @else
        <x-link href="/" rel="home">{{ $title ?: setting('site_name') }}</x-link>
    @endif
    @if ($items = $block->menu()?->items())
        <nav aria-label="{{ __('Main') }}">
            <x-menu :$items />
        </nav>
    @endif
</header>
