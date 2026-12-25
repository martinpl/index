<?php

namespace App\Enums;

use BackedEnum;

/**
 * An enum of the statuses entries are given, like pending and approved comments, which entry types list in their `statuses`
 * config, see `EntryType::register()`.
 */
interface EntryStatusContract extends BackedEnum
{
    /**
     * The config of the status. The entry editor names the status by its `name`, that of its case by default. The site shows
     * the internal entries with a `public` status, like approved comments, while it only shows the published ones of other
     * entry types.
     *
     * @return array{name?: string, public?: bool}
     */
    public function config(): array;
}
