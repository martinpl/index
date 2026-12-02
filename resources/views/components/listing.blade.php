@props(['listing'])

<div {{ $attributes->twMerge('flex flex-col gap-4') }}>
    <x-listing.toolbar :$listing />
    @if ($listing['state']['layout'] === 'grid')
        <x-listing.grid :$listing />
    @else
        <x-listing.table :$listing />
    @endif
    <x-listing.footer :$listing />
</div>
