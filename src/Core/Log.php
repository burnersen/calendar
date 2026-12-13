<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Core;

/**
 * A plain log file in data/logs/ with rotation (2 MB, three old parts).
 * Rule for every caller: never log passwords, tokens, event contents,
 * calendar addresses or user names. Log what happened and where, not whose
 * data it was.
 */
final class Log
{
    private static ?string $dir = null;

    public static function init(string $dataDir): void
    {
        self::$dir = $dataDir . '/logs';
    }

    /** @param array<string, mixed> $ctx */
    public static function info(string $msg, array $ctx = []): void
    {
        self::write('INFO', $msg, $ctx);
    }

    /** @param array<string, mixed> $ctx */
    public static function warn(string $msg, array $ctx = []): void
    {
        self::write('WARN', $msg, $ctx);
    }

    /** @param array<string, mixed> $ctx */
    public static function error(string $msg, array $ctx = []): void
    {
        self::write('ERROR', $msg, $ctx);
    }

    public static function exception(\Throwable $e, string $where = ''): void
    {
        self::write('ERROR', ($where !== '' ? $where . ': ' : '') . get_class($e) . ': ' . self::scrub($e->getMessage()), [
            'at' => basename($e->getFile()) . ':' . $e->getLine(),
        ]);
    }

    /** Removes things that look like credentials from a message before it is written. */
    public static function scrub(string $s): string
    {
        $s = (string) preg_replace('~(https?://)[^/@\s]+@~i', '$1***@', $s);
        $s = (string) preg_replace('~(password|passwd|token|secret|authorization)([=:"\s]+)[^\s&"]+~i', '$1$2***', $s);
        return mb_substr($s, 0, 1000);
    }

    /** @param array<string, mixed> $ctx */
    private static function write(string $level, string $msg, array $ctx): void
    {
        if (self::$dir === null) {
            return;
        }
        if (!is_dir(self::$dir)) {
            @mkdir(self::$dir, 0700, true);
        }
        $file = self::$dir . '/app.log';
        if (is_file($file) && filesize($file) > 2_000_000) {
            for ($i = 3; $i >= 1; $i--) {
                $from = $i === 1 ? $file : $file . '.' . ($i - 1);
                if (is_file($from)) {
                    @rename($from, $file . '.' . $i);
                }
            }
        }
        $line = gmdate('Y-m-d\TH:i:s\Z') . ' ' . $level . ' ' . str_replace(["\r", "\n"], ' ', $msg);
        if ($ctx !== []) {
            $line .= ' ' . json_encode($ctx, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }
        @file_put_contents($file, $line . "\n", FILE_APPEND | LOCK_EX);
        @chmod($file, 0600);
    }
}
