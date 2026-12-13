<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Auth;

use Calendar\Core\Session;
use Calendar\Crypto\KeyManager;

/**
 * Keeps the signed in user's data key between requests without ever
 * writing it in plain text:
 *   - at sign in a random session key is made,
 *   - the DEK is encrypted with it and stored in the server session,
 *   - the session key itself goes only into an HttpOnly, Secure,
 *     SameSite=Strict cookie.
 * The session file alone is useless, the cookie alone is useless.
 */
final class KeyRing
{
    public const COOKIE = 'cal_key';

    private static ?string $cookieKey = null;

    public static function store(string $dek, int $userId, bool $https): void
    {
        $sk = random_bytes(32);
        Session::set('_dek', KeyManager::seal($dek, $sk, 'session|u' . $userId));
        Session::set('_dek_uid', $userId);
        self::$cookieKey = sodium_bin2base64($sk, SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
        if (PHP_SAPI !== 'cli' && !headers_sent()) {
            setcookie(self::COOKIE, self::$cookieKey, [
                'expires' => 0,
                'path' => '/',
                'secure' => $https,
                'httponly' => true,
                'samesite' => 'Strict',
            ]);
        }
    }

    public static function load(string $cookie, int $userId): ?string
    {
        $cookie = self::$cookieKey ?? $cookie;
        $blob = Session::get('_dek');
        if (!is_string($blob) || $cookie === '' || (int) Session::get('_dek_uid', 0) !== $userId) {
            return null;
        }
        try {
            $sk = sodium_base642bin($cookie, SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
        } catch (\SodiumException) {
            return null;
        }
        if (strlen($sk) !== 32) {
            return null;
        }
        $dek = KeyManager::open($blob, $sk, 'session|u' . $userId);
        return ($dek !== null && strlen($dek) === 32) ? $dek : null;
    }

    public static function clear(bool $https): void
    {
        Session::forget('_dek');
        Session::forget('_dek_uid');
        self::$cookieKey = null;
        if (PHP_SAPI !== 'cli' && !headers_sent()) {
            setcookie(self::COOKIE, '', ['expires' => time() - 3600, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Strict']);
        }
    }
}
