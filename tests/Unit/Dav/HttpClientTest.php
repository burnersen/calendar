<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Tests\Unit\Dav;

use Calendar\Dav\Auth;
use Calendar\Dav\DavException;
use Calendar\Dav\HttpClient;
use Calendar\Dav\HttpResponse;
use Calendar\Dav\Transport;
use Calendar\Dav\UrlGuard;
use PHPUnit\Framework\TestCase;

/** A transport that answers from a script and remembers every request. */
final class ScriptedTransport implements Transport
{
    /** @var list<array{method:string, url:string, options:array<string, mixed>}> */
    public array $sent = [];

    /** @param list<HttpResponse|\Closure(string, array<string, mixed>): HttpResponse> $answers */
    public function __construct(private array $answers)
    {
    }

    public function send(string $method, string $url, array $headers, string $body, array $options = []): HttpResponse
    {
        $this->sent[] = ['method' => $method, 'url' => $url, 'options' => $options];
        $a = array_shift($this->answers) ?? new HttpResponse(500, [], '');
        return $a instanceof \Closure ? $a($url, $options) : $a;
    }
}

final class HttpClientTest extends TestCase
{
    private function client(ScriptedTransport $t, int &$slept = 0): HttpClient
    {
        $guard = new UrlGuard(null, [], static fn (string $h): array => ['93.184.216.34']);
        return new HttpClient($t, $guard, static function (int $ms) use (&$slept): void {
            $slept += $ms;
        });
    }

    public function testAnyAuthSendsBasicRightAway(): void
    {
        $t = new ScriptedTransport([new HttpResponse(207, [], ''), new HttpResponse(207, [], '')]);
        $auth = Auth::any('u', 'p');
        $c = $this->client($t);
        $c->request('PROPFIND', 'https://dav.example.org/', [], '', $auth);
        $c->request('PROPFIND', 'https://dav.example.org/', [], '', $auth);
        self::assertCount(2, $t->sent);
        self::assertSame('basic', $t->sent[0]['options']['auth']['type']);
        self::assertSame('basic', $auth->resolved);
    }

    public function testAnyAuthSwitchesToDigestOnce(): void
    {
        $t = new ScriptedTransport([
            new HttpResponse(401, ['www-authenticate' => 'Digest realm="x", nonce="y"'], ''),
            new HttpResponse(207, [], ''),
            new HttpResponse(207, [], ''),
        ]);
        $auth = Auth::any('u', 'p');
        $c = $this->client($t);
        self::assertSame(207, $c->request('REPORT', 'https://dav.example.org/cal/', [], '', $auth)->status);
        $c->request('REPORT', 'https://dav.example.org/cal/', [], '', $auth);
        self::assertSame(['basic', 'digest', 'digest'], array_map(static fn (array $s): string => $s['options']['auth']['type'], $t->sent));
    }

    public function testWrongPasswordIsNotRetriedForever(): void
    {
        $t = new ScriptedTransport([new HttpResponse(401, ['www-authenticate' => 'Basic realm="x"'], '')]);
        self::assertSame(401, $this->client($t)->request('GET', 'https://dav.example.org/', [], '', Auth::any('u', 'bad'))->status);
        self::assertCount(1, $t->sent);
    }

    public function testRedirectToAnotherSiteDropsCredentials(): void
    {
        $t = new ScriptedTransport([
            new HttpResponse(301, ['location' => 'https://p42-caldav.example.org/x/'], ''),
            new HttpResponse(301, ['location' => 'https://elsewhere.test/steal'], ''),
            new HttpResponse(200, [], 'ok'),
        ]);
        $r = $this->client($t)->request('PROPFIND', 'https://caldav.example.org/', [], '', Auth::basic('u', 'p'));
        self::assertSame('ok', $r->body);
        self::assertArrayHasKey('auth', $t->sent[1]['options']); // same site
        self::assertArrayNotHasKey('auth', $t->sent[2]['options']); // other site
        self::assertSame('PROPFIND', $t->sent[2]['method']);
    }

    public function testRedirectIntoThePrivateNetworkIsBlocked(): void
    {
        $t = new ScriptedTransport([new HttpResponse(302, ['location' => 'https://10.0.0.1/'], '')]);
        $this->expectException(DavException::class);
        $this->client($t)->request('GET', 'https://dav.example.org/');
    }

    public function testRetriesBusyServers(): void
    {
        $slept = 0;
        $t = new ScriptedTransport([new HttpResponse(503, ['retry-after' => '2'], ''), new HttpResponse(200, [], 'ok')]);
        self::assertSame('ok', $this->client($t, $slept)->request('GET', 'https://dav.example.org/')->body);
        self::assertSame(2000, $slept);
    }

    public function testRedirectLoopEnds(): void
    {
        $loop = static fn (): HttpResponse => new HttpResponse(302, ['location' => 'https://dav.example.org/again'], '');
        $t = new ScriptedTransport(array_fill(0, 20, $loop));
        $this->expectException(DavException::class);
        $this->client($t)->request('GET', 'https://dav.example.org/');
    }

    public function testSameSiteForCredentials(): void
    {
        self::assertTrue(HttpClient::sameSite('caldav.icloud.com', 'p42-caldav.icloud.com'));
        self::assertTrue(HttpClient::sameSite('dav.example.org', 'example.org'));
        self::assertTrue(HttpClient::sameSite('dav.example.co.uk', 'example.co.uk'));
        self::assertFalse(HttpClient::sameSite('a.co.uk', 'b.co.uk'));
        self::assertFalse(HttpClient::sameSite('a.example.com.au', 'b.other.com.au'));
        self::assertFalse(HttpClient::sameSite('example.org', 'example.net'));
        self::assertFalse(HttpClient::sameSite('10.0.0.1', '10.0.0.2'));
    }
}
