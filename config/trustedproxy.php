<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Trusted Proxies
    |--------------------------------------------------------------------------
    |
    | The addresses of the proxies in front of the site, separated by commas,
    | whose headers tell the domain and scheme visitors use and their address.
    | Use "*" to trust any proxy, when the site is only reachable through it.
    |
    */

    'proxies' => env('TRUSTED_PROXIES'),

];
