<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Admin;

use Calendar\Core\Db;
use Calendar\Crypto\KeyManager;

/**
 * Server wide settings the admin changes in the app (stored in the
 * settings table). Secrets among them, like the Google client secret, are
 * encrypted with a key derived from the server pepper.
 */
final class Settings
{
    /** @var array<string, string>|null */
    private ?array $cache = null;

    public const DEFAULTS = [
        'registration_open' => '1',
        'custom_caldav' => 'on',          // on | off | list
        'custom_caldav_domains' => '',    // one domain per line when custom_caldav = list
        'google_client_id' => '',
        'google_client_secret' => '',     // encrypted
        'school_holidays' => '1',
        'cron_last_run' => '0',
        'update_check' => '1',
        'auto_update' => '1',             // install new releases on their own (see AutoUpdate)
        'update_last_check' => '0',
        'update_last' => '',              // JSON: last automatic update
    ];

    public function __construct(private readonly Db $db, private readonly ?KeyManager $keys = null)
    {
    }

    public function get(string $key): string
    {
        if ($this->cache === null) {
            $this->cache = [];
            foreach ($this->db->all('SELECT k, v FROM settings') as $r) {
                $this->cache[(string) $r['k']] = (string) $r['v'];
            }
        }
        return $this->cache[$key] ?? (self::DEFAULTS[$key] ?? '');
    }

    public function bool(string $key): bool
    {
        return $this->get($key) === '1';
    }

    public function set(string $key, string $value): void
    {
        $this->db->upsert('settings', ['k' => $key, 'v' => $value], 'k');
        if ($this->cache !== null) {
            $this->cache[$key] = $value;
        }
    }

    public function setSecret(string $key, string $value): void
    {
        if ($this->keys === null) {
            throw new \LogicException('no key manager');
        }
        $this->set($key, $value === '' ? '' : KeyManager::seal($value, $this->keys->serverKey(), 'setting|' . $key));
    }

    public function secret(string $key): string
    {
        $blob = $this->get($key);
        if ($blob === '' || $this->keys === null) {
            return '';
        }
        return KeyManager::open($blob, $this->keys->serverKey(), 'setting|' . $key) ?? '';
    }

    public function googleConfigured(): bool
    {
        return $this->get('google_client_id') !== '' && $this->secret('google_client_secret') !== '';
    }

    /** @return list<string> */
    public function customDomains(): array
    {
        $out = [];
        foreach (preg_split('/[\s,]+/', strtolower($this->get('custom_caldav_domains'))) ?: [] as $d) {
            $d = trim($d, " .\t");
            if ($d !== '') {
                $out[] = $d;
            }
        }
        return $out;
    }
}
