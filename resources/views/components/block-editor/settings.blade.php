@props(['blocks', 'blockTypes', 'selectedBlock' => null])

@php
    use App\Facades\BlockType;
    use Illuminate\Support\Str;

    $index = array_search($selectedBlock, array_column($blocks, 'id'), true);
    $block = $index === false ? null : $blocks[$index];
    $blockType = $block ? $blockTypes[$block['type']] ?? null : null;
@endphp

@if (! $block)
    <p class="text-muted-foreground text-sm">{{ __('Select a block to edit its settings.') }}</p>
@else
    <div
        wire:key="settings-{{ $block['id'] }}"
        x-on:input.debounce.500ms="$wire.$refresh()"
        x-on:change="$wire.$refresh()"
        {{ $attributes->twMerge('flex flex-col gap-6') }}
    >
        <div class="flex items-start gap-3">
            <x-dynamic-component
                :component="$blockType['icon'] ?? 'lucide-circle-help'"
                class="text-muted-foreground mt-0.5 size-5 shrink-0"
            />
            <div class="flex flex-col gap-1">
                <h3 class="text-sm font-medium">{{ __($blockType['name'] ?? Str::headline($block['type'])) }}</h3>
                @if ($blockType['description'] ?? null)
                    <p class="text-muted-foreground text-xs">{{ __($blockType['description']) }}</p>
                @endif
            </div>
        </div>

        <div class="flex gap-1">
            <x-ui.button
                variant="outline"
                size="icon"
                class="size-8"
                :disabled="$index === 0"
                wire:click="moveBlock({{ Js::from($block['id']) }}, {{ $index - 1 }})"
                :aria-label="__('Move up')"
            >
                <x-lucide-chevron-up />
            </x-ui.button>
            <x-ui.button
                variant="outline"
                size="icon"
                class="size-8"
                :disabled="$index === count($blocks) - 1"
                wire:click="moveBlock({{ Js::from($block['id']) }}, {{ $index + 1 }})"
                :aria-label="__('Move down')"
            >
                <x-lucide-chevron-down />
            </x-ui.button>
            @if ($blockType)
                <x-ui.button
                    variant="outline"
                    size="icon"
                    class="size-8"
                    wire:click="duplicateBlock({{ Js::from($block['id']) }})"
                    :aria-label="__('Duplicate')"
                >
                    <x-lucide-copy />
                </x-ui.button>
            @endif
            @if ($blockType && BlockType::make($block)->detach() !== null)
                <x-ui.button
                    variant="outline"
                    size="icon"
                    class="size-8"
                    wire:click="detachBlock({{ Js::from($block['id']) }})"
                    :aria-label="__('Detach')"
                    :title="__('Detach')"
                >
                    <x-lucide-unlink />
                </x-ui.button>
            @endif
            <x-ui.button
                variant="outline"
                size="icon"
                class="text-destructive hover:text-destructive ms-auto size-8"
                wire:click="removeBlock({{ Js::from($block['id']) }})"
                :aria-label="__('Remove')"
            >
                <x-lucide-trash-2 />
            </x-ui.button>
        </div>

        @if (! $blockType)
            <p class="text-muted-foreground text-sm">
                {{ __('The :type block type is not available, so the block is kept as it is but not shown on the site.', ['type' => $block['type']]) }}
            </p>
        @elseif ($schema = BlockType::schema($block['type']))
            <x-schema :$schema :values="$block['data']" :path="'blocks.'.$index.'.data'" />
        @endif

        <x-ui.collapsible
            wire:key="settings-{{ $block['id'] }}-advanced"
            class="group/collapsible -mx-4 border-t px-4 pt-4"
            x-bind:data-state="open ? 'open' : 'closed'"
            :open="(bool) array_filter($block['attributes'] ?? [], filled(...)) || $errors->has('blocks.'.$index.'.attributes.*')"
        >
            <x-ui.sidebar-group-label
                class="group/label text-sidebar-foreground hover:bg-sidebar-accent hover:text-sidebar-accent-foreground w-full text-sm"
                x-on:click="open = ! open"
                x-bind:data-state="open ? 'open' : 'closed'"
                role="button"
            >
                {{ __('Advanced') }}
                <x-lucide-chevron-right class="ml-auto transition-transform group-data-[state=open]/collapsible:rotate-90" />
            </x-ui.sidebar-group-label>
            <x-ui.collapsible-content class="mt-2 flex flex-col gap-4">
                <x-schema
                    :schema="BlockType::attributeSchema()"
                    :values="$block['attributes'] ?? []"
                    :path="'blocks.'.$index.'.attributes'"
                />
            </x-ui.collapsible-content>
        </x-ui.collapsible>
    </div>
@endif
