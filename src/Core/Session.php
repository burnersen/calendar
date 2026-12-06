<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Core;

/**
 * Server side session in data/sessions (never the shared /tmp of the host),
 * with its own cookie name, strict mode and both an idle and an absolute
 * timeout. The session never holds a key in plain text: see Auth\KeyRing.
 */
final class Session
{
    public const NAME = 'cal_sid';

    private static bool $started = false;

    public static function start(Config $config, bool $https): void
    {
        if (self::$started || PHP_SAPI === 'cli') {
            self::$started = true;
            return;
        }
        $dir = $config->dataDir() . '/sessions';
        if (!is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_trans_sid', '0');
        ini_set('session.cookie_httponly', '1');
        ini_set('session.sid_length', '48');
        ini_set('session.sid_bits_per_character', '6');
        ini_set('session.gc_maxlifetime', (string) max(3600, $config->int('session.absolute_hours', 24) * 3600));
        if (is_dir($dir) && is_writable($dir)) {
            session_save_path($dir);
        }
        session_name(self::NAME);
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => $https,
            'httponly' => true,
            'samesite' => 'Strict',
        ]);
        session_start();
        self::$started = true;

        $now = time();
        $idle = $config->int('session.idle_minutes', 120) * 60;
        $abs = $config->int('session.absolute_hours', 24) * 3600;
        $created = (int) ($_SESSION['_created'] ?? $now);
        $seen = (int) ($_SESSION['_seen'] ?? $now);
        if (isset($_SESSION['_created']) && ($now - $seen > $idle || $now - $created > $abs)) {
            self::destroy();
            session_start();
            $created = $now;
        }
        $_SESSION['_created'] = $created;
        $_SESSION['_seen'] = $now;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return $_SESSION[$key] ?? $default;
    }

    public static function set(string $key, mixed $value): void
    {
        $_SESSION[$key] = $value;
    }

    public static function forget(string $key): void
    {
        unset($_SESSION[$key]);
    }

    /** New session id after sign in, so a planted id can never be taken over. */
    public static function regenerate(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        $_SESSION['_created'] = time();
    }

    public static function destroy(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            $p = session_get_cookie_params();
            setcookie(self::NAME, '', [
                'expires' => time() - 3600,
                'path' => $p['path'],
                'secure' => $p['secure'],
                'httponly' => true,
                'samesite' => 'Strict',
            ]);
            session_destroy();
        }
    }

    /** Writes the session and releases its lock, so slow calendar requests do not block each other. */
    public static function close(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
    }
}
