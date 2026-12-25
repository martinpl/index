<?php

namespace App\Terms;

use App\Entries\File;
use App\Models\Term;
use Database\Factories\FileFolderFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A folder of the file library, organizing its files, which are each in one folder at most, and its other folders.
 * The file library manages the folders itself, so the dashboard has no terms page or box in the entry editor for them.
 *
 * Deleting a folder keeps what it holds, moving its files and folders into its parent folder.
 */
#[UseFactory(FileFolderFactory::class)]
class FileFolder extends Term
{
    public static string $type = 'file-folder';

    /**
     * @return array{name?: string, entry_types?: list<string>, hierarchical?: bool, can?: string, ui?: bool}
     */
    public static function config(): array
    {
        return [
            'name' => 'Folder',
            'entry_types' => [File::$type],
            'hierarchical' => true,
            'can' => 'entries.file.manage',
            'ui' => false,
        ];
    }

    protected static function booted(): void
    {
        parent::booted();

        static::deleting(function (FileFolder $folder): void {
            $folder->children()->update(['parent_id' => $folder->parent_id]);

            $files = $folder->files()->pluck($folder->files()->getRelated()->getQualifiedKeyName());

            $folder->files()->detach();

            if ($folder->parent_id && $parent = FileFolder::find($folder->parent_id)) {
                $parent->files()->syncWithoutDetaching($files);
            }
        });
    }

    /**
     * The files directly in this folder.
     *
     * @return BelongsToMany<File, $this>
     */
    public function files(): BelongsToMany
    {
        return $this->entriesOf(File::class);
    }
}
