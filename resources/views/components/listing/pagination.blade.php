@props(['records'])

@php
    use Illuminate\Pagination\UrlWindow;

    $window = UrlWindow::make($records);
    $pages = array_filter([
        array_keys($window['first'] ?? []),
        array_keys($window['slider'] ?? []),
        array_keys($window['last'] ?? []),
    ]);
@endphp

@if ($records->hasPages())
    <x-ui.pagination {{ $attributes->twMerge('mx-0 w-auto') }}>
        <x-ui.pagination-content>
            <x-ui.pagination-item>
                <x-ui.pagination-previous
                    :href="$records->previousPageUrl() ?? '#'"
                    :aria-disabled="$records->onFirstPage() ? 'true' : null"
                    @class(['pointer-events-none opacity-50' => $records->onFirstPage()])
                    wire:click.prevent="previousPage"
                />
            </x-ui.pagination-item>
            @foreach ($pages as $group)
                @if (! $loop->first)
                    <x-ui.pagination-item><x-ui.pagination-ellipsis /></x-ui.pagination-item>
                @endif
                @foreach ($group as $page)
                    <x-ui.pagination-item wire:key="listing-page-{{ $page }}">
                        <x-ui.pagination-link
                            :href="$records->url($page)"
                            :is-active="$page === $records->currentPage()"
                            wire:click.prevent="gotoPage({{ $page }})"
                        >
                            {{ $page }}
                        </x-ui.pagination-link>
                    </x-ui.pagination-item>
                @endforeach
            @endforeach
            <x-ui.pagination-item>
                <x-ui.pagination-next
                    :href="$records->nextPageUrl() ?? '#'"
                    :aria-disabled="$records->hasMorePages() ? null : 'true'"
                    @class(['pointer-events-none opacity-50' => ! $records->hasMorePages()])
                    wire:click.prevent="nextPage"
                />
            </x-ui.pagination-item>
        </x-ui.pagination-content>
    </x-ui.pagination>
@endif
