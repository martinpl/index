@props(['listing'])

@php
    use App\Listing\Action;

    ['records' => $records, 'actions' => $actions, 'bulkActions' => $bulkActions, 'state' => $state] = $listing;
    $isGrid = $state['layout'] === 'grid';
    $isSelectable = collect($actions)->contains(fn (Action $action): bool => $action->isBulk());
    $confirmations = collect($bulkActions)->mapWithKeys(fn (Action $action): array => [$action->name => $action->getConfirmation()])->filter();
    $keys = collect($records->items())->keys()->map(fn (int|string $key): string => (string) $key);
@endphp

<div class="flex flex-wrap items-center gap-4 text-sm">
    @if ($isGrid && $isSelectable)
        <label class="flex items-center gap-2">
            <x-listing.select-all :$keys />
            {{ __('Select all') }}
        </label>
    @endif
    @if ($bulkActions)
        <x-ui.select
            wire:key="listing-bulk-actions-{{ collect($bulkActions)->pluck('name')->implode('-') }}"
            class="flex items-center gap-2"
        >
            <x-ui.select-trigger size="sm" class="w-48" :aria-label="__('Bulk actions')">
                <x-ui.select-value :placeholder="__('Bulk actions')" />
            </x-ui.select-trigger>
            <x-ui.select-content>
                @foreach ($bulkActions as $action)
                    <x-ui.select-item :value="$action->name">
                        @if ($action->getIcon())
                            <x-dynamic-component :component="$action->getIcon()" />
                        @endif
                        {{ $action->getLabel() }}
                    </x-ui.select-item>
                @endforeach
            </x-ui.select-content>
            <x-ui.button
                variant="outline"
                size="sm"
                x-bind:disabled="! value || ! $wire.selected.length"
                x-on:click="if (! {{ Js::from($confirmations) }}[value] || confirm({{ Js::from($confirmations) }}[value])) $wire.runAction(value).then(() => value = '')"
            >
                {{ __('Apply') }}
            </x-ui.button>
        </x-ui.select>
    @endif
    <span class="text-muted-foreground"> {{ trans_choice(':count item|:count items', $records->total()) }} </span>
    <div class="ms-auto flex items-center gap-2">
        <span class="text-muted-foreground">{{ __('Per page') }}</span>
        <x-ui.select
            :options="array_combine($state['perPageOptions'], $state['perPageOptions'])"
            wire:model.live="perPage"
        />
    </div>
    <x-listing.pagination :$records />
</div>
