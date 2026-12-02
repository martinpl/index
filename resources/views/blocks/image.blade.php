@if ($file)
    <figure {{ $attributes }}>
        <img
            src="{{ $file->url() }}"
            alt="{{ $alt }}"
            @if ($file->width() && $file->height()) width="{{ $file->width() }}" height="{{ $file->height() }}"@endif
        />
        @if ($caption)
            <figcaption>{{ $caption }}</figcaption>
        @endif
    </figure>
@endif
