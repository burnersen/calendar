<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Accounts;

use Calendar\Core\Db;
use Calendar\Crypto\Vault;

/**
 * The user's connected calendar accounts. Each row is one encrypted JSON
 * blob: provider, credentials or tokens, server addresses, calendar list.
 * The table itself only shows that the user has N accounts.
 */
final class AccountStore
{
    public function __construct(private readonly Db $db, private readonly Vault $vault)
    {
    }

    /** @return list<array<string, mixed>> */
    public function all(): array
    {
        $out = [];
        foreach ($this->db->all('SELECT id, data_enc FROM accounts WHERE user_id = ? ORDER BY id', [$this->vault->userId]) as $r) {
            $d = $this->vault->decryptJson((string) $r['data_enc'], 'account:' . $r['id']);
            if ($d === null) {
                continue; // cannot be opened (key reset): ignored, removed by the user
            }
            $d['id'] = (int) $r['id'];
            $out[] = $d;
        }
        return $out;
    }

    /** @return array<string, mixed>|null */
    public function get(int $id): ?array
    {
        $r = $this->db->one('SELECT id, data_enc FROM accounts WHERE id = ? AND user_id = ?', [$id, $this->vault->userId]);
        if ($r === null) {
            return null;
        }
        $d = $this->vault->decryptJson((string) $r['data_enc'], 'account:' . $r['id']);
        if ($d === null) {
            return null;
        }
        $d['id'] = (int) $r['id'];
        return $d;
    }

    /** @param array<string, mixed> $account */
    public function save(array $account): int
    {
        unset($account['_dirty']);
        $now = time();
        if (empty($account['key'])) {
            $account['key'] = bin2hex(random_bytes(12)); // stable id for rate limits and caches
        }
        if (!empty($account['id'])) {
            $id = (int) $account['id'];
            unset($account['id']);
            $this->db->exec('UPDATE accounts SET data_enc = ?, updated_at = ? WHERE id = ? AND user_id = ?', [
                $this->vault->encryptJson($account, 'account:' . $id), $now, $id, $this->vault->userId,
            ]);
            return $id;
        }
        unset($account['id']);
        return $this->db->tx(function () use ($account, $now): int {
            $id = $this->db->insert('accounts', ['user_id' => $this->vault->userId, 'data_enc' => 'pending', 'created_at' => $now, 'updated_at' => $now]);
            $this->db->exec('UPDATE accounts SET data_enc = ? WHERE id = ?', [$this->vault->encryptJson($account, 'account:' . $id), $id]);
            return $id;
        });
    }

    public function delete(int $id): void
    {
        $this->db->exec('DELETE FROM accounts WHERE id = ? AND user_id = ?', [$id, $this->vault->userId]);
    }
}
