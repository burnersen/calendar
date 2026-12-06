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
