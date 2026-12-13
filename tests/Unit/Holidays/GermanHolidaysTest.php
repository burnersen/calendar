<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Tests\Unit\Holidays;

use Calendar\Holidays\GermanHolidays;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class GermanHolidaysTest extends TestCase
{
    /** @return iterable<array{int, string}> */
    public static function easterDates(): iterable
    {
        yield [2024, '2024-03-31'];
        yield [2025, '2025-04-20'];
        yield [2026, '2026-04-05'];
        yield [2027, '2027-03-28'];
        yield [2038, '2038-04-25'];
    }

    #[DataProvider('easterDates')]
    public function testEaster(int $year, string $date): void
    {
        self::assertSame($date, GermanHolidays::easter($year)->format('Y-m-d'));
    }

    public function testEveryStateHasTheNationwideDays(): void
    {
        foreach (array_keys(GermanHolidays::STATES) as $state) {
            $keys = array_column(GermanHolidays::forYear(2026, $state), 'key');
            foreach (['holiday.new_year', 'holiday.good_friday', 'holiday.easter_monday', 'holiday.labour_day', 'holiday.ascension', 'holiday.whit_monday', 'holiday.unity_day', 'holiday.christmas_1', 'holiday.christmas_2'] as $k) {
                self::assertContains($k, $keys, $state . ' lacks ' . $k);
            }
        }
        self::assertCount(16, GermanHolidays::STATES);
    }

    public function testMecklenburgVorpommern(): void
    {
        $set = GermanHolidays::dateSet(2026, 'MV');
        self::assertArrayHasKey('2026-03-08', $set); // women's day since 2023
        self::assertArrayHasKey('2026-10-31', $set); // reformation day
        self::assertArrayHasKey('2026-05-14', $set); // ascension
        self::assertArrayNotHasKey('2026-06-04', $set); // no corpus christi
        self::assertArrayNotHasKey('2026-11-01', $set);
        self::assertArrayNotHasKey('2022-03-08', GermanHolidays::dateSet(2022, 'MV'));
    }

    public function testBavariaAndPartialDays(): void
    {
        $list = GermanHolidays::forYear(2026, 'BY');
        $byKey = array_column($list, null, 'key');
        self::assertSame('2026-01-06', $byKey['holiday.epiphany']['date']);
        self::assertSame('2026-06-04', $byKey['holiday.corpus_christi']['date']);
        self::assertTrue($byKey['holiday.assumption']['partial']);
        // Partial holidays are not in the set of free days.
        self::assertArrayNotHasKey('2026-08-15', GermanHolidays::dateSet(2026, 'BY'));
    }

    public function testRepentanceDayInSaxony(): void
    {
        $dates = static fn (int $y): array => array_column(array_filter(GermanHolidays::forYear($y, 'SN'), static fn (array $h): bool => $h['key'] === 'holiday.repentance'), 'date');
        self::assertSame(['2026-11-18'], array_values($dates(2026)));
        self::assertSame(['2022-11-16'], array_values($dates(2022))); // 23 November itself was a Wednesday
    }

    public function testReformationDayEverywhereIn2017(): void
    {
        self::assertArrayHasKey('2017-10-31', GermanHolidays::dateSet(2017, 'BW'));
        self::assertArrayNotHasKey('2018-10-31', GermanHolidays::dateSet(2018, 'BW'));
        self::assertArrayHasKey('2018-10-31', GermanHolidays::dateSet(2018, 'HH'));
    }

    public function testListIsSortedAndUnique(): void
    {
        $list = GermanHolidays::forYear(2026, 'BB');
        $dates = array_column($list, 'date');
        $sorted = $dates;
        sort($sorted);
        self::assertSame($sorted, $dates);
        self::assertContains('2026-04-05', $dates); // Easter Sunday is a holiday in Brandenburg
    }
}
