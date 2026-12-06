<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Auth;

use Calendar\Admin\Settings;
use Calendar\Crypto\KeyManager;
use Calendar\Crypto\Vault;

/**
 * Accounts of this app: registration, sign in, two factor, recovery,
 * password change, admin reset and deletion. Pure logic without HTTP; the
 * page controllers turn results into pages and cookies.
 *
 * Every failure that could tell an attacker something answers the same
 * way ("name or password wrong") and takes the same time.
 */
final class AuthService
{
    /** @var \Closure(int): void */
    private \Closure $sleep;

    public function __construct(
        private readonly Users $users,
        private readonly KeyManager $keys,
        private readonly Throttle $throttle,
        private readonly Settings $settings,
        ?\Closure $sleep = null,
    ) {
        $this->sleep = $sleep ?? static function (int $ms): void {
            usleep($ms * 1000);
        };
    }

    /** @return array<string, string> */
    private function tkeys(string $ip, ?string $name): array
    {
        return Throttle::keys($ip, $name, $this->keys->serverKey());
    }

    /**
     * Creates a user. The very first user becomes an active admin; later
     * users wait for the admin's approval.
     *
     * @return array{ok:bool, error?:string, user_id?:int, recovery?:string, status?:string, wait?:int}
     */
    public function register(string $username, string $password, string $ip, bool $viaInstaller = false): array
    {
        $name = Users::normalizeName($username);
        $tk = $this->tkeys($ip, null);
        if (!$viaInstaller) {
            if (!$this->settings->bool('registration_open') && $this->users->count() > 0) {
                return ['ok' => false, 'error' => 'register.closed'];
            }
            $wait = $this->throttle->wait('register', $tk);
            if ($wait > 0) {
                return ['ok' => false, 'error' => 'auth.blocked', 'wait' => $wait];
            }
        }
        if (!Users::validName($name)) {
            return ['ok' => false, 'error' => 'register.bad_name'];
        }
        $pwError = PasswordPolicy::check($password, $name);
        if ($pwError !== null) {
            return ['ok' => false, 'error' => $pwError];
        }
        if ($this->users->byName($name) !== null) {
            // Counted as a failure, so nobody can test thousands of names for free.
            if (!$viaInstaller) {
                ($this->sleep)($this->throttle->fail('register', $tk));
            }
            return ['ok' => false, 'error' => 'register.taken'];
        }
        $first = $this->users->count() === 0;
        $dek = KeyManager::newKey();
        $recovery = RecoveryCode::generate();
        $kdfSalt = KeyManager::newSalt();
        $rcSalt = KeyManager::newSalt();
        $status = $first ? Users::STATUS_ACTIVE : Users::STATUS_PENDING;
        $id = $this->users->create([
            'username' => $name,
            'pass_hash' => PasswordPolicy::hash($password),
            'role' => $first ? 'admin' : 'user',
            'status' => $status,
            'created_at' => time(),
            'approved_at' => $first ? time() : null,
            'kdf_salt' => $kdfSalt,
            'dek_pw' => 'pending',
            'rc_salt' => $rcSalt,
            'flags' => '',
        ]);
        // The wrap is bound to the user id, which exists only after the insert.
        $this->users->update($id, [
            'dek_pw' => $this->keys->wrapDek($dek, $this->keys->deriveKek($password, $kdfSalt), $id, 'pw'),
            'dek_rc' => $this->keys->wrapDek($dek, $this->keys->deriveKek(RecoveryCode::normalize($recovery), $rcSalt), $id, 'rc'),
        ]);
        sodium_memzero($dek);
        if (!$viaInstaller) {
            // Each registration counts a little, so nobody can fill the database with accounts.
            $this->throttle->fail('register', ['ip' => $ip]);
        }
        return ['ok' => true, 'user_id' => $id, 'recovery' => $recovery, 'status' => $status];
    }

    /**
     * First step of sign in. Result status:
     *   ok      signed in (dek and user_id set)
     *   totp    password right, a two factor code is needed (dek and user_id set)
     *   fail    name or password wrong (same answer for both)
     *   blocked too many failures, wait seconds
     *   pending account waits for approval
     *   locked  account locked by the admin
     *
     * @return array{status:string, user_id?:int, dek?:string, wait?:int}
     */
    public function login(string $username, string $password, string $ip): array
    {
        $name = Users::normalizeName($username);
        $tk = $this->tkeys($ip, $name);
        $wait = $this->throttle->wait('login', $tk);
        if ($wait > 0) {
            return ['status' => 'blocked', 'wait' => $wait];
        }
        $user = Users::validName($name) ? $this->users->byName($name) : null;
        $hash = $user !== null ? (string) $user['pass_hash'] : PasswordPolicy::dummyHash();
        $okPw = password_verify(mb_substr($password, 0, 1024), $hash);
        if ($user === null || !$okPw) {
            ($this->sleep)($this->throttle->fail('login', $tk));
            return ['status' => 'fail'];
        }
        $uid = (int) $user['id'];
        $dek = $this->keys->unwrapDek((string) $user['dek_pw'], $this->keys->deriveKek($password, (string) $user['kdf_salt']), $uid, 'pw');
        if ($dek === null) {
            // The hash matched but the key does not open: secret.key was replaced. Treat like a failure.
            ($this->sleep)($this->throttle->fail('login', $tk));
            return ['status' => 'fail'];
        }
        $this->throttle->success('login', $tk);
        if ($user['status'] === Users::STATUS_PENDING) {
            return ['status' => 'pending'];
        }
        if ($user['status'] !== Users::STATUS_ACTIVE) {
            return ['status' => 'locked'];
        }
        if (password_needs_rehash($hash, defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT)) {
            $this->users->update($uid, ['pass_hash' => PasswordPolicy::hash($password)]);
        }
        if (($user['totp_enc'] ?? null) !== null && $user['totp_enc'] !== '') {
            return ['status' => 'totp', 'user_id' => $uid, 'dek' => $dek];
        }
        return ['status' => 'ok', 'user_id' => $uid, 'dek' => $dek];
    }

    /** @return array{ok:bool, wait?:int} */
    public function verifyTotp(int $uid, string $dek, string $code, string $ip): array
    {
        $user = $this->users->byId($uid);
        if ($user === null) {
            return ['ok' => false];
        }
        $tk = $this->tkeys($ip, (string) $user['username']);
        $wait = $this->throttle->wait('totp', $tk);
        if ($wait > 0) {
            return ['ok' => false, 'wait' => $wait];
        }
        $secret = (new Vault($dek, $uid))->decrypt((string) $user['totp_enc'], 'totp');
        $step = $secret !== null ? Totp::verify($secret, $code, (int) $user['totp_last']) : 0;
        if ($step === 0) {
            ($this->sleep)($this->throttle->fail('totp', $tk));
            return ['ok' => false];
        }
        $this->users->update($uid, ['totp_last' => $step]);
        $this->throttle->success('totp', $tk);
        return ['ok' => true];
    }

    /** Called once the user is fully signed in. Returns a new recovery code when one must be shown. */
    public function afterLogin(int $uid, string $dek): ?string
    {
        $user = $this->users->byId($uid);
        $fields = ['last_login_at' => time()];
        $code = null;
        if ($user !== null && Users::hasFlag($user, 'new_recovery')) {
            $code = $this->rewrapRecovery($uid, $dek);
            $fields['flags'] = Users::withFlag($user, 'new_recovery', false);
        }
        $this->users->update($uid, $fields);
        return $code;
    }

    private function rewrapRecovery(int $uid, string $dek): string
    {
        $code = RecoveryCode::generate();
        $salt = KeyManager::newSalt();
        $this->users->update($uid, [
            'rc_salt' => $salt,
            'dek_rc' => $this->keys->wrapDek($dek, $this->keys->deriveKek(RecoveryCode::normalize($code), $salt), $uid, 'rc'),
        ]);
        return $code;
    }

    /** A fresh recovery code for a signed in user (the old one stops working). */
    public function newRecoveryCode(int $uid, string $dek): string
    {
        return $this->rewrapRecovery($uid, $dek);
    }

    /**
     * Forgotten password: the recovery code opens the data key, then the
     * key is wrapped with the new password. A new recovery code is made.
     *
     * @return array{ok:bool, error?:string, recovery?:string, wait?:int}
     */
    public function recover(string $username, string $code, string $newPassword, string $ip): array
    {
        $name = Users::normalizeName($username);
        $tk = $this->tkeys($ip, $name);
        $wait = $this->throttle->wait('recovery', $tk);
        if ($wait > 0) {
            return ['ok' => false, 'error' => 'auth.blocked', 'wait' => $wait];
        }
        $pwError = PasswordPolicy::check($newPassword, $name);
        if ($pwError !== null) {
            return ['ok' => false, 'error' => $pwError];
        }
        $user = Users::validName($name) ? $this->users->byName($name) : null;
        $dek = null;
        if ($user !== null && $user['dek_rc'] !== null && $user['rc_salt'] !== null) {
            $kek = $this->keys->deriveKek(RecoveryCode::normalize($code), (string) $user['rc_salt']);
            $dek = $this->keys->unwrapDek((string) $user['dek_rc'], $kek, (int) $user['id'], 'rc');
        } else {
            // Same work as a real check, so the answer time tells nothing.
            $this->keys->deriveKek(RecoveryCode::normalize($code), KeyManager::newSalt());
        }
        if ($user === null || $dek === null) {
            ($this->sleep)($this->throttle->fail('recovery', $tk));
            return ['ok' => false, 'error' => 'recover.failed'];
        }
        $this->throttle->success('recovery', $tk);
        $uid = (int) $user['id'];
        $this->setPassword($uid, $dek, $newPassword);
        $newCode = $this->rewrapRecovery($uid, $dek);
        $this->users->update($uid, ['flags' => Users::withFlag($user, 'must_change_pw', false)]);
        return ['ok' => true, 'recovery' => $newCode];
    }

    private function setPassword(int $uid, string $dek, string $password): void
    {
        $salt = KeyManager::newSalt();
        $this->users->update($uid, [
            'pass_hash' => PasswordPolicy::hash($password),
            'kdf_salt' => $salt,
            'dek_pw' => $this->keys->wrapDek($dek, $this->keys->deriveKek($password, $salt), $uid, 'pw'),
        ]);
    }

    /** Password change: unwrap with the old one, wrap with the new one. The data stays as it is. */
    public function changePassword(int $uid, string $old, string $new): ?string
    {
        $user = $this->users->byId($uid);
        if ($user === null || !password_verify($old, (string) $user['pass_hash'])) {
            return 'pw.old_wrong';
        }
        $err = PasswordPolicy::check($new, (string) $user['username']);
        if ($err !== null) {
            return $err;
        }
        $dek = $this->keys->unwrapDek((string) $user['dek_pw'], $this->keys->deriveKek($old, (string) $user['kdf_salt']), $uid, 'pw');
        if ($dek === null) {
            return 'pw.old_wrong';
        }
        $this->setPassword($uid, $dek, $new);
        $this->users->update($uid, ['flags' => Users::withFlag($user, 'must_change_pw', false)]);
        return null;
    }

    /**
     * Admin reset. The admin cannot know the old data key, so a new one is
     * made: connected calendar accounts, settings and two factor are gone,
     * the user connects again. The user must pick a new password at the next
     * sign in and gets a new recovery code then.
     */
    public function adminReset(int $uid, string $tempPassword): ?string
    {
        $user = $this->users->byId($uid);
        if ($user === null) {
            return 'admin.no_user';
        }
        if (mb_strlen($tempPassword) < PasswordPolicy::MIN_LENGTH) {
            return 'pw.too_short';
        }
        $dek = KeyManager::newKey();
        $this->users->wipeData($uid);
        $this->setPassword($uid, $dek, $tempPassword);
        $flags = Users::withFlag($user, 'must_change_pw', true);
        $flags = Users::withFlag(['flags' => $flags], 'new_recovery', true);
        $this->users->update($uid, [
            'prefs_enc' => null,
            'totp_enc' => null,
            'totp_last' => 0,
            'dek_rc' => null,
            'flags' => $flags,
        ]);
        sodium_memzero($dek);
        return null;
    }

    public function checkPassword(int $uid, string $password): bool
    {
        $user = $this->users->byId($uid);
        return $user !== null && password_verify($password, (string) $user['pass_hash']);
    }

    public function enableTotp(Vault $vault, string $secret, string $code): bool
    {
        $step = Totp::verify($secret, $code, 0);
        if ($step === 0) {
            return false;
        }
        $this->users->update($vault->userId, ['totp_enc' => $vault->encrypt($secret, 'totp'), 'totp_last' => $step]);
        return true;
    }

    public function disableTotp(int $uid): void
    {
        $this->users->update($uid, ['totp_enc' => null, 'totp_last' => 0]);
    }
}
