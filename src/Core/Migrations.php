<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Core;

/**
 * Versioned database changes. They run automatically on the first request
 * after an update. A migration is never changed once released; a fix gets
 * the next number. The SQL is written once with a few placeholders and
 * turned into the SQLite or MySQL dialect here.
 */
final class Migrations
{
    /** @return array<int, list<string>> */
    public static function all(): array
    {
        return [
            1 => [
                'CREATE TABLE IF NOT EXISTS settings (
                    k {KEY} PRIMARY KEY,
                    v {TEXT}
                ){ENGINE}',
                'CREATE TABLE IF NOT EXISTS users (
                    id {ID},
                    username {KEY} NOT NULL UNIQUE,
                    pass_hash VARCHAR(255) NOT NULL,
                    role VARCHAR(16) NOT NULL DEFAULT \'user\',
                    status VARCHAR(16) NOT NULL DEFAULT \'pending\',
                    created_at INTEGER NOT NULL,
                    approved_at INTEGER NULL,
                    last_login_at INTEGER NULL,
                    kdf_salt VARCHAR(64) NOT NULL,
                    dek_pw {TEXT} NOT NULL,
                    rc_salt VARCHAR(64) NULL,
                    dek_rc {TEXT} NULL,
                    totp_enc {TEXT} NULL,
                    totp_last INTEGER NOT NULL DEFAULT 0,
                    prefs_enc {LONG} NULL,
                    flags VARCHAR(255) NOT NULL DEFAULT \'\'
                ){ENGINE}',
                'CREATE TABLE IF NOT EXISTS remember_tokens (
                    id {ID},
                    user_id INTEGER NOT NULL,
                    selector VARCHAR(32) NOT NULL UNIQUE,
                    validator_hash VARCHAR(64) NOT NULL,
                    dek_wrapped {TEXT} NOT NULL,
                    prev_hash VARCHAR(64) NULL,
                    prev_dek {TEXT} NULL,
                    rotated_at INTEGER NOT NULL,
                    created_at INTEGER NOT NULL,
                    expires_at INTEGER NOT NULL
                ){ENGINE}',
                'CREATE INDEX idx_remember_user ON remember_tokens (user_id)',
                'CREATE TABLE IF NOT EXISTS accounts (
                    id {ID},
                    user_id INTEGER NOT NULL,
                    data_enc {LONG} NOT NULL,
                    created_at INTEGER NOT NULL,
                    updated_at INTEGER NOT NULL
                ){ENGINE}',
                'CREATE INDEX idx_accounts_user ON accounts (user_id)',
                'CREATE TABLE IF NOT EXISTS user_cache (
                    user_id INTEGER NOT NULL,
                    k VARCHAR(64) NOT NULL,
                    data_enc {LONG} NOT NULL,
                    updated_at INTEGER NOT NULL,
                    PRIMARY KEY (user_id, k)
                ){ENGINE}',
                'CREATE TABLE IF NOT EXISTS throttle (
                    scope VARCHAR(16) NOT NULL,
                    k VARCHAR(80) NOT NULL,
                    fails INTEGER NOT NULL DEFAULT 0,
                    last_fail INTEGER NOT NULL DEFAULT 0,
                    blocked_until INTEGER NOT NULL DEFAULT 0,
                    PRIMARY KEY (scope, k)
                ){ENGINE}',
                'CREATE TABLE IF NOT EXISTS public_cache (
                    k VARCHAR(120) NOT NULL PRIMARY KEY,
                    v {LONG} NOT NULL,
                    fetched_at INTEGER NOT NULL
                ){ENGINE}',
                'CREATE TABLE IF NOT EXISTS rate (
                    k VARCHAR(64) NOT NULL PRIMARY KEY,
                    window_start INTEGER NOT NULL,
                    hits INTEGER NOT NULL
                ){ENGINE}',
            ],
        ];
    }

    public static function latest(): int
    {
        return max(array_keys(self::all()));
    }

    public static function translate(string $sql, string $driver): string
    {
        $map = $driver === 'mysql'
            ? ['{ID}' => 'INTEGER PRIMARY KEY AUTO_INCREMENT', '{KEY}' => 'VARCHAR(64)', '{TEXT}' => 'TEXT', '{LONG}' => 'LONGTEXT', '{ENGINE}' => ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin']
            : ['{ID}' => 'INTEGER PRIMARY KEY AUTOINCREMENT', '{KEY}' => 'VARCHAR(64)', '{TEXT}' => 'TEXT', '{LONG}' => 'TEXT', '{ENGINE}' => ''];
        return strtr($sql, $map);
    }

    public static function current(Db $db): int
    {
        try {
            $v = $db->value('SELECT v FROM settings WHERE k = ?', ['schema_version']);
        } catch (\PDOException) {
            return 0;
        }
        return is_numeric($v) ? (int) $v : 0;
    }

    /** Brings the database up to date. Returns the number of migrations run. */
    public static function run(Db $db): int
    {
        $have = self::current($db);
        $ran = 0;
        foreach (self::all() as $version => $statements) {
            if ($version <= $have) {
                continue;
            }
            // MySQL commits DDL implicitly, so a transaction only helps SQLite.
            // Every statement is written to be safe when run a second time.
            $db->tx(function () use ($db, $statements, $version): void {
                foreach ($statements as $sql) {
                    try {
                        $db->exec(self::translate($sql, $db->driver()));
                    } catch (\PDOException $e) {
                        // An index that already exists after a half finished run is fine.
                        if (!str_contains(strtolower($e->getMessage()), 'already exists') && !str_contains($e->getMessage(), 'Duplicate key name')) {
                            throw $e;
                        }
                    }
                }
                $db->upsert('settings', ['k' => 'schema_version', 'v' => (string) $version], 'k');
            });
            $ran++;
        }
        return $ran;
    }
}
