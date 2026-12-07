<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Public app-ads.txt route
    |--------------------------------------------------------------------------
    |
    | The file is generated from the database on every request (cached).
    | Make sure no static public/app-ads.txt exists, or the web server will
    | serve that file instead of this route.
    |
    */

    'route' => [
        'enabled' => true,
        'path' => 'app-ads.txt',
    ],

    /*
    |--------------------------------------------------------------------------
    | Management API
    |--------------------------------------------------------------------------
    |
    | Callers send "Authorization: Bearer <token>". When no token is set the
    | API rejects every request.
    |
    */

    'api' => [
        'enabled' => true,
        'prefix' => 'api/app-ads',
        'middleware' => ['api'],
        'token' => env('APP_ADS_API_TOKEN'),
    ],

    'tables' => [
        'entries' => 'app_ads_entries',
        'revisions' => 'app_ads_revisions',
    ],

    'cache' => [
        'store' => env('APP_ADS_CACHE_STORE'),
        'key' => 'app-ads.txt',
    ],

    'revisions' => [
        // null keeps every revision. Pruning only runs via app-ads:prune-revisions.
        'keep' => null,
    ],

    /*
    |--------------------------------------------------------------------------
    | Provider rule overrides
    |--------------------------------------------------------------------------
    |
    | Merged per domain on top of the rules shipped with the package.
    | An array replaces that domain's rule; false disables it.
    |
    | 'acme-ads.com' => [
    |     'name' => 'Acme Ads',
    |     'publisher_id' => '/^\d+$/',
    |     'cert_authority_id' => 'abc123',
    |     'docs' => 'https://acme-ads.com/app-ads-txt',
    | ],
    |
    */

    'providers' => [],

];
