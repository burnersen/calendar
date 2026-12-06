<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Core;

use PDO;

/**
 * Thin PDO wrapper. Every query goes through a prepared statement, so no
 * value from a request can ever change the SQL itself.
 */
final class Db
{
    public function __construct(private readonly PDO $pdo, private readonly string $driver)
    {
    }

    public static function fromConfig(Config $config): self
    {
        $driver = $config->string('db.driver', 'sqlite');
        $opts = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ];
        if ($driver === 'mysql') {
            $dsn = sprintf(
                'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
                $config->string('db.mysql_host', 'localhost'),
                $config->int('db.mysql_port', 3306),
                $config->string('db.mysql_name')
            );
            $pdo = new PDO($dsn, $config->string('db.mysql_user'), $config->string('db.mysql_pass'), $opts);
            return new self($pdo, 'mysql');
        }
        $path = $config->get('db.sqlite_path');
        if (!is_string($path) || $path === '') {
            $path = $config->dataDir() . '/calendar.sqlite';
        }
        return self::sqlite($path);
    }

    public static function sqlite(string $path): self
    {
        $pdo = new PDO('sqlite:' . $path, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        // Shared hosting often keeps files on network storage, where WAL mode
        // is unreliable. The classic journal plus a busy timeout is safe there.
        $pdo->exec('PRAGMA busy_timeout = 5000');
        $pdo->exec('PRAGMA foreign_keys = ON');
        if ($path !== ':memory:') {
            @chmod($path, 0600);
        }
        return new self($pdo, 'sqlite');
    }

    public function driver(): string
    {
        return $this->driver;
    }

    public function pdo(): PDO
    {
        return $this->pdo;
    }

    /**
     * @param array<int|string, mixed> $params
     * @return array<string, mixed>|null
     */
    public function one(string $sql, array $params = []): ?array
    {
        $st = $this->pdo->prepare($sql);
        $st->execute($params);
        $row = $st->fetch();
        return is_array($row) ? $row : null;
    }

    /**
     * @param array<int|string, mixed> $params
     * @return list<array<string, mixed>>
     */
    public function all(string $sql, array $params = []): array
    {
        $st = $this->pdo->prepare($sql);
        $st->execute($params);
        /** @var list<array<string, mixed>> */
        return $st->fetchAll();
    }

    /** @param array<int|string, mixed> $params */
    public function value(string $sql, array $params = []): mixed
    {
        $st = $this->pdo->prepare($sql);
        $st->execute($params);
        $v = $st->fetchColumn();
        return $v === false ? null : $v;
    }

    /** @param array<int|string, mixed> $params */
    public function exec(string $sql, array $params = []): int
    {
        $st = $this->pdo->prepare($sql);
        $st->execute($params);
        return $st->rowCount();
    }

    /** @param array<string, mixed> $row */
    public function insert(string $table, array $row): int
    {
        $cols = array_keys($row);
        foreach ($cols as $c) {
            if (!preg_match('/^[a-z_]+$/', $c)) {
                throw new \InvalidArgumentException('bad column');
            }
        }
        $sql = 'INSERT INTO ' . $table . ' (' . implode(',', $cols) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')';
        $this->exec($sql, array_values($row));
        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Runs $fn in a transaction. Nested calls join the outer transaction.
     *
     * @template T
     * @param callable(): T $fn
     * @return T
     */
    public function tx(callable $fn): mixed
    {
        if ($this->pdo->inTransaction()) {
            return $fn();
        }
        $this->pdo->beginTransaction();
        try {
            $r = $fn();
            $this->pdo->commit();
            return $r;
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Insert or replace by primary key, written for both SQLite and MySQL.
     *
     * @param array<string, mixed> $row
     */
    public function upsert(string $table, array $row, string $keyCols): void
    {
        $cols = array_keys($row);
        $place = implode(',', array_fill(0, count($cols), '?'));
        if ($this->driver === 'mysql') {
            $upd = [];
            foreach ($cols as $c) {
                $upd[] = $c . '=VALUES(' . $c . ')';
            }
            $sql = 'INSERT INTO ' . $table . ' (' . implode(',', $cols) . ') VALUES (' . $place . ') ON DUPLICATE KEY UPDATE ' . implode(',', $upd);
        } else {
            $upd = [];
            foreach ($cols as $c) {
                $upd[] = $c . '=excluded.' . $c;
            }
            $sql = 'INSERT INTO ' . $table . ' (' . implode(',', $cols) . ') VALUES (' . $place . ') ON CONFLICT(' . $keyCols . ') DO UPDATE SET ' . implode(',', $upd);
        }
        $this->exec($sql, array_values($row));
    }
}
