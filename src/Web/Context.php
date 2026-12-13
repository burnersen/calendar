<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Web;

use Calendar\App;
use Calendar\Auth\KeyRing;
use Calendar\Auth\RememberMe;
use Calendar\Auth\Users;
use Calendar\Core\Request;
use Calendar\Core\Session;
use Calendar\Crypto\Vault;

/**
 * Who is asking: the signed in user with an open Vault, or nobody.
 * Restores a session from the "stay signed in" cookie when needed.
 */
final class Context
{
    /** @param array<string, mixed>|null $user */
    private function __construct(public readonly ?array $user, public readonly ?Vault $vault)
    {
    }

    public static function guest(): self
    {
        return new self(null, null);
    }

    public static function resolve(App $app, Request $req): self
    {
        $https = $app->https() || $req->isHttps();
        $uid = (int) Session::get('_uid', 0);
        if ($uid > 0) {
            $dek = KeyRing::load($req->cookie(KeyRing::COOKIE), $uid);
            $user = $app->users()->byId($uid);
            if ($dek !== null && $user !== null && $user['status'] === Users::STATUS_ACTIVE) {
                return new self($user, new Vault($dek, $uid));
            }
            // Session without a working key (cookie lost, user locked): sign out cleanly.
            self::signOut($app, $req, $https);
        }
        $cookie = $req->cookie(RememberMe::COOKIE);
        if ($cookie !== '') {
            $r = $app->remember()->consume($cookie);
            if ($r === null) {
                self::clearRememberCookie($https);
                return self::guest();
            }
            [$uid, $dek, $newCookie] = $r;
            $user = $app->users()->byId($uid);
            if ($user === null || $user['status'] !== Users::STATUS_ACTIVE) {
                $app->remember()->revokeAll($uid);
                self::clearRememberCookie($https);
                return self::guest();
            }
            self::establish($uid, $dek, $https);
            if ($newCookie !== '') {
                self::setRememberCookie($newCookie, $app->config->int('session.remember_days', 30), $https);
            }
            return new self($user, new Vault($dek, $uid));
        }
        return self::guest();
    }

    /** Turns a successful sign in into a session. */
    public static function establish(int $uid, string $dek, bool $https): void
    {
        Session::regenerate();
        Session::forget('_pending_uid');
        Session::set('_uid', $uid);
        KeyRing::store($dek, $uid, $https);
    }

    public static function signOut(App $app, Request $req, bool $https): void
    {
        $cookie = $req->cookie(RememberMe::COOKIE);
        if ($cookie !== '') {
            $app->remember()->revoke($cookie);
        }
        self::clearRememberCookie($https);
        KeyRing::clear($https);
        Session::destroy();
    }

    public static function setRememberCookie(string $value, int $days, bool $https): void
    {
        if (PHP_SAPI === 'cli' || headers_sent()) {
            return;
        }
        setcookie(RememberMe::COOKIE, $value, [
            'expires' => time() + $days * 86400,
            'path' => '/',
            'secure' => $https,
            'httponly' => true,
            'samesite' => 'Strict',
        ]);
    }

    public static function clearRememberCookie(bool $https): void
    {
        if (PHP_SAPI === 'cli' || headers_sent()) {
            return;
        }
        setcookie(RememberMe::COOKIE, '', ['expires' => time() - 3600, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Strict']);
    }

    public function signedIn(): bool
    {
        return $this->user !== null && $this->vault !== null;
    }

    public function isAdmin(): bool
    {
        return $this->user !== null && $this->user['role'] === 'admin';
    }

    public function userId(): int
    {
        return (int) ($this->user['id'] ?? 0);
    }

    public function vault(): Vault
    {
        if ($this->vault === null) {
            throw new \LogicException('not signed in');
        }
        return $this->vault;
    }
}
