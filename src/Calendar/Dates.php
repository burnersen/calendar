<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Calendar;

use Sabre\VObject\Component;
use Sabre\VObject\Node;
use Sabre\VObject\Parameter;
use Sabre\VObject\Property;
use Sabre\VObject\Property\ICalendar\DateTime as DateTimeProp;

/**
 * Small helpers for dates between iCalendar, PHP and the browser.
 *
 * The browser always works in "wall clock time of the user's time zone"
 * (2026-03-29T14:30, no offset) and plain dates for all day events
 * (2026-03-29). Conversions to the event's own time zone happen here.
 */
final class Dates
{
    public static function tz(string $name): \DateTimeZone
    {
        try {
            return new \DateTimeZone($name);
        } catch (\Exception) {
            return new \DateTimeZone('Europe/Berlin');
        }
    }

    /** A date property of a component (DTSTART, DTEND, RECURRENCE-ID), or null when missing or not a date. */
    public static function prop(Component $c, string $name): ?DateTimeProp
    {
        $p = $c->{$name};
        return $p instanceof DateTimeProp ? $p : null;
    }

    /** Like prop(), for properties an event must have. */
    public static function start(Component $c, string $name = 'DTSTART'): DateTimeProp
    {
        return self::prop($c, $name) ?? throw new \InvalidArgumentException('missing ' . $name);
    }

    /** Text of a parameter such as TZID or CN, '' when missing. */
    public static function param(Node $p, string $name): string
    {
        $v = $p instanceof Property ? $p[$name] : null;
        return $v instanceof Parameter ? (string) $v->getValue() : '';
    }

    public static function isDateOnly(?DateTimeProp $p): bool
    {
        return $p !== null && !$p->hasTime();
    }

    public static function isFloating(?DateTimeProp $p): bool
    {
        return $p !== null && $p->hasTime() && $p->isFloating();
    }

    /** TZID of a DTSTART: 'UTC', 'floating' or an Olson name. */
    public static function tzidOf(?DateTimeProp $p, string $fallback): string
    {
        if ($p === null || !$p->hasTime()) {
            return $fallback;
        }
        if ($p->isFloating()) {
            return 'floating';
        }
        $v = $p->getValue();
        if (str_ends_with((string) $v, 'Z')) {
            return 'UTC';
        }
        $tzid = self::param($p, 'TZID');
        if ($tzid === '') {
            return 'UTC';
        }
        // Outlook style names ("W. Europe Standard Time") are mapped by sabre; use the resulting zone.
        $dt = $p->getDateTime();
        $name = $dt->getTimezone()->getName();
        return str_contains($name, '/') || $name === 'UTC' ? $name : $tzid;
    }

    /** Wall clock time in the user's zone, for the browser. */
    public static function wall(\DateTimeInterface $d, \DateTimeZone $userTz): string
    {
        return \DateTimeImmutable::createFromInterface($d)->setTimezone($userTz)->format('Y-m-d\TH:i');
    }

    /** Parses what the browser sent: "Y-m-d" or "Y-m-d\TH:i" as wall time in $tz. */
    public static function parseWall(string $s, \DateTimeZone $tz): \DateTimeImmutable
    {
        $s = trim($s);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $s)) {
            $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $s, $tz);
        } elseif (preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2})?$/', $s)) {
            $d = \DateTimeImmutable::createFromFormat(strlen($s) === 16 ? '!Y-m-d\TH:i' : '!Y-m-d\TH:i:s', $s, $tz);
        } else {
            $d = false;
        }
        if ($d === false) {
            throw new \InvalidArgumentException('bad date');
        }
        return $d;
    }

    /**
     * Key for one occurrence of a series: the original start, as Ymd for
     * all day series and as UTC Ymd\THis\Z otherwise. The browser sends it
     * back unchanged when the user edits "only this one".
     */
    public static function occurrenceKey(\DateTimeInterface $originalStart, bool $allDay): string
    {
        if ($allDay) {
            return $originalStart->format('Ymd');
        }
        return \DateTimeImmutable::createFromInterface($originalStart)->setTimezone(new \DateTimeZone('UTC'))->format('Ymd\THis\Z');
    }

    public static function sameOccurrence(\DateTimeInterface $d, bool $allDay, string $key): bool
    {
        return self::occurrenceKey($d, $allDay) === $key;
    }

    /**
     * First day of each month that [from, to) touches, as Y-m.
     *
     * @return list<string>
     */
    public static function months(\DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        $out = [];
        $m = $from->modify('first day of this month')->setTime(0, 0);
        while ($m < $to) {
            $out[] = $m->format('Y-m');
            $m = $m->modify('+1 month');
        }
        return $out;
    }
}
