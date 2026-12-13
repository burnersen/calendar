<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Core;

/**
 * Renders the few server side pages (sign in, registration, recovery,
 * installer) from src/Views. Every value goes through View::e() so nothing
 * from a request can become markup.
 */
final class View
{
    public static string $base = '';

    public static function e(string|int|float|null $s): string
    {
        return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** Link inside the app, works when it lives in a sub folder too. */
    public static function url(string $path): string
    {
        return self::$base . '/' . ltrim($path, '/');
    }

    /** Asset link with the version as cache buster. */
    public static function asset(string $path): string
    {
        return self::url('assets/' . ltrim($path, '/')) . '?v=' . rawurlencode(Version::VERSION);
    }

    /**
     * Link that switches the language and comes back to the current page.
     * The installer has no routes, there the choice travels in the query.
     */
    public static function langLink(string $code): string
    {
        $path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
        if (self::$base !== '' && str_starts_with($path, self::$base)) {
            $path = substr($path, strlen(self::$base));
        }
        if (str_ends_with($path, '.php')) {
            parse_str((string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_QUERY), $q);
            $q['lang'] = $code;
            return self::url(ltrim($path, '/')) . '?' . http_build_query($q);
        }
        return self::url('lang') . '?' . http_build_query(['l' => $code, 'back' => $path === '' ? '/' : $path]);
    }

    /** @param array<string, mixed> $vars */
    public static function render(string $name, array $vars = []): string
    {
        $file = __DIR__ . '/../Views/' . $name . '.php';
        extract($vars, EXTR_SKIP);
        ob_start();
        try {
            require $file;
        } catch (\Throwable $e) {
            ob_end_clean();
            throw $e;
        }
        return (string) ob_get_clean();
    }
}
