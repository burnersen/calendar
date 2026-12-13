<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Core;

/**
 * Texts of the user interface. One file per language in src/Lang/, the
 * same keys in each. The browser gets the same table through the API, so
 * server pages and the app never disagree. A new language is one new file
 * plus its code in LANGUAGES.
 */
final class I18n
{
    public const LANGUAGES = ['de' => 'Deutsch', 'en' => 'English'];
    public const FALLBACK = 'en';

    private static string $lang = 'de';

    /** @var array<string, array<string, string>> */
    private static array $tables = [];

    public static function setLanguage(string $lang): void
    {
        self::$lang = isset(self::LANGUAGES[$lang]) ? $lang : self::FALLBACK;
    }

    public static function language(): string
    {
        return self::$lang;
    }

    /** Picks a language: explicit choice (cookie), then the browser's list, then German. */
    public static function negotiate(string $cookie, string $acceptLanguage): string
    {
        if (isset(self::LANGUAGES[$cookie])) {
            return $cookie;
        }
        foreach (explode(',', strtolower($acceptLanguage)) as $part) {
            $code = substr(trim($part), 0, 2);
            if (isset(self::LANGUAGES[$code])) {
                return $code;
            }
        }
        return 'de';
    }

    /** @return array<string, string> */
    public static function table(string $lang): array
    {
        if (!isset(self::$tables[$lang])) {
            $file = __DIR__ . '/../Lang/' . $lang . '.php';
            $t = is_file($file) ? require $file : [];
            self::$tables[$lang] = is_array($t) ? $t : [];
        }
        return self::$tables[$lang];
    }

    /** Text for $key in the current language, with %s / %d placeholders filled. */
    public static function t(string $key, string|int|float ...$args): string
    {
        $s = self::table(self::$lang)[$key] ?? self::table(self::FALLBACK)[$key] ?? $key;
        return $args !== [] ? vsprintf($s, $args) : $s;
    }
}
