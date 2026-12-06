<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Crypto;

/**
 * Key handling for the whole app.
 *
 * Every user has one random data key (DEK, 32 bytes). Nothing stores it in
 * plain text. It is wrapped (encrypted) twice:
 *   - with a key derived from the login password,
 *   - with a key derived from the recovery code.
 * Both derivations use Argon2id (sodium_crypto_pwhash) with their own salt,
 * and the result is mixed with the server's pepper from data/secret.key.
 * So a copy of the database alone is useless, and so is the pepper alone.
 *
 * All wrapping and encryption uses XChaCha20-Poly1305 (AEAD) with
 * "associated data" that names the owner and purpose. A blob copied into
 * another user's row or another field does not open.
 */
final class KeyManager
{
    private const PREFIX = 'v1.';

    public function __construct(
        private readonly string $pepper,
        private readonly int $opsLimit = SODIUM_CRYPTO_PWHASH_OPSLIMIT_INTERACTIVE,
        private readonly int $memLimit = SODIUM_CRYPTO_PWHASH_MEMLIMIT_INTERACTIVE,
    ) {
        if (strlen($pepper) !== 32) {
            throw new \InvalidArgumentException('pepper must be 32 bytes');
        }
    }

    /** Fast settings for unit tests only. */
    public static function forTests(string $pepper): self
    {
        return new self($pepper, SODIUM_CRYPTO_PWHASH_OPSLIMIT_MIN, SODIUM_CRYPTO_PWHASH_MEMLIMIT_MIN);
    }

    public static function newSalt(): string
    {
        return bin2hex(random_bytes(SODIUM_CRYPTO_PWHASH_SALTBYTES));
    }

    public static function newKey(): string
    {
        return random_bytes(32);
    }

    /** Key encryption key from a secret people know (password or recovery code). */
    public function deriveKek(string $secret, string $saltHex): string
    {
        $salt = hex2bin($saltHex);
        if ($salt === false || strlen($salt) !== SODIUM_CRYPTO_PWHASH_SALTBYTES) {
            throw new \InvalidArgumentException('bad salt');
        }
        $raw = sodium_crypto_pwhash(32, $secret, $salt, $this->opsLimit, $this->memLimit, SODIUM_CRYPTO_PWHASH_ALG_ARGON2ID13);
        // The pepper is the key of a keyed hash over the Argon2id output:
        // without data/secret.key a stolen database cannot even be brute forced offline.
        $kek = sodium_crypto_generichash($raw, $this->pepper, 32);
        sodium_memzero($raw);
        return $kek;
    }

    /** Key for server wide secrets (the Google client secret), only from the pepper. */
    public function serverKey(): string
    {
        return sodium_crypto_generichash('calendar-server-settings', $this->pepper, 32);
    }

    /** Key that seals a DEK for a remember-me token. */
    public function tokenKey(string $validator): string
    {
        return sodium_crypto_generichash('calendar-remember|' . $validator, $this->pepper, 32);
    }

    public static function seal(string $plain, string $key, string $ad): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        $ct = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($plain, $ad, $nonce, $key);
        return self::PREFIX . sodium_bin2base64($nonce . $ct, SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
    }

    /** null when the blob is damaged, the key is wrong or the associated data does not match. */
    public static function open(string $blob, string $key, string $ad): ?string
    {
        if (!str_starts_with($blob, self::PREFIX)) {
            return null;
        }
        try {
            $bin = sodium_base642bin(substr($blob, strlen(self::PREFIX)), SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
        } catch (\SodiumException) {
            return null;
        }
        $n = SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES;
        if (strlen($bin) <= $n) {
            return null;
        }
        $plain = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(substr($bin, $n), $ad, substr($bin, 0, $n), $key);
        return $plain === false ? null : $plain;
    }

    public function wrapDek(string $dek, string $kek, int $userId, string $kind): string
    {
        return self::seal($dek, $kek, 'dek|' . $kind . '|u' . $userId);
    }

    public function unwrapDek(string $blob, string $kek, int $userId, string $kind): ?string
    {
        $dek = self::open($blob, $kek, 'dek|' . $kind . '|u' . $userId);
        return ($dek !== null && strlen($dek) === 32) ? $dek : null;
    }
}
