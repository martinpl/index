{{--
    The details of a file of the file library: its file name, type, size, dimensions and upload, where it is used,
    and its URL to copy.
--}}
@props(['file'])

@php
    use Illuminate\Support\Number;
@endphp

<div {{ $attributes->twMerge('flex flex-col gap-6') }}>
    <dl class="grid grid-cols-[auto_minmax(0,1fr)] gap-x-4 gap-y-1 text-sm">
        <dt class="text-muted-foreground">{{ __('File name') }}</dt>
        <dd class="truncate">{{ $file->fileName() }}</dd>
        <dt class="text-muted-foreground">{{ __('Type') }}</dt>
        <dd>{{ $file->mimeType() }}</dd>
        @if ($file->fileSize() !== null)
            <dt class="text-muted-foreground">{{ __('Size') }}</dt>
            <dd>{{ Number::fileSize($file->fileSize(), 1) }}</dd>
        @endif
        @if ($file->width() && $file->height())
            <dt class="text-muted-foreground">{{ __('Dimensions') }}</dt>
            <dd>{{ $file->width() }} × {{ $file->height() }}</dd>
        @endif
        <dt class="text-muted-foreground">{{ __('Uploaded') }}</dt>
        <dd>
            {{ $file->date->toDateFormat() }}
            @if ($file->user)
                {{ __('by :name', ['name' => $file->user->name]) }}
            @endif
        </dd>
    </dl>
    <section class="flex flex-col gap-2" aria-labelledby="file-usages">
        <h3 id="file-usages" class="text-sm font-medium">{{ __('Used in') }}</h3>
        @forelse ($file->usages as $usage)
            @php($place = $usage->describe())
            <div class="flex min-w-0 flex-col text-sm" wire:key="file-usage-{{ $usage->id }}">
                <span class="flex items-center gap-2">
                    @if ($place['url'])
                        <a
                            href="{{ $place['url'] }}"
                            wire:navigate
                            class="truncate hover:underline"
                        >{{ $place['title'] }}</a>
                    @else
                        <span class="truncate">{{ $place['title'] }}</span>
                    @endif
                    @if ($place['trashed'])
                        <x-ui.badge variant="outline" size="sm">{{ __('Trash') }}</x-ui.badge>
                    @endif
                </span>
                <span class="text-muted-foreground truncate text-xs">{{ $place['context'] }}</span>
            </div>
        @empty
            <p class="text-muted-foreground text-sm">{{ __('This file is not used anywhere.') }}</p>
        @endforelse
    </section>
    <x-ui.field>
        <x-ui.field-label for="file-url">{{ __('File URL') }}</x-ui.field-label>
        <div class="flex gap-2" x-data="{ copied: false }">
            <x-ui.input id="file-url" :value="$file->url()" readonly class="flex-1" x-on:focus="$el.select()" />
            <x-ui.button
                type="button"
                variant="outline"
                size="icon"
                :aria-label="__('Copy URL')"
                x-on:click="navigator.clipboard.writeText({{ Js::from($file->url()) }}).then(() => { copied = true; setTimeout(() => copied = false, 2000) })"
            >
                <x-lucide-check x-show="copied" x-cloak />
                <x-lucide-copy x-show="! copied" />
            </x-ui.button>
        </div>
    </x-ui.field>
</div>
