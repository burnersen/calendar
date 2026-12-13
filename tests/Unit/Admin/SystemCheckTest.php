<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Tests\Unit\Admin;

use Calendar\Admin\SystemCheck;
use PHPUnit\Framework\TestCase;

final class SystemCheckTest extends TestCase
{
    private string $web;

    protected function setUp(): void
    {
        $this->web = sys_get_temp_dir() . '/cal-check-' . bin2hex(random_bytes(4));
        mkdir($this->web . '/calendar-app/data', 0777, true);
        mkdir($this->web . '/calendar-app/config', 0777, true);
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->web));
    }

    /** @return array<string, mixed> */
    private function dataRow(?\Closure $probe): array
    {
        $rows = SystemCheck::run($this->web . '/calendar-app', $this->web, true, 0, $probe);
        foreach ($rows as $r) {
            if ($r['id'] === 'data_outside') {
                return $r;
            }
        }
        self::fail('no data row');
    }

    public function testDataInsideTheWebFolderButRefusedIsOnlyAWarning(): void
    {
        $asked = '';
        $row = $this->dataRow(function (string $rel) use (&$asked): ?bool {
            $asked = $rel;
            return false;
        });
        self::assertSame('/calendar-app/data', $asked);
        self::assertSame('warn', $row['state']);
        self::assertSame('check.data_protected', $row['hint']);
    }

    public function testDataReadableOverTheWebStopsTheInstallation(): void
    {
        $row = $this->dataRow(fn (string $rel): ?bool => true);
        self::assertSame('bad', $row['state']);
        self::assertSame('check.data_open', $row['hint']);
    }

    public function testNoAnswerAndNoDenyRuleStops(): void
    {
        $row = $this->dataRow(fn (string $rel): ?bool => null);
        self::assertSame('bad', $row['state']);
        self::assertSame('check.data_outside', $row['hint']);
    }

    public function testDataOutsideTheWebFolderIsFine(): void
    {
        mkdir($this->web . '/public');
        $rows = SystemCheck::run($this->web . '/calendar-app', $this->web . '/public', true, 0, fn (string $rel): ?bool => true);
        $row = array_values(array_filter($rows, static fn (array $r): bool => $r['id'] === 'data_outside'))[0];
        self::assertSame('ok', $row['state']);
    }
}
