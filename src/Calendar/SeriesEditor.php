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
use Sabre\VObject\Property\ICalendar\DateTime as DateTimeProp;
use Sabre\VObject\Reader;

/**
 * Edits and deletes inside an existing calendar object, for single events
 * and for series with the three choices people know from every calendar:
 *   single     only this occurrence  (override with RECURRENCE-ID, or EXDATE)
 *   following  this and all after it (old series ends with UNTIL, a new series starts)
 *   all        the whole series
 * The result is a list of changes for the backend: the changed object
 * (or its deletion) and, for "following", one new object.
 *
 * Pure text in, text out: no network, easy to test.
 */
final class SeriesEditor
{
    public function __construct(private readonly \DateTimeZone $userTz)
    {
    }

    /**
     * New single or recurring event.
     *
     * @param array<string, mixed> $data
     */
    public function create(array $data, string $uid): string
    {
        $cal = new VCalendar();
        $cal->PRODID = '-//burnersen//Calendar//EN';
        $ev = $cal->add('VEVENT', ['UID' => $uid]);
        if (!$ev instanceof VEvent) {
            throw new \LogicException('vobject did not create a VEVENT');
        }
        $tz = self::tzFor($data, $this->userTz->getName());
        $ev->add('DTSTAMP', new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
        $ev->add('CREATED', new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
        EventMapper::apply($ev, $data, $this->userTz, $tz, true);
        $ev->SEQUENCE = 0;
        $this->addTimezone($cal, $ev);
        return $cal->serialize();
    }

    /**
     * @param array<string, mixed> $data
     * @return array{update?:string, delete?:bool, create?:string}
     */
    public function update(string $ics, array $data, string $scope, string $occurrence, string $newUid): array
    {
        $cal = self::read($ics);
        $master = self::master($cal);
        $recurring = $master !== null && (isset($master->RRULE) || isset($master->RDATE));
        if (!$recurring || $occurrence === '') {
            $ev = $master ?? self::firstEvent($cal);
            EventMapper::apply($ev, $data, $this->userTz, self::tzOfEvent($ev, $data, $this->userTz), true);
            $this->addTimezone($cal, $ev);
            return ['update' => $cal->serialize()];
        }
        /** @var VEvent $master */
        $allDay = Dates::isDateOnly(Dates::start($master));
        return match ($scope) {
            'single' => $this->updateSingle($cal, $master, $data, $occurrence, $allDay),
            'following' => $this->updateFollowing($cal, $master, $data, $occurrence, $allDay, $newUid),
            default => $this->updateAll($cal, $master, $data, $occurrence, $allDay),
        };
    }

    /** @return array{update?:string, delete?:bool} */
    public function delete(string $ics, string $scope, string $occurrence): array
    {
        $cal = self::read($ics);
        $master = self::master($cal);
        $recurring = $master !== null && (isset($master->RRULE) || isset($master->RDATE));
        if (!$recurring || $occurrence === '' || $scope === 'all') {
            if ($master === null && $occurrence !== '') {
                // Only overrides here (invitation to single occurrences): remove the one asked for.
                foreach ($cal->select('VEVENT') as $ev) {
                    if (isset($ev->{'RECURRENCE-ID'}) && self::matches($ev->{'RECURRENCE-ID'}, $occurrence)) {
                        $cal->remove($ev);
                    }
                }
                return count($cal->select('VEVENT')) > 0 ? ['update' => $cal->serialize()] : ['delete' => true];
            }
            return ['delete' => true];
        }
        /** @var VEvent $master */
        $allDay = Dates::isDateOnly(Dates::start($master));
        $first = Dates::start($master)->getDateTime($this->userTz);
        if ($scope === 'following') {
            if (Dates::sameOccurrence($first, $allDay, $occurrence)) {
                return ['delete' => true];
            }
            $this->endSeriesBefore($cal, $master, $occurrence, $allDay);
            return ['update' => $cal->serialize()];
        }
        // single: EXDATE in the same form as DTSTART, and drop an override for it.
        foreach ($cal->select('VEVENT') as $ev) {
            if (isset($ev->{'RECURRENCE-ID'}) && self::matches($ev->{'RECURRENCE-ID'}, $occurrence)) {
                $cal->remove($ev);
            }
        }
        $master->add($this->dateLike($cal, Dates::start($master), $this->occurrenceDate($occurrence, $master), 'EXDATE'));
        EventMapper::touch($master);
        return ['update' => $cal->serialize()];
    }

    /**
     * @param array<string, mixed> $data
     * @return array{update:string}
     */
    private function updateSingle(VCalendar $cal, VEvent $master, array $data, string $occurrence, bool $allDay): array
    {
        $override = null;
        foreach ($cal->select('VEVENT') as $ev) {
            if (isset($ev->{'RECURRENCE-ID'}) && self::matches($ev->{'RECURRENCE-ID'}, $occurrence)) {
                $override = $ev;
            }
        }
        if ($override === null) {
            $override = clone $master;
            foreach (['RRULE', 'RDATE', 'EXDATE', 'EXRULE'] as $p) {
                unset($override->{$p});
            }
            $origStart = $this->occurrenceDate($occurrence, $master);
            $override->add($this->dateLike($cal, Dates::start($master), $origStart, 'RECURRENCE-ID'));
            // The override starts as a copy of this occurrence with its own times.
            $duration = EventMapper::endOf($master, Dates::start($master)->getDateTime($this->userTz), $allDay, $this->userTz)->getTimestamp()
                - Dates::start($master)->getDateTime($this->userTz)->getTimestamp();
            $tzName = Dates::tzidOf(Dates::start($master), $this->userTz->getName());
            $origWall = $allDay ? $origStart->format('Y-m-d') : Dates::wall($origStart, $this->userTz);
            $endWall = $allDay ? $origStart->modify('+' . max(1, intdiv($duration, 86400)) . ' days')->format('Y-m-d') : Dates::wall($origStart->modify('+' . $duration . ' seconds'), $this->userTz);
            EventMapper::applyTimes($override, $origWall, $endWall, $allDay, $this->userTz, $tzName);
            $cal->add($override);
        }
        unset($data['rrule']);
        EventMapper::apply($override, $data, $this->userTz, self::tzOfEvent($override, $data, $this->userTz), false);
        $this->addTimezone($cal, $override);
        return ['update' => $cal->serialize()];
    }

    /**
     * @param array<string, mixed> $data
     * @return array{update:string}
     */
    private function updateAll(VCalendar $cal, VEvent $master, array $data, string $occurrence, bool $allDay): array
    {
        // The browser sends the times of the occurrence it showed. Move the
        // whole series by the same distance and keep each occurrence's length.
        if (isset($data['start'], $data['end']) && (bool) ($data['allDay'] ?? false) === $allDay) {
            $origStart = $this->occurrenceDate($occurrence, $master);
            $newStart = Dates::parseWall((string) $data['start'], $this->userTz);
            $newEnd = Dates::parseWall((string) $data['end'], $this->userTz);
            $delta = $newStart->getTimestamp() - $origStart->getTimestamp();
            $masterStart = \DateTimeImmutable::createFromInterface(Dates::start($master)->getDateTime($this->userTz));
            $length = $newEnd->getTimestamp() - $newStart->getTimestamp();
            $ms = $masterStart->modify(($delta >= 0 ? '+' : '') . $delta . ' seconds');
            $me = $ms->modify('+' . $length . ' seconds');
            $data['start'] = $allDay ? $ms->format('Y-m-d') : Dates::wall($ms, $this->userTz);
            $data['end'] = $allDay ? $me->format('Y-m-d') : Dates::wall($me, $this->userTz);
            if ($delta !== 0) {
                $this->shiftExceptions($cal, $master, $delta);
            }
        }
        EventMapper::apply($master, $data, $this->userTz, self::tzOfEvent($master, $data, $this->userTz), true);
        $this->addTimezone($cal, $master);
        return ['update' => $cal->serialize()];
    }

    /**
     * @param array<string, mixed> $data
     * @return array{update:string, create:string}|array{update:string}
     */
    private function updateFollowing(VCalendar $cal, VEvent $master, array $data, string $occurrence, bool $allDay, string $newUid): array
    {
        $first = Dates::start($master)->getDateTime($this->userTz);
        if (Dates::sameOccurrence($first, $allDay, $occurrence)) {
            return $this->updateAll($cal, $master, $data, $occurrence, $allDay);
        }
        $origStart = $this->occurrenceDate($occurrence, $master);
        $remainingCount = $this->remainingCount($cal, $master, $origStart);
        $laterExdates = $this->exdatesFrom($master, $origStart);

        // New series: copy of the master from this occurrence on, with a new UID.
        $newCal = new VCalendar();
        $newCal->PRODID = '-//burnersen//Calendar//EN';
        $new = clone $master;
        $new->UID = $newUid;
        unset($new->{'RECURRENCE-ID'}, $new->EXDATE, $new->RDATE);
        $newCal->add($new);
        $this->startAt($new, $origStart, $allDay);
        if ($remainingCount !== null && isset($new->RRULE)) {
            $parts = $new->RRULE->getParts();
            $parts['COUNT'] = max(1, $remainingCount);
            $new->RRULE = $parts;
        }
        if (!isset($data['rrule'])) {
            $data['rrule'] = 'keep';
        }
        // Overrides from this occurrence on move to the new series.
        foreach ($cal->select('VEVENT') as $ev) {
            if (isset($ev->{'RECURRENCE-ID'}) && Dates::start($ev, 'RECURRENCE-ID')->getDateTime($this->userTz) >= $origStart) {
                $cal->remove($ev);
                $ev->UID = $newUid;
                $newCal->add($ev);
            }
        }
        $this->endSeriesBefore($cal, $master, $occurrence, $allDay);
        EventMapper::apply($new, $data, $this->userTz, self::tzOfEvent($new, $data, $this->userTz), true);
        $new->SEQUENCE = 0;
        // Occurrences deleted earlier stay deleted in the new series, moved
        // along when the new series starts on another day or at another time.
        if (isset($new->RRULE)) {
            $this->carryExdates($newCal, $new, $laterExdates, $origStart, $allDay);
        }
        $this->addTimezone($cal, $master);
        $this->addTimezone($newCal, $new);
        return ['update' => $cal->serialize(), 'create' => $newCal->serialize()];
    }

    /**
     * The EXDATEs of the master at or after $from, in the user's time zone.
     *
     * @return list<\DateTimeImmutable>
     */
    private function exdatesFrom(VEvent $master, \DateTimeImmutable $from): array
    {
        $out = [];
        foreach ($master->select('EXDATE') as $prop) {
            if (!$prop instanceof DateTimeProp) {
                continue;
            }
            foreach ($prop->getDateTimes($this->userTz) as $d) {
                $d = \DateTimeImmutable::createFromInterface($d)->setTimezone($this->userTz);
                if ($d >= $from) {
                    $out[] = $d;
                }
            }
        }
        return $out;
    }

    /** Moves DTSTART (and DTEND, keeping the length) of a copied master to the given occurrence. */
    private function startAt(VEvent $ev, \DateTimeImmutable $start, bool $allDay): void
    {
        $oldStart = \DateTimeImmutable::createFromInterface(Dates::start($ev)->getDateTime($this->userTz));
        $length = null;
        if (isset($ev->DTEND)) {
            /** @var DateTimeProp $end */
            $end = $ev->DTEND;
            $length = \DateTimeImmutable::createFromInterface($end->getDateTime($this->userTz))->getTimestamp() - $oldStart->getTimestamp();
        }
        $like = Dates::start($ev);
        $cal = $ev->parent;
        if (!$cal instanceof VCalendar) {
            return;
        }
        $newStart = $this->dateLike($cal, $like, $start, 'DTSTART');
        unset($ev->DTSTART);
        $ev->add($newStart);
        if ($length !== null) {
            $endAt = $allDay ? $start->modify('+' . max(1, (int) round($length / 86400)) . ' days') : $start->modify('+' . $length . ' seconds');
            $newEnd = $this->dateLike($cal, $like, $endAt, 'DTEND');
            unset($ev->DTEND);
            $ev->add($newEnd);
        }
    }

    /**
     * Adds the given EXDATEs to a new series. When the new series starts at
     * another day or time than the occurrence it was split at, each EXDATE
     * moves by the same number of days and takes the new time of day.
     *
     * @param list<\DateTimeImmutable> $exdates
     */
    private function carryExdates(VCalendar $cal, VEvent $new, array $exdates, \DateTimeImmutable $origStart, bool $allDay): void
    {
        if ($exdates === []) {
            return;
        }
        $start = Dates::start($new);
        $newStart = \DateTimeImmutable::createFromInterface($start->getDateTime($this->userTz))->setTimezone($this->userTz);
        $days = (int) $origStart->setTime(0, 0)->diff($newStart->setTime(0, 0))->format('%r%a');
        foreach ($exdates as $d) {
            $moved = $d->modify(($days >= 0 ? '+' : '') . $days . ' days');
            $moved = Dates::isDateOnly($start)
                ? $moved->setTime(0, 0)
                : $moved->setTime((int) $newStart->format('H'), (int) $newStart->format('i'), (int) $newStart->format('s'));
            $new->add($this->dateLike($cal, $start, $moved, 'EXDATE'));
        }
    }

    /** Lets the series end right before the given occurrence (UNTIL), removing later overrides and EXDATEs. */
    private function endSeriesBefore(VCalendar $cal, VEvent $master, string $occurrence, bool $allDay): void
    {
        $origStart = $this->occurrenceDate($occurrence, $master);
        if (isset($master->RRULE)) {
            $parts = $master->RRULE->getParts();
            unset($parts['COUNT']);
            if ($allDay) {
                $parts['UNTIL'] = $origStart->modify('-1 day')->format('Ymd');
            } else {
                $parts['UNTIL'] = $origStart->modify('-1 second')->setTimezone(new \DateTimeZone('UTC'))->format('Ymd\THis\Z');
            }
            $master->RRULE = $parts;
        }
        foreach ($cal->select('VEVENT') as $ev) {
            if (isset($ev->{'RECURRENCE-ID'}) && Dates::start($ev, 'RECURRENCE-ID')->getDateTime($this->userTz) >= $origStart) {
                $cal->remove($ev);
            }
        }
        foreach (['EXDATE', 'RDATE'] as $propName) {
            foreach ($master->select($propName) as $prop) {
                /** @var DateTimeProp $prop */
                $keep = [];
                foreach ($prop->getDateTimes($this->userTz) as $d) {
                    if ($d < $origStart) {
                        $keep[] = $d;
                    }
                }
                $master->remove($prop);
                foreach ($keep as $d) {
                    $master->add($this->dateLike($cal, Dates::start($master), \DateTimeImmutable::createFromInterface($d), $propName));
                }
            }
        }
        EventMapper::touch($master);
    }

    /** How many occurrences of a COUNT rule are left from $from on, or null without COUNT. */
    private function remainingCount(VCalendar $cal, VEvent $master, \DateTimeImmutable $from): ?int
    {
        if (!isset($master->RRULE)) {
            return null;
        }
        $parts = $master->RRULE->getParts();
        if (!isset($parts['COUNT'])) {
            return null;
        }
        $before = 0;
        try {
            $it = new \Sabre\VObject\Recur\EventIterator($cal, (string) $master->UID, $this->userTz);
            while ($it->valid() && $it->getDtStart() < $from && $before < 10000) {
                $before++;
                $it->next();
            }
        } catch (\Throwable) {
            return null;
        }
        // COUNT also counts occurrences removed by EXDATE, the iterator skips them.
        foreach ($master->select('EXDATE') as $prop) {
            if (!$prop instanceof DateTimeProp) {
                continue;
            }
            foreach ($prop->getDateTimes($this->userTz) as $d) {
                if ($d < $from) {
                    $before++;
                }
            }
        }
        return max(1, (int) $parts['COUNT'] - $before);
    }

    /** Moves overrides and EXDATEs by $delta seconds when the whole series moves. */
    private function shiftExceptions(VCalendar $cal, VEvent $master, int $delta): void
    {
        $mod = ($delta >= 0 ? '+' : '') . $delta . ' seconds';
        foreach ($cal->select('VEVENT') as $ev) {
            if (isset($ev->{'RECURRENCE-ID'})) {
                $d = \DateTimeImmutable::createFromInterface(Dates::start($ev, 'RECURRENCE-ID')->getDateTime($this->userTz))->modify($mod);
                $old = $ev->{'RECURRENCE-ID'};
                $ev->remove($old);
                $ev->add($this->dateLike($cal, Dates::start($master), $d, 'RECURRENCE-ID'));
            }
        }
        foreach ($master->select('EXDATE') as $prop) {
            /** @var DateTimeProp $prop */
            $dates = [];
            foreach ($prop->getDateTimes($this->userTz) as $d) {
                $dates[] = \DateTimeImmutable::createFromInterface($d)->modify($mod);
            }
            $master->remove($prop);
            foreach ($dates as $d) {
                $master->add($this->dateLike($cal, Dates::start($master), $d, 'EXDATE'));
            }
        }
    }

    /** A property with the same value type and time zone as $like (needed for RECURRENCE-ID and EXDATE). */
    private function dateLike(VCalendar $cal, DateTimeProp $like, \DateTimeImmutable $d, string $name): DateTimeProp
    {
        if (!$like->hasTime()) {
            /** @var DateTimeProp $p */
            $p = $cal->createProperty($name, $d->format('Ymd'), ['VALUE' => 'DATE']);
            return $p;
        }
        if ($like->isFloating()) {
            /** @var DateTimeProp $p */
            $p = $cal->createProperty($name, $d->format('Ymd\THis'));
            return $p;
        }
        $tzName = Dates::tzidOf($like, 'UTC');
        $target = $tzName === 'UTC' ? new \DateTimeZone('UTC') : Dates::tz($tzName);
        /** @var DateTimeProp $p */
        $p = $cal->createProperty($name, $d->setTimezone($target));
        return $p;
    }

    /** The original start of an occurrence from its key. */
    private function occurrenceDate(string $key, VEvent $master): \DateTimeImmutable
    {
        if (preg_match('/^\d{8}$/', $key)) {
            $d = \DateTimeImmutable::createFromFormat('!Ymd', $key, $this->userTz);
        } else {
            $d = \DateTimeImmutable::createFromFormat('Ymd\THis\Z', $key, new \DateTimeZone('UTC'));
            if ($d !== false && Dates::isFloating(Dates::start($master))) {
                $d = $d->setTimezone($this->userTz);
            }
        }
        if ($d === false) {
            throw new \InvalidArgumentException('bad occurrence');
        }
        return $d->setTimezone($this->userTz);
    }

    private function matches(\Sabre\VObject\Property $rid, string $key): bool
    {
        /** @var DateTimeProp $rid */
        return Dates::sameOccurrence($rid->getDateTime($this->userTz), !$rid->hasTime(), $key);
    }

    private function addTimezone(VCalendar $cal, VEvent $ev): void
    {
        if (!isset($ev->DTSTART)) {
            return;
        }
        $p = Dates::prop($ev, 'DTSTART');
        if ($p !== null && $p->hasTime() && !$p->isFloating() && Dates::param($p, 'TZID') !== '') {
            VTimezoneBuilder::ensure($cal, Dates::param($p, 'TZID'), (int) $p->getDateTime()->format('Y'));
        }
    }

    /**
     * The zone a changed event is stored in: keep its own, new events get the user's zone.
     *
     * @param array<string, mixed> $data
     */
    private static function tzOfEvent(VEvent $ev, array $data, \DateTimeZone $userTz): string
    {
        if (!empty($data['tz']) && is_string($data['tz']) && ($data['tz'] === 'floating' || $data['tz'] === 'UTC' || in_array($data['tz'], \DateTimeZone::listIdentifiers(), true))) {
            $current = isset($ev->DTSTART) ? Dates::tzidOf(Dates::prop($ev, 'DTSTART'), $userTz->getName()) : '';
            if ($current === '' || $data['tz'] !== $current) {
                return $data['tz'];
            }
        }
        $p = Dates::prop($ev, 'DTSTART');
        return $p !== null && $p->hasTime() ? Dates::tzidOf($p, $userTz->getName()) : $userTz->getName();
    }

    /** @param array<string, mixed> $data */
    private static function tzFor(array $data, string $fallback): string
    {
        $tz = (string) ($data['tz'] ?? '');
        return in_array($tz, \DateTimeZone::listIdentifiers(), true) ? $tz : $fallback;
    }

    private static function read(string $ics): VCalendar
    {
        $cal = Reader::read($ics, Reader::OPTION_FORGIVING);
        if (!$cal instanceof VCalendar) {
            throw new \InvalidArgumentException('not a calendar');
        }
        return $cal;
    }

    private static function master(VCalendar $cal): ?VEvent
    {
        foreach ($cal->select('VEVENT') as $ev) {
            if (!isset($ev->{'RECURRENCE-ID'})) {
                /** @var VEvent $ev */
                return $ev;
            }
        }
        return null;
    }

    private static function firstEvent(VCalendar $cal): VEvent
    {
        foreach ($cal->select('VEVENT') as $ev) {
            /** @var VEvent $ev */
            return $ev;
        }
        throw new \InvalidArgumentException('no event');
    }
}
