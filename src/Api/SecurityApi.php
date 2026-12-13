<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Api;

use Calendar\Auth\Totp;
use Calendar\Core\I18n;
use Calendar\Core\Request;
use Calendar\Core\Response;
use Calendar\Core\Session;
use Calendar\Web\Context;

/** Password, recovery code, two factor, sign out everywhere, delete own account. */
final class SecurityApi extends Handler
{
    public function status(Request $req): Response
    {
        $u = $this->ctx->user ?? [];
        return Response::json([
            'ok' => true,
            'totp' => ($u['totp_enc'] ?? null) !== null && $u['totp_enc'] !== '',
            'hasRecovery' => ($u['dek_rc'] ?? null) !== null,
        ]);
    }

    public function password(Request $req): Response
    {
        $in = $req->json();
        $err = $this->app->auth()->changePassword($this->ctx->userId(), (string) ($in['old'] ?? ''), (string) ($in['new'] ?? ''));
        if ($err !== null) {
            return Response::error($err, I18n::t($err), 400);
        }
        return Response::json(['ok' => true]);
    }

    /** A new recovery code; the old one stops working. Needs the password again. */
    public function recovery(Request $req): Response
    {
        if (!$this->app->auth()->checkPassword($this->ctx->userId(), (string) ($req->json()['password'] ?? ''))) {
            return Response::error('pw.old_wrong', I18n::t('pw.old_wrong'), 400);
        }
        $code = $this->app->auth()->newRecoveryCode($this->ctx->userId(), $this->ctx->vault()->dek());
        return Response::json(['ok' => true, 'code' => $code]);
    }

    public function totpSetup(Request $req): Response
    {
        $secret = Totp::newSecret();
        Session::set('_totp_setup', $secret);
        $uri = Totp::uri($secret, 'Kalender', (string) ($this->ctx->user['username'] ?? ''));
        return Response::json(['ok' => true, 'secret' => $secret, 'qr' => Totp::qrSvg($uri)]);
    }

    public function totpEnable(Request $req): Response
    {
        $secret = Session::get('_totp_setup');
        if (!is_string($secret)) {
            throw new \InvalidArgumentException('no setup');
        }
        if (!$this->app->auth()->enableTotp($this->ctx->vault(), $secret, (string) ($req->json()['code'] ?? ''))) {
            return Response::error('totp', I18n::t('auth.totp_wrong'), 400);
        }
        Session::forget('_totp_setup');
        return Response::json(['ok' => true]);
    }

    public function totpDisable(Request $req): Response
    {
        if (!$this->app->auth()->checkPassword($this->ctx->userId(), (string) ($req->json()['password'] ?? ''))) {
            return Response::error('pw.old_wrong', I18n::t('pw.old_wrong'), 400);
        }
        $this->app->auth()->disableTotp($this->ctx->userId());
        return Response::json(['ok' => true]);
    }

    public function signOutEverywhere(Request $req): Response
    {
        $this->app->remember()->revokeAll($this->ctx->userId());
        Context::signOut($this->app, $req, $this->app->https() || $req->isHttps());
        return Response::json(['ok' => true]);
    }

    /** Removes the user and everything the app stored. Nothing at the calendar providers is touched. */
    public function deleteAccount(Request $req): Response
    {
        $uid = $this->ctx->userId();
        if (!$this->app->auth()->checkPassword($uid, (string) ($req->json()['password'] ?? ''))) {
            return Response::error('pw.old_wrong', I18n::t('pw.old_wrong'), 400);
        }
        if ($this->ctx->isAdmin() && (int) $this->app->db()->value("SELECT COUNT(*) FROM users WHERE role = 'admin' AND status = 'active'") <= 1
            && (int) $this->app->db()->value('SELECT COUNT(*) FROM users') > 1) {
            return Response::error('last_admin', I18n::t('admin.last_admin'), 400);
        }
        $this->app->users()->delete($uid);
        Context::signOut($this->app, $req, $this->app->https() || $req->isHttps());
        return Response::json(['ok' => true]);
    }
}
