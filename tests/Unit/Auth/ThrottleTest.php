<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Tests\Unit\Auth;

use Calendar\Auth\Throttle;
use Calendar\Core\Db;
use Calendar\Core\Migrations;
use PHPUnit\Framework\TestCase;

final class ThrottleTest extends TestCase
{
    private int $now = 1_800_000_000;

    private function throttle(): Throttle
    {
        $db = Db::sqlite(':memory:');
        Migrations::run($db);
        return new Throttle($db, [['fails' => 5, 'minutes' => 1], ['fails' => 10, 'minutes' => 15], ['fails' => 20, 'minutes' => 1440]], 24, fn (): int => $this->now);
    }

    public function testNetworksAndKeys(): void
    {
        self::assertSame('203.0.113.0/24', Throttle::netOf('203.0.113.77'));
        self::assertSame('2001:db8:1:2::/64', Throttle::netOf('2001:db8:1:2:3:4:5:6'));
        self::assertSame('invalid', Throttle::netOf('nope'));
        $k = Throttle::keys('203.0.113.77', 'Anna', str_repeat('k', 32));
        self::assertSame(['ip', 'net', 'user'], array_keys($k));
        self::assertSame($k['user'], Throttle::keys('1.2.3.4', 'anna', str_repeat('k', 32))['user']);
        self::assertStringNotContainsString('anna', $k['user']);
    }

    public function testBlocksGrowAndSuccessClears(): void
    {
        $t = $this->throttle();
        $keys = Throttle::keys('203.0.113.77', 'anna', str_repeat('k', 32));
        for ($i = 0; $i < 4; $i++) {
            $t->fail('login', $keys);
        }
        self::assertSame(0, $t->wait('login', $keys));
        $t->fail('login', $keys);
        self::assertSame(60, $t->wait('login', $keys));
        for ($i = 0; $i < 5; $i++) {
            $t->fail('login', $keys);
        }
        self::assertSame(900, $t->wait('login', $keys));
        $this->now += 901;
        self::assertSame(0, $t->wait('login', $keys));
        $t->success('login', $keys);
        $t->fail('login', $keys);
        self::assertSame(0, $t->wait('login', $keys));
        // Other actions are counted apart.
        self::assertSame(0, $t->wait('register', $keys));
    }

    public function testNetworkNeedsMoreFailures(): void
    {
        $t = $this->throttle();
        for ($i = 1; $i <= 20; $i++) {
            $t->fail('login', Throttle::keys('198.51.100.' . $i, null, str_repeat('k', 32)));
        }
        // Every address failed once, but the /24 together failed 20 times: 4 x 5 means a short block.
        self::assertSame(60, $t->wait('login', Throttle::keys('198.51.100.99', null, str_repeat('k', 32))));
        self::assertCount(1, $t->listBlocked());
    }

    public function testPause(): void
    {
        self::assertSame([0, 250, 500, 1000, 2000, 2000], array_map([Throttle::class, 'pauseMs'], [0, 1, 2, 3, 4, 9]));
    }

    public function testUserNameIsNotBlockedForSignIn(): void
    {
        $t = $this->throttle();
        // 30 failures for "anna" from 30 different networks.
        for ($i = 1; $i <= 30; $i++) {
            $t->fail('login', Throttle::keys('203.0.' . $i . '.1', 'anna', str_repeat('k', 32)));
        }
        // Anna herself, from her own address, can still sign in.
        self::assertSame(0, $t->wait('login', Throttle::keys('192.0.2.10', 'anna', str_repeat('k', 32))));
        // The pause still grows with every failure for that name.
        self::assertSame(2000, $t->fail('login', Throttle::keys('192.0.2.10', 'anna', str_repeat('k', 32))));
        // For a second factor the name is still blocked.
        for ($i = 1; $i <= 5; $i++) {
            $t->fail('totp', Throttle::keys('203.0.' . $i . '.1', 'anna', str_repeat('k', 32)));
        }
        self::assertGreaterThan(0, $t->wait('totp', Throttle::keys('192.0.2.10', 'anna', str_repeat('k', 32))));
    }
}
