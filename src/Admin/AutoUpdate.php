<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Admin;

use Calendar\App;
use Calendar\Core\Log;
use Calendar\Core\Version;

/**
 * Updates without anyone pressing a button: after a page or API request
 * has been answered, at most every few minutes (updates.auto_interval),
 * the server asks GitHub for a newer release and installs it with the
 * Updater (checksum, backup, rollback). Works without cron, because it
 * runs whenever someone opens the app. Off when the administrator turns
 * it off, or with updates.auto = false in config/config.php.
 */
final class AutoUpdate
{
    public const MIN_INTERVAL = 60;

    public function __construct(private readonly App $app)
    {
    }

    public function enabled(): bool
    {
        $c = $this->app->config;
        return $c->bool('updates.auto') && $c->bool('updates.check') && $c->bool('updates.install_from_app')
            && $this->app->settings()->bool('update_check') && $this->app->settings()->bool('auto_update');
        // A Git checkout ("dev") never installs anything: Updater::check() reports nothing newer there.
    }

    /** True when the last check is old enough for a new one. */
    public function due(?int $now = null): bool
    {
        $now ??= time();
        $interval = max(self::MIN_INTERVAL, $this->app->config->int('updates.auto_interval', 300));
        return $now - (int) $this->app->settings()->get('update_last_check') >= $interval;
    }

    /** Runs a check (and an install when there is something newer), once at a time. */
    /**
     * The button in Administration: waits for an update that runs already
     * (same lock as the automatic one), then installs what is newest, free
     * of the PHP time limit and of the browser leaving. Returns the version.
     */
    public function installNow(): string
    {
        $lock = $this->lock(true);
        try {
            @set_time_limit(300);
            ignore_user_abort(true);
            $from = Version::current();
            $v = $this->updater()->install();
            if ($v !== $from) {
                $this->app->settings()->set('update_last', (string) json_encode(['at' => time(), 'from' => $from, 'to' => $v, 'ok' => true]));
            }
            return $v;
        } finally {
            if ($lock !== null) {
                flock($lock, LOCK_UN);
                fclose($lock);
            }
        }
    }

    /** @return resource|null the held lock; null when it could not be had without waiting */
    private function lock(bool $wait)
    {
        $lockFile = $this->app->config->dataDir() . '/cache/update.lock';
        @mkdir(dirname($lockFile), 0700, true);
        $lock = @fopen($lockFile, 'c');
        if ($lock === false) {
            return null;
        }
        if (!flock($lock, $wait ? LOCK_EX : LOCK_EX | LOCK_NB)) {
            fclose($lock);
            return null;
        }
        return $lock;
    }

    public function run(): void
    {
        if (!$this->enabled() || !$this->due()) {
            return;
        }
        $lock = $this->lock(false);
        if ($lock === null) {
            return; // another request is on it
        }
        try {
            $settings = $this->app->settings();
            $settings->set('update_last_check', (string) time());
            @set_time_limit(300);
            ignore_user_abort(true);
            $updater = $this->updater();
            $info = $updater->check();
            if (!$info['newer'] || $this->failedBefore($info['latest'])) {
                return;
            }
            Log::info('auto update', ['from' => $info['current'], 'to' => $info['latest']]);
            $v = $updater->install();
            $settings->set('update_last', (string) json_encode(['at' => time(), 'from' => $info['current'], 'to' => $v, 'ok' => true]));
            Log::info('updated', ['version' => $v, 'auto' => true]);
        } catch (\Throwable $e) {
            Log::exception($e, 'auto update');
            try {
                $this->app->settings()->set('update_last', (string) json_encode(['at' => time(), 'ok' => false]));
            } catch (\Throwable) {
                // nothing more to do
            }
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /** A version that already died after installing and was rolled back is not tried again by itself. */
    private function failedBefore(string $version): bool
    {
        $f = $this->app->config->dataDir() . '/update-rolled-back.json';
        $info = is_file($f) ? json_decode((string) file_get_contents($f), true) : null;
        return is_array($info) && ($info['to'] ?? null) === $version;
    }

    private function updater(): Updater
    {
        $public = defined('CAL_PUBLIC') ? (string) constant('CAL_PUBLIC') : null;
        return new Updater($this->app->http(Updater::HOSTS), $this->app->config->string('updates.repository', 'burnersen/calendar'), $this->app->config->root(), $public);
    }
}
