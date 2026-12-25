@props(['item'])

{{--
    Counts what waits for the user on the page of the menu item, which may dispatch `menu-badge` with the key of the item
    and its new count.
--}}
@isset($item['badge'])
    <x-ui.sidebar-menu-badge
        {{ $attributes }}
        x-data="{ count: {{ Js::from($item['badge']) }} }"
        x-show="count"
        x-text="count > 99 ? '99+' : count"
        x-on:menu-badge.window="if ($event.detail.key === {{ Js::from($item['key']) }}) count = $event.detail.count"
        @style(['display: none' => ! $item['badge']])
    >
        {{ $item['badge'] > 99 ? '99+' : $item['badge'] }}
    </x-ui.sidebar-menu-badge>
@endisset
