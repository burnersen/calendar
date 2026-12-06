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
 * Database access for user rows. Only this class writes SQL for the users
 * table; everything else goes through it.
 */
final class Users
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_ACTIVE = 'active';
    public const STATUS_LOCKED = 'locked';

    public function __construct(private readonly Db $db)
    {
    }

    public static function normalizeName(string $name): string
    {
        return mb_strtolower(trim($name));
    }

    public static function validName(string $name): bool
    {
        return (bool) preg_match('/^[a-z0-9][a-z0-9._@-]{2,63}$/', $name);
    }

    /** @return array<string, mixed>|null */
    public function byName(string $name): ?array
    {
        return $this->db->one('SELECT * FROM users WHERE username = ?', [self::normalizeName($name)]);
    }

    /** @return array<string, mixed>|null */
    public function byId(int $id): ?array
    {
        return $this->db->one('SELECT * FROM users WHERE id = ?', [$id]);
    }

    public function count(): int
    {
        return (int) $this->db->value('SELECT COUNT(*) FROM users');
    }

    /** @param array<string, mixed> $row */
    public function create(array $row): int
    {
        return $this->db->insert('users', $row);
    }

    /** @param array<string, mixed> $fields */
    public function update(int $id, array $fields): void
    {
        if ($fields === []) {
            return;
        }
        $set = [];
        foreach (array_keys($fields) as $c) {
            if (!preg_match('/^[a-z_]+$/', $c)) {
                throw new \InvalidArgumentException('bad column');
            }
            $set[] = $c . ' = ?';
        }
        $this->db->exec('UPDATE users SET ' . implode(', ', $set) . ' WHERE id = ?', [...array_values($fields), $id]);
    }

    /**
     * Everything the admin may see: no keys, no settings, no data.
     *
     * @return list<array{id:int, username:string, role:string, status:string, created_at:int, last_login_at:int|null}>
     */
    public function listForAdmin(): array
    {
        $out = [];
        foreach ($this->db->all('SELECT id, username, role, status, created_at, last_login_at, totp_enc FROM users ORDER BY created_at') as $r) {
            $out[] = [
                'id' => (int) $r['id'],
                'username' => (string) $r['username'],
                'role' => (string) $r['role'],
                'status' => (string) $r['status'],
                'created_at' => (int) $r['created_at'],
                'last_login_at' => $r['last_login_at'] !== null ? (int) $r['last_login_at'] : null,
                'totp' => $r['totp_enc'] !== null && $r['totp_enc'] !== '',
            ];
        }
        return $out;
    }

    /** Removes the user and everything the app stored for them. Nothing at the calendar provider is touched. */
    public function delete(int $id): void
    {
        $this->db->tx(function () use ($id): void {
            $this->wipeData($id);
            $this->db->exec('DELETE FROM users WHERE id = ?', [$id]);
        });
    }

    /** Deletes the user's connected accounts, caches and sign in tokens, keeps the user row. */
    public function wipeData(int $id): void
    {
        $this->db->exec('DELETE FROM accounts WHERE user_id = ?', [$id]);
        $this->db->exec('DELETE FROM user_cache WHERE user_id = ?', [$id]);
        $this->db->exec('DELETE FROM remember_tokens WHERE user_id = ?', [$id]);
    }

    /** @param array<string, mixed> $user */
    public static function hasFlag(array $user, string $flag): bool
    {
        return in_array($flag, explode(',', (string) ($user['flags'] ?? '')), true);
    }

    /** @param array<string, mixed> $user */
    public static function withFlag(array $user, string $flag, bool $on): string
    {
        $flags = array_filter(explode(',', (string) ($user['flags'] ?? '')), static fn (string $f): bool => $f !== '' && $f !== $flag);
        if ($on) {
            $flags[] = $flag;
        }
        return implode(',', $flags);
    }
}
