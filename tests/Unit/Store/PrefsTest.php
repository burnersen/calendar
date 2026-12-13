<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Tests\Unit\Store;

use Calendar\Store\Prefs;
use PHPUnit\Framework\TestCase;

final class PrefsTest extends TestCase
{
    public function testDesignIsOneOfTheFour(): void
    {
        self::assertSame('papier', Prefs::sanitize([])['design']);
        self::assertSame('wald', Prefs::sanitize(['design' => 'wald'])['design']);
        self::assertSame('papier', Prefs::sanitize(['design' => '<script>'])['design']);
    }

    public function testHapticsAndStartViewDefaults(): void
    {
        $p = Prefs::sanitize([]);
        self::assertTrue($p['haptics']);
        self::assertSame('month', $p['default_view']);
        self::assertFalse(Prefs::sanitize(['haptics' => false])['haptics']);
    }
}
