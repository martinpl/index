{{--
    The folder sidebar of the file library, in a Livewire component using `App\Concerns\ManagesFolders`: every file, the files
    in no folder and the folders of the `tree` under their parents, the `current` folder or the `unfiled` files being listed.
--}}
@props(['tree', 'current' => null, 'unfiled' => false, 'fileCount', 'unfiledCount'])

<nav {{ $attributes->twMerge('flex flex-col gap-1') }} aria-labelledby="file-folders-title">
    <div class="flex items-center justify-between gap-2 ps-2">
        <h2 id="file-folders-title" class="text-muted-foreground text-xs font-medium">{{ __('Folders') }}</h2>
        <x-ui.button
            type="button"
            variant="ghost"
            size="icon-xs"
            wire:click="addFolder"
            :aria-label="__('Add folder')"
            :title="__('Add folder')"
        >
            <x-lucide-folder-plus />
        </x-ui.button>
    </div>
    <x-file.folder-row
        wire:key="file-folder-all"
        :label="__('All files')"
        icon="lucide-files"
        :count="$fileCount"
        :current="! $current && ! $unfiled"
    />
    <x-file.folder-row
        wire:key="file-folder-none"
        :label="__('Uncategorized')"
        icon="lucide-folder-x"
        :count="$unfiledCount"
        value="none"
        :current="$unfiled"
        droppable
    />
    @foreach ($tree as ['term' => $folder, 'depth' => $depth])
        @php($isCurrent = (bool) $current?->is($folder))
        <x-file.folder-row
            wire:key="file-folder-{{ $folder->id }}"
            :label="$folder->name"
            :icon="$isCurrent ? 'lucide-folder-open' : 'lucide-folder'"
            :count="$folder->files_count"
            value="{{ $folder->id }}"
            :current="$isCurrent"
            :depth="$depth"
            droppable
            :drop="$folder->id"
        >
            <x-ui.dropdown-menu>
                <x-ui.dropdown-menu-trigger>
                    <x-ui.button
                        type="button"
                        variant="ghost"
                        size="icon-xs"
                        :aria-label="__('Actions for the :folder folder', ['folder' => $folder->name])"
                    >
                        <x-lucide-ellipsis />
                    </x-ui.button>
                </x-ui.dropdown-menu-trigger>
                <x-ui.dropdown-menu-content align="end">
                    <x-ui.dropdown-menu-item wire:click="editFolder({{ $folder->id }})">
                        <x-lucide-pencil />
                        {{ __('Edit') }}
                    </x-ui.dropdown-menu-item>
                    <x-ui.dropdown-menu-item
                        variant="destructive"
                        wire:click="deleteFolder({{ $folder->id }})"
                        :wire:confirm="__('Are you sure you want to delete this folder? Its files and folders are moved to the folder it is in.')"
                    >
                        <x-lucide-trash-2 />
                        {{ __('Delete') }}
                    </x-ui.dropdown-menu-item>
                </x-ui.dropdown-menu-content>
            </x-ui.dropdown-menu>
        </x-file.folder-row>
    @endforeach
</nav>
