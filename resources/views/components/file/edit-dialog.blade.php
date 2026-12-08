{{--
    The dialog editing the details of the `file` of the file library with the form of the `schema` and its `values`, and replacing
    it with the upload of the `replacement` property, in the Livewire component of the file library. It starts open when a file is
    edited, as at its edit URL, and stops editing it when it is closed.
--}}
@props(['file' => null, 'schema' => [], 'values' => []])

<x-ui.dialog
    id="file-form"
    :open="$file"
    x-init="$watch('open', (open) => open || $wire.editing === null || $wire.resetForm())"
>
    <x-ui.dialog-content class="max-h-[calc(100dvh-2rem)] overflow-y-auto sm:max-w-4xl">
        @if ($file)
            <form wire:submit="save" wire:key="file-form-{{ $file->id }}" class="flex flex-col gap-6">
                <x-ui.dialog-header>
                    <x-ui.dialog-title>{{ __('Edit File') }}</x-ui.dialog-title>
                </x-ui.dialog-header>
                <div class="grid items-start gap-6 md:grid-cols-2">
                    <div class="flex flex-col gap-6">
                        @if ($file->isImage() && $file->width() && $file->height())
                            <x-file.focus-picker :$file wire:key="file-focus-{{ $file->id }}-{{ $file->filePath() }}" />
                        @else
                            <x-file.thumbnail :$file class="aspect-video h-auto w-full object-contain" />
                        @endif
                        <x-file.details :$file />
                    </div>
                    <x-schema :$schema :$values />
                </div>
                <x-ui.field-error :messages="$errors->get('replacement')" />
                <x-ui.dialog-footer>
                    <x-file.upload-button
                        model="replacement"
                        icon="lucide-replace"
                        :accept="in_array($file->fileType(), ['image', 'video', 'audio'], true) ? $file->fileType().'/*' : null"
                        class="sm:mr-auto"
                    >
                        {{ __('Replace') }}
                    </x-file.upload-button>
                    <x-ui.dialog-close>
                        <x-ui.button type="button" variant="outline">{{ __('Cancel') }}</x-ui.button>
                    </x-ui.dialog-close>
                    <x-ui.button type="submit">{{ __('Update') }}</x-ui.button>
                </x-ui.dialog-footer>
            </form>
        @endif
    </x-ui.dialog-content>
</x-ui.dialog>
