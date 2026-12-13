<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Crypto;

/**
 * Encrypts one user's data with that user's DEK. The associated data
 * binds every blob to the user id and its purpose ("account", "prefs",
 * "cache:..."), so rows cannot be swapped between users or fields.
 * A Vault only exists while the user is signed in.
 */
final class Vault
{
    public function __construct(private readonly string $dek, public readonly int $userId)
    {
        if (strlen($dek) !== 32) {
            throw new \InvalidArgumentException('bad key');
        }
    }

    public function encrypt(string $plain, string $purpose): string
    {
        return KeyManager::seal($plain, $this->dek, $this->ad($purpose));
    }

    public function decrypt(string $blob, string $purpose): ?string
    {
        return KeyManager::open($blob, $this->dek, $this->ad($purpose));
    }

    /** @param array<mixed> $data */
    public function encryptJson(array $data, string $purpose): string
    {
        return $this->encrypt((string) json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), $purpose);
    }

    /** @return array<mixed>|null */
    public function decryptJson(string $blob, string $purpose): ?array
    {
        $plain = $this->decrypt($blob, $purpose);
        if ($plain === null) {
            return null;
        }
        $d = json_decode($plain, true);
        return is_array($d) ? $d : null;
    }

    /**
     * Stable, unguessable name for a cache entry. The table only ever sees
     * this hash, never the calendar address or month it stands for.
     */
    public function keyName(string $name): string
    {
        return substr(bin2hex(sodium_crypto_generichash('name|' . $name, $this->dek, 32)), 0, 64);
    }

    /** Key for the browser's offline store (WebCrypto AES-GCM), derived so the DEK itself never leaves the server. */
    public function clientKey(): string
    {
        return sodium_crypto_generichash('client-offline-store', $this->dek, 32);
    }

    public function dek(): string
    {
        return $this->dek;
    }

    private function ad(string $purpose): string
    {
        return 'u' . $this->userId . '|' . $purpose;
    }
}
