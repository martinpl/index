<?php

namespace App\Http\Requests\Api;

use App\Entries\File;
use App\Facades\EntryType;
use App\Terms\FileFolder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Adds a file to the file library through the JSON API from an upload, or updates one, replacing it with an upload of the same
 * type when given one, validated like the file library validates them. An update only changes what it gives.
 */
class FileRequest extends FormRequest
{
    private ?File $entry = null;

    public function authorize(): bool
    {
        return $this->user()->can(EntryType::get(File::$type)['can']);
    }

    /**
     * The file being updated, or null when one is being added.
     */
    public function entry(): ?File
    {
        if (is_null($this->route('file'))) {
            return null;
        }

        return $this->entry ??= File::query()->whereKey($this->route('file'))->firstOrFail();
    }

    /**
     * The folder the file is moved into, or null when it is in none.
     */
    public function folder(): ?FileFolder
    {
        return $this->filled('folder') ? FileFolder::query()->whereKey($this->integer('folder'))->first() : null;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $file = $this->entry();

        return [
            'file' => $file ? ['sometimes', ...File::uploadRules()] : File::uploadRules(),
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'alt' => [$file && ! $file->isImage() ? 'missing' : 'sometimes', 'nullable', 'string'],
            'folder' => ['sometimes', 'nullable', 'integer', Rule::exists(FileFolder::class, 'id')->where('type', FileFolder::$type)],
        ];
    }
}
