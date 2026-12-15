<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSite;
use Laravel\Sanctum\PersonalAccessToken as SanctumPersonalAccessToken;

/**
 * An API token of a user, stored with the tables of the site, as users are, so a token only authenticates on its own site.
 */
class ApiToken extends SanctumPersonalAccessToken
{
    use BelongsToSite;
}
