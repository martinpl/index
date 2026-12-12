<?php

namespace App\Enums;

/**
 * What a check of the site's health is about: keeping the site and its users safe, fast, or working as it should.
 */
enum HealthCategory: string
{
    case Security = 'security';
    case Performance = 'performance';
    case Reliability = 'reliability';

    public function label(): string
    {
        return match ($this) {
            self::Security => __('Security'),
            self::Performance => __('Performance'),
            self::Reliability => __('Reliability'),
        };
    }
}
