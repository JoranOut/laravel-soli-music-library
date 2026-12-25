<?php

return [

    /*
     * Directory holding releases/, shared/ and the `current` symlink. Leave it empty
     * where the app does not run from a release directory (local, the old VPS):
     * the update page then explains why the button is disabled.
     */
    'root' => env('UPDATE_ROOT'),

    'repository' => env('UPDATE_REPOSITORY', 'JoranOut/laravel-soli-music-library'),

    /*
     * stable: the newest v<major>.<minor>.<patch> release, which GitHub marks as latest.
     * nightly: the newest nightly.<build> release, built after every merge to main.
     */
    'channel' => env('UPDATE_CHANNEL', 'stable'),

    // Optional. Unauthenticated GitHub API calls are limited per IP, and a shared host shares its IP.
    'github_token' => env('UPDATE_GITHUB_TOKEN'),

    // CLI binary used to run artisan inside a new release, and to start an update from the web.
    'php_binary' => env('UPDATE_PHP_BINARY', 'php'),

    // Start an update from the web request instead of waiting for the scheduler. Off in tests.
    'start_immediately' => (bool) env('UPDATE_START_IMMEDIATELY', true),

    'mysqldump_binary' => env('UPDATE_MYSQLDUMP_BINARY', 'mysqldump'),

    // The live release plus the previous one, enough for a single rollback.
    'keep_releases' => 2,

    'keep_backups' => 5,

    // Base URL the health check polls for the live release; defaults to APP_URL.
    'health_url' => env('UPDATE_HEALTH_URL'),

    // Seconds to wait for the web server to serve the new release after the swap.
    'health_timeout' => (int) env('UPDATE_HEALTH_TIMEOUT', 180),

    // A running update that has not written anything for this many minutes is treated as dead.
    'stale_after_minutes' => 20,
];
