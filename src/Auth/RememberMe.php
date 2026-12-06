<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Auth;

use Calendar\Core\Db;
use Calendar\Crypto\KeyManager;

/**
 * "Stay signed in" for the installed app.
 *
 * The cookie holds "selector.validator". The database holds the selector,
 * a hash of the validator and the user's DEK sealed with a key derived from
 * the validator and the pepper. So:
 *   - the database alone cannot sign anybody in and cannot open the DEK,
 *   - the cookie alone is worthless without the database and the pepper.
 * Each use rotates the validator (and re-seals the DEK), so a stolen cookie
 * works at most until the real owner comes back. A wrong validator for a
 * known selector means someone replayed an old cookie: every token of that
 * user is dropped. Because an installed app often fires several requests at
 * once, the previous validator stays valid for two minutes after rotation.
 */
final class RememberMe
{
    public const COOKIE = 'cal_remember';
    private const GRACE = 120;

    /** @var \Closure(): int */
    private \Closure $clock;

    public function __construct(private readonly Db $db, private readonly KeyManager $keys, ?\Closure $clock = null)
    {
        $this->clock = $clock ?? static fn (): int => time();
    }

    /** Makes a new token. Returns the cookie value. */
    public function issue(int $userId, string $dek, int $days): string
    {
        $now = ($this->clock)();
        $selector = bin2hex(random_bytes(12));
        $validator = bin2hex(random_bytes(32));
        $this->db->insert('remember_tokens', [
            'user_id' => $userId,
            'selector' => $selector,
            'validator_hash' => hash('sha256', $validator),
            'dek_wrapped' => KeyManager::seal($dek, $this->keys->tokenKey($validator), 'remember|u' . $userId),
            'rotated_at' => $now,
            'created_at' => $now,
            'expires_at' => $now + $days * 86400,
        ]);
        return $selector . '.' . $validator;
    }

    /**
     * Checks a cookie. On success returns [userId, dek, newCookie]; newCookie
     * is '' when the token was used within the grace window and is not rotated again.
     *
     * @return array{0:int, 1:string, 2:string}|null
     */
    public function consume(string $cookie): ?array
    {
        if (!preg_match('/^([a-f0-9]{24})\.([a-f0-9]{64})$/', $cookie, $m)) {
            return null;
        }
        [$selector, $validator] = [$m[1], $m[2]];
        $now = ($this->clock)();
        $row = $this->db->one('SELECT * FROM remember_tokens WHERE selector = ?', [$selector]);
        if ($row === null) {
            return null;
        }
        $uid = (int) $row['user_id'];
        if ((int) $row['expires_at'] < $now) {
            $this->db->exec('DELETE FROM remember_tokens WHERE id = ?', [$row['id']]);
            return null;
        }
        $hash = hash('sha256', $validator);
        $tokenKey = $this->keys->tokenKey($validator);
        if (hash_equals((string) $row['validator_hash'], $hash)) {
            $dek = KeyManager::open((string) $row['dek_wrapped'], $tokenKey, 'remember|u' . $uid);
            if ($dek === null) {
                return null;
            }
            // Rotate: new validator, DEK sealed again, old one kept for the grace window.
            $newValidator = bin2hex(random_bytes(32));
            $this->db->exec(
                'UPDATE remember_tokens SET validator_hash = ?, dek_wrapped = ?, prev_hash = ?, prev_dek = ?, rotated_at = ? WHERE id = ?',
                [
                    hash('sha256', $newValidator),
                    KeyManager::seal($dek, $this->keys->tokenKey($newValidator), 'remember|u' . $uid),
                    $hash,
                    $row['dek_wrapped'],
                    $now,
                    $row['id'],
                ]
            );
            return [$uid, $dek, $selector . '.' . $newValidator];
        }
        if ($row['prev_hash'] !== null && hash_equals((string) $row['prev_hash'], $hash) && $now - (int) $row['rotated_at'] <= self::GRACE) {
            $dek = KeyManager::open((string) $row['prev_dek'], $tokenKey, 'remember|u' . $uid);
            return $dek === null ? null : [$uid, $dek, ''];
        }
        // A known selector with a wrong validator: an old cookie was replayed. Drop everything.
        $this->revokeAll($uid);
        return null;
    }

    public function revoke(string $cookie): void
    {
        $selector = explode('.', $cookie)[0];
        if (preg_match('/^[a-f0-9]{24}$/', $selector)) {
            $this->db->exec('DELETE FROM remember_tokens WHERE selector = ?', [$selector]);
        }
    }

    public function revokeAll(int $userId): void
    {
        $this->db->exec('DELETE FROM remember_tokens WHERE user_id = ?', [$userId]);
    }

    public function cleanup(): int
    {
        return $this->db->exec('DELETE FROM remember_tokens WHERE expires_at < ?', [($this->clock)()]);
    }
}
