@props(['items'])

<ul>
    @foreach ($items as $item)
        <li>
            <x-link :link="$item" />
            @if ($item['children'])
                <x-menu :items="$item['children']" />
            @endif
        </li>
    @endforeach
</ul>
