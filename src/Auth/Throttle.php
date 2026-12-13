<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Auth;

use Calendar\Core\Db;

/**
 * The app's own "fail2ban". Real fail2ban needs root, shared hosting has
 * none, so failed tries are counted in the database instead:
 *   - per address (ip),
 *   - per address block (net: /24 for IPv4, /64 for IPv6), so one attacker
 *     with many addresses from the same provider is caught too,
 *   - per user name (user, only as a keyed hash, never the name itself).
 * Each failure costs a short, growing pause; after the configured number of
 * failures the key is blocked for a while (15 min, 1 h, 24 h by default).
 * Exception: for sign in, the user name is only slowed down, never blocked.
 * Otherwise anybody could lock any user (the admin too) out for a day by
 * typing wrong passwords; the address and the address block still are.
 * The address block counts four times more failures before it blocks, so a
 * shared office line does not lock out everybody at once.
 */
final class Throttle
{
    public const ACTIONS = ['login', 'register', 'recovery', 'totp'];

    /** Actions whose user name key only slows down and never blocks. */
    private const USER_NOT_BLOCKED = ['login'];

    /** @var \Closure(): int */
    private \Closure $clock;

    /**
     * @param list<array{fails:int, minutes:int}> $steps
     */
    public function __construct(
        private readonly Db $db,
        private readonly array $steps,
        private readonly int $windowHours = 24,
        ?\Closure $clock = null,
    ) {
        $this->clock = $clock ?? static fn (): int => time();
    }

    /** /24 for IPv4, /64 for IPv6. */
    public static function netOf(string $ip): string
    {
        $bin = @inet_pton($ip);
        if ($bin === false) {
            return 'invalid';
        }
        if (strlen($bin) === 4) {
            return inet_ntop(substr($bin, 0, 3) . "\0") . '/24';
        }
        return inet_ntop(substr($bin, 0, 8) . str_repeat("\0", 8)) . '/64';
    }

    /**
     * The keys one try is counted under.
     *
     * @return array<string, string> scope => key
     */
    public static function keys(string $ip, ?string $username, string $hashKey): array
    {
        $k = ['ip' => $ip, 'net' => self::netOf($ip)];
        if ($username !== null && $username !== '') {
            $k['user'] = substr(bin2hex(sodium_crypto_generichash('throttle|' . mb_strtolower($username), $hashKey, 32)), 0, 40);
        }
        return $k;
    }

    /**
     * Seconds until the try may happen again, 0 when it may happen now.
     *
     * @param array<string, string> $keys
     */
    public function wait(string $action, array $keys): int
    {
        $now = ($this->clock)();
        $max = 0;
        foreach ($keys as $scope => $k) {
            if ($scope === 'user' && in_array($action, self::USER_NOT_BLOCKED, true)) {
                continue;
            }
            $until = (int) $this->db->value('SELECT blocked_until FROM throttle WHERE scope = ? AND k = ?', [$action . ':' . $scope, $k]);
            $max = max($max, $until - $now);
        }
        return max(0, $max);
    }

    /**
     * Counts a failure. Returns the pause in milliseconds the caller should
     * sleep before answering (grows with every failure, at most 2 seconds).
     *
     * @param array<string, string> $keys
     */
    public function fail(string $action, array $keys): int
    {
        $now = ($this->clock)();
        $worst = 0;
        foreach ($keys as $scope => $k) {
            $row = $this->db->one('SELECT fails, last_fail FROM throttle WHERE scope = ? AND k = ?', [$action . ':' . $scope, $k]);
            $fails = 1;
            if ($row !== null && $now - (int) $row['last_fail'] < $this->windowHours * 3600) {
                $fails = (int) $row['fails'] + 1;
            }
            $factor = $scope === 'net' ? 4 : 1;
            $blockedUntil = 0;
            foreach ($scope === 'user' && in_array($action, self::USER_NOT_BLOCKED, true) ? [] : $this->steps as $step) {
                if ($fails >= $step['fails'] * $factor) {
                    $blockedUntil = $now + $step['minutes'] * 60;
                }
            }
            $this->db->upsert('throttle', [
                'scope' => $action . ':' . $scope,
                'k' => $k,
                'fails' => $fails,
                'last_fail' => $now,
                'blocked_until' => $blockedUntil,
            ], 'scope, k');
            if ($scope !== 'net') {
                $worst = max($worst, $fails);
            }
        }
        return self::pauseMs($worst);
    }

    /** Exponential backoff: 250 ms, 500 ms, 1 s, 2 s, then it stays at 2 s. */
    public static function pauseMs(int $fails): int
    {
        if ($fails <= 0) {
            return 0;
        }
        return (int) min(2000, 250 * (2 ** min(10, $fails - 1)));
    }

    /**
     * A success clears the counters of this address and this user name.
     * The address block keeps counting: one good login must not wash away
     * a spray of failures from neighbouring addresses.
     *
     * @param array<string, string> $keys
     */
    public function success(string $action, array $keys): void
    {
        foreach ($keys as $scope => $k) {
            if ($scope === 'net') {
                continue;
            }
            $this->db->exec('DELETE FROM throttle WHERE scope = ? AND k = ?', [$action . ':' . $scope, $k]);
        }
    }

    /**
     * Blocked addresses and blocks for the admin. Only addresses and times:
     * user name entries are hashes and are left out on purpose.
     *
     * @return list<array{scope:string, key:string, fails:int, blocked_until:int}>
     */
    public function listBlocked(): array
    {
        $now = ($this->clock)();
        $rows = $this->db->all("SELECT scope, k, fails, blocked_until FROM throttle WHERE blocked_until > ? AND scope NOT LIKE '%:user' ORDER BY blocked_until DESC", [$now]);
        $out = [];
        foreach ($rows as $r) {
            $out[] = ['scope' => (string) $r['scope'], 'key' => (string) $r['k'], 'fails' => (int) $r['fails'], 'blocked_until' => (int) $r['blocked_until']];
        }
        return $out;
    }

    public function unblock(string $scope, string $key): void
    {
        $this->db->exec('DELETE FROM throttle WHERE scope = ? AND k = ?', [$scope, $key]);
    }

    /** Forgets old failures. Called by cron and now and then by normal requests. */
    public function cleanup(): int
    {
        $now = ($this->clock)();
        return $this->db->exec('DELETE FROM throttle WHERE blocked_until < ? AND last_fail < ?', [$now, $now - $this->windowHours * 3600]);
    }

    /**
     * Addresses blocked for a day or longer, for the optional .htaccess ban.
     *
     * @return list<string>
     */
    public function longBlockedIps(): array
    {
        $now = ($this->clock)();
        $rows = $this->db->all("SELECT DISTINCT k FROM throttle WHERE scope LIKE '%:ip' AND blocked_until > ?", [$now + 3 * 3600]);
        return array_values(array_filter(array_map(static fn (array $r): string => (string) $r['k'], $rows), static fn (string $ip): bool => (bool) filter_var($ip, FILTER_VALIDATE_IP)));
    }
}
