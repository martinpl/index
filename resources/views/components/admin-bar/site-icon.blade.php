{{-- The icon of the site leading its admin bar menu, or the default icon without one. --}}
@if ($icon = \App\Settings\General::icon())
    @image($icon, 'thumbnail', ['alt' => '', 'sizes' => '1rem', ...$attributes->class('size-4 shrink-0')->getAttributes()])
@else
    <x-app-logo-icon {{ $attributes }} />
@endif
