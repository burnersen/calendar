<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Tests\Unit\Dav;

use Calendar\Dav\Auth;
use Calendar\Dav\DavClient;
use Calendar\Dav\Discovery;
use Calendar\Dav\HttpClient;
use Calendar\Dav\UrlGuard;
use PHPUnit\Framework\TestCase;

final class DiscoveryTest extends TestCase
{
    private function discovery(): Discovery
    {
        $http = new HttpClient(new ScriptedTransport([]), new UrlGuard(null, [], static fn (): array => ['93.184.216.34']));
        $dns = static fn (string $name, int $type): array => $name === '_caldavs._tcp.example.org' && $type === DNS_SRV
            ? [['target' => 'dav.example.org.', 'port' => 443]] : [];
        return new Discovery(new DavClient($http, Auth::none()), $dns);
    }

    public function testCandidates(): void
    {
        $c = $this->discovery()->candidates('example.org', 'caldav');
        self::assertSame('https://example.org', $c[0]);
        self::assertContains('https://example.org/.well-known/caldav', $c);
        self::assertContains('https://dav.example.org/.well-known/caldav', $c);
    }

    public function testHttpStaysHttpForTheGuardToDecide(): void
    {
        $c = $this->discovery()->candidates('http://192.168.1.5:5232/', 'caldav');
        self::assertSame(['http://192.168.1.5:5232/', 'http://192.168.1.5:5232/.well-known/caldav'], $c);
    }
}
