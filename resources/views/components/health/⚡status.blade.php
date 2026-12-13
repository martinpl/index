<?php

use App\Enums\HealthStatus;
use App\Facades\SiteHealth;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Lazy;
use Livewire\Component;

/**
 * The card of the dashboard summing up the health of the site, listing the issues to look at first. Lazy, as async checks
 * would hold up the page, which the dashboard turns off while there are none.
 */
new #[Lazy] class extends Component
{
    /**
     * How many issues the card lists, the most pressing first.
     */
    public const int LISTED_ISSUES = 3;

    public function booted(): void
    {
        abort_unless(Gate::allows('health.manage'), 403);
    }

    /**
     * The critical issues and recommended improvements, the most pressing first.
     *
     * @return Collection<string, array<string, mixed>>
     */
    #[Computed]
    public function issues(): Collection
    {
        return SiteHealth::run()->reject(fn (array $result): bool => $result['status'] === HealthStatus::Good);
    }
};
?>

@placeholder
    <x-ui.card variant="sectioned" class="w-full max-w-md gap-4">
        <x-ui.card-header>
            <x-ui.card-title>{{ __('Site Health') }}</x-ui.card-title>
        </x-ui.card-header>
        <x-ui.card-content class="text-muted-foreground flex items-center gap-2 text-sm">
            <x-ui.spinner />
            {{ __('Checking the site…') }}
        </x-ui.card-content>
    </x-ui.card>
@endplaceholder

@php
    $critical = $this->issues->where('status', HealthStatus::Critical)->count();
    $recommended = $this->issues->count() - $critical;
    $overall = match (true) {
        $critical > 0 => HealthStatus::Critical,
        $recommended > 0 => HealthStatus::Recommended,
        default => HealthStatus::Good,
    };
@endphp

<x-ui.card variant="sectioned" class="w-full max-w-md gap-4">
    <x-ui.card-header>
        <x-ui.card-title>{{ __('Site Health') }}</x-ui.card-title>
        <x-ui.card-description>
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
        </x-ui.card-description>
        <x-ui.card-action>
            <x-health.status-icon :status="$overall" class="size-6" />
        </x-ui.card-action>
    </x-ui.card-header>
    <x-ui.card-content class="flex flex-col gap-4">
        @if ($this->issues->isNotEmpty())
            <div class="flex flex-wrap gap-2">
                @if ($critical)
                    <x-ui.badge tone="danger">
                        {{ trans_choice(':count critical issue|:count critical issues', $critical) }}</x-ui.badge>
                @endif
                @if ($recommended)
                    <x-ui.badge tone="warning">
                        {{ trans_choice(':count recommended improvement|:count recommended improvements', $recommended) }}</x-ui.badge>
                @endif
            </div>
            <ul class="flex flex-col gap-2 text-sm">
                @foreach ($this->issues->take(self::LISTED_ISSUES) as $key => $issue)
                    <li class="flex items-start gap-2" wire:key="health-issue-{{ $key }}">
                        <x-health.status-icon :status="$issue['status']" class="mt-0.5 size-4" />
                        <span>{{ $issue['title'] }}</span>
                    </li>
                @endforeach
            </ul>
        @else
            <p class="text-muted-foreground text-sm">{{ __('Every check passed.') }}</p>
        @endif
        <div>
            <x-ui.button
                variant="outline"
                size="sm"
                :href="route('dashboard.health')"
                wire:navigate
            >
                {{ __('Open Site Health') }}</x-ui.button>
        </div>
    </x-ui.card-content>
</x-ui.card>
