<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Tests\Unit\Holidays;

use Calendar\Holidays\BridgeDays;
use PHPUnit\Framework\TestCase;

final class BridgeDaysTest extends TestCase
{
    public function testFridayAfterAscension(): void
    {
        $tips = BridgeDays::forYear(2026, 'MV');
        $hit = array_values(array_filter($tips, static fn (array $t): bool => $t['days'] === ['2026-05-15']));
        self::assertCount(1, $hit);
        self::assertSame('2026-05-14', $hit[0]['from']);
        self::assertSame('2026-05-17', $hit[0]['to']);
        self::assertSame(1, $hit[0]['leave']);
        self::assertSame(4, $hit[0]['off']);
        self::assertSame('2026-05-14', $hit[0]['holiday']);
    }

    public function testEveryTipIsWorthIt(): void
    {
        foreach (['MV', 'BY', 'NW'] as $state) {
            foreach (BridgeDays::forYear(2026, $state) as $t) {
                self::assertGreaterThanOrEqual(2 * $t['leave'] + 1, $t['off']);
                self::assertLessThanOrEqual(3, $t['leave']);
                self::assertSame('2026', substr($t['days'][0], 0, 4));
                self::assertCount($t['leave'], $t['days']);
            }
        }
    }

    public function testBestIsSortedByGain(): void
    {
        $best = BridgeDays::best(2026, 'BY', 5);
        self::assertLessThanOrEqual(5, count($best));
        $ratios = array_map(static fn (array $t): float => $t['off'] / $t['leave'], $best);
        $sorted = $ratios;
        rsort($sorted);
        self::assertSame($sorted, $ratios);
    }

    public function testPlainWeekendsAreNoBridges(): void
    {
        foreach (BridgeDays::forYear(2026, 'MV') as $t) {
            self::assertNotSame('', $t['holiday']);
        }
    }
}
