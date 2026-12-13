<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 *
 * Example configuration. The installer writes config/config.php for you.
 * If you set it up by hand: copy this file to config/config.php and adjust it.
 * config/config.php is never part of an update and never goes into Git.
 *
 * Everything that is not set here falls back to the defaults in
 * src/Core/Config.php, so an older config keeps working after an update.
 */

return [
    // Public address of the app, without a trailing slash. Used for links,
    // the Google OAuth redirect address and the HSTS header.
    'base_url' => 'https://kalender.example.org',

    // Database. SQLite needs nothing else; the file lives in data/.
    'db' => [
        'driver' => 'sqlite',            // 'sqlite' or 'mysql'
        'sqlite_path' => null,           // null = data/calendar.sqlite
        'mysql_host' => 'localhost',
        'mysql_port' => 3306,
        'mysql_name' => '',
        'mysql_user' => '',
        'mysql_pass' => '',
    ],

    // Sessions: minutes without activity, and hours at most in total.
    'session' => [
        'idle_minutes' => 120,
        'absolute_hours' => 24,
        'remember_days' => 30,           // "stay signed in", 0 turns it off
    ],

    // The brake for sign in, registration, recovery and two factor codes.
    // After "fails" failed tries the address is blocked for "minutes".
    'throttle' => [
        'steps' => [
            ['fails' => 5, 'minutes' => 15],
            ['fails' => 10, 'minutes' => 60],
            ['fails' => 20, 'minutes' => 1440],
        ],
        'window_hours' => 24,            // failed tries older than this are forgotten
        'htaccess_ban' => false,         // also write 24 hour blocks into public/.htaccess
    ],

    // Outgoing connections to calendar servers.
    'dav' => [
        'extra_ports' => [],             // ports besides 443 that custom servers may use, e.g. [8443]
        'timeout' => 20,                 // seconds per request
        'requests_per_minute' => 120,    // per connected account, protects the provider
        // Servers in your own network (or for tests) that may be reached without
        // https and on private addresses. Exact origins only, for example
        // ['http://192.168.1.20:5232']. Leave empty unless you really need it.
        'internal_servers' => [],
    ],

    // Only when the server sits behind a reverse proxy you control:
    // the proxy's addresses, so the real visitor address is taken from X-Forwarded-For.
    'trusted_proxies' => [],

    // Updates from GitHub releases: check, install from the admin area, and
    // (auto) install new releases on their own whenever the app is opened.
    'updates' => [
        'check' => true,
        'install_from_app' => true,
        'auto' => true,          // install new releases on their own when the app is opened
        'auto_interval' => 300,  // seconds between two looks at GitHub (at least 60)
        'repository' => 'burnersen/calendar',
    ],

    // Write PHP errors with details into data/logs/ (never shown to visitors).
    'debug' => false,
];
