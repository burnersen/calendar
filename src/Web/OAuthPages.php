<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Web;

use Calendar\App;
use Calendar\Core\I18n;
use Calendar\Core\Log;
use Calendar\Core\Request;
use Calendar\Core\Response;
use Calendar\Core\Session;
use Calendar\Core\View;
use Calendar\Dav\DavException;
use Calendar\OAuth\Pkce;

/**
 * "Connect with Google": the redirect to Google and the way back.
 * state and the PKCE verifier stay in the server session; the callback
 * only accepts the state it handed out, once, within ten minutes.
 */
final class OAuthPages
{
    public function __construct(private readonly App $app, private readonly Context $ctx)
    {
    }

    public function start(Request $req): Response
    {
        if (!$this->ctx->signedIn()) {
            return Response::redirect(View::url('login'));
        }
        $oauth = UserServices::googleOAuth($this->app);
        if ($oauth === null) {
            return Response::redirect(View::url('#accounts'));
        }
        $state = Pkce::state();
        $verifier = Pkce::verifier();
        Session::set('_oauth', [
            'state' => $state,
            'verifier' => $verifier,
            'at' => time(),
            'label' => mb_substr($req->query('label'), 0, 80),
            'account' => (int) $req->query('account'),
        ]);
        return Response::redirect($oauth->authorizeUrl($state, $verifier));
    }

    public function callback(Request $req): Response
    {
        $o = Session::get('_oauth');
        Session::forget('_oauth');
        if (!$this->ctx->signedIn()) {
            return Response::redirect(View::url('login'));
        }
        if (!is_array($o) || !hash_equals((string) ($o['state'] ?? ''), $req->query('state')) || time() - (int) ($o['at'] ?? 0) > 600) {
            return $this->back('oauth_state');
        }
        if ($req->query('error') !== '') {
            return $this->back('oauth_denied');
        }
        $oauth = UserServices::googleOAuth($this->app);
        if ($oauth === null) {
            return $this->back('oauth_config');
        }
        try {
            $tokens = $oauth->exchange($req->query('code'), (string) $o['verifier']);
            if (!str_contains($tokens['scope'], 'calendar')) {
                return $this->back('oauth_scope');
            }
            $svc = new UserServices($this->app, $this->ctx->vault());
            $account = $svc->providers()->get('google')->connect([
                'access_token' => $tokens['access_token'],
                'refresh_token' => $tokens['refresh_token'],
                'expires_at' => (string) $tokens['expires_at'],
                'label' => (string) ($o['label'] ?? ''),
            ]);
            $existing = (int) ($o['account'] ?? 0);
            if ($existing > 0 && $svc->accounts()->get($existing) !== null) {
                $old = $svc->accounts()->get($existing) ?? [];
                $account['id'] = $existing;
                $account['key'] = $old['key'] ?? null;
                $account['label'] = $old['label'] ?? $account['label'];
            }
            $svc->accounts()->save($account);
        } catch (DavException $e) {
            Log::warn('google connect failed', ['reason' => $e->reason, 'status' => $e->status]);
            return $this->back('dav_' . $e->reason);
        }
        return Response::redirect(View::url('#accounts?connected=google'));
    }

    private function back(string $error): Response
    {
        return Response::redirect(View::url('#accounts?error=' . rawurlencode($error)));
    }
}
