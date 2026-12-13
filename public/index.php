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

// Safety net for automatic updates: if a freshly installed version dies
// with a fatal error before it ever answered a request, put the program
// files of the backup back (see Calendar\Admin\Updater). Plain PHP on
// purpose, so it works even when the new code cannot be loaded.
register_shutdown_function(static function () use ($calRoot): void {
    $err = error_get_last();
    if ($err === null || !in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        return;
    }
    $marker = $calRoot . '/data/update-pending.json';
    $info = is_file($marker) ? json_decode((string) file_get_contents($marker), true) : null;
    if (!is_array($info) || time() - (int) ($info['at'] ?? 0) > 86400 || !class_exists('ZipArchive', false)) {
        return;
    }
    $backup = $calRoot . '/data/backups/' . basename((string) ($info['backup'] ?? ''));
    $zip = new ZipArchive();
    if (!is_file($backup) || $zip->open($backup) !== true) {
        return;
    }
    @rename($marker, $calRoot . '/data/update-rolled-back.json');
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $name = (string) $zip->getNameIndex($i);
        $rel = (string) preg_replace('~^calendar/~', '', $name);
        if ($rel === '' || str_ends_with($rel, '/') || str_contains($rel, '..')) {
            continue;
        }
        $target = str_starts_with($rel, 'public/') ? CAL_PUBLIC . substr($rel, 6) : $calRoot . '/' . $rel;
        $data = $zip->getFromIndex($i);
        if ($data !== false) {
            @mkdir(dirname($target), 0755, true);
            @file_put_contents($target, $data);
            if (function_exists('opcache_invalidate')) {
                @opcache_invalidate($target, true);
            }
        }
    }
    $zip->close();
    error_log('Calendar: update to ' . ($info['to'] ?? '?') . ' failed with a fatal error, rolled back to ' . ($info['from'] ?? '?'));
});

require $calRoot . '/vendor/autoload.php';
Calendar\Web\Kernel::run($calRoot);
