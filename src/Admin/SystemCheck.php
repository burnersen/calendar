<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Admin;

/**
 * The checks for the admin's system page and the installer: PHP version,
 * extensions, write access, HTTPS, data folder outside the web root.
 * Each check: id, state (ok | warn | bad), a value to show, and a text key
 * with a hint how to fix it.
 */
final class SystemCheck
{
    public const MIN_PHP = '8.2.0';

    /** Required extensions => is it a hard requirement. */
    public const EXTENSIONS = [
        'pdo' => true,
        'curl' => true,
        'sodium' => true,
        'mbstring' => true,
        'dom' => true,
        'json' => true,
        'openssl' => true,
        'pdo_sqlite' => false, // either SQLite or MySQL is needed
        'pdo_mysql' => false,
        'intl' => false,
        'zip' => false,
    ];

    /**
     * @return list<array{id:string, state:string, value:string, hint:string}>
     */
    public static function run(string $root, ?string $publicDir, bool $https, int $cronLast = 0): array
    {
        $out = [];
        $out[] = [
            'id' => 'php',
            'state' => version_compare(PHP_VERSION, self::MIN_PHP, '>=') ? 'ok' : 'bad',
            'value' => PHP_VERSION,
            'hint' => 'check.php',
        ];
        foreach (self::EXTENSIONS as $ext => $hard) {
            $loaded = extension_loaded($ext);
            $out[] = ['id' => 'ext_' . $ext, 'state' => $loaded ? 'ok' : ($hard ? 'bad' : 'warn'), 'value' => $loaded ? 'ok' : '-', 'hint' => 'check.ext'];
        }
        if (!extension_loaded('pdo_sqlite') && !extension_loaded('pdo_mysql')) {
            $out[] = ['id' => 'db_driver', 'state' => 'bad', 'value' => '-', 'hint' => 'check.db_driver'];
        }
        $out[] = ['id' => 'argon2', 'state' => defined('PASSWORD_ARGON2ID') ? 'ok' : 'warn', 'value' => defined('PASSWORD_ARGON2ID') ? 'Argon2id' : 'bcrypt', 'hint' => 'check.argon2'];
        foreach (['data', 'config'] as $dir) {
            $path = $root . '/' . $dir;
            $ok = is_dir($path) && is_writable($path);
            $out[] = ['id' => 'write_' . $dir, 'state' => $ok ? 'ok' : 'bad', 'value' => $ok ? 'ok' : '-', 'hint' => 'check.write'];
        }
        $out[] = ['id' => 'https', 'state' => $https ? 'ok' : 'bad', 'value' => $https ? 'ok' : '-', 'hint' => 'check.https'];
        if ($publicDir !== null) {
            $realData = realpath($root . '/data') ?: '';
            $realPublic = realpath($publicDir) ?: '';
            $inside = $realData !== '' && $realPublic !== '' && str_starts_with($realData . '/', rtrim($realPublic, '/') . '/');
            $out[] = ['id' => 'data_outside', 'state' => $inside ? 'bad' : 'ok', 'value' => $inside ? '-' : 'ok', 'hint' => 'check.data_outside'];
        }
        $out[] = [
            'id' => 'cron',
            'state' => $cronLast > time() - 2 * 86400 ? 'ok' : 'warn',
            'value' => $cronLast > 0 ? gmdate('Y-m-d H:i', $cronLast) . ' UTC' : '-',
            'hint' => 'check.cron',
        ];
        $mem = (string) ini_get('memory_limit');
        $out[] = ['id' => 'memory', 'state' => self::bytes($mem) >= 128 * 1024 * 1024 || $mem === '-1' ? 'ok' : 'warn', 'value' => $mem, 'hint' => 'check.memory'];
        return $out;
    }

    private static function bytes(string $v): int
    {
        $v = trim($v);
        $n = (int) $v;
        return match (strtolower(substr($v, -1))) {
            'g' => $n * 1024 ** 3,
            'm' => $n * 1024 ** 2,
            'k' => $n * 1024,
            default => $n,
        };
    }

    /** @param list<array<string, mixed>> $checks */
    public static function allGood(array $checks): bool
    {
        foreach ($checks as $c) {
            if ($c['state'] === 'bad') {
                return false;
            }
        }
        return true;
    }
}
