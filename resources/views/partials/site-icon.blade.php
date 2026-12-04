@if ($icon = \App\Settings\General::icon())
    <link rel="icon" href="{{ $icon->sizeUrl('thumbnail') }}" type="{{ $icon->mimeType() }}" />
    <link rel="apple-touch-icon" href="{{ $icon->sizeUrl('thumbnail') }}" />
@else
    <link rel="icon" href="/favicon.ico" sizes="any" />
    <link rel="icon" href="/favicon.svg" type="image/svg+xml" />
    <link rel="apple-touch-icon" href="/apple-touch-icon.png" />
@endif
