<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Tests\Unit\Dav;

use Calendar\Dav\DavException;
use Calendar\Dav\MultiStatus;
use PHPUnit\Framework\TestCase;

final class MultiStatusTest extends TestCase
{
    private function fixture(string $name): string
    {
        return (string) file_get_contents(__DIR__ . '/../../Fixtures/' . $name);
    }

    public function testCalendarHomeListing(): void
    {
        $res = MultiStatus::parse($this->fixture('calendar-home.xml'));
        self::assertCount(3, $res);
        $cal = $res[1];
        self::assertSame('/dav/calendars/anna/work/', $cal->href);
        self::assertSame(['VEVENT', 'VTODO'], $cal->components());
        self::assertSame('Work', $cal->text('{DAV:}displayname'));
        self::assertSame('#B4553BFF', $cal->text('{http://apple.com/ns/ical/}calendar-color'));
        // 404 propstat entries are dropped, the 200 ones are kept.
        self::assertNull($res[2]->components());
    }

    public function testRejectsBrokenXmlAndEntities(): void
    {
        self::assertSame([], MultiStatus::parse(''));
        $this->expectException(DavException::class);
        MultiStatus::parse('<d:multistatus xmlns:d="DAV:"><d:response>');
    }

    public function testNoExternalEntities(): void
    {
        $xml = '<?xml version="1.0"?><!DOCTYPE x [<!ENTITY e SYSTEM "file:///etc/passwd">]><d:multistatus xmlns:d="DAV:"><d:response><d:href>&e;</d:href></d:response></d:multistatus>';
        try {
            $res = MultiStatus::parse($xml);
            self::assertStringNotContainsString('root:', $res[0]->href ?? '');
        } catch (DavException) {
            self::addToAssertionCount(1);
        }
    }

    public function testEscape(): void
    {
        self::assertSame('a&amp;b&lt;c&gt;&quot;', MultiStatus::esc('a&b<c>"'));
    }
}
