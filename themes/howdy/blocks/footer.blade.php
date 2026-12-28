<footer {{ $attributes->class('howdy-footer') }}>
    <div class="howdy-footer__container canvas-container">
        <p class="howdy-footer__text">{!! nl2br(e($text ?: $block::copyright())) !!}</p>
        @if ($items = $block->menu()?->items())
            <nav aria-label="{{ __('Footer') }}">
                <x-menu :$items />
            </nav>
        @endif
    </div>
</footer>
