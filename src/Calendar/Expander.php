<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Calendar;

use Sabre\VObject\Component\VCalendar;
use Sabre\VObject\Component\VEvent;
use Sabre\VObject\Reader;
use Sabre\VObject\Recur\EventIterator;
use Sabre\VObject\Recur\NoInstancesException;

/**
 * Turns one calendar object (one .ics resource) into the occurrences that
 * fall into a time range. Series are expanded here with sabre/vobject,
 * including overrides (RECURRENCE-ID) and EXDATE, because servers handle
 * the CalDAV <expand> very differently.
 */
final class Expander
{
    /** Safety net against rules like "every minute forever". */
    public const MAX_PER_OBJECT = 1500;

    /** @return list<array<string, mixed>> */
    public static function expand(string $ics, \DateTimeImmutable $from, \DateTimeImmutable $to, \DateTimeZone $userTz): array
    {
        try {
            $cal = Reader::read($ics, Reader::OPTION_FORGIVING);
        } catch (\Throwable) {
            return []; // a broken object from another app must not break the whole view
        }
        if (!$cal instanceof VCalendar) {
            return [];
        }
        $byUid = [];
        foreach ($cal->select('VEVENT') as $ev) {
            /** @var VEvent $ev */
            $byUid[(string) ($ev->UID ?? spl_object_hash($ev))][] = $ev;
        }
        $out = [];
        foreach ($byUid as $uid => $events) {
            $master = null;
            foreach ($events as $ev) {
                if (!isset($ev->{'RECURRENCE-ID'})) {
                    $master = $ev;
                }
            }
            $recurring = $master !== null && (isset($master->RRULE) || isset($master->RDATE));
            if (!$recurring) {
                // Single events, and lonely overrides without their master (invitations to one occurrence).
                foreach ($events as $ev) {
                    $item = self::inRange($ev, $master, $from, $to, $userTz);
                    if ($item !== null) {
                        $out[] = $item;
                    }
                }
                continue;
            }
            // The iterator gives every instance a RECURRENCE-ID, so "changed
            // occurrence" is decided by the overrides really in the object.
            $overrides = [];
            foreach ($events as $ev) {
                if (isset($ev->{'RECURRENCE-ID'})) {
                    $overrides[Dates::start($ev, 'RECURRENCE-ID')->getDateTime($userTz)->getTimestamp()] = true;
                }
            }
            try {
                $it = new EventIterator($cal, (string) $uid, $userTz);
            } catch (NoInstancesException) {
                continue;
            } catch (\Throwable) {
                continue;
            }
            // A pathological rule (every minute for decades) makes sabre stop
            // with MaxInstancesExceededException: keep what was found so far,
            // one bad object must not break the whole view.
            try {
                $it->fastForward($from);
                $n = 0;
                while ($it->valid() && $it->getDtStart() < $to && $n < self::MAX_PER_OBJECT) {
                    $inst = $it->getEventObject();
                    $orig = Dates::prop($inst, 'RECURRENCE-ID')?->getDateTime($userTz) ?? $it->getDtStart();
                    $item = EventMapper::toArray($inst, $master, $userTz, $orig);
                    $item['isException'] = isset($overrides[$orig->getTimestamp()]);
                    if ($item['endTs'] > $from->getTimestamp() || $item['startTs'] >= $from->getTimestamp()) {
                        $out[] = $item;
                    }
                    $it->next();
                    $n++;
                }
            } catch (\Throwable) {
                continue;
            }
        }
        return $out;
    }

    /** @return array<string, mixed>|null */
    private static function inRange(VEvent $ev, ?VEvent $master, \DateTimeImmutable $from, \DateTimeImmutable $to, \DateTimeZone $tz): ?array
    {
        if (!isset($ev->DTSTART)) {
            return null;
        }
        $item = EventMapper::toArray($ev, $master, $tz);
        $startTs = (int) $item['startTs'];
        $endTs = (int) $item['endTs'];
        $zero = $endTs === $startTs;
        if ($startTs < $to->getTimestamp() && ($endTs > $from->getTimestamp() || ($zero && $startTs >= $from->getTimestamp()))) {
            return $item;
        }
        return null;
    }
}
