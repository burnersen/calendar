<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Web;

use Calendar\Admin\HtaccessBan;
use Calendar\App;
use Calendar\Core\RateLimiter;

/**
 * Jobs that need no user key: forget old failed tries and expired tokens,
 * clean old sessions, refresh the optional .htaccess ban list. Runs from
 * cron (bin/cron.php) or, without cron, now and then during normal requests.
 * User data can never be touched here: it is encrypted with keys only the
 * signed in user has.
 */
final class Maintenance
{
    public static function run(App $app, bool $fromCron = false): void
    {
        $app->throttle()->cleanup();
        $app->remember()->cleanup();
        (new RateLimiter($app->db(), 1))->cleanup();
        $app->db()->exec('DELETE FROM public_cache WHERE fetched_at < ?', [time() - 120 * 86400]);
        if ($app->config->bool('throttle.htaccess_ban')) {
            HtaccessBan::write((defined('CAL_PUBLIC') ? (string) constant('CAL_PUBLIC') : $app->config->root() . '/public') . '/.htaccess', $app->throttle()->longBlockedIps());
        }
        self::cleanSessions($app->config->dataDir() . '/sessions', max(3600, $app->config->int('session.absolute_hours', 24) * 3600) + 3600);
        $app->settings()->set($fromCron ? 'cron_last_run' : 'maintenance_last_run', (string) time());
    }

    /**
     * Session files of PHP in data/sessions/. Many hosts never run PHP's own
     * session cleanup (gc_probability 0, cleanup only by a cron job for the
     * system folder), so without this the folder grows without end.
     */
    public static function cleanSessions(string $dir, int $maxAge, ?int $now = null): int
    {
        $now ??= time();
        $n = 0;
        foreach (glob($dir . '/sess_*') ?: [] as $f) {
            $m = @filemtime($f);
            if ($m !== false && $now - $m > $maxAge && @unlink($f)) {
                $n++;
            }
        }
        return $n;
    }
}
