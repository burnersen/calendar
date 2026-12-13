<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Tests\Unit\Core;

use Calendar\Core\Db;
use Calendar\Core\Migrations;
use PHPUnit\Framework\TestCase;

final class MigrationsTest extends TestCase
{
    public function testRunTwiceOnSqlite(): void
    {
        $db = Db::sqlite(':memory:');
        self::assertSame(Migrations::latest(), Migrations::run($db));
        self::assertSame(Migrations::latest(), Migrations::current($db));
        Migrations::run($db);
        self::assertSame(Migrations::latest(), Migrations::current($db));
        $db->upsert('throttle', ['scope' => 'login:ip', 'k' => '1.2.3.4', 'fails' => 1, 'last_fail' => 1, 'blocked_until' => 0], 'scope, k');
        $db->upsert('throttle', ['scope' => 'login:ip', 'k' => '1.2.3.4', 'fails' => 2, 'last_fail' => 2, 'blocked_until' => 0], 'scope, k');
        self::assertSame(2, (int) $db->value('SELECT fails FROM throttle'));
    }

    public function testMysqlTranslation(): void
    {
        foreach (Migrations::all() as $steps) {
            foreach ($steps as $sql) {
                $my = Migrations::translate($sql, 'mysql');
                self::assertStringNotContainsString('{', $my);
                self::assertStringNotContainsString('AUTOINCREMENT', $my);
            }
        }
    }
}
