<?php

use App\Enums\HealthStatus;
use App\Facades\SiteHealth;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component
{
    /**
     * Whether the async checks ran, which the page leaves out of its first render, to show the other results without waiting.
     */
    #[Locked]
    public bool $asyncChecksRan = false;

    public function booted(): void
    {
        abort_unless(Gate::allows('health.manage'), 403);
    }

    /**
     * The results of the checks, grouped by status from the most pressing.
     *
     * @return Collection<string, Collection<string, array<string, mixed>>>
     */
    #[Computed]
    public function results(): Collection
    {
        return SiteHealth::run(withAsync: $this->asyncChecksRan)->groupBy(fn (array $result): string => $result['status']->value, preserveKeys: true);
    }

    /**
     * How many async checks still have to run.
     */
    #[Computed]
    public function pendingChecks(): int
    {
        return $this->asyncChecksRan ? 0 : SiteHealth::list()->where('async', true)->count();
    }

    /**
     * Run the async checks once the page has loaded, then list their results with the others.
     */
    public function runAsyncChecks(): void
    {
        $this->asyncChecksRan = true;

        unset($this->results, $this->pendingChecks);
    }

    /**
     * @return Collection<string, array{key: string, label: string, owner: string, values: array<string, scalar|null>}>
     */
    #[Computed]
    public function info(): Collection
    {
        return SiteHealth::info();
    }

    #[Computed]
    public function report(): string
    {
        return SiteHealth::report();
    }

    /**
     * Run the checks again, like once an issue was fixed.
     */
    public function check(): void
    {
        $this->asyncChecksRan = true;

        unset($this->results, $this->pendingChecks);

        $this->dispatch('toast', type: 'success', title: __('Checks run again.'));
    }

    public function render(): View
    {
        return $this->view()->title(__('Site Health'));
    }
};
?>

@php
    $critical = $this->results->get(HealthStatus::Critical->value, collect());
    $recommended = $this->results->get(HealthStatus::Recommended->value, collect());
    $passed = $this->results->get(HealthStatus::Good->value, collect());
    $overall = match (true) {
        $critical->isNotEmpty() => HealthStatus::Critical,
        $recommended->isNotEmpty() => HealthStatus::Recommended,
        default => HealthStatus::Good,
    };
@endphp

<x-ui.tabs value="status" class="w-full max-w-4xl gap-4">
    <x-ui.tabs-list :aria-label="__('Site Health')" variant="underline">
        <x-ui.tabs-trigger value="status">{{ __('Status') }}</x-ui.tabs-trigger>
        <x-ui.tabs-trigger value="info">{{ __('Info') }}</x-ui.tabs-trigger>
    </x-ui.tabs-list>

    <x-ui.tabs-content value="status" class="flex flex-col gap-6">
        <div class="flex flex-wrap items-center gap-4">
            <div class="flex flex-1 flex-col gap-1">
                <h2 class="flex items-center gap-2 text-lg font-semibold">
                    <x-health.status-icon :status="$overall" class="size-5" />
                    @switch ($overall)
                        @case (HealthStatus::Critical)
                            {{ __('Your site has critical issues') }}
                            @break
                        @case (HealthStatus::Recommended)
                            {{ __('Your site should be improved') }}
                            @break
                        @default
                            {{ __('Your site is in good health') }}
                    @endswitch
                </h2>
                <p class="text-muted-foreground text-sm">
                    {{ __('Site Health checks the configuration of the site and the server it runs on, and whether its scheduler and queue run.') }}
                </p>
            </div>
            <x-ui.button variant="outline" wire:click="check" wire:loading.attr="disabled" wire:target="check">
                <x-lucide-refresh-cw wire:loading.class="animate-spin" wire:target="check" />
                {{ __('Check again') }}
            </x-ui.button>
        </div>

        @if ($this->pendingChecks)
            <div
                wire:init="runAsyncChecks"
                class="text-muted-foreground flex items-center gap-2 text-sm"
                wire:key="health-pending"
            >
                <x-ui.spinner />
                {{ trans_choice('Running :count more check…|Running :count more checks…', $this->pendingChecks) }}
            </div>
        @endif

        @foreach ([
            [$critical, trans_choice(':count critical issue|:count critical issues', $critical->count()), __('Fix these issues as soon as possible: they keep the site from working well or put it at risk.')],
            [$recommended, trans_choice(':count recommended improvement|:count recommended improvements', $recommended->count()), __('The site works, but would be safer, faster or more reliable with these changes.')],
        ] as [$results, $heading, $description])
            @if ($results->isNotEmpty())
                <section class="flex flex-col gap-3" wire:key="health-{{ $loop->index }}">
                    <div>
                        <h3 class="font-medium">{{ $heading }}</h3>
                        <p class="text-muted-foreground text-sm">{{ $description }}</p>
                    </div>
                    <div class="bg-card overflow-hidden rounded-xl border">
                        @foreach ($results as $key => $result)
                            <x-health.result :$result wire:key="health-result-{{ $key }}" />
                        @endforeach
                    </div>
                </section>
            @endif
        @endforeach

        @if ($passed->isNotEmpty())
            <x-ui.collapsible class="flex flex-col gap-3" wire:key="health-passed">
                <x-ui.collapsible-trigger class="flex items-center gap-2 self-start font-medium">
                    {{ trans_choice(':count passed check|:count passed checks', $passed->count()) }}
                    <x-lucide-chevron-down
                        class="text-muted-foreground size-4 transition-transform"
                        x-bind:class="open && 'rotate-180'"
                    />
                </x-ui.collapsible-trigger>
                <x-ui.collapsible-content>
                    <div class="bg-card overflow-hidden rounded-xl border">
                        @foreach ($passed as $key => $result)
                            <x-health.result :$result wire:key="health-result-{{ $key }}" />
                        @endforeach
                    </div>
                </x-ui.collapsible-content>
            </x-ui.collapsible>
        @endif
    </x-ui.tabs-content>

    <x-ui.tabs-content value="info" class="flex flex-col gap-6">
        <div class="flex flex-wrap items-center gap-4">
            <p class="text-muted-foreground flex-1 text-sm">
                {{ __('Information about the site and the server it runs on. Copy it to share it when asking for help, after checking it tells nothing private.') }}
            </p>
            <x-ui.button
                variant="outline"
                x-data="{ copied: false }"
                x-on:click="navigator.clipboard.writeText({{ Js::from($this->report) }}).then(() => { copied = true; setTimeout(() => copied = false, 2000) })"
            >
                <x-lucide-check x-show="copied" x-cloak />
                <x-lucide-copy x-show="! copied" />
                {{ __('Copy to clipboard') }}
            </x-ui.button>
        </div>

        <div class="bg-card overflow-hidden rounded-xl border">
            @foreach ($this->info as $key => $section)
                <x-ui.collapsible class="border-b last:border-b-0" wire:key="health-info-{{ $key }}">
                    <x-ui.collapsible-trigger class="hover:bg-muted/50 flex w-full items-center gap-3 px-4 py-3 text-left text-sm font-medium">
                        <span class="min-w-0 flex-1">{{ __($section['label']) }}</span>
                        <x-lucide-chevron-down
                            class="text-muted-foreground size-4 shrink-0 transition-transform"
                            x-bind:class="open && 'rotate-180'"
                        />
                    </x-ui.collapsible-trigger>
                    <x-ui.collapsible-content>
                        <div class="px-4 pb-4">
                            @if ($section['values'])
                                <dl class="grid grid-cols-1 gap-x-6 gap-y-2 text-sm sm:grid-cols-[minmax(10rem,1fr)_3fr]">
                                    @foreach ($section['values'] as $label => $value)
                                        <dt class="text-muted-foreground">{{ __($label) }}</dt>
                                        <dd class="min-w-0 break-words">{{ SiteHealth::formatValue($value) }}</dd>
                                    @endforeach
                                </dl>
                            @else
                                <p class="text-muted-foreground text-sm">{{ __('Nothing to show.') }}</p>
                            @endif
                        </div>
                    </x-ui.collapsible-content>
                </x-ui.collapsible>
            @endforeach
        </div>
    </x-ui.tabs-content>
</x-ui.tabs>
