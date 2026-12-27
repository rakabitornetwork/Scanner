<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Lab Mode
    |--------------------------------------------------------------------------
    |
    | When enabled, targets explicitly flagged as lab targets may resolve to
    | loopback and private addresses, and skip ownership verification. Lab
    | targets that resolve to public addresses are always refused. This is only
    | the initial value: the switch on the settings page takes precedence.
    |
    */

    'lab_mode' => (bool) env('LAB_MODE', false),

    /*
    |--------------------------------------------------------------------------
    | Initial Administrator
    |--------------------------------------------------------------------------
    |
    | Used by the AdminUserSeeder. Without a password a random one is generated
    | and printed once. It always has to be changed on first login.
    |
    */

    'admin' => [
        'email' => env('ADMIN_EMAIL', 'amon@teslatech.my.id'),
        'password' => env('ADMIN_PASSWORD'),
    ],

    'verification' => [
        'dns_prefix' => '_webvulnscanner',
        'file_path' => '/.well-known/webvulnscanner-verification.txt',
        'valid_days' => (int) env('SCANNER_VERIFICATION_DAYS', 90),
    ],

    'http' => [
        'user_agent' => env('SCANNER_USER_AGENT', 'WebVulnScanner/1.0 (authorized security scan)'),
        'connect_timeout' => 5,
        'timeout' => (int) env('SCANNER_REQUEST_TIMEOUT', 10),
        'max_body_bytes' => 1_048_576,
        'requests_per_second' => (float) env('SCANNER_REQUESTS_PER_SECOND', 5),
        'circuit_breaker_threshold' => 5,
    ],

    'limits' => [
        'concurrent_scans' => (int) env('SCANNER_CONCURRENT_SCANS', 2),
        'max_requests' => (int) env('SCANNER_MAX_REQUESTS', 3000),
        'max_depth' => 4,
        'max_pages' => ['passive' => 20, 'active' => 100, 'full' => 100],
        'max_endpoints' => 500,
        'max_params_per_endpoint' => 15,
        'slice_seconds' => 45,
    ],

    /*
    |--------------------------------------------------------------------------
    | Public Quick Check
    |--------------------------------------------------------------------------
    |
    | Lets anyone, without login or proof of ownership, check the front page of
    | a public site. The limits protect this server and the checked sites. The
    | time limit stops new requests, so a slow request may still finish.
    |
    */

    'quick_check' => [
        'enabled' => (bool) env('SCANNER_QUICK_CHECK', true),
        'per_minute' => 5,
        'per_hour' => 20,
        'global_per_hour' => (int) env('SCANNER_QUICK_CHECK_GLOBAL_PER_HOUR', 200),
        'concurrent' => 3,
        'cache_seconds' => 600,
        'max_redirects' => 3,
        'time_limit' => 20,
    ],

    /*
    |--------------------------------------------------------------------------
    | Dangerous URL Pattern
    |--------------------------------------------------------------------------
    |
    | Links and forms matching this pattern are never requested, because an
    | authenticated crawl could otherwise log out or change data.
    |
    */

    'dangerous_url_pattern' => '~(log-?out|sign-?out|delete|remove|destroy|drop|truncate|unsubscribe|deactivate|revoke|reset|cancel|purchase|checkout|payment|hapus|keluar|batal|bayar)~i',

    /*
    |--------------------------------------------------------------------------
    | Optional Headless Browser
    |--------------------------------------------------------------------------
    |
    | Path of a Chrome or Chromium binary. Scan workers use it to find links on
    | pages built with JavaScript, and the separate "headless" queue uses it to
    | verify DOM reflections. Leave empty to disable both.
    |
    */

    'headless' => [
        'binary' => env('SCANNER_HEADLESS_BINARY'),
        'timeout' => 20,
        'max_pages' => 15,
    ],

];
