<?php

namespace App\Enums;

/**
 * How severe an entry of the log files is, from details for debugging to an emergency taking the site down.
 */
enum LogLevel: string
{
    case Emergency = 'emergency';
    case Alert = 'alert';
    case Critical = 'critical';
    case Error = 'error';
    case Warning = 'warning';
    case Notice = 'notice';
    case Info = 'info';
    case Debug = 'debug';

    public function label(): string
    {
        return match ($this) {
            self::Emergency => __('Emergency'),
            self::Alert => __('Alert'),
            self::Critical => __('Critical'),
            self::Error => __('Error'),
            self::Warning => __('Warning'),
            self::Notice => __('Notice'),
            self::Info => __('Info'),
            self::Debug => __('Debug'),
        };
    }

    /**
     * The tone of the badge showing the level.
     */
    public function tone(): string
    {
        return match ($this) {
            self::Emergency, self::Alert, self::Critical, self::Error => 'danger',
            self::Warning => 'warning',
            self::Notice, self::Info => 'info',
            self::Debug => 'neutral',
        };
    }
}
