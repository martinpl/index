{{-- The icon of the site leading its admin bar menu, or the default icon without one. --}}
@if ($icon = \App\Settings\General::icon())
    <img src="{{ $icon->url() }}" alt="" {{ $attributes->class('size-4 shrink-0') }} />
@else
    <x-app-logo-icon {{ $attributes }} />
@endif
