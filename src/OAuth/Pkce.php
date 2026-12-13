<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\OAuth;

/** PKCE (RFC 7636): a random verifier and its S256 challenge. */
final class Pkce
{
    public static function verifier(): string
    {
        return self::b64(random_bytes(48));
    }

    public static function challenge(string $verifier): string
    {
        return self::b64(hash('sha256', $verifier, true));
    }

    public static function state(): string
    {
        return self::b64(random_bytes(24));
    }

    private static function b64(string $bin): string
    {
        return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
    }
}
