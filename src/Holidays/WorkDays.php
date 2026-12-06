<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Holidays;

/** Which days are work days in a state: Monday to Friday without public holidays. */
final class WorkDays
{
    /** @var array<int, array<string, true>> */
    private array $holidays = [];

    public function __construct(private readonly string $state)
    {
    }

    public function isFree(\DateTimeImmutable $day): bool
    {
        if ((int) $day->format('N') >= 6) {
            return true;
        }
        $y = (int) $day->format('Y');
        $this->holidays[$y] ??= GermanHolidays::dateSet($y, $this->state);
        return isset($this->holidays[$y][$day->format('Y-m-d')]);
    }

    public function isHoliday(\DateTimeImmutable $day): bool
    {
        $y = (int) $day->format('Y');
        $this->holidays[$y] ??= GermanHolidays::dateSet($y, $this->state);
        return isset($this->holidays[$y][$day->format('Y-m-d')]);
    }

    /** Work days in [from, to] inclusive. */
    public function count(\DateTimeImmutable $from, \DateTimeImmutable $to): int
    {
        $n = 0;
        for ($d = $from; $d <= $to; $d = $d->modify('+1 day')) {
            if (!$this->isFree($d)) {
                $n++;
            }
        }
        return $n;
    }
}
