<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Tests\Unit\Calendar;

use Calendar\Calendar\Expander;
use PHPUnit\Framework\TestCase;

final class ExpanderTest extends TestCase
{
    private const SERIES = <<<'ICS'
BEGIN:VCALENDAR
VERSION:2.0
PRODID:-//test//EN
BEGIN:VEVENT
UID:series-1
DTSTAMP:20260101T000000Z
DTSTART;TZID=Europe/Berlin:20260302T090000
DTEND;TZID=Europe/Berlin:20260302T100000
RRULE:FREQ=WEEKLY;COUNT=6
EXDATE;TZID=Europe/Berlin:20260316T090000
SUMMARY:Weekly
END:VEVENT
BEGIN:VEVENT
UID:series-1
DTSTAMP:20260101T000000Z
RECURRENCE-ID;TZID=Europe/Berlin:20260323T090000
DTSTART;TZID=Europe/Berlin:20260323T140000
DTEND;TZID=Europe/Berlin:20260323T150000
SUMMARY:Moved
END:VEVENT
END:VCALENDAR
ICS;

    /** @return list<array<string, mixed>> */
    private function expand(string $ics, string $from, string $to, string $tz = 'Europe/Berlin'): array
    {
        $z = new \DateTimeZone($tz);
        $out = Expander::expand($ics, new \DateTimeImmutable($from, $z), new \DateTimeImmutable($to, $z), $z);
        usort($out, static fn (array $a, array $b): int => $a['startTs'] <=> $b['startTs']);
        return $out;
    }

    public function testSeriesWithExdateAndOverride(): void
    {
        $items = $this->expand(self::SERIES, '2026-03-01', '2026-05-01');
        self::assertSame(
            ['2026-03-02T09:00', '2026-03-09T09:00', '2026-03-23T14:00', '2026-03-30T09:00', '2026-04-06T09:00'],
            array_column($items, 'start'),
        );
        self::assertSame('Moved', $items[2]['title']);
        self::assertTrue($items[2]['isException']);
        self::assertTrue($items[0]['recurring']);
        self::assertSame('20260323T080000Z', $items[2]['occurrence']); // the original start, in UTC
    }

    public function testWallTimeStaysOverDaylightSaving(): void
    {
        // Summer time starts on 29 March 2026: 09:00 Berlin stays 09:00, in UTC it moves.
        $berlin = array_column($this->expand(self::SERIES, '2026-03-26', '2026-04-03'), 'start');
        self::assertSame(['2026-03-30T09:00'], $berlin);
        $utc = array_column($this->expand(self::SERIES, '2026-03-01', '2026-03-04', 'UTC'), 'start');
        self::assertSame(['2026-03-02T08:00'], $utc);
        $utcSummer = array_column($this->expand(self::SERIES, '2026-03-29', '2026-04-01', 'UTC'), 'start');
        self::assertSame(['2026-03-30T07:00'], $utcSummer);
    }

    public function testAllDayEventEndIsExclusive(): void
    {
        $ics = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//t//EN\r\nBEGIN:VEVENT\r\nUID:a\r\nDTSTAMP:20260101T000000Z\r\nDTSTART;VALUE=DATE:20261221\r\nDTEND;VALUE=DATE:20261224\r\nSUMMARY:Off\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";
        $items = $this->expand($ics, '2026-12-01', '2027-01-01');
        self::assertCount(1, $items);
        self::assertTrue($items[0]['allDay']);
        self::assertSame('2026-12-21', $items[0]['start']);
        self::assertSame('2026-12-24', $items[0]['end']);
        // Outside the range: not returned.
        self::assertSame([], $this->expand($ics, '2026-12-24', '2026-12-31'));
    }

    public function testEventWithoutEndAndFloatingTime(): void
    {
        $ics = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//t//EN\r\nBEGIN:VEVENT\r\nUID:f\r\nDTSTAMP:20260101T000000Z\r\nDTSTART:20260310T120000\r\nSUMMARY:Lunch\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";
        $items = $this->expand($ics, '2026-03-01', '2026-04-01');
        self::assertSame('2026-03-10T12:00', $items[0]['start']);
        self::assertSame($items[0]['start'], $items[0]['end']);
        self::assertSame('floating', $items[0]['tz']);
    }

    public function testBrokenDataGivesNothing(): void
    {
        self::assertSame([], $this->expand('this is not ical', '2026-01-01', '2027-01-01'));
    }

    public function testEndlessSeriesIsCapped(): void
    {
        $ics = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//t//EN\r\nBEGIN:VEVENT\r\nUID:d\r\nDTSTAMP:20260101T000000Z\r\nDTSTART:20000101T000000Z\r\nDTEND:20000101T000100Z\r\nRRULE:FREQ=MINUTELY\r\nSUMMARY:Spam\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";
        self::assertLessThanOrEqual(Expander::MAX_PER_OBJECT, count($this->expand($ics, '2026-01-01', '2026-02-01', 'UTC')));
    }
}
