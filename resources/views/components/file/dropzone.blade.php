{{--
    Uploads the files dropped on it or chosen with it to the Livewire `model` property,
    which takes a list of files when `multiple`, or a single file otherwise.
    Shrinks images larger than the maximum image size of the site before they upload.
    Resizes the images to the image sizes in the browser meanwhile, sending them to
    components using `App\Concerns\ReceivesImageSizes` once they store the images,
    lists the files only until the component stores them,
    and crops images again around their focus point once these components set it.
--}}
@props(['model', 'multiple' => true])

@php
    $messages = collect($errors->get($model))->merge($errors->get($model.'.*'))->flatten()->unique()->all();
    $imageSizes = \App\Facades\ImageSizes::list()->map(fn (array $size): array => \Illuminate\Support\Arr::only($size, ['key', 'width', 'height', 'crop']))->values();
@endphp

<div {{ $attributes->twMerge('flex flex-col gap-2') }}>
    <div
        class="contents"
        x-data="imageSizes(@js($imageSizes), @js(\App\Entries\File::BROWSER_RESIZABLE), @js(\App\Settings\General::maxImageSize()))"
        x-on:change.capture="shrink($event)"
        x-on:change="resize($event)"
        x-on:livewire-upload-finish="
            send();
            forgetStored($event.target);
        "
        x-on:livewire-upload-error="send(true)"
        x-on:livewire-upload-cancel="send(true)"
        x-on:crop-image.window="crop($event.detail)"
    >
        <x-ui.file-upload
            wire:model="{{ $model }}"
            :$multiple
            :accept="collect(\App\Entries\File::extensions())->map(fn (string $extension): string => '.'.$extension)->join(',')"
        />
        <p class="text-muted-foreground flex items-center gap-2 text-sm" role="status" x-show="shrinking" x-cloak>
            <x-ui.spinner />
            {{ __('Preparing images…') }}
        </p>
    </div>
    <x-ui.field-error :$messages />
</div>
