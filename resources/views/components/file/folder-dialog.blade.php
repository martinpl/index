{{--
    The dialog adding a folder to the file library, or renaming the edited `folder` or moving it into the folder whose ID is
    `parent`, in a Livewire component using `App\Concerns\ManagesFolders`.
--}}
@props(['folder' => null, 'parent' => null])

@php
    use App\Terms\FileFolder;

    $parents = $folder?->parentChoices() ?? FileFolder::choices();
@endphp

<x-ui.dialog id="folder-form">
    <x-ui.dialog-content class="sm:max-w-md">
        <form wire:submit="saveFolder" class="flex flex-col gap-6">
            <x-ui.dialog-header>
                <x-ui.dialog-title>{{ $folder ? __('Edit folder') : __('Add folder') }}</x-ui.dialog-title>
            </x-ui.dialog-header>
            <x-ui.field>
                <x-ui.field-label for="folder-name">{{ __('Name') }}</x-ui.field-label>
                <x-ui.input id="folder-name" wire:model="folderName" />
                <x-ui.field-error :messages="$errors->get('folderName')" />
            </x-ui.field>
            @if ($parents)
                <x-ui.field>
                    <x-ui.field-label for="folder-parent">{{ __('In folder') }}</x-ui.field-label>
                    <x-ui.select
                        id="folder-parent"
                        wire:key="folder-parent-{{ $folder->id ?? 'new' }}-{{ $parent }}"
                        :options="['' => __('None')] + $parents"
                        :value="$parent"
                        :placeholder="__('None')"
                        wire:model="folderParent"
                    />
                    <x-ui.field-error :messages="$errors->get('folderParent')" />
                </x-ui.field>
            @endif
            <x-ui.dialog-footer>
                <x-ui.dialog-close>
                    <x-ui.button type="button" variant="outline">{{ __('Cancel') }}</x-ui.button>
                </x-ui.dialog-close>
                <x-ui.button type="submit">{{ $folder ? __('Update') : __('Add folder') }}</x-ui.button>
            </x-ui.dialog-footer>
        </form>
    </x-ui.dialog-content>
</x-ui.dialog>
