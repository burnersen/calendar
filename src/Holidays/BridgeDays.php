<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Holidays;

/**
 * Finds bridge days: one to three work days between free days, where the
 * free block next to them contains at least one public holiday (a plain
 * weekend is no bridge). Each tip says "N days of leave, M days off".
 */
final class BridgeDays
{
    /**
     * @return list<array{from:string, to:string, leave:int, off:int, days:list<string>, holiday:string}>
     *         sorted by date; from/to is the whole free stretch
     */
    public static function forYear(int $year, string $state, int $maxLeave = 3): array
    {
        $wd = new WorkDays($state);
        $start = new \DateTimeImmutable(($year - 1) . '-12-20');
        $end = new \DateTimeImmutable(($year + 1) . '-01-10');
        $days = [];
        for ($d = $start; $d <= $end; $d = $d->modify('+1 day')) {
            $days[] = $d;
        }
        $n = count($days);
        $out = [];
        for ($i = 1; $i < $n - 1; $i++) {
            if ($wd->isFree($days[$i]) || !$wd->isFree($days[$i - 1])) {
                continue; // a gap starts right after a free day
            }
            // Gap of consecutive work days starting at $i.
            $j = $i;
            while ($j < $n && !$wd->isFree($days[$j]) && $j - $i < $maxLeave) {
                $j++;
            }
            if ($j >= $n || !$wd->isFree($days[$j])) {
                continue; // longer than allowed, or runs out of range
            }
            // Free stretch before and after the gap.
            $a = $i - 1;
            while ($a > 0 && $wd->isFree($days[$a - 1])) {
                $a--;
            }
            $b = $j;
            while ($b < $n - 1 && $wd->isFree($days[$b + 1])) {
                $b++;
            }
            $holiday = '';
            for ($k = $a; $k <= $b; $k++) {
                if ($wd->isHoliday($days[$k])) {
                    $holiday = $days[$k]->format('Y-m-d');
                    break;
                }
            }
            if ($holiday === '') {
                continue;
            }
            $leave = $j - $i;
            $off = $b - $a + 1;
            $gap = [];
            for ($k = $i; $k < $j; $k++) {
                $gap[] = $days[$k]->format('Y-m-d');
            }
            if ((int) $days[$i]->format('Y') !== $year) {
                continue;
            }
            // Worth it only when the leave days at least double the time off.
            if ($off < 2 * $leave + 1) {
                continue;
            }
            $out[] = ['from' => $days[$a]->format('Y-m-d'), 'to' => $days[$b]->format('Y-m-d'), 'leave' => $leave, 'off' => $off, 'days' => $gap, 'holiday' => $holiday];
        }
        return $out;
    }

    /**
     * The best tips of a year: most days off per day of leave first.
     *
     * @return list<array{from:string, to:string, leave:int, off:int, days:list<string>, holiday:string}>
     */
    public static function best(int $year, string $state, int $limit = 10): array
    {
        $all = self::forYear($year, $state);
        usort($all, static fn (array $x, array $y): int => [$y['off'] / $y['leave'], $y['off'], $x['from']] <=> [$x['off'] / $x['leave'], $x['off'], $y['from']]);
        return array_slice($all, 0, $limit);
    }
}
