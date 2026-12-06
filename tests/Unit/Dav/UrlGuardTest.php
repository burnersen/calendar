<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Tests\Unit\Dav;

use Calendar\Dav\DavException;
use Calendar\Dav\UrlGuard;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class UrlGuardTest extends TestCase
{
    /** @param array<string, list<string>> $dns */
    private function guard(array $dns = [], ?array $hosts = null, array $ports = [], array $internal = []): UrlGuard
    {
        return new UrlGuard($hosts, $ports, static fn (string $h): array => $dns[$h] ?? [], $internal);
    }

    /** @return iterable<array{string}> */
    public static function refused(): iterable
    {
        yield ['http://dav.example.org/'];
        yield ['https://dav.example.org:8443/'];
        yield ['https://user:pw@dav.example.org/'];
        yield ['https://127.0.0.1/'];
        yield ['https://10.1.2.3/'];
        yield ['https://192.168.0.10/'];
        yield ['https://169.254.169.254/latest/meta-data/'];
        yield ['https://[::1]/'];
        yield ['https://[::ffff:127.0.0.1]/'];
        yield ['https://[fd00::1]/'];
        yield ['https://localhost/'];
        yield ['https://intranet/'];
        yield ['https://printer.local/'];
        yield ['https://evil.example.org/']; // resolves to a private address
        yield ['ftp://dav.example.org/'];
        yield ['not a url'];
    }

    #[DataProvider('refused')]
    public function testRefused(string $url): void
    {
        $this->expectException(DavException::class);
        $this->guard(['dav.example.org' => ['93.184.216.34'], 'evil.example.org' => ['93.184.216.34', '10.0.0.5']])->check($url);
    }

    public function testAllowedAndPinned(): void
    {
        $g = $this->guard(['dav.example.org' => ['93.184.216.34']]);
        self::assertSame('93.184.216.34', $g->check('https://dav.example.org/remote.php/dav'));
        self::assertSame('93.184.216.34', $g->check('https://93.184.216.34/'));
    }

    public function testHostListAndPorts(): void
    {
        $g = $this->guard(['p42-caldav.icloud.com' => ['17.1.2.3'], 'caldav.other.com' => ['17.1.2.4']], ['*.icloud.com'], [8443]);
        self::assertSame('17.1.2.3', $g->check('https://p42-caldav.icloud.com:8443/'));
        $this->expectException(DavException::class);
        $g->check('https://caldav.other.com/');
    }

    public function testWildcardDoesNotMatchTheBareDomainTrick(): void
    {
        self::assertTrue(UrlGuard::hostAllowed('a.icloud.com', ['*.icloud.com']));
        self::assertFalse(UrlGuard::hostAllowed('icloud.com.evil.org', ['*.icloud.com']));
        self::assertFalse(UrlGuard::hostAllowed('evilicloud.com', ['*.icloud.com']));
    }

    public function testInternalServersOnlyByExactOrigin(): void
    {
        $g = $this->guard([], null, [], ['http://192.168.1.5:5232']);
        self::assertSame('192.168.1.5', $g->check('http://192.168.1.5:5232/user/calendar/'));
        foreach (['http://192.168.1.5:5233/', 'https://192.168.1.5:5232/', 'http://192.168.1.6:5232/', 'http://x:y@192.168.1.5:5232/'] as $u) {
            try {
                $g->check($u);
                self::fail($u . ' should be refused');
            } catch (DavException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testPublicAddressRanges(): void
    {
        foreach (['8.8.8.8', '2a00:1450:4001:82b::200e'] as $ip) {
            self::assertTrue(UrlGuard::ipIsPublic($ip), $ip);
        }
        foreach (['100.64.0.1', '198.18.0.1', '0.0.0.0', '255.255.255.255', '64:ff9b::7f00:1', '2002:7f00:1::', 'fe80::1', '2001:db8::1'] as $ip) {
            self::assertFalse(UrlGuard::ipIsPublic($ip), $ip);
        }
    }
}
