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
use Calendar\Core\Response;
use Calendar\Core\Version;
use Calendar\Core\View;

/** The app shell: one HTML page, everything else is loaded by JavaScript through the API. */
final class AppPage
{
    public static function render(App $app, Context $ctx): Response
    {
        $svc = new UserServices($app, $ctx->vault());
        $prefs = $svc->prefs()->all();
        I18n::setLanguage((string) $prefs['lang']);
        // Only what the page needs before the API answers. The service worker
        // keeps this page for offline starts, so it holds nothing personal:
        // user, settings and the CSRF token come from /api/session.
        $boot = [
            'version' => Version::VERSION,
            'base' => View::url(''),
            'lang' => I18n::language(),
            'languages' => I18n::LANGUAGES,
        ];
        return Response::html(View::render('app', [
            'boot' => $boot,
            'theme' => (string) $prefs['theme'],
            'design' => (string) $prefs['design'],
        ]));
    }
}
