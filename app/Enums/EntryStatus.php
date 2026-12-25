<?php

namespace App\Enums;

enum EntryStatus: string implements EntryStatusContract
{
    case Publish = 'publish';
    case Draft = 'draft';
    case Trash = 'trash';

    /**
     * Entries used by the site without being its content, like files: they are left out of the published entries,
     * so they are not served at their URLs nor counted as the entries of their authors.
     */
    case Internal = 'internal';

    public function config(): array
    {
        return match ($this) {
            self::Publish => ['name' => 'Published', 'public' => true],
            default => [],
        };
    }
}
