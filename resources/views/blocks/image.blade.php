@if ($file)
    <figure {{ $attributes }}>
        @image($file, attributes: ['alt' => $alt])
        @if ($caption)
            <figcaption>{{ $caption }}</figcaption>
        @endif
    </figure>
@endif
