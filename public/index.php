<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 *
 * The one entry point of the app. Apache sends every request that is not a
 * real file here (see .htaccess). Written so that an old PHP can still read
 * it and show a clear message instead of a blank page.
 */

if (version_compare(PHP_VERSION, '8.2.0', '<')) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Calendar needs PHP 8.2 or newer. This server runs PHP ' . PHP_VERSION . '. Please switch the PHP version in your hosting panel.';
    exit;
}

define('CAL_PUBLIC', __DIR__);
$calRoot = require __DIR__ . '/app-root.php';

require $calRoot . '/vendor/autoload.php';
Calendar\Web\Kernel::run($calRoot);
