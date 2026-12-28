<header {{ $attributes->class('howdy-navbar') }}>
    <div class="howdy-navbar__container canvas-container">
        @if (! $title && ($logo = \App\Settings\General::logo()))
            <x-link href="/" class="howdy-navbar__brand" rel="home">
                @image($logo, 'medium', ['class' => 'howdy-navbar__logo', 'alt' => setting('site_name'), 'srcset' => false])
            </x-link>
        @else
            <x-link href="/" class="howdy-navbar__brand" rel="home">{{ $title ?: setting('site_name') }}</x-link>
        @endif
        @if ($items = $block->menu()?->items())
            <nav aria-label="{{ __('Main') }}">
                <x-menu :$items />
            </nav>
        @endif
    </div>
</header>
