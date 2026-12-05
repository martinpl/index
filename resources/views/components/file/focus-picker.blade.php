@props(['file', 'model' => 'focus'])

{{-- The whole image, at most 24rem high, with the focus point of the Livewire property set by clicking or dragging on it. --}}
<div {{ $attributes->twMerge('flex flex-col gap-2') }} x-data="focusPoint(@js($model))">
    <div
        x-ref="area"
        class="bg-muted relative mx-auto max-w-full cursor-crosshair touch-none overflow-hidden rounded-md select-none"
        style="aspect-ratio: {{ $file->width() }} / {{ $file->height() }}; width: min(100%, calc(24rem * {{ $file->width() }} / {{ $file->height() }}))"
        x-on:pointerdown="start($event)"
        x-on:pointermove="drag($event)"
        x-on:pointerup="stop()"
        x-on:pointercancel="stop()"
    >
        {{ $file->img('medium', ['class' => 'pointer-events-none block size-full object-contain', 'style' => false, 'loading' => false, 'draggable' => 'false']) }}
        <button
            type="button"
            x-ref="marker"
            class="focus-visible:ring-ring absolute size-6 -translate-x-1/2 -translate-y-1/2 rounded-full border-2 border-white bg-black/30 shadow-[0_0_0_1px_rgb(0_0_0/0.5)] outline-none focus-visible:ring-3"
            style="left: {{ $file->focus()['x'] }}%; top: {{ $file->focus()['y'] }}%"
            x-bind:style="{ left: x + '%', top: y + '%' }"
            x-bind:aria-label="@js(__('Focus point')) + ` ${x}%, ${y}%`"
            x-on:keydown="nudge($event)"
        ></button>
    </div>
    <div class="text-muted-foreground flex items-center justify-between gap-2 text-sm">
        <p>{{ __('Click the image to choose the part kept in view when it is cropped.') }}</p>
        <x-ui.button
            type="button"
            variant="ghost"
            size="sm"
            x-show="x !== 50 || y !== 50"
            x-cloak
            x-on:click="set(50, 50)"
        >
            {{ __('Centre') }}
        </x-ui.button>
    </div>
</div>
