<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Holidays;

/**
 * Public holidays of all 16 German states, computed here. Easter uses the
 * Gauss/Lichtenberg algorithm, so the optional PHP extension "calendar" is
 * not needed. Holidays that only apply in parts of a state (Fronleichnam in
 * parts of Saxony and Thuringia, Mariä Himmelfahrt in parts of Bavaria,
 * Augsburger Friedensfest) are marked "partial".
 */
final class GermanHolidays
{
    public const STATES = [
        'BW' => 'Baden-Württemberg',
        'BY' => 'Bayern',
        'BE' => 'Berlin',
        'BB' => 'Brandenburg',
        'HB' => 'Bremen',
        'HH' => 'Hamburg',
        'HE' => 'Hessen',
        'MV' => 'Mecklenburg-Vorpommern',
        'NI' => 'Niedersachsen',
        'NW' => 'Nordrhein-Westfalen',
        'RP' => 'Rheinland-Pfalz',
        'SL' => 'Saarland',
        'SN' => 'Sachsen',
        'ST' => 'Sachsen-Anhalt',
        'SH' => 'Schleswig-Holstein',
        'TH' => 'Thüringen',
    ];

    /** Easter Sunday (Gregorian), Gauss/Lichtenberg. */
    public static function easter(int $year): \DateTimeImmutable
    {
        $k = intdiv($year, 100);
        $m = 15 + intdiv(3 * $k + 3, 4) - intdiv(8 * $k + 13, 25);
        $s = 2 - intdiv(3 * $k + 3, 4);
        $a = $year % 19;
        $d = (19 * $a + $m) % 30;
        $r = intdiv($d + intdiv($a, 11), 29);
        $og = 21 + $d - $r;
        $sz = 7 - ($year + intdiv($year, 4) + $s) % 7;
        $oe = 7 - ($og - $sz) % 7;
        $os = $og + $oe; // day in March, may be > 31
        return (new \DateTimeImmutable($year . '-03-01'))->modify('+' . ($os - 1) . ' days');
    }

    /**
     * @return list<array{date:string, key:string, partial:bool}> sorted by date; key is a text key (holiday.*)
     */
    public static function forYear(int $year, string $state): array
    {
        $e = self::easter($year);
        $list = [];
        $add = static function (string $date, string $key, bool $partial = false) use (&$list): void {
            $list[$date . $key] = ['date' => $date, 'key' => $key, 'partial' => $partial];
        };
        $d = static fn (string $md): string => $year . '-' . $md;
        $rel = static fn (int $days): string => $e->modify(($days >= 0 ? '+' : '') . $days . ' days')->format('Y-m-d');

        // Nationwide
        $add($d('01-01'), 'holiday.new_year');
        $add($rel(-2), 'holiday.good_friday');
        $add($rel(1), 'holiday.easter_monday');
        $add($d('05-01'), 'holiday.labour_day');
        $add($rel(39), 'holiday.ascension');
        $add($rel(50), 'holiday.whit_monday');
        if ($year >= 1990) {
            $add($d('10-03'), 'holiday.unity_day');
        }
        $add($d('12-25'), 'holiday.christmas_1');
        $add($d('12-26'), 'holiday.christmas_2');
        if ($year === 2017) {
            $add($d('10-31'), 'holiday.reformation'); // 500 years of the Reformation, nationwide once
        }

        if (in_array($state, ['BW', 'BY', 'ST'], true)) {
            $add($d('01-06'), 'holiday.epiphany');
        }
        if ($state === 'BE' && $year >= 2019) {
            $add($d('03-08'), 'holiday.womens_day');
        }
        if ($state === 'MV' && $year >= 2023) {
            $add($d('03-08'), 'holiday.womens_day');
        }
        if ($state === 'BB') {
            $add($rel(0), 'holiday.easter_sunday');
            $add($rel(49), 'holiday.whit_sunday');
        }
        if ($state === 'BE' && ($year === 2020 || $year === 2025)) {
            $add($d('05-08'), 'holiday.liberation_day');
        }
        if (in_array($state, ['BW', 'BY', 'HE', 'NW', 'RP', 'SL'], true)) {
            $add($rel(60), 'holiday.corpus_christi');
        } elseif (in_array($state, ['SN', 'TH'], true)) {
            $add($rel(60), 'holiday.corpus_christi', true);
        }
        if ($state === 'BY') {
            $add($d('08-08'), 'holiday.augsburg_peace', true);
            $add($d('08-15'), 'holiday.assumption', true);
        }
        if ($state === 'SL') {
            $add($d('08-15'), 'holiday.assumption');
        }
        if ($state === 'TH' && $year >= 2019) {
            $add($d('09-20'), 'holiday.childrens_day');
        }
        if (in_array($state, ['BB', 'MV', 'SN', 'ST', 'TH'], true)
            || (in_array($state, ['HB', 'HH', 'NI', 'SH'], true) && $year >= 2018)) {
            $add($d('10-31'), 'holiday.reformation');
        }
        if (in_array($state, ['BW', 'BY', 'NW', 'RP', 'SL'], true)) {
            $add($d('11-01'), 'holiday.all_saints');
        }
        if ($state === 'SN') {
            // Wednesday before 23 November.
            $nov23 = new \DateTimeImmutable($year . '-11-23');
            $back = ((int) $nov23->format('N') - 3 + 7) % 7;
            $add($nov23->modify('-' . ($back === 0 ? 7 : $back) . ' days')->format('Y-m-d'), 'holiday.repentance');
        }
        $out = array_values($list);
        usort($out, static fn (array $a, array $b): int => strcmp($a['date'], $b['date']));
        return $out;
    }

    /**
     * Dates of full holidays (not partial) as a set for fast lookups.
     *
     * @return array<string, true>
     */
    public static function dateSet(int $year, string $state): array
    {
        $set = [];
        foreach (self::forYear($year, $state) as $h) {
            if (!$h['partial']) {
                $set[$h['date']] = true;
            }
        }
        return $set;
    }
}
