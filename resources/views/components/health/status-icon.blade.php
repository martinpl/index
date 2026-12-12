@props(['status'])

@switch ($status)
    @case (\App\Enums\HealthStatus::Critical)
        <x-lucide-circle-alert {{ $attributes->class('text-destructive shrink-0') }} :aria-label="$status->label()" />
        @break
    @case (\App\Enums\HealthStatus::Recommended)
        <x-lucide-triangle-alert {{ $attributes->class('text-warning shrink-0') }} :aria-label="$status->label()" />
        @break
    @default
        <x-lucide-circle-check {{ $attributes->class('text-success shrink-0') }} :aria-label="$status->label()" />
@endswitch
