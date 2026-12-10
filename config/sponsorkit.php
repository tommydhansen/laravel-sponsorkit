<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Targets
    |--------------------------------------------------------------------------
    |
    | The account(s) you receive sponsorships on. Set at least one.
    |
    */

    'github' => env('SPONSORKIT_GITHUB'),

    'open_collective' => env('SPONSORKIT_OPEN_COLLECTIVE'),

    /*
    |--------------------------------------------------------------------------
    | Mock and disable
    |--------------------------------------------------------------------------
    |
    | `mock` is a preset name (signed-out, none, active-monthly, one-time,
    | cancelled, org) or ['contributions' => [...]]. In mock mode nothing
    | touches the network: the client returns the preset, and the session
    | verifier accepts any non-empty token as that supporter.
    |
    | `disabled` turns the client off (SPONSORKIT_DISABLE). It does not
    | affect backend verification.
    |
    */

    'mock' => env('SPONSORKIT_MOCK'),

    'disabled' => (bool) env('SPONSORKIT_DISABLE', false),

    /*
    |--------------------------------------------------------------------------
    | Backend verification (web apps)
    |--------------------------------------------------------------------------
    |
    | Where the middleware and $request->sponsorkit() look for the session
    | token (`sks_…`) that your frontend or CLI forwards, and how long a
    | verified result is cached (seconds, keyed by a hash of the token; 0
    | turns caching off).
    |
    */

    'session' => [
        'header' => 'X-Sponsorkit-Session',
        'cookie' => 'sponsorkit_session',
        'cache_ttl' => (int) env('SPONSORKIT_VERIFY_CACHE_TTL', 60),
        'cache_store' => env('SPONSORKIT_CACHE_STORE'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Client (console and desktop apps)
    |--------------------------------------------------------------------------
    |
    | The Sponsorkit facade is the SDK client for the *current user* of the
    | machine: Laravel Zero CLIs, NativePHP apps, Artisan commands. On a web
    | server, verify forwarded session tokens instead.
    |
    | storage: 'file' (the per-user config directory, or `storage_dir`),
    | 'cache' (a Laravel cache store) or 'memory'.
    |
    */

    'app_name' => env('SPONSORKIT_APP_NAME', env('APP_NAME')),

    'cache_ttl' => 3600,

    'storage' => env('SPONSORKIT_STORAGE', 'file'),

    'storage_dir' => env('SPONSORKIT_STORAGE_DIR'),

    'sign_in_method' => 'auto',

    'commands' => true,

    /*
    |--------------------------------------------------------------------------
    | HTTP
    |--------------------------------------------------------------------------
    |
    | http_client: 'laravel' sends requests through Laravel's HTTP client
    | (needs guzzlehttp/guzzle; lets you use Http::fake()), 'curl' uses the
    | SDK's own transport. null picks 'laravel' when Guzzle is installed.
    |
    */

    'http_client' => null,

    'request_timeout' => 30,

    'api_base_url' => env('SPONSORKIT_API_BASE_URL'),

    'site_base_url' => env('SPONSORKIT_SITE_BASE_URL'),

];
