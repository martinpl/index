<?php

namespace App\Enums;

/**
 * How a check of the site's health went, from a passed one to a problem keeping the site from working well.
 */
enum HealthStatus: string
{
    case Good = 'good';
    case Recommended = 'recommended';
    case Critical = 'critical';

    public function label(): string
    {
        return match ($this) {
            self::Critical => __('Critical'),
            self::Recommended => __('Recommended'),
            self::Good => __('Good'),
        };
    }

    /**
     * The order of the statuses from the most to the least pressing, listing problems first.
     */
    public function priority(): int
    {
        return match ($this) {
            self::Critical => 0,
            self::Recommended => 1,
            self::Good => 2,
        };
    }
}
