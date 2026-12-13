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
    public static function run(string $root, ?string $publicDir, bool $https, int $cronLast = 0, ?\Closure $dataProbe = null): array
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
            $out[] = $inside
                ? self::dataInside($realData, substr($realData, strlen(rtrim($realPublic, '/'))), $dataProbe)
                : ['id' => 'data_outside', 'state' => 'ok', 'value' => 'ok', 'hint' => 'check.data_outside'];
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

    /**
     * The data folder lies inside the web folder (hosts where PHP may not
     * write above the web root, so the installer had to put the program into
     * a locked folder there). That is fine as long as the web server really
     * refuses it: ask the server for a test file. Readable: stop. Refused:
     * a warning only. No answer: trust the deny rules on Apache and
     * LiteSpeed, stop elsewhere (nginx ignores .htaccess).
     *
     * @param string $relPath path of the data folder below the web folder, like /calendar-app/data
     * @param (\Closure(string): ?bool)|null $probe true = readable over the web, false = refused, null = unknown
     * @return array{id:string, state:string, value:string, hint:string}
     */
    private static function dataInside(string $dataDir, string $relPath, ?\Closure $probe): array
    {
        $readable = $probe !== null ? $probe($relPath) : null;
        if ($readable === null) {
            $deny = is_file($dataDir . '/.htaccess') && stripos((string) @file_get_contents($dataDir . '/.htaccess'), 'denied') !== false;
            $apache = preg_match('/apache|litespeed/i', (string) ($_SERVER['SERVER_SOFTWARE'] ?? '')) === 1;
            $readable = $deny && $apache ? false : null;
        }
        return match ($readable) {
            false => ['id' => 'data_outside', 'state' => 'warn', 'value' => 'ok', 'hint' => 'check.data_protected'],
            true => ['id' => 'data_outside', 'state' => 'bad', 'value' => '-', 'hint' => 'check.data_open'],
            default => ['id' => 'data_outside', 'state' => 'bad', 'value' => '-', 'hint' => 'check.data_outside'],
        };
    }

    /**
     * Builds a probe for run(): puts a random test file into the data folder
     * and asks the own web server for it. The connection is pinned to the
     * server's own address, so a forged Host header cannot send it elsewhere.
     *
     * @return \Closure(string): ?bool
     */
    public static function webProbe(string $dataDir, string $baseUrl, string $serverAddr): \Closure
    {
        return static function (string $relPath) use ($dataDir, $baseUrl, $serverAddr): ?bool {
            $p = parse_url($baseUrl);
            if (!is_array($p) || !isset($p['scheme'], $p['host']) || !function_exists('curl_init') || !filter_var($serverAddr, FILTER_VALIDATE_IP)) {
                return null;
            }
            $name = 'probe-' . bin2hex(random_bytes(8)) . '.html'; // not .txt: the web root's rules refuse that anyway
            $secret = bin2hex(random_bytes(16));
            if (@file_put_contents($dataDir . '/' . $name, $secret) === false) {
                return null;
            }
            try {
                $port = (int) ($p['port'] ?? ($p['scheme'] === 'https' ? 443 : 80));
                $url = $p['scheme'] . '://' . $p['host'] . (isset($p['port']) ? ':' . $port : '')
                    . rtrim((string) ($p['path'] ?? ''), '/') . str_replace('%2F', '/', rawurlencode($relPath)) . '/' . $name;
                $ch = curl_init($url);
                curl_setopt_array($ch, [
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_FOLLOWLOCATION => false,
                    CURLOPT_CONNECTTIMEOUT => 4,
                    CURLOPT_TIMEOUT => 6,
                    CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
                    CURLOPT_RESOLVE => [trim($p['host'], '[]') . ':' . $port . ':' . $serverAddr],
                    // Our own server, asked for a file we just wrote: the certificate does not matter here.
                    CURLOPT_SSL_VERIFYPEER => false,
                    CURLOPT_SSL_VERIFYHOST => 0,
                ]);
                $body = curl_exec($ch);
                $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
                curl_close($ch);
                if (!is_string($body) || $status === 0) {
                    return null;
                }
                return $status === 200 && str_contains($body, $secret);
            } finally {
                @unlink($dataDir . '/' . $name);
            }
        };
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
