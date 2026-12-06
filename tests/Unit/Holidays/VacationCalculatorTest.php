<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Tests\Unit\Holidays;

use Calendar\Holidays\VacationCalculator;
use Calendar\Holidays\WorkDays;
use PHPUnit\Framework\TestCase;

final class VacationCalculatorTest extends TestCase
{
    private function calc(string $state = 'MV'): VacationCalculator
    {
        return new VacationCalculator(new WorkDays($state));
    }

    public function testWorkDaysOnly(): void
    {
        // Mon 7 Dec to Sun 13 Dec 2026 (end exclusive): five work days.
        self::assertSame(5.0, $this->calc()->days('2026-12-07', '2026-12-14', false, 2026));
    }

    public function testHolidaysAreNotCounted(): void
    {
        // Mon 21 Dec 2026 to Fri 1 Jan 2027: 25/26 Dec and 1 Jan are holidays, 26/27 Dec weekend.
        $c = $this->calc();
        self::assertSame(8.0, $c->days('2026-12-21', '2027-01-02', false, 2026));
        self::assertSame(0.0, $c->days('2026-12-21', '2027-01-02', false, 2027));
    }

    public function testStateMatters(): void
    {
        // Corpus Christi, Thu 4 Jun 2026: a holiday in Bavaria, a work day in MV.
        self::assertSame(1.0, $this->calc('MV')->days('2026-06-04', '2026-06-05', false, 2026));
        self::assertSame(0.0, $this->calc('BY')->days('2026-06-04', '2026-06-05', false, 2026));
    }

    public function testHalfDay(): void
    {
        self::assertSame(0.5, $this->calc()->days('2026-12-07', '2026-12-08', true, 2026));
        self::assertSame(0.0, $this->calc()->days('2026-12-12', '2026-12-13', true, 2026)); // Saturday
    }

    public function testSummary(): void
    {
        $s = $this->calc()->summary(2026, ['base' => 30.0, 'carry' => 2.0, 'special' => 1.0], [
            ['start' => '2026-12-07', 'end' => '2026-12-14', 'half' => false, 'status' => 'approved'],
            ['start' => '2026-12-15', 'end' => '2026-12-16', 'half' => true, 'status' => 'planned'],
            ['start' => '2026-12-16', 'end' => '2026-12-17', 'half' => false, 'status' => 'weird'],
        ]);
        self::assertSame(33.0, $s['total']);
        self::assertSame(6.5, $s['planned']);
        self::assertSame(26.5, $s['left']);
        self::assertSame(5.0, $s['by_status']['approved']);
        self::assertSame(1.5, $s['by_status']['planned']); // unknown status counts as planned
    }
}
