<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Tests\Unit\Crypto;

use Calendar\Crypto\KeyManager;
use Calendar\Crypto\Vault;
use PHPUnit\Framework\TestCase;

final class KeyManagerTest extends TestCase
{
    private KeyManager $km;

    protected function setUp(): void
    {
        $this->km = KeyManager::forTests(str_repeat('p', 32));
    }

    public function testPasswordAndRecoveryCodeBothOpenTheSameKey(): void
    {
        $dek = KeyManager::newKey();
        $saltPw = KeyManager::newSalt();
        $saltRc = KeyManager::newSalt();
        $byPw = $this->km->wrapDek($dek, $this->km->deriveKek('correct horse battery', $saltPw), 7, 'pw');
        $byRc = $this->km->wrapDek($dek, $this->km->deriveKek('ABCD-EFGH', $saltRc), 7, 'rc');
        self::assertSame($dek, $this->km->unwrapDek($byPw, $this->km->deriveKek('correct horse battery', $saltPw), 7, 'pw'));
        self::assertSame($dek, $this->km->unwrapDek($byRc, $this->km->deriveKek('ABCD-EFGH', $saltRc), 7, 'rc'));
    }

    public function testWrongPasswordUserOrKindFails(): void
    {
        $dek = KeyManager::newKey();
        $salt = KeyManager::newSalt();
        $kek = $this->km->deriveKek('secret one', $salt);
        $blob = $this->km->wrapDek($dek, $kek, 1, 'pw');
        self::assertNull($this->km->unwrapDek($blob, $this->km->deriveKek('secret two', $salt), 1, 'pw'));
        self::assertNull($this->km->unwrapDek($blob, $kek, 2, 'pw')); // copied to another user
        self::assertNull($this->km->unwrapDek($blob, $kek, 1, 'rc'));
    }

    public function testThePepperIsPartOfTheKey(): void
    {
        $salt = KeyManager::newSalt();
        $other = KeyManager::forTests(str_repeat('q', 32));
        self::assertNotSame($this->km->deriveKek('same', $salt), $other->deriveKek('same', $salt));
    }

    public function testDamagedBlobsAreRejected(): void
    {
        $key = KeyManager::newKey();
        $blob = KeyManager::seal('hello', $key, 'ad');
        self::assertSame('hello', KeyManager::open($blob, $key, 'ad'));
        self::assertNull(KeyManager::open($blob, $key, 'other ad'));
        self::assertNull(KeyManager::open(substr($blob, 0, -2) . 'xx', $key, 'ad'));
        self::assertNull(KeyManager::open('v1.', $key, 'ad'));
        self::assertNull(KeyManager::open('garbage', $key, 'ad'));
        self::assertNotSame($blob, KeyManager::seal('hello', $key, 'ad')); // fresh nonce every time
    }

    public function testBadInput(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new KeyManager('short');
    }

    public function testVaultBindsDataToItsPurpose(): void
    {
        $v = new Vault(KeyManager::newKey(), 3);
        $blob = $v->encryptJson(['user' => 'x', 'pass' => 'y'], 'account');
        self::assertSame(['user' => 'x', 'pass' => 'y'], $v->decryptJson($blob, 'account'));
        self::assertNull($v->decryptJson($blob, 'prefs'));
        self::assertNull((new Vault(KeyManager::newKey(), 3))->decryptJson($blob, 'account'));
        self::assertSame(64, strlen($v->keyName('ev:2026-03')));
        self::assertNotSame($v->keyName('a'), $v->keyName('b'));
        self::assertNotSame($v->dek(), $v->clientKey());
    }
}
