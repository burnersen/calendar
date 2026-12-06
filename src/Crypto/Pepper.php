<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Crypto;

/**
 * The server wide secret in data/secret.key (32 random bytes as hex).
 * Made once by the installer with rights 0600. Losing it means every user
 * has to reconnect their calendars, so it belongs into every backup.
 */
final class Pepper
{
    public static function file(string $dataDir): string
    {
        return $dataDir . '/secret.key';
    }

    public static function load(string $dataDir): string
    {
        $raw = @file_get_contents(self::file($dataDir));
        if ($raw === false) {
            throw new \RuntimeException('secret.key missing');
        }
        $bin = hex2bin(trim($raw));
        if ($bin === false || strlen($bin) !== 32) {
            throw new \RuntimeException('secret.key damaged');
        }
        return $bin;
    }

    /** Creates the key if there is none. Never overwrites an existing one. */
    public static function create(string $dataDir): void
    {
        $file = self::file($dataDir);
        if (is_file($file)) {
            return;
        }
        $tmp = $file . '.tmp' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, bin2hex(random_bytes(32)) . "\n") === false) {
            throw new \RuntimeException('cannot write secret.key');
        }
        @chmod($tmp, 0600);
        if (!@rename($tmp, $file)) {
            @unlink($tmp);
            throw new \RuntimeException('cannot write secret.key');
        }
    }
}
