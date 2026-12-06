<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Admin;

/**
 * Optional: addresses blocked for a long time are also refused by Apache
 * itself, before PHP even starts. The list lives between two marker lines
 * in public/.htaccess and is rewritten as a whole. Off by default
 * (config throttle.htaccess_ban), because not every host allows it.
 */
final class HtaccessBan
{
    public const BEGIN = '# BEGIN calendar-bans (written by the app, do not edit)';
    public const END = '# END calendar-bans';

    /** @param list<string> $ips */
    public static function write(string $file, array $ips): bool
    {
        $current = is_file($file) ? (string) file_get_contents($file) : '';
        $block = self::BEGIN . "\n";
        if ($ips !== []) {
            $block .= "<RequireAll>\n  Require all granted\n";
            foreach (array_slice(array_unique($ips), 0, 500) as $ip) {
                if (filter_var($ip, FILTER_VALIDATE_IP)) {
                    $block .= '  Require not ip ' . $ip . "\n";
                }
            }
            $block .= "</RequireAll>\n";
        }
        $block .= self::END;
        $pattern = '/' . preg_quote(self::BEGIN, '/') . '.*?' . preg_quote(self::END, '/') . '/s';
        $new = preg_match($pattern, $current) ? (string) preg_replace($pattern, $block, $current) : rtrim($current) . "\n\n" . $block . "\n";
        if ($new === $current) {
            return true;
        }
        $tmp = $file . '.tmp';
        if (@file_put_contents($tmp, $new) === false) {
            return false;
        }
        return @rename($tmp, $file);
    }
}
