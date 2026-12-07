{{--
    The dialog moving the files of the file library whose IDs are `moving` into the folder whose ID is `target`, or out of
    their folder, in a Livewire component using `App\Concerns\ManagesFolders`.
--}}
@props(['moving' => [], 'target' => null])

@php
    use App\Terms\FileFolder;
@endphp

<x-ui.dialog id="move-files">
    <x-ui.dialog-content class="sm:max-w-md">
        <form wire:submit="moveFiles" class="flex flex-col gap-6">
            <x-ui.dialog-header>
                <x-ui.dialog-title>
                    {{ trans_choice('Move :count file|Move :count files', count($moving)) }}</x-ui.dialog-title>
            </x-ui.dialog-header>
            <x-ui.field>
                <x-ui.field-label for="move-target">{{ __('Folder') }}</x-ui.field-label>
                <x-ui.select
                    id="move-target"
                    wire:key="move-target-{{ implode('-', $moving) }}-{{ $target }}"
                    :options="['' => __('Uncategorized')] + FileFolder::choices()"
                    :value="$target"
                    :placeholder="__('Uncategorized')"
                    wire:model="moveTarget"
                />
                <x-ui.field-error :messages="$errors->get('moveTarget')" />
            </x-ui.field>
            <x-ui.dialog-footer>
                <x-ui.dialog-close>
                    <x-ui.button type="button" variant="outline">{{ __('Cancel') }}</x-ui.button>
                </x-ui.dialog-close>
                <x-ui.button type="submit">{{ __('Move') }}</x-ui.button>
            </x-ui.dialog-footer>
        </form>
    </x-ui.dialog-content>
</x-ui.dialog>
