<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Api;

use Calendar\Core\Csrf;
use Calendar\Core\I18n;
use Calendar\Core\Request;
use Calendar\Core\Response;
use Calendar\Core\Version;

final class SessionApi extends Handler
{
    /** The text table for the browser, same source as the server pages. */
    public function i18n(Request $req): Response
    {
        $lang = $req->query('lang');
        $lang = isset(I18n::LANGUAGES[$lang]) ? $lang : I18n::language();
        $table = I18n::table(I18n::FALLBACK);
        if ($lang !== I18n::FALLBACK) {
            $table = array_merge($table, I18n::table($lang));
        }
        $r = Response::json(['ok' => true, 'lang' => $lang, 'strings' => $table]);
        $r->headers['Cache-Control'] = 'private, max-age=3600';
        return $r;
    }

    public function ping(Request $req): Response
    {
        return Response::json(['ok' => true, 'signedIn' => $this->ctx->signedIn(), 'version' => Version::VERSION]);
    }

    /**
     * What the app needs after start. clientKey encrypts the offline copy in
     * the browser (IndexedDB); it is derived from the user's key, so it is
     * the same on every device and useless without signing in.
     */
    public function session(Request $req): Response
    {
        $vault = $this->ctx->vault();
        return Response::json([
            'ok' => true,
            'csrf' => Csrf::token(),
            'version' => Version::VERSION,
            'user' => ['name' => (string) ($this->ctx->user['username'] ?? ''), 'admin' => $this->ctx->isAdmin()],
            'prefs' => $this->svc()->prefs()->all(),
            'clientKey' => base64_encode($vault->clientKey()),
            'userTag' => substr(hash('sha256', 'user|' . $vault->userId . '|' . bin2hex($vault->clientKey())), 0, 16),
        ]);
    }

    public function savePrefs(Request $req): Response
    {
        $in = $req->json();
        $changes = is_array($in['prefs'] ?? null) ? $in['prefs'] : [];
        $this->svc()->prefs()->update($changes);
        return Response::json(['ok' => true, 'prefs' => $this->svc()->prefs()->all()]);
    }
}
