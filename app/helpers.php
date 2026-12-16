<?php

use App\Entries\Page;
use App\Models\Setting;

/**
 * The URL of the published page assigned to the given role.
 */
function page_url(string $role): ?string
{
    return Page::for($role)?->url();
}

/**
 * Get the value of a setting, or the default if it does not exist.
 *
 * @param  bool  $autoload  Whether the setting is always stored autoloaded. If it is not among the loaded autoloaded settings, it is treated as empty, with no extra query.
 */
function setting(string $key, mixed $default = null, bool $autoload = false): mixed
{
    return Setting::get($key, $default, $autoload);
}
