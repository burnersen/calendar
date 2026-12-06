<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Auth;

/** Rules for a new password. Returns a text key for the user, or null when it is fine. */
final class PasswordPolicy
{
    public const MIN_LENGTH = 12;

    public static function check(string $password, string $username = ''): ?string
    {
        if (mb_strlen($password) < self::MIN_LENGTH) {
            return 'pw.too_short';
        }
        if (mb_strlen($password) > 1024) {
            return 'pw.too_long';
        }
        $lower = mb_strtolower($password);
        if ($username !== '' && str_contains($lower, mb_strtolower($username))) {
            return 'pw.contains_name';
        }
        if (count(array_unique(mb_str_split($lower))) < 4) {
            return 'pw.too_simple';
        }
        if (in_array($lower, self::common(), true)) {
            return 'pw.too_common';
        }
        return null;
    }

    /** @return list<string> */
    private static function common(): array
    {
        static $list = null;
        if ($list === null) {
            $lines = @file(__DIR__ . '/common-passwords.txt', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
            $list = array_values(array_filter(array_map('trim', $lines), static fn (string $l): bool => $l !== '' && $l[0] !== '#'));
        }
        return $list;
    }

    /** Argon2id when PHP has it, bcrypt otherwise. */
    public static function hash(string $password): string
    {
        if (defined('PASSWORD_ARGON2ID')) {
            return password_hash($password, PASSWORD_ARGON2ID);
        }
        return password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
    }

    /**
     * A fixed hash to check against when the user name does not exist, so
     * "no such user" and "wrong password" take the same time.
     */
    public static function dummyHash(): string
    {
        static $h = null;
        if ($h === null) {
            $h = self::hash('dummy-password-for-equal-timing');
        }
        return $h;
    }
}
