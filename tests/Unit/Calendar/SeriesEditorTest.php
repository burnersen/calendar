<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Tests\Unit\Calendar;

use Calendar\Calendar\Expander;
use Calendar\Calendar\SeriesEditor;
use PHPUnit\Framework\TestCase;
use Sabre\VObject\Reader;

final class SeriesEditorTest extends TestCase
{
    private \DateTimeZone $tz;
    private SeriesEditor $editor;

    protected function setUp(): void
    {
        $this->tz = new \DateTimeZone('Europe/Berlin');
        $this->editor = new SeriesEditor($this->tz);
    }

    private function series(): string
    {
        return $this->editor->create([
            'title' => 'Stand-up',
            'start' => '2026-03-02T09:00',
            'end' => '2026-03-02T09:15',
            'allDay' => false,
            'tz' => 'Europe/Berlin',
            'rrule' => ['freq' => 'WEEKLY', 'count' => 5],
            'alarms' => [15],
        ], 'uid-1');
    }

    /** @return list<array<string, mixed>> */
    private function expand(string $ics): array
    {
        $out = Expander::expand($ics, new \DateTimeImmutable('2026-01-01', $this->tz), new \DateTimeImmutable('2026-12-31', $this->tz), $this->tz);
        usort($out, static fn (array $a, array $b): int => $a['startTs'] <=> $b['startTs']);
        return $out;
    }

    public function testCreateWritesAValidSeries(): void
    {
        $ics = $this->series();
        $cal = Reader::read($ics);
        self::assertSame([], array_filter($cal->validate(), static fn (array $w): bool => $w['level'] >= 3));
        self::assertStringContainsString('BEGIN:VTIMEZONE', $ics);
        self::assertStringContainsString('TZID=Europe/Berlin', $ics);
        $items = $this->expand($ics);
        self::assertCount(5, $items);
        self::assertSame([15], $items[0]['alarms']);
        self::assertSame('WEEKLY', $items[0]['rrule']['freq']);
    }

    public function testChangeOnlyOneOccurrence(): void
    {
        $ics = $this->series();
        $third = $this->expand($ics)[2];
        $r = $this->editor->update($ics, ['title' => 'Special', 'start' => '2026-03-16T11:00', 'end' => '2026-03-16T12:00'], 'single', $third['occurrence'], 'unused');
        $items = $this->expand($r['update'] ?? '');
        self::assertCount(5, $items);
        self::assertSame('Special', $items[2]['title']);
        self::assertSame('2026-03-16T11:00', $items[2]['start']);
        self::assertSame('Stand-up', $items[3]['title']);
    }

    public function testDeleteOnlyOneOccurrence(): void
    {
        $ics = $this->series();
        $second = $this->expand($ics)[1];
        $r = $this->editor->delete($ics, 'single', $second['occurrence']);
        $starts = array_column($this->expand($r['update'] ?? ''), 'start');
        self::assertNotContains('2026-03-09T09:00', $starts);
        self::assertCount(4, $starts);
    }

    public function testChangeThisAndFollowingSplitsTheSeries(): void
    {
        $ics = $this->series();
        $third = $this->expand($ics)[2];
        $r = $this->editor->update($ics, ['title' => 'Later', 'start' => '2026-03-16T10:00', 'end' => '2026-03-16T10:30'], 'following', $third['occurrence'], 'uid-2');
        self::assertArrayHasKey('create', $r);
        $old = $this->expand($r['update'] ?? '');
        $new = $this->expand($r['create']);
        self::assertSame(['2026-03-02T09:00', '2026-03-09T09:00'], array_column($old, 'start'));
        self::assertSame(['2026-03-16T10:00', '2026-03-23T10:00', '2026-03-30T10:00'], array_column($new, 'start'));
        self::assertSame('Later', $new[0]['title']);
        self::assertSame('uid-2', $new[0]['uid']);
    }

    public function testDeleteThisAndFollowing(): void
    {
        $ics = $this->series();
        $fourth = $this->expand($ics)[3];
        $r = $this->editor->delete($ics, 'following', $fourth['occurrence']);
        self::assertCount(3, $this->expand($r['update'] ?? ''));
        // From the first occurrence on means the whole series.
        $first = $this->expand($ics)[0];
        self::assertSame(['delete' => true], $this->editor->delete($ics, 'following', $first['occurrence']));
    }

    public function testMoveTheWholeSeriesFromAnyOccurrence(): void
    {
        $ics = $this->series();
        $third = $this->expand($ics)[2];
        // The user drags the third one by one hour: every occurrence moves by one hour.
        $r = $this->editor->update($ics, ['start' => '2026-03-16T10:00', 'end' => '2026-03-16T10:15', 'allDay' => false], 'all', $third['occurrence'], 'unused');
        $starts = array_column($this->expand($r['update'] ?? ''), 'start');
        self::assertSame(['2026-03-02T10:00', '2026-03-09T10:00', '2026-03-16T10:00', '2026-03-23T10:00', '2026-03-30T10:00'], $starts);
    }

    public function testSequenceGoesUp(): void
    {
        $ics = $this->series();
        $r = $this->editor->update($ics, ['title' => 'Renamed'], 'all', '', 'unused');
        $cal = Reader::read($r['update'] ?? '');
        self::assertGreaterThan(0, (int) (string) $cal->VEVENT->SEQUENCE);
    }

    public function testAllDaySeriesUsesDates(): void
    {
        $ics = $this->editor->create(['title' => 'Bins', 'start' => '2026-03-02', 'end' => '2026-03-03', 'allDay' => true, 'rrule' => ['freq' => 'WEEKLY', 'until' => '2026-03-30']], 'uid-3');
        self::assertStringContainsString('DTSTART;VALUE=DATE:20260302', $ics);
        self::assertStringContainsString('UNTIL=20260330', $ics);
        $items = $this->expand($ics);
        self::assertCount(5, $items);
        self::assertSame('2026-03-31', $items[4]['end']);
        $r = $this->editor->delete($ics, 'single', $items[1]['occurrence']);
        self::assertStringContainsString('EXDATE;VALUE=DATE:20260309', $r['update'] ?? '');
    }

    public function testThisAndFollowingKeepsDeletedOccurrencesDeleted(): void
    {
        $ics = $this->editor->create([
            'title' => 'Stand-up', 'start' => '2026-03-02T09:00', 'end' => '2026-03-02T09:15',
            'allDay' => false, 'tz' => 'Europe/Berlin', 'rrule' => ['freq' => 'WEEKLY', 'count' => 6],
        ], 'uid-1');
        $all = $this->expand($ics);
        $ics = $this->editor->delete($ics, 'single', $all[1]['occurrence'])['update'] ?? '';
        $ics = $this->editor->delete($ics, 'single', $all[4]['occurrence'])['update'] ?? '';
        // From the 16th on: one day later and one hour later.
        $r = $this->editor->update($ics, ['title' => 'Later', 'start' => '2026-03-17T10:00', 'end' => '2026-03-17T10:30'], 'following', $all[2]['occurrence'], 'uid-2');
        self::assertSame(['2026-03-02T09:00'], array_column($this->expand($r['update'] ?? ''), 'start'));
        // The 30th stays deleted (moved along to the 31st), COUNT still ends with the 6th of April.
        self::assertSame(['2026-03-17T10:00', '2026-03-24T10:00', '2026-04-07T10:00'], array_column($this->expand($r['create'] ?? ''), 'start'));
    }

    public function testThisAndFollowingWithoutNewTimesStartsAtTheOccurrence(): void
    {
        $ics = $this->series();
        $third = $this->expand($ics)[2];
        $r = $this->editor->update($ics, ['title' => 'Renamed'], 'following', $third['occurrence'], 'uid-2');
        self::assertSame(['2026-03-16T09:00', '2026-03-23T09:00', '2026-03-30T09:00'], array_column($this->expand($r['create'] ?? ''), 'start'));
    }

    public function testPlainOccurrencesAreNotMarkedAsChanged(): void
    {
        $ics = $this->series();
        $third = $this->expand($ics)[2];
        $r = $this->editor->update($ics, ['title' => 'Special'], 'single', $third['occurrence'], 'unused');
        $flags = array_column($this->expand($r['update'] ?? ''), 'isException');
        self::assertSame([false, false, true, false, false], $flags);
    }
}
