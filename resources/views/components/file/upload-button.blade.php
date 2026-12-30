{{--
    A button with the given icon, uploading the file chosen with it to the Livewire `model` property, accepting the given
    file types, all the file library takes by default. Shrinks images larger than the maximum image size, and resizes
    images to the image sizes in the browser meanwhile, like `x-file.dropzone`, but leaves cropping images again around their focus point to the dropzone, so they are not cropped twice.
--}}
@props(['model', 'accept' => null, 'icon' => 'lucide-upload'])

@php
    $imageSizes = \App\Facades\ImageSizes::list()->map(fn (array $size): array => \Illuminate\Support\Arr::only($size, ['key', 'width', 'height', 'crop']))->values();
    $accept ??= collect(\App\Entries\File::extensions())->map(fn (string $extension): string => '.'.$extension)->join(',');
@endphp

<div
    class="contents"
    x-data="imageSizes(@js($imageSizes), @js(\App\Entries\File::BROWSER_RESIZABLE), @js(\App\Settings\General::maxImageSize()))"
    x-on:change.capture="shrink($event)"
    x-on:change="resize($event)"
    x-on:livewire-upload-finish="send()"
    x-on:livewire-upload-error="send(true)"
    x-on:livewire-upload-cancel="send(true)"
>
    <input type="file" class="hidden" x-ref="input" wire:model="{{ $model }}" accept="{{ $accept }}" />
    <x-ui.button
        type="button"
        variant="outline"
        x-on:click="$refs.input.click()"
        x-bind:disabled="shrinking"
        wire:loading.attr="disabled"
        wire:target="{{ $model }}"
        {{ $attributes }}
    >
        <x-ui.spinner wire:loading wire:target="{{ $model }}" />
        <x-dynamic-component :component="$icon" wire:loading.remove wire:target="{{ $model }}" />
        {{ $slot }}
    </x-ui.button>
</div>
