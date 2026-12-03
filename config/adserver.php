<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Liberty ad network (sibling "adnetwork" project)
    |--------------------------------------------------------------------------
    |
    | Base URL of the self-hosted Liberty ad network. Used to build the
    | iframe that serves Liberty ads (/ads/randomad?wid=...) and to pull
    | publisher reports (/api/publisher_reports). ADNETWORK_API_KEY is the
    | publisher API key used for rewarded mediation, unit lists and reports;
    | both can also be set on the admin "Liberty network" page.
    |
    */

    'adnetwork_url' => rtrim((string) env('ADNETWORK_URL', ''), '/') ?: null,

    'adnetwork_api_key' => env('ADNETWORK_API_KEY'),

    // The network offered on the "Connect" button (any Liberty network works).
    'adnetwork_default_url' => rtrim((string) env('ADNETWORK_DEFAULT_URL', 'https://adnetwork.greenrobot.com'), '/'),

    // Optional private address of the network (e.g. http://adnetwork:8080 in
    // the docker stack) for server-to-server calls. Defaults to ADNETWORK_URL.
    'adnetwork_internal_url' => rtrim((string) env('ADNETWORK_INTERNAL_URL', ''), '/') ?: null,

    /*
    |--------------------------------------------------------------------------
    | Rewarded ads
    |--------------------------------------------------------------------------
    |
    | network_timeout: seconds to wait for the Liberty network before moving
    | on down a zone's waterfall.
    |
    */

    // Reward callbacks may only reach public https addresses (SSRF guard).
    // Set true only for local development against a game server on your machine.
    'reward_callbacks_allow_private' => (bool) env('REWARD_CALLBACKS_ALLOW_PRIVATE', false),

    'rewarded' => [
        'network_timeout' => (float) env('REWARDED_NETWORK_TIMEOUT', 1.5),
    ],

    /*
    |--------------------------------------------------------------------------
    | Reverse proxies
    |--------------------------------------------------------------------------
    |
    | Comma separated list of proxy IPs/CIDRs to trust for X-Forwarded-*
    | headers, or "*" to trust every proxy (only behind a load balancer you
    | control). Leave empty when the app is reached directly.
    |
    */

    'trusted_proxies' => env('TRUSTED_PROXIES'),

    /*
    |--------------------------------------------------------------------------
    | Security headers
    |--------------------------------------------------------------------------
    |
    | HSTS max-age (seconds) sent on HTTPS admin responses. 0 disables it.
    |
    */

    'hsts_max_age' => (int) env('SECURITY_HSTS_MAX_AGE', 0),

    /*
    |--------------------------------------------------------------------------
    | Google AdSense Management API (v2) OAuth
    |--------------------------------------------------------------------------
    |
    | The OAuth redirect URI registered in the Google Cloud console. Defaults
    | to {APP_URL}/refresh for compatibility with existing installs.
    |
    */

    'google' => [
        'redirect_uri' => env('GOOGLE_OAUTH_REDIRECT_URI'),
    ],

    /*
    |--------------------------------------------------------------------------
    | LifeStreet Media reporting
    |--------------------------------------------------------------------------
    */

    'lsm' => [
        'report_url' => env('LSM_REPORT_URL', 'https://my.lifestreetmedia.com/reporting/run/'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Outbound HTTP timeout (seconds) for provider report APIs
    |--------------------------------------------------------------------------
    */

    'http_timeout' => (int) env('ADSERVER_HTTP_TIMEOUT', 30),

];
