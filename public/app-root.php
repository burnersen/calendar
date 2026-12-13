<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 *
 * Finds the program folder (src, vendor, config, data). Normally it is the
 * folder above public/. The single file installer may put the program one
 * level above the web root, in "calendar-app", so nothing but public/ can
 * be reached from the web. public/app-root.local.php (returning a path)
 * can override both.
 */

$candidates = [dirname(__DIR__), dirname(__DIR__) . '/calendar-app', __DIR__ . '/calendar-app'];
if (is_file(__DIR__ . '/app-root.local.php')) {
    array_unshift($candidates, (string) require __DIR__ . '/app-root.local.php');
}
foreach ($candidates as $c) {
    if (is_file($c . '/vendor/autoload.php') && is_dir($c . '/src')) {
        return $c;
    }
}
http_response_code(500);
header('Content-Type: text/plain; charset=utf-8');
echo "Calendar: the program files (src, vendor) were not found next to this web folder.\n\n"
    . "Either point the document root of the domain to the folder public inside the unpacked ZIP,\n"
    . "or empty this web folder and run calendar-installer.php of the latest release in it.\n\n"
    . "Die Programmdateien (src, vendor) wurden nicht gefunden. Entweder das Dokumentenverzeichnis\n"
    . "der Domain auf den Ordner public im entpackten ZIP stellen, oder diesen Webordner leeren\n"
    . "und darin calendar-installer.php der neuesten Version aufrufen.\n";
exit;
