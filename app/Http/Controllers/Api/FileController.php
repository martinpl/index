<?php

namespace App\Http\Controllers\Api;

use App\Actions\ReplaceFile;
use App\Actions\StoreFile;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\FileRequest;
use App\Http\Resources\EntryResource;
use DomainException;
use Illuminate\Validation\ValidationException;

/**
 * Adds files to the file library through the JSON API from uploads, and updates them, while they are read and deleted like the
 * entries of other types. Uploads are given as multipart form data.
 */
class FileController extends Controller
{
    /**
     * Add the uploaded file in the given folder, authored by the user of the token.
     */
    public function store(FileRequest $request, StoreFile $storeFile): EntryResource
    {
        try {
            $file = $storeFile($request->validated('file'), [
                ...$request->safe()->only(['name', 'alt']),
                'folder' => $request->folder(),
                'user_id' => $request->user()->getKey(),
            ]);
        } catch (DomainException $exception) {
            throw ValidationException::withMessages(['file' => $exception->getMessage()]);
        }

        return new EntryResource($file->load(['meta', 'terms']));
    }

    /**
     * Update the details of the file, replacing it first with the uploaded one when given, keeping where it is used, as the file
     * library does.
     */
    public function update(FileRequest $request, ReplaceFile $replaceFile): EntryResource
    {
        $file = $request->entry();

        if ($request->hasFile('file')) {
            try {
                $file = $replaceFile($file, $request->validated('file'));
            } catch (DomainException $exception) {
                throw ValidationException::withMessages(['file' => $exception->getMessage()]);
            }
        }

        $file->update($request->safe()->only(['name']));

        if ($request->has('alt')) {
            $file->setMeta('alt', $request->validated('alt'), 'core');
        }

        if ($request->has('folder')) {
            $file->moveTo($request->folder());
        }

        return new EntryResource($file->load(['meta', 'terms']));
    }
}
