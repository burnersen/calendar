<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Tests\Unit\Auth;

use Calendar\Auth\PasswordPolicy;
use Calendar\Auth\RecoveryCode;
use Calendar\Auth\Totp;
use PHPUnit\Framework\TestCase;

final class AuthHelpersTest extends TestCase
{
    public function testPasswordPolicy(): void
    {
        self::assertSame('pw.too_short', PasswordPolicy::check('short'));
        self::assertSame('pw.contains_name', PasswordPolicy::check('my name is bernadette!', 'Bernadette'));
        self::assertSame('pw.too_simple', PasswordPolicy::check('aaaaaaaaaaaaaaaa'));
        self::assertSame('pw.too_common', PasswordPolicy::check('passwordpassword'));
        self::assertNull(PasswordPolicy::check('Ein langer Satz als Passwort'));
        self::assertTrue(password_verify('Ein langer Satz als Passwort', PasswordPolicy::hash('Ein langer Satz als Passwort')));
    }

    public function testRecoveryCode(): void
    {
        $code = RecoveryCode::generate();
        self::assertMatchesRegularExpression('/^([A-HJKMNP-Z2-9]{4}-){5}[A-HJKMNP-Z2-9]{4}$/', $code);
        self::assertNotSame($code, RecoveryCode::generate());
        self::assertSame('ABCDEFGH', RecoveryCode::normalize(' abcd-efgh '));
    }

    public function testTotpRfc6238Vectors(): void
    {
        $secret = '12345678901234567890';
        self::assertSame('287082', Totp::codeAt($secret, intdiv(59, 30)));
        self::assertSame('081804', Totp::codeAt($secret, intdiv(1111111109, 30)));
        self::assertSame('005924', Totp::codeAt($secret, intdiv(1234567890, 30)));
    }

    public function testTotpVerify(): void
    {
        $b32 = Totp::base32Encode('12345678901234567890');
        self::assertSame('12345678901234567890', Totp::base32Decode($b32));
        $now = 1234567890;
        $step = intdiv($now, 30);
        self::assertSame($step, Totp::verify($b32, '005 924', 0, $now));
        self::assertSame(0, Totp::verify($b32, '005924', $step, $now)); // no replay
        self::assertSame($step + 1, Totp::verify($b32, Totp::codeAt('12345678901234567890', $step + 1), 0, $now)); // clock drift
        self::assertSame(0, Totp::verify($b32, Totp::codeAt('12345678901234567890', $step + 2), 0, $now));
        self::assertSame(0, Totp::verify($b32, '12345', 0, $now));
        self::assertStringStartsWith('otpauth://totp/', Totp::uri($b32, 'Calendar', 'anna'));
        self::assertStringContainsString('<svg', Totp::qrSvg(Totp::uri($b32, 'Calendar', 'anna')));
    }
}
