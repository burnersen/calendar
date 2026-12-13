<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Auth;

/**
 * The recovery code: 24 characters (about 120 bits) in groups of four,
 * without characters that are easy to mix up (0/O, 1/I/L). It is shown
 * exactly once and never stored; it only wraps the data key a second time.
 */
final class RecoveryCode
{
    private const ABC = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public static function generate(): string
    {
        $s = '';
        for ($i = 0; $i < 24; $i++) {
            $s .= self::ABC[random_int(0, strlen(self::ABC) - 1)];
        }
        return implode('-', str_split($s, 4));
    }

    /** Spaces, dashes and case do not matter when the code is typed back. */
    public static function normalize(string $code): string
    {
        return strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $code));
    }
}
