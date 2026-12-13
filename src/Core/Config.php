<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Core;

/**
 * Reads config/config.php and fills every missing key with its default.
 * Defaults live here and nowhere else, so an old config file keeps working
 * after an update that adds new keys.
 */
final class Config
{
    /** @var array<string, mixed> */
    private array $values;

    /** @param array<string, mixed> $values */
    public function __construct(array $values, private readonly string $root)
    {
        $this->values = self::merge(self::defaults(), $values);
    }

    public static function load(string $root): self
    {
        $file = $root . '/config/config.php';
        $values = [];
        if (is_file($file)) {
            $loaded = require $file;
            if (is_array($loaded)) {
                $values = $loaded;
            }
        }
        return new self($values, $root);
    }

    /** @return array<string, mixed> */
    public static function defaults(): array
    {
        return [
            'base_url' => '',
            'db' => [
                'driver' => 'sqlite',
                'sqlite_path' => null,
                'mysql_host' => 'localhost',
                'mysql_port' => 3306,
                'mysql_name' => '',
                'mysql_user' => '',
                'mysql_pass' => '',
            ],
            'session' => [
                'idle_minutes' => 120,
                'absolute_hours' => 24,
                'remember_days' => 30,
            ],
            'throttle' => [
                'steps' => [
                    ['fails' => 5, 'minutes' => 15],
                    ['fails' => 10, 'minutes' => 60],
                    ['fails' => 20, 'minutes' => 1440],
                ],
                'window_hours' => 24,
                'htaccess_ban' => false,
            ],
            'dav' => [
                'extra_ports' => [],
                'timeout' => 20,
                'requests_per_minute' => 120,
                'internal_servers' => [],
            ],
            'trusted_proxies' => [],
            'updates' => [
                'check' => true,
                'install_from_app' => true,
                'auto' => true,
                'auto_interval' => 300,
                'repository' => 'burnersen/calendar',
            ],
            'debug' => false,
        ];
    }

    /**
     * Deep merge where lists (like throttle steps) are replaced as a whole,
     * because merging two lists index by index would mix old and new steps.
     *
     * @param array<string, mixed> $base
     * @param array<string, mixed> $over
     * @return array<string, mixed>
     */
    private static function merge(array $base, array $over): array
    {
        foreach ($over as $k => $v) {
            if (is_array($v) && isset($base[$k]) && is_array($base[$k]) && !array_is_list($v) && !array_is_list($base[$k])) {
                $base[$k] = self::merge($base[$k], $v);
            } else {
                $base[$k] = $v;
            }
        }
        return $base;
    }

    public function get(string $path, mixed $default = null): mixed
    {
        $cur = $this->values;
        foreach (explode('.', $path) as $part) {
            if (!is_array($cur) || !array_key_exists($part, $cur)) {
                return $default;
            }
            $cur = $cur[$part];
        }
        return $cur;
    }

    public function int(string $path, int $default = 0): int
    {
        $v = $this->get($path, $default);
        return is_numeric($v) ? (int) $v : $default;
    }

    public function bool(string $path, bool $default = false): bool
    {
        return (bool) $this->get($path, $default);
    }

    public function string(string $path, string $default = ''): string
    {
        $v = $this->get($path, $default);
        return is_scalar($v) ? (string) $v : $default;
    }

    public function root(): string
    {
        return $this->root;
    }

    public function dataDir(): string
    {
        return $this->root . '/data';
    }

    public function isInstalled(): bool
    {
        return is_file($this->root . '/config/config.php') && is_file($this->dataDir() . '/secret.key');
    }
}
