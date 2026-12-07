<?php

namespace App\Concerns;

use App\Entries\File;
use App\Terms\FileFolder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;

/**
 * Lets a Livewire component listing files with `App\Listing\WithListing` list the files of one folder, add, edit and delete
 * folders, and move files into them, as the folder sidebar, the folder dialog and the move dialog ask it to.
 */
trait ManagesFolders
{
    /**
     * The folder whose files are listed: the ID of a folder, `none` for the files in no folder, or null for every file.
     */
    #[Url]
    public ?string $folder = null;

    /**
     * The ID of the folder being renamed or moved in the folder dialog, or null when adding one.
     */
    #[Locked]
    public ?int $editingFolder = null;

    /**
     * The name of the folder being added or edited.
     */
    public string $folderName = '';

    /**
     * The ID of the folder the folder being added or edited is in, or null when it is in none.
     */
    public ?int $folderParent = null;

    /**
     * The IDs of the files being moved to another folder in the move dialog.
     *
     * @var list<int>
     */
    #[Locked]
    public array $moving = [];

    /**
     * The ID of the folder the files are moved to, or null to take them out of their folder.
     */
    public ?int $moveTarget = null;

    /**
     * The folder whose files are listed, or null when listing every file or the files in no folder.
     */
    #[Computed]
    public function currentFolder(): ?FileFolder
    {
        return is_numeric($this->folder) ? FileFolder::find($this->folder) : null;
    }

    /**
     * Whether the files in no folder are listed.
     */
    public function listsUnfiled(): bool
    {
        return $this->folder === 'none';
    }

    /**
     * The folders listed under their parents, with the number of files directly in them.
     *
     * @return list<array{term: FileFolder, depth: int}>
     */
    #[Computed]
    public function folderTree(): array
    {
        return FileFolder::nest(FileFolder::withCount('files')->orderBy('name')->get());
    }

    /**
     * The folder being edited in the folder dialog, or null when adding one.
     */
    #[Computed]
    public function editedFolder(): ?FileFolder
    {
        return $this->editingFolder ? FileFolder::findOrFail($this->editingFolder) : null;
    }

    /**
     * Limit the files to the ones of the folder being listed.
     *
     * @param  Builder<File>  $query
     * @return Builder<File>
     */
    protected function inCurrentFolder(Builder $query): Builder
    {
        return $query
            ->when($this->listsUnfiled(), fn (Builder $query) => $query->inFolder(null))
            ->when($this->currentFolder, fn (Builder $query, FileFolder $folder) => $query->inFolder($folder));
    }

    /**
     * Show the files of another folder, starting from the first page with no file selected.
     */
    public function updatedFolder(): void
    {
        unset($this->currentFolder);
        $this->resetPage();
        $this->selected = [];
    }

    /**
     * Open the folder dialog to add a folder in the folder being listed.
     */
    public function addFolder(): void
    {
        $this->openFolderDialog(null, '', $this->currentFolder?->getKey());
    }

    /**
     * Open the folder dialog to rename the folder or move it into another one.
     */
    public function editFolder(int $id): void
    {
        $folder = FileFolder::findOrFail($id);

        $this->openFolderDialog($folder->getKey(), $folder->name, $folder->parent_id);
    }

    /**
     * Open the folder dialog with the given folder, name and parent.
     */
    protected function openFolderDialog(?int $id, string $name, ?int $parent): void
    {
        $this->editingFolder = $id;
        $this->folderName = $name;
        $this->folderParent = $parent;
        unset($this->editedFolder);
        $this->resetValidation();
        $this->dispatch('open-dialog-folder-form');
    }

    /**
     * Validate and store the folder being added or edited in the folder dialog.
     */
    public function saveFolder(): void
    {
        $folder = $this->editedFolder;

        $this->validate([
            'folderName' => ['required', 'string', 'max:255'],
            'folderParent' => ['nullable', Rule::in(array_keys($folder?->parentChoices() ?? FileFolder::choices()))],
        ], [], ['folderName' => __('name'), 'folderParent' => __('parent folder')]);

        $attributes = ['name' => $this->folderName, 'parent_id' => $this->folderParent];

        if ($folder) {
            $folder->update($attributes);
        } else {
            FileFolder::create([...$attributes, 'owner' => 'core']);
        }

        $this->dispatch('close-dialog-folder-form');
        $this->dispatch('toast', type: 'success', title: $folder ? __('Folder updated.') : __('Folder added.'));
        unset($this->folderTree, $this->currentFolder);
    }

    /**
     * Delete the folder, moving its files and folders into its parent, and listing its parent when it was listed.
     */
    public function deleteFolder(int $id): void
    {
        $folder = FileFolder::findOrFail($id);
        $wasListed = (bool) $this->currentFolder?->is($folder);

        $folder->delete();

        if ($wasListed) {
            $this->folder = $folder->parent_id === null ? null : (string) $folder->parent_id;
            $this->updatedFolder();
        }

        $this->dispatch('toast', type: 'success', title: __('Folder deleted.'));
        unset($this->folderTree);
    }

    /**
     * Open the move dialog to move the given files to another folder, the folder being listed preselected.
     *
     * @param  Collection<int, File>  $files
     */
    protected function chooseFolderFor(Collection $files): void
    {
        $this->moving = array_values($files->modelKeys());
        $this->moveTarget = $this->currentFolder?->getKey();
        $this->resetValidation();
        $this->dispatch('open-dialog-move-files');
    }

    /**
     * Move the files chosen in the move dialog to the chosen folder.
     */
    public function moveFiles(): void
    {
        $this->validate(['moveTarget' => ['nullable', Rule::in(array_keys(FileFolder::choices()))]], [], ['moveTarget' => __('folder')]);

        $this->moveFilesTo(File::findMany($this->moving), $this->moveTarget ? FileFolder::find($this->moveTarget) : null);

        $this->moving = [];
        $this->dispatch('close-dialog-move-files');
    }

    /**
     * Move the files dropped on a folder in the sidebar to the folder, given by its ID, or out of their folder for null,
     * telling when the folder was deleted meanwhile, like in another tab.
     *
     * @param  list<int|string>  $keys
     */
    public function dropFiles(?int $target, array $keys): void
    {
        $folder = $target ? FileFolder::find($target) : null;

        $this->selected = [];

        if ($target && ! $folder) {
            $this->dispatch('toast', type: 'error', title: __('The folder no longer exists.'));

            return;
        }

        $this->moveFilesTo(File::findMany($keys), $folder);
    }

    /**
     * Move the files to the folder, or out of their folder for null.
     *
     * @param  Collection<int, File>  $files
     */
    protected function moveFilesTo(Collection $files, ?FileFolder $folder): void
    {
        $files->each->moveTo($folder);

        $this->dispatch('toast', type: 'success', title: trans_choice(':count file moved.|:count files moved.', $files->count()));
        unset($this->folderTree);
    }
}
