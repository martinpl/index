<?php

namespace App\Models;

use App\Enums\EntryStatus;
use App\Facades\EntryType;

/**
 * An entry used by the site without being its content, like a file or a layout. Internal entries have the internal status,
 * unless their type has statuses of its own, like comments, and are left out of the published entries, so they are not served
 * at their URLs nor counted as the entries of their authors.
 */
abstract class InternalEntry extends Entry
{
    public static function isInternal(): bool
    {
        return true;
    }

    /**
     * The `public` statuses of the type, or the internal one when it has no statuses of its own, like files.
     */
    public static function publicStatuses(): array
    {
        $statuses = EntryType::statuses(static::$type);

        return $statuses->isEmpty()
            ? [EntryStatus::Internal->value]
            : array_values($statuses->where('public', true)->pluck('key')->all());
    }

    public static function defaultFeatures(): array
    {
        return [];
    }
}
