<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Core;

/**
 * One random token per session. Forms send it as a hidden field, the
 * JavaScript client as the X-CSRF-Token header. Every request that changes
 * something must carry it; SameSite=Lax cookies are the second line (Lax,
 * not Strict: a link or the OAuth redirect from another site must keep the
 * session, otherwise the browser drops the cookies and the user is signed out).
 */
final class Csrf
{
    public static function token(): string
    {
        $t = Session::get('_csrf');
        if (!is_string($t) || strlen($t) < 32) {
            $t = bin2hex(random_bytes(32));
            Session::set('_csrf', $t);
        }
        return $t;
    }

    public static function check(Request $req): bool
    {
        $sent = $req->header('X-CSRF-Token');
        if ($sent === '') {
            $sent = $req->post('_csrf');
        }
        $have = Session::get('_csrf');
        return is_string($have) && $have !== '' && $sent !== '' && hash_equals($have, $sent);
    }

    /** Same origin check as a second guard for state changing requests. */
    public static function sameOrigin(Request $req): bool
    {
        $origin = $req->header('Origin');
        if ($origin === '') {
            return true; // older browsers and same origin form posts may omit it
        }
        $host = (string) parse_url($origin, PHP_URL_HOST);
        $port = parse_url($origin, PHP_URL_PORT);
        $self = $req->server('HTTP_HOST');
        $selfHost = (string) parse_url('https://' . $self, PHP_URL_HOST);
        $selfPort = parse_url('https://' . $self, PHP_URL_PORT);
        return strcasecmp($host, $selfHost) === 0 && $port === $selfPort;
    }
}
