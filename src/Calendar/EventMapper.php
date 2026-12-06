<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Calendar;

use Sabre\VObject\Component\VEvent;
use Sabre\VObject\Property\ICalendar\DateTime as DateTimeProp;

/**
 * Translates between a VEVENT and the plain array the browser works with.
 *
 * apply() changes only the properties the app knows. Everything else in
 * the event (X- properties of other apps, ATTENDEE, ORGANIZER, absolute
 * alarms, attachments, ...) stays exactly as it was: the app must never
 * destroy data another calendar app wrote.
 */
final class EventMapper
{
    public const VACATION_TYPE = 'X-CALENDAR-APP-TYPE';
    public const VACATION_STATUS = 'X-CALENDAR-APP-STATUS';
    public const VACATION_HALF = 'X-CALENDAR-APP-HALFDAY';

    /**
     * One occurrence as an array for the browser.
     *
     * @return array<string, mixed>
     */
    public static function toArray(VEvent $ev, ?VEvent $master, \DateTimeZone $userTz, ?\DateTimeInterface $originalStart = null): array
    {
        /** @var DateTimeProp|null $dtstart */
        $dtstart = $ev->DTSTART;
        $allDay = Dates::isDateOnly($dtstart);
        $start = $dtstart !== null ? $dtstart->getDateTime($userTz) : new \DateTimeImmutable('now', $userTz);
        $end = self::endOf($ev, $start, $allDay, $userTz);
        $rule = $master !== null ? self::ruleOf($master, $userTz) : null;
        $isRecurring = $master !== null && (isset($master->RRULE) || isset($master->RDATE));
        $orig = $originalStart ?? (isset($ev->{'RECURRENCE-ID'}) ? $ev->{'RECURRENCE-ID'}->getDateTime($userTz) : $start);
        $type = isset($ev->{self::VACATION_TYPE}) ? strtoupper((string) $ev->{self::VACATION_TYPE}) : '';

        return [
            'uid' => (string) ($ev->UID ?? ''),
            'title' => (string) ($ev->SUMMARY ?? ''),
            'location' => (string) ($ev->LOCATION ?? ''),
            'notes' => (string) ($ev->DESCRIPTION ?? ''),
            'url' => self::safeUrl((string) ($ev->URL ?? '')),
            'allDay' => $allDay,
            'start' => $allDay ? $start->format('Y-m-d') : Dates::wall($start, $userTz),
            'end' => $allDay ? $end->format('Y-m-d') : Dates::wall($end, $userTz),
            'startTs' => $start->getTimestamp(),
            'endTs' => $end->getTimestamp(),
            'tz' => Dates::tzidOf($dtstart, $userTz->getName()),
            'recurring' => $isRecurring,
            'occurrence' => $isRecurring ? Dates::occurrenceKey($orig, $allDay) : '',
            'isException' => isset($ev->{'RECURRENCE-ID'}),
            'rrule' => $rule,
            'alarms' => self::alarmsOf($ev),
            'busy' => strtoupper((string) ($ev->TRANSP ?? 'OPAQUE')) !== 'TRANSPARENT',
            'status' => strtoupper((string) ($ev->STATUS ?? '')),
            'categories' => isset($ev->CATEGORIES) ? array_values(array_map('strval', $ev->CATEGORIES->getParts())) : [],
            'organizer' => isset($ev->ORGANIZER) ? self::person($ev->ORGANIZER) : null,
            'attendees' => array_map([self::class, 'person'], iterator_to_array($ev->select('ATTENDEE'), false)),
            'vacation' => $type === 'VACATION' ? [
                'status' => strtolower((string) ($ev->{self::VACATION_STATUS} ?? 'planned')),
                'half' => (string) ($ev->{self::VACATION_HALF} ?? '') !== '',
            ] : null,
        ];
    }

    /** Only http and https links are passed on. */
    public static function safeUrl(string $u): string
    {
        $u = trim($u);
        return preg_match('~^https?://~i', $u) ? $u : '';
    }

    /** @return array{name:string, email:string, status:string} */
    public static function person(\Sabre\VObject\Property $p): array
    {
        $email = (string) preg_replace('/^mailto:/i', '', (string) $p->getValue());
        return [
            'name' => isset($p['CN']) ? (string) $p['CN'] : '',
            'email' => $email,
            'status' => isset($p['PARTSTAT']) ? strtolower((string) $p['PARTSTAT']) : '',
        ];
    }

    public static function endOf(VEvent $ev, \DateTimeInterface $start, bool $allDay, \DateTimeZone $tz): \DateTimeImmutable
    {
        $start = \DateTimeImmutable::createFromInterface($start);
        if (isset($ev->DTEND)) {
            /** @var DateTimeProp $p */
            $p = $ev->DTEND;
            $end = \DateTimeImmutable::createFromInterface($p->getDateTime($tz));
        } elseif (isset($ev->DURATION)) {
            $end = $start->add($ev->DURATION->getDateInterval());
        } else {
            // RFC 5545: no end means one day for dates and zero length for date-times.
            $end = $allDay ? $start->modify('+1 day') : $start;
        }
        return $end < $start ? $start : $end;
    }

    /** @return list<int> minutes before start, for relative display alarms */
    public static function alarmsOf(VEvent $ev): array
    {
        $out = [];
        foreach ($ev->select('VALARM') as $a) {
            $m = self::alarmMinutes($a);
            if ($m !== null) {
                $out[] = $m;
            }
        }
        sort($out);
        return array_values(array_unique($out));
    }

    private static function alarmMinutes(\Sabre\VObject\Component $alarm): ?int
    {
        if (!isset($alarm->TRIGGER)) {
            return null;
        }
        $t = $alarm->TRIGGER;
        if (isset($t['VALUE']) && strtoupper((string) $t['VALUE']) === 'DATE-TIME') {
            return null;
        }
        if (isset($t['RELATED']) && strtoupper((string) $t['RELATED']) === 'END') {
            return null;
        }
        try {
            $iv = \Sabre\VObject\DateTimeParser::parseDuration((string) $t->getValue());
        } catch (\Throwable) {
            return null;
        }
        if (!$iv instanceof \DateInterval) {
            return null;
        }
        $min = $iv->d * 1440 + $iv->h * 60 + $iv->i + intdiv($iv->s, 60);
        return $iv->invert === 1 ? $min : -$min;
    }

    /**
     * The repeat rule in the simple form the editor understands.
     * complex = true when the rule uses parts the editor cannot show; then
     * the editor keeps it as it is unless the user replaces it.
     *
     * @return array<string, mixed>|null
     */
    public static function ruleOf(VEvent $master, \DateTimeZone $tz): ?array
    {
        if (!isset($master->RRULE)) {
            return null;
        }
        $parts = $master->RRULE->getParts();
        $known = ['FREQ', 'INTERVAL', 'BYDAY', 'COUNT', 'UNTIL', 'WKST', 'BYMONTHDAY', 'BYMONTH'];
        $complex = count(array_diff(array_keys($parts), $known)) > 0;
        $freq = strtoupper((string) ($parts['FREQ'] ?? ''));
        $byday = $parts['BYDAY'] ?? [];
        $byday = is_array($byday) ? $byday : explode(',', (string) $byday);
        foreach ($byday as $d) {
            if ($freq !== 'WEEKLY' || !preg_match('/^(MO|TU|WE|TH|FR|SA|SU)$/', (string) $d)) {
                $complex = $complex || $freq !== 'WEEKLY';
            }
        }
        if (isset($parts['BYMONTH']) && $freq !== 'YEARLY') {
            $complex = true;
        }
        $until = '';
        if (isset($parts['UNTIL'])) {
            try {
                $u = \Sabre\VObject\DateTimeParser::parse((string) $parts['UNTIL'], $tz);
                $until = $u->setTimezone($tz)->format('Y-m-d');
            } catch (\Throwable) {
                $complex = true;
            }
        }
        return [
            'freq' => $freq,
            'interval' => max(1, (int) ($parts['INTERVAL'] ?? 1)),
            'byday' => array_values(array_map('strval', $byday)),
            'count' => isset($parts['COUNT']) ? (int) $parts['COUNT'] : null,
            'until' => $until,
            'complex' => $complex,
            'text' => (string) $master->RRULE->getValue(),
        ];
    }

    /**
     * Writes the editable fields of $data into $ev. $tzName is the zone the
     * event is stored in; $userTz the zone of the wall times from the browser.
     *
     * @param array<string, mixed> $data
     */
    public static function apply(VEvent $ev, array $data, \DateTimeZone $userTz, string $tzName, bool $isMaster): void
    {
        foreach (['title' => 'SUMMARY', 'location' => 'LOCATION', 'notes' => 'DESCRIPTION'] as $k => $prop) {
            if (array_key_exists($k, $data)) {
                $v = mb_substr(trim((string) $data[$k]), 0, $k === 'notes' ? 20000 : 500);
                if ($v === '') {
                    unset($ev->{$prop});
                } else {
                    $ev->{$prop} = $v;
                }
            }
        }
        if (array_key_exists('url', $data)) {
            $u = self::safeUrl((string) $data['url']);
            if ($u === '') {
                unset($ev->URL);
            } else {
                $ev->URL = $u;
            }
        }
        if (isset($data['start'], $data['end'])) {
            self::applyTimes($ev, (string) $data['start'], (string) $data['end'], (bool) ($data['allDay'] ?? false), $userTz, $tzName);
        }
        if (array_key_exists('busy', $data)) {
            $ev->TRANSP = $data['busy'] ? 'OPAQUE' : 'TRANSPARENT';
        }
        if (array_key_exists('alarms', $data) && is_array($data['alarms'])) {
            self::applyAlarms($ev, $data['alarms']);
        }
        if ($isMaster && array_key_exists('rrule', $data) && $data['rrule'] !== 'keep') {
            self::applyRule($ev, is_array($data['rrule']) ? $data['rrule'] : null, $userTz);
        }
        if (array_key_exists('vacation', $data)) {
            self::applyVacation($ev, is_array($data['vacation']) ? $data['vacation'] : null);
        }
        self::touch($ev);
    }

    /** Bumps DTSTAMP, LAST-MODIFIED and SEQUENCE, so other apps notice the change. */
    public static function touch(VEvent $ev): void
    {
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $ev->DTSTAMP = $now;
        $ev->{'LAST-MODIFIED'} = $now;
        $ev->SEQUENCE = (int) (string) ($ev->SEQUENCE ?? '0') + 1;
    }

    public static function applyTimes(VEvent $ev, string $start, string $end, bool $allDay, \DateTimeZone $userTz, string $tzName): void
    {
        unset($ev->DURATION);
        if ($allDay) {
            $s = Dates::parseWall(substr($start, 0, 10), $userTz);
            $e = Dates::parseWall(substr($end, 0, 10), $userTz);
            if ($e <= $s) {
                $e = $s->modify('+1 day'); // DTEND is exclusive for all day events
            }
            unset($ev->DTSTART, $ev->DTEND);
            $ev->add('DTSTART', $s->format('Ymd'), ['VALUE' => 'DATE']);
            $ev->add('DTEND', $e->format('Ymd'), ['VALUE' => 'DATE']);
            return;
        }
        $s = Dates::parseWall($start, $userTz);
        $e = Dates::parseWall($end, $userTz);
        if ($e < $s) {
            $e = $s;
        }
        if ($tzName === 'floating') {
            $ev->DTSTART = $s->format('Ymd\THis');
            $ev->DTEND = $e->format('Ymd\THis');
            return;
        }
        $target = $tzName === 'UTC' ? new \DateTimeZone('UTC') : Dates::tz($tzName);
        $ev->DTSTART = $s->setTimezone($target);
        $ev->DTEND = $e->setTimezone($target);
    }

    /** @param list<mixed> $minutes */
    public static function applyAlarms(VEvent $ev, array $minutes): void
    {
        $want = array_values(array_unique(array_map('intval', array_filter($minutes, 'is_numeric'))));
        sort($want);
        if ($want === self::alarmsOf($ev)) {
            return; // unchanged: leave the alarms exactly as the other app wrote them
        }
        foreach ($ev->select('VALARM') as $a) {
            if (self::alarmMinutes($a) !== null) {
                $ev->remove($a);
            }
        }
        foreach ($want as $m) {
            if ($m < 0 || $m > 40320) {
                continue;
            }
            $ev->add('VALARM', [
                'ACTION' => 'DISPLAY',
                'DESCRIPTION' => (string) ($ev->SUMMARY ?? 'Reminder'),
                'TRIGGER' => $m === 0 ? 'PT0S' : '-PT' . $m . 'M',
            ]);
        }
    }

    /** @param array<string, mixed>|null $r */
    public static function applyRule(VEvent $ev, ?array $r, \DateTimeZone $userTz): void
    {
        unset($ev->RRULE);
        if ($r === null || !in_array(strtoupper((string) ($r['freq'] ?? '')), ['DAILY', 'WEEKLY', 'MONTHLY', 'YEARLY'], true)) {
            return;
        }
        $ev->RRULE = self::buildRule($r, Dates::isDateOnly($ev->DTSTART), $userTz);
    }

    /** @param array<string, mixed> $r */
    public static function buildRule(array $r, bool $allDay, \DateTimeZone $userTz): string
    {
        $parts = ['FREQ=' . strtoupper((string) $r['freq'])];
        $interval = (int) ($r['interval'] ?? 1);
        if ($interval > 1) {
            $parts[] = 'INTERVAL=' . min(999, $interval);
        }
        if (strtoupper((string) $r['freq']) === 'WEEKLY' && !empty($r['byday']) && is_array($r['byday'])) {
            $days = array_values(array_intersect(['MO', 'TU', 'WE', 'TH', 'FR', 'SA', 'SU'], array_map('strtoupper', array_map('strval', $r['byday']))));
            if ($days !== []) {
                $parts[] = 'BYDAY=' . implode(',', $days);
            }
        }
        if (!empty($r['count'])) {
            $parts[] = 'COUNT=' . max(1, min(9999, (int) $r['count']));
        } elseif (!empty($r['until']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $r['until'])) {
            $parts[] = 'UNTIL=' . self::untilValue(Dates::parseWall((string) $r['until'], $userTz), $allDay);
        }
        return implode(';', $parts);
    }

    /** UNTIL must be a DATE for all day series and UTC for timed ones (RFC 5545). */
    public static function untilValue(\DateTimeImmutable $lastDay, bool $allDay): string
    {
        if ($allDay) {
            return $lastDay->format('Ymd');
        }
        return $lastDay->setTime(23, 59, 59)->setTimezone(new \DateTimeZone('UTC'))->format('Ymd\THis\Z');
    }

    /** @param array<string, mixed>|null $v */
    public static function applyVacation(VEvent $ev, ?array $v): void
    {
        unset($ev->{self::VACATION_STATUS}, $ev->{self::VACATION_HALF});
        if ($v === null) {
            unset($ev->{self::VACATION_TYPE});
            return;
        }
        $ev->{self::VACATION_TYPE} = 'VACATION';
        $status = in_array($v['status'] ?? '', ['planned', 'requested', 'approved'], true) ? (string) $v['status'] : 'planned';
        $ev->{self::VACATION_STATUS} = strtoupper($status);
        if (!empty($v['half'])) {
            $ev->{self::VACATION_HALF} = 'TRUE';
        }
        $cats = isset($ev->CATEGORIES) ? array_map('strval', $ev->CATEGORIES->getParts()) : [];
        if (!in_array('Urlaub', $cats, true) && !in_array('Vacation', $cats, true)) {
            $cats[] = (string) ($v['category'] ?? 'Urlaub');
            $ev->CATEGORIES = $cats;
        }
        $ev->TRANSP = 'TRANSPARENT';
    }
}
