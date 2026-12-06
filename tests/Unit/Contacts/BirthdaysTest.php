<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Tests\Unit\Contacts;

use Calendar\Contacts\Birthdays;
use PHPUnit\Framework\TestCase;

final class BirthdaysTest extends TestCase
{
    private static function card(string $lines): string
    {
        return "BEGIN:VCARD\r\nVERSION:3.0\r\n" . $lines . "END:VCARD\r\n";
    }

    public function testFormats(): void
    {
        self::assertSame(['name' => 'Anna Schmidt', 'month' => 12, 'day' => 9, 'year' => 1990], Birthdays::parse(self::card("FN:Anna Schmidt\r\nBDAY:1990-12-09\r\n")));
        self::assertSame(['name' => 'Ben', 'month' => 3, 'day' => 1, 'year' => 1985], Birthdays::parse(self::card("FN:Ben\r\nBDAY:19850301\r\n")));
        self::assertSame(['name' => 'Cleo', 'month' => 7, 'day' => 4, 'year' => null], Birthdays::parse(self::card("FN:Cleo\r\nBDAY:--0704\r\n")));
        // Apple: year unknown.
        self::assertNull(Birthdays::parse(self::card("FN:Dora\r\nBDAY;X-APPLE-OMIT-YEAR=1604:1604-05-06\r\n"))['year'] ?? null);
        self::assertSame('Eva Meier', Birthdays::parse(self::card("N:Meier;Eva;;;\r\nBDAY:2001-02-03\r\n"))['name'] ?? '');
    }

    public function testInvalid(): void
    {
        self::assertNull(Birthdays::parse(self::card("FN:No Birthday\r\n")));
        self::assertNull(Birthdays::parse(self::card("FN:Bad\r\nBDAY:1990-02-31\r\n")));
        self::assertNull(Birthdays::parse('garbage'));
    }
}
