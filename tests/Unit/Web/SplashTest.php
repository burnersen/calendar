<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Tests\Unit\Web;

use Calendar\Web\ServiceWorker;
use Calendar\Web\Splash;
use PHPUnit\Framework\TestCase;

/**
 * Every launch screen the page names exists in the right size, and none of
 * them is downloaded by the service worker with each update.
 */
final class SplashTest extends TestCase
{
    public function testEveryLaunchScreenExistsInItsSize(): void
    {
        $dir = __DIR__ . '/../../../public/splash/';
        $seen = [];
        foreach (Splash::all() as $s) {
            self::assertArrayNotHasKey($s['file'], $seen, 'duplicate ' . $s['file']);
            $seen[$s['file']] = true;
            self::assertFileExists($dir . $s['file'], 'run php tools/make-splash.php');
            $size = getimagesize($dir . $s['file']);
            self::assertNotFalse($size);
            self::assertSame([$s['w'], $s['h']], [$size[0], $size[1]], $s['file']);
        }
        self::assertCount(count($seen), glob($dir . '*.png') ?: [], 'stale files in public/splash');
    }

    public function testServiceWorkerSkipsLaunchScreens(): void
    {
        foreach (ServiceWorker::assetFiles(__DIR__ . '/../../../public') as $rel) {
            self::assertStringNotContainsString('splash', $rel);
        }
    }
}
