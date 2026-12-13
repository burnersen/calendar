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
use Calendar\Auth\Users;
use Calendar\Core\Csrf;
use Calendar\Core\I18n;
use Calendar\Core\Request;
use Calendar\Core\Response;
use Calendar\Core\Session;
use Calendar\Core\View;

/**
 * The server rendered pages around signing in. They work without
 * JavaScript; the app itself only starts once the user is signed in.
 */
final class AuthPages
{
    public function __construct(private readonly App $app, private readonly Context $ctx)
    {
    }

    private function https(Request $req): bool
    {
        return $this->app->https() || $req->isHttps();
    }

    private function ip(Request $req): string
    {
        /** @var list<string> $proxies */
        $proxies = (array) $this->app->config->get('trusted_proxies', []);
        return $req->ip($proxies);
    }

    /** @param array<string, mixed> $vars */
    private function page(string $view, array $vars = [], int $status = 200): Response
    {
        $vars += [
            'csrf' => Csrf::token(),
            'registrationOpen' => $this->app->settings()->bool('registration_open'),
        ];
        return Response::html(View::render($view, $vars), $status);
    }

    private function badCsrf(Request $req): bool
    {
        return !Csrf::check($req) || !Csrf::sameOrigin($req);
    }

    private function waitText(int $seconds): string
    {
        return I18n::t('auth.blocked', (int) ceil($seconds / 60));
    }

    public function login(Request $req): Response
    {
        if ($this->ctx->signedIn()) {
            return Response::redirect(View::url(''));
        }
        if ($req->method !== 'POST') {
            return $this->page('login', ['error' => '', 'username' => '']);
        }
        if ($this->badCsrf($req)) {
            return $this->page('login', ['error' => I18n::t('error.csrf'), 'username' => ''], 400);
        }
        $name = $req->post('username');
        $r = $this->app->auth()->login($name, $req->post('password'), $this->ip($req));
        $error = match ($r['status']) {
            'blocked' => $this->waitText((int) ($r['wait'] ?? 900)),
            'pending' => I18n::t('auth.pending'),
            'locked' => I18n::t('auth.locked'),
            'fail' => I18n::t('auth.failed'),
            default => '',
        };
        if ($error !== '') {
            return $this->page('login', ['error' => $error, 'username' => $name], $r['status'] === 'blocked' ? 429 : 200);
        }
        $uid = (int) $r['user_id'];
        $dek = (string) $r['dek'];
        $remember = $req->post('remember') === '1';
        if ($r['status'] === 'totp') {
            Session::regenerate();
            Session::set('_pending_uid', $uid);
            Session::set('_pending_remember', $remember);
            Session::set('_pending_at', time());
            KeyRing::store($dek, $uid, $this->https($req));
            return Response::redirect(View::url('login/2fa'));
        }
        return $this->finish($req, $uid, $dek, $remember);
    }

    /** Last step of every sign in: session, optional remember cookie, then where to go. */
    private function finish(Request $req, int $uid, string $dek, bool $remember): Response
    {
        $https = $this->https($req);
        Context::establish($uid, $dek, $https);
        $days = $this->app->config->int('session.remember_days', 30);
        if ($remember && $days > 0) {
            Context::setRememberCookie($this->app->remember()->issue($uid, $dek, $days), $days, $https);
        }
        $code = $this->app->auth()->afterLogin($uid, $dek);
        if ($code !== null) {
            Session::set('_show_recovery', $code);
            return Response::redirect(View::url('recovery-code'));
        }
        $user = $this->app->users()->byId($uid);
        if ($user !== null && Users::hasFlag($user, 'must_change_pw')) {
            return Response::redirect(View::url('change-password'));
        }
        return Response::redirect(View::url(''));
    }

    public function totp(Request $req): Response
    {
        $uid = (int) Session::get('_pending_uid', 0);
        $dek = $uid > 0 ? KeyRing::load($req->cookie(KeyRing::COOKIE), $uid) : null;
        if ($uid === 0 || $dek === null || time() - (int) Session::get('_pending_at', 0) > 600) {
            Session::forget('_pending_uid');
            return Response::redirect(View::url('login'));
        }
        if ($req->method !== 'POST') {
            return $this->page('totp', ['error' => '']);
        }
        if ($this->badCsrf($req)) {
            return $this->page('totp', ['error' => I18n::t('error.csrf')], 400);
        }
        $r = $this->app->auth()->verifyTotp($uid, $dek, $req->post('code'), $this->ip($req));
        if (!$r['ok']) {
            $msg = isset($r['wait']) ? $this->waitText((int) $r['wait']) : I18n::t('auth.totp_wrong');
            return $this->page('totp', ['error' => $msg], isset($r['wait']) ? 429 : 200);
        }
        $remember = (bool) Session::get('_pending_remember', false);
        Session::forget('_pending_remember');
        return $this->finish($req, $uid, $dek, $remember);
    }

    public function register(Request $req): Response
    {
        if ($this->ctx->signedIn()) {
            return Response::redirect(View::url(''));
        }
        if (!$this->app->settings()->bool('registration_open')) {
            return $this->page('message', ['title' => I18n::t('register.title'), 'message' => I18n::t('register.closed')]);
        }
        if ($req->method !== 'POST') {
            return $this->page('register', ['error' => '', 'username' => '']);
        }
        if ($this->badCsrf($req)) {
            return $this->page('register', ['error' => I18n::t('error.csrf'), 'username' => ''], 400);
        }
        $name = $req->post('username');
        if ($req->post('password') !== $req->post('password2')) {
            return $this->page('register', ['error' => I18n::t('pw.mismatch'), 'username' => $name]);
        }
        $r = $this->app->auth()->register($name, $req->post('password'), $this->ip($req));
        if (!$r['ok']) {
            $err = ($r['error'] ?? '') === 'auth.blocked' ? $this->waitText((int) ($r['wait'] ?? 900)) : I18n::t((string) ($r['error'] ?? 'error.server'));
            return $this->page('register', ['error' => $err, 'username' => $name]);
        }
        return $this->page('recovery', [
            'code' => (string) $r['recovery'],
            'intro' => I18n::t($r['status'] === Users::STATUS_PENDING ? 'register.done_pending' : 'register.done_active'),
            'next' => View::url('login'),
        ]);
    }

    public function recover(Request $req): Response
    {
        if ($req->method !== 'POST') {
            return $this->page('recover', ['error' => '', 'username' => '']);
        }
        if ($this->badCsrf($req)) {
            return $this->page('recover', ['error' => I18n::t('error.csrf'), 'username' => ''], 400);
        }
        $name = $req->post('username');
        if ($req->post('password') !== $req->post('password2')) {
            return $this->page('recover', ['error' => I18n::t('pw.mismatch'), 'username' => $name]);
        }
        $r = $this->app->auth()->recover($name, $req->post('code'), $req->post('password'), $this->ip($req));
        if (!$r['ok']) {
            $err = ($r['error'] ?? '') === 'auth.blocked' ? $this->waitText((int) ($r['wait'] ?? 900)) : I18n::t((string) ($r['error'] ?? 'recover.failed'));
            return $this->page('recover', ['error' => $err, 'username' => $name]);
        }
        return $this->page('recovery', [
            'code' => (string) $r['recovery'],
            'intro' => I18n::t('recover.done'),
            'next' => View::url('login'),
        ]);
    }

    public function recoveryCode(Request $req): Response
    {
        $code = Session::get('_show_recovery');
        Session::forget('_show_recovery');
        if (!is_string($code) || !$this->ctx->signedIn()) {
            return Response::redirect(View::url(''));
        }
        $user = $this->ctx->user ?? [];
        $next = Users::hasFlag($user, 'must_change_pw') ? View::url('change-password') : View::url('');
        return $this->page('recovery', ['code' => $code, 'intro' => I18n::t('recovery.new_after_reset'), 'next' => $next]);
    }

    public function changePassword(Request $req): Response
    {
        if (!$this->ctx->signedIn()) {
            return Response::redirect(View::url('login'));
        }
        if ($req->method !== 'POST') {
            return $this->page('change_password', ['error' => '']);
        }
        if ($this->badCsrf($req)) {
            return $this->page('change_password', ['error' => I18n::t('error.csrf')], 400);
        }
        if ($req->post('password') !== $req->post('password2')) {
            return $this->page('change_password', ['error' => I18n::t('pw.mismatch')]);
        }
        $err = $this->app->auth()->changePassword($this->ctx->userId(), $req->post('old'), $req->post('password'));
        if ($err !== null) {
            return $this->page('change_password', ['error' => I18n::t($err)]);
        }
        return Response::redirect(View::url(''));
    }

    public function logout(Request $req): Response
    {
        if ($req->method === 'POST' && !$this->badCsrf($req)) {
            Context::signOut($this->app, $req, $this->https($req));
            // Tells the installed app to wipe its offline copy and caches.
            return new Response('', 303, ['Location' => View::url('login?bye=1'), 'Clear-Site-Data' => '"cache", "storage"', 'Cache-Control' => 'no-store']);
        }
        return Response::redirect(View::url(''));
    }

    public function language(Request $req): Response
    {
        $l = $req->query('l');
        if (isset(I18n::LANGUAGES[$l]) && PHP_SAPI !== 'cli') {
            setcookie('cal_lang', $l, ['expires' => time() + 365 * 86400, 'path' => '/', 'secure' => $this->https($req), 'httponly' => true, 'samesite' => 'Lax']);
        }
        $back = $req->query('back');
        $back = preg_match('~^/[a-z0-9/_-]*$~i', $back) && !str_starts_with($back, '//') ? $back : '/login';
        return Response::redirect(View::url(ltrim($back, '/')));
    }
}
