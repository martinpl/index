<?php

namespace Comments\Enums;

use App\Enums\EntryStatusContract;

/**
 * Comments are pending until approved, which the site shows, or marked as spam.
 */
enum CommentStatus: string implements EntryStatusContract
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Spam = 'spam';

    public function config(): array
    {
        return match ($this) {
            self::Approved => ['public' => true],
            default => [],
        };
    }
}
