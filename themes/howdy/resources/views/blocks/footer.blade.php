<footer {{ $attributes }}>
    <p>{!! nl2br(e($text ?: $block::copyright())) !!}</p>
    @if ($items = $block->menu()?->items())
        <nav aria-label="{{ __('Footer') }}">
            <x-menu :$items />
        </nav>
    @endif
</footer>
