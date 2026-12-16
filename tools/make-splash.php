<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

// Writes the iOS launch screens (public/splash/*.png) listed in
// Calendar\Web\Splash. Run again after changing the list or the colours:
//   php tools/make-splash.php
// Needs the GD extension.

require __DIR__ . '/../vendor/autoload.php';

use Calendar\Web\Splash;

$dir = __DIR__ . '/../public/splash';
if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
    fwrite(STDERR, "cannot create $dir\n");
    exit(1);
}
foreach (glob($dir . '/*.png') ?: [] as $old) {
    unlink($old);
}
foreach (Splash::all() as $s) {
    $img = imagecreate($s['w'], $s['h']);
    if ($img === false) {
        fwrite(STDERR, "gd failed\n");
        exit(1);
    }
    $hex = Splash::COLORS[$s['theme']];
    imagecolorallocate($img, (int) hexdec(substr($hex, 1, 2)), (int) hexdec(substr($hex, 3, 2)), (int) hexdec(substr($hex, 5, 2)));
    imagepng($img, $dir . '/' . $s['file'], 9);
}
echo count(Splash::all()) . " launch screens written\n";
