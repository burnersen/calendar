<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Store;

use Calendar\Core\Db;
use Calendar\Crypto\Vault;

/**
 * Encrypted key value store for one user: cached events, sync tokens,
 * contacts, vacation entitlement. Names are hashed with the user's key, so
 * the table never shows which calendar or month an entry belongs to.
 */
final class UserStore
{
    public function __construct(private readonly Db $db, private readonly Vault $vault)
    {
    }

    /** @return array<mixed>|null */
    public function get(string $name): ?array
    {
        $k = $this->vault->keyName($name);
        $blob = $this->db->value('SELECT data_enc FROM user_cache WHERE user_id = ? AND k = ?', [$this->vault->userId, $k]);
        if (!is_string($blob)) {
            return null;
        }
        return $this->vault->decryptJson($blob, 'store:' . $k);
    }

    /** @param array<mixed> $data */
    public function put(string $name, array $data): void
    {
        $k = $this->vault->keyName($name);
        $this->db->upsert('user_cache', [
            'user_id' => $this->vault->userId,
            'k' => $k,
            'data_enc' => $this->vault->encryptJson($data, 'store:' . $k),
            'updated_at' => time(),
        ], 'user_id, k');
    }

    public function forget(string $name): void
    {
        $this->db->exec('DELETE FROM user_cache WHERE user_id = ? AND k = ?', [$this->vault->userId, $this->vault->keyName($name)]);
    }

    /** Drops everything cached for this user (not the accounts). */
    public function clear(): void
    {
        $this->db->exec('DELETE FROM user_cache WHERE user_id = ?', [$this->vault->userId]);
    }
}
