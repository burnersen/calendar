<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Holidays;

/**
 * Counts leave days: only work days count (weekends and the public
 * holidays of the user's state do not), half days count 0.5.
 */
final class VacationCalculator
{
    public function __construct(private readonly WorkDays $workDays)
    {
    }

    /**
     * Leave days of one entry inside one year. $endExclusive follows the
     * iCalendar rule for all day events (DTEND is the day after).
     */
    public function days(string $start, string $endExclusive, bool $half, int $year): float
    {
        $s = new \DateTimeImmutable($start);
        $e = (new \DateTimeImmutable($endExclusive))->modify('-1 day');
        $yStart = new \DateTimeImmutable($year . '-01-01');
        $yEnd = new \DateTimeImmutable($year . '-12-31');
        if ($s < $yStart) {
            $s = $yStart;
        }
        if ($e > $yEnd) {
            $e = $yEnd;
        }
        if ($e < $s) {
            return 0.0;
        }
        $n = $this->workDays->count($s, $e);
        if ($half) {
            return $n > 0 ? 0.5 : 0.0; // a half day entry is one day long
        }
        return (float) $n;
    }

    /**
     * Summary for a year.
     *
     * @param array{base:float, carry:float, special:float} $entitlement
     * @param list<array{start:string, end:string, half:bool, status:string}> $entries
     * @return array{total:float, taken:float, planned:float, left:float, by_status:array<string, float>}
     */
    public function summary(int $year, array $entitlement, array $entries): array
    {
        $total = $entitlement['base'] + $entitlement['carry'] + $entitlement['special'];
        $byStatus = ['planned' => 0.0, 'requested' => 0.0, 'approved' => 0.0];
        $taken = 0.0;
        $today = (new \DateTimeImmutable('today'))->format('Y-m-d');
        foreach ($entries as $e) {
            $d = $this->days($e['start'], $e['end'], $e['half'], $year);
            $st = isset($byStatus[$e['status']]) ? $e['status'] : 'planned';
            $byStatus[$st] += $d;
            if ($e['end'] <= $today) {
                $taken += $d;
            }
        }
        $all = array_sum($byStatus);
        return [
            'total' => $total,
            'taken' => $taken,
            'planned' => $all,
            'left' => $total - $all,
            'by_status' => $byStatus,
        ];
    }
}
