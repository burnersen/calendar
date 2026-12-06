<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Providers;

/** The server templates from templates.php plus the admin's own from config/provider-templates.php. */
final class Templates
{
    private static ?string $extraFile = null;

    public static function setExtraFile(string $file): void
    {
        self::$extraFile = $file;
    }

    /** @return list<array{id:string, name:string, url:string, carddav:string, needs_server:bool, hint:string}> */
    public static function all(): array
    {
        $list = require __DIR__ . '/templates.php';
        if (self::$extraFile !== null && is_file(self::$extraFile)) {
            $extra = require self::$extraFile;
            if (is_array($extra)) {
                $list = array_merge($list, $extra);
            }
        }
        $out = [];
        foreach ($list as $t) {
            if (!is_array($t) || !isset($t['id'], $t['name'], $t['url'])) {
                continue;
            }
            $out[] = [
                'id' => (string) $t['id'],
                'name' => (string) $t['name'],
                'url' => (string) $t['url'],
                'carddav' => (string) ($t['carddav'] ?? ''),
                'needs_server' => (bool) ($t['needs_server'] ?? str_contains((string) $t['url'], '{server}')),
                'hint' => (string) ($t['hint'] ?? ''),
            ];
        }
        return $out;
    }

    /** @return array{id:string, name:string, url:string, carddav:string, needs_server:bool, hint:string}|null */
    public static function find(string $id): ?array
    {
        foreach (self::all() as $t) {
            if ($t['id'] === $id) {
                return $t;
            }
        }
        return null;
    }

    /** Puts the user name into a template address ({user}); the browser already replaced {server}. */
    public static function fillUrl(string $url, string $user): string
    {
        $url = str_replace('{user}', rawurlencode($user), $url);
        if (!preg_match('~^https?://~i', $url)) {
            $url = 'https://' . ltrim($url, '/');
        }
        return $url;
    }
}
