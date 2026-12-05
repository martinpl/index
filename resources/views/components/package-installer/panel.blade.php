{{--
    Installs a package, like a plugin or a theme, from a ZIP archive uploaded with it or from the HTTPS URL of one,
    through a Livewire component using `App\Concerns\InstallsPackages`. Shown and hidden by the package installer
    button with the same `id`, and shown from the start when `open`.
--}}
@props(['id', 'open' => false])

<div
    {{ $attributes->twMerge('flex flex-col gap-2') }}
    id="{{ $id }}"
    x-data="{ open: {{ Js::from($open) }} }"
    x-on:toggle-{{ $id }}.window="open = ! open"
    x-show="open"
    @unless ($open) x-cloak @endunless
>
    <x-ui.file-upload wire:model="upload" accept=".zip" />
    <x-ui.field-error :messages="$errors->get('upload')" />
    <form wire:submit="installFromUrl" class="flex flex-col gap-2">
        <x-ui.field-label for="{{ $id }}-url">{{ __('Or install from a URL') }}</x-ui.field-label>
        <div class="flex gap-2">
            <x-ui.input
                id="{{ $id }}-url"
                type="url"
                wire:model="url"
                placeholder="https://example.com/package.zip"
                class="flex-1"
                :aria-invalid="$errors->has('url') ? 'true' : null"
            />
            <x-ui.button type="submit" variant="outline" wire:loading.attr="disabled" wire:target="installFromUrl">
                <x-ui.spinner wire:loading wire:target="installFromUrl" />
                {{ __('Install') }}
            </x-ui.button>
        </div>
        <x-ui.field-error :messages="$errors->get('url')" />
    </form>
</div>
