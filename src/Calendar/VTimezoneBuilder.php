<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Calendar;

use Sabre\VObject\Component\VCalendar;

/**
 * Builds a VTIMEZONE from PHP's time zone database, because sabre/vobject
 * reads them but does not write them. For zones with daylight saving time
 * the yearly rule (like "last Sunday in March") is derived from the
 * transitions of the given year, which matches what Apple and Google write.
 */
final class VTimezoneBuilder
{
    public static function ensure(VCalendar $cal, string $tzid, int $year): void
    {
        foreach ($cal->select('VTIMEZONE') as $vt) {
            if ((string) $vt->TZID === $tzid) {
                return;
            }
        }
        if ($tzid === 'UTC' || $tzid === '') {
            return;
        }
        try {
            $tz = new \DateTimeZone($tzid);
        } catch (\Exception) {
            return;
        }
        $vt = $cal->createComponent('VTIMEZONE');
        $vt->add('TZID', $tzid);
        $trans = $tz->getTransitions(
            (int) (new \DateTimeImmutable($year . '-01-01 00:00:00', new \DateTimeZone('UTC')))->format('U'),
            (int) (new \DateTimeImmutable($year . '-12-31 23:59:59', new \DateTimeZone('UTC')))->format('U')
        );
        $real = $trans === false ? [] : array_slice($trans, 1); // the first entry is the state at the start
        if (count($real) < 2) {
            $offset = $trans !== false && isset($trans[0]) ? (int) $trans[0]['offset'] : 0;
            $abbr = $trans !== false && isset($trans[0]) ? (string) $trans[0]['abbr'] : 'STD';
            $std = $cal->createComponent('STANDARD');
            $std->add('DTSTART', '19700101T000000');
            $std->add('TZOFFSETFROM', self::offset($offset));
            $std->add('TZOFFSETTO', self::offset($offset));
            $std->add('TZNAME', $abbr);
            $vt->add($std);
        } else {
            $prevOffset = (int) $trans[0]['offset'];
            foreach (array_slice($real, 0, 2) as $t) {
                $comp = $cal->createComponent($t['isdst'] ? 'DAYLIGHT' : 'STANDARD');
                $local = (new \DateTimeImmutable('@' . $t['ts']))->modify(($prevOffset >= 0 ? '+' : '') . $prevOffset . ' seconds');
                $comp->add('DTSTART', $local->format('Ymd\THis'));
                $comp->add('TZOFFSETFROM', self::offset($prevOffset));
                $comp->add('TZOFFSETTO', self::offset((int) $t['offset']));
                $comp->add('TZNAME', (string) $t['abbr']);
                $comp->add('RRULE', self::rule($local));
                $vt->add($comp);
                $prevOffset = (int) $t['offset'];
            }
        }
        // VTIMEZONE must come before the events that use it.
        $events = [];
        foreach ($cal->select('VEVENT') as $ev) {
            $events[] = $ev;
            $cal->remove($ev);
        }
        $cal->add($vt);
        foreach ($events as $ev) {
            $cal->add($ev);
        }
    }

    private static function offset(int $sec): string
    {
        $sign = $sec < 0 ? '-' : '+';
        $sec = abs($sec);
        return sprintf('%s%02d%02d', $sign, intdiv($sec, 3600), intdiv($sec % 3600, 60));
    }

    /** "FREQ=YEARLY;BYMONTH=3;BYDAY=-1SU" style rule for the weekday of a transition. */
    private static function rule(\DateTimeImmutable $local): string
    {
        $day = (int) $local->format('j');
        $days = (int) $local->format('t');
        $wd = strtoupper(substr($local->format('D'), 0, 2));
        $nth = $day + 7 > $days ? '-1' : (string) (intdiv($day - 1, 7) + 1);
        return 'FREQ=YEARLY;BYMONTH=' . (int) $local->format('n') . ';BYDAY=' . $nth . $wd;
    }
}
