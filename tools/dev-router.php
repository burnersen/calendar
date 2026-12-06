<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 *
 * Router for PHP's built-in web server, for development and the browser
 * tests only (never for production; use Apache with public/.htaccess):
 *   php -S 127.0.0.1:8080 -t public tools/dev-router.php
 */

$path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
$file = __DIR__ . '/../public' . $path;
if ($path !== '/' && is_file($file) && !str_ends_with($path, '.php')) {
    if (str_ends_with($path, '.webmanifest')) {
        header('Content-Type: application/manifest+json');
        readfile($file);
        return true;
    }
    return false;
}
if ($path === '/install.php') {
    require __DIR__ . '/../public/install.php';
    return true;
}
require __DIR__ . '/../public/index.php';
return true;
