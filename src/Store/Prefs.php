<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Store;

use Calendar\Core\Db;
use Calendar\Core\I18n;
use Calendar\Crypto\Vault;
use Calendar\Holidays\GermanHolidays;

/**
 * Personal settings, encrypted with the user's key in users.prefs_enc.
 * DEFAULTS is the one table of all settings; unknown or invalid values
 * fall back to the default instead of breaking the app.
 */
final class Prefs
{
    public const DESIGNS = ['papier', 'klar', 'wald', 'mitternacht'];

    public const DEFAULTS = [
        'state' => 'MV',
        'week_start' => 1,             // 1 = Monday, 0 = Sunday
        'timezone' => 'Europe/Berlin',
        'default_view' => 'month',     // day | week | month | year | agenda
        'default_calendar' => '',
        'default_duration' => 60,      // minutes
        'default_alarm' => 15,         // minutes before, -1 = none
        'theme' => 'auto',             // auto | light | dark
        'design' => 'papier',          // papier | klar | wald | mitternacht
        'haptics' => true,
        'page_flip' => true,
        'show_holidays' => true,
        'show_school' => true,
        'show_birthdays' => true,
        'show_bridge_days' => true,
        'birthday_notice_days' => 0,
        'lang' => 'de',
        'hidden_calendars' => [],
        'vacation_calendar' => '',
        'vacation' => [],              // year => {base, carry, special}
        'day_start' => 7,              // first hour shown in day and week view
        'day_end' => 21,
    ];

    /** @var array<string, mixed>|null */
    private ?array $cache = null;

    public function __construct(private readonly Db $db, private readonly Vault $vault)
    {
    }

    /** @return array<string, mixed> */
    public function all(): array
    {
        if ($this->cache === null) {
            $blob = $this->db->value('SELECT prefs_enc FROM users WHERE id = ?', [$this->vault->userId]);
            $stored = is_string($blob) && $blob !== '' ? ($this->vault->decryptJson($blob, 'prefs') ?? []) : [];
            $this->cache = self::sanitize($stored);
        }
        return $this->cache;
    }

    public function get(string $key): mixed
    {
        return $this->all()[$key] ?? self::DEFAULTS[$key] ?? null;
    }

    /** @param array<string, mixed> $changes */
    public function update(array $changes): void
    {
        $merged = self::sanitize(array_merge($this->all(), $changes));
        $this->db->exec('UPDATE users SET prefs_enc = ? WHERE id = ?', [$this->vault->encryptJson($merged, 'prefs'), $this->vault->userId]);
        $this->cache = $merged;
    }

    public function timezone(): \DateTimeZone
    {
        return new \DateTimeZone((string) $this->get('timezone'));
    }

    /**
     * @param array<mixed> $in
     * @return array<string, mixed>
     */
    public static function sanitize(array $in): array
    {
        $out = self::DEFAULTS;
        foreach (self::DEFAULTS as $k => $def) {
            if (!array_key_exists($k, $in)) {
                continue;
            }
            $v = $in[$k];
            $out[$k] = match ($k) {
                'state' => is_string($v) && isset(GermanHolidays::STATES[$v]) ? $v : $def,
                'week_start' => in_array((int) $v, [0, 1, 6], true) ? (int) $v : $def,
                'timezone' => is_string($v) && in_array($v, \DateTimeZone::listIdentifiers(), true) ? $v : $def,
                'default_view' => in_array($v, ['day', 'week', 'month', 'year', 'agenda'], true) ? $v : $def,
                'default_calendar', 'vacation_calendar' => is_string($v) ? mb_substr($v, 0, 100) : $def,
                'default_duration' => max(5, min(1440, (int) $v)),
                'default_alarm' => max(-1, min(40320, (int) $v)),
                'theme' => in_array($v, ['auto', 'light', 'dark'], true) ? $v : $def,
                'design' => in_array($v, self::DESIGNS, true) ? $v : $def,
                'lang' => is_string($v) && isset(I18n::LANGUAGES[$v]) ? $v : $def,
                'hidden_calendars' => is_array($v) ? array_values(array_slice(array_filter($v, 'is_string'), 0, 500)) : $def,
                'vacation' => is_array($v) ? self::vacation($v) : $def,
                'birthday_notice_days' => max(0, min(60, (int) $v)),
                'day_start' => max(0, min(12, (int) $v)),
                'day_end' => max(12, min(24, (int) $v)),
                default => is_bool($def) ? (bool) $v : $def,
            };
        }
        return $out;
    }

    /**
     * @param array<mixed> $v
     * @return array<string, array{base:float, carry:float, special:float}>
     */
    private static function vacation(array $v): array
    {
        $out = [];
        foreach ($v as $year => $e) {
            if (!preg_match('/^\d{4}$/', (string) $year) || !is_array($e)) {
                continue;
            }
            $out[(string) $year] = [
                'base' => round(max(0, min(366, (float) ($e['base'] ?? 0))) * 2) / 2,
                'carry' => round(max(0, min(366, (float) ($e['carry'] ?? 0))) * 2) / 2,
                'special' => round(max(0, min(366, (float) ($e['special'] ?? 0))) * 2) / 2,
            ];
        }
        return $out;
    }
}
