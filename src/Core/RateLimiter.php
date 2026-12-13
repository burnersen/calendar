<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Core;

/**
 * A fixed window counter per key (one per connected account), so the app
 * never floods a calendar provider, even if a browser goes wild.
 */
final class RateLimiter
{
    public function __construct(private readonly Db $db, private readonly int $perMinute)
    {
    }

    /** Counts one request. Returns false when the limit for this minute is used up. */
    public function hit(string $key): bool
    {
        if ($this->perMinute <= 0) {
            return true;
        }
        $k = substr(hash('sha256', $key), 0, 64);
        $window = intdiv(time(), 60) * 60;
        $row = $this->db->one('SELECT window_start, hits FROM rate WHERE k = ?', [$k]);
        $hits = ($row !== null && (int) $row['window_start'] === $window) ? (int) $row['hits'] + 1 : 1;
        $this->db->upsert('rate', ['k' => $k, 'window_start' => $window, 'hits' => $hits], 'k');
        return $hits <= $this->perMinute;
    }

    public function cleanup(): void
    {
        $this->db->exec('DELETE FROM rate WHERE window_start < ?', [time() - 3600]);
    }
}
