<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Web;

use Calendar\Api\ApiRouter;
use Calendar\App;
use Calendar\Admin\AutoUpdate;
use Calendar\Admin\Updater;
use Calendar\Core\Config;
use Calendar\Core\Headers;
use Calendar\Core\I18n;
use Calendar\Core\Log;
use Calendar\Core\Migrations;
use Calendar\Core\Request;
use Calendar\Core\Response;
use Calendar\Core\Session;
use Calendar\Core\View;

/**
 * Runs one web request: config, headers, database migrations, session,
 * who is signed in, then the matching page or API endpoint. Errors end as
 * a plain message for the visitor and a line in the log, never as details.
 */
final class Kernel
{
    public static function run(string $root): void
    {
        $config = Config::load($root);
        Log::init($config->dataDir());
        $req = Request::fromGlobals();
        View::$base = $req->basePath;
        $https = $req->isHttps();
        Headers::send($https);
        I18n::setLanguage(I18n::negotiate($req->cookie('cal_lang'), $req->acceptLanguage()));

        set_exception_handler(static function (\Throwable $e) use ($req): void {
            Log::exception($e, 'uncaught');
            $resp = str_starts_with($req->path, '/api/')
                ? Response::error('server', I18n::t('error.server'), 500)
                : Response::html(View::render('error', ['message' => I18n::t('error.server')]), 500);
            $resp->send();
        });

        if (!$config->isInstalled()) {
            (str_starts_with($req->path, '/api/')
                ? Response::error('not_installed', 'not installed', 503)
                : Response::redirect(View::url('install.php')))->send();
            return;
        }
        $app = new App($config);
        if (Migrations::current($app->db()) < Migrations::latest()) {
            Migrations::run($app->db());
        }
        Session::start($config, $https || $app->https());
        $ctx = Context::resolve($app, $req);

        $resp = self::dispatch($app, $ctx, $req);
        $resp->send();
        if ($resp->status < 500) {
            Updater::confirmRunning($root);
        }
        self::afterResponse($app, $req);
    }

    /**
     * Work that should not keep the visitor waiting: the answer is out
     * first (PHP-FPM / LiteSpeed), then clean up and the automatic update.
     */
    private static function afterResponse(App $app, Request $req): void
    {
        $update = $req->method === 'GET' && (new AutoUpdate($app))->enabled();
        if ($update && session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        } elseif (function_exists('litespeed_finish_request')) {
            litespeed_finish_request();
        }
        self::housekeeping($app);
        if ($update) {
            (new AutoUpdate($app))->run();
        }
    }

    private static function dispatch(App $app, Context $ctx, Request $req): Response
    {
        $path = $req->path;
        if (str_starts_with($path, '/api/')) {
            return (new ApiRouter($app, $ctx))->handle($req);
        }
        if ($path === '/sw.js') {
            return ServiceWorker::response();
        }
        $auth = new AuthPages($app, $ctx);
        return match (true) {
            $path === '/' => $ctx->signedIn() ? AppPage::render($app, $ctx) : Response::redirect(View::url('login')),
            $path === '/login' => $auth->login($req),
            $path === '/login/2fa' => $auth->totp($req),
            $path === '/register' => $auth->register($req),
            $path === '/recover' => $auth->recover($req),
            $path === '/logout' => $auth->logout($req),
            $path === '/recovery-code' => $auth->recoveryCode($req),
            $path === '/change-password' => $auth->changePassword($req),
            $path === '/lang' => $auth->language($req),
            $path === '/oauth/google/start' => (new OAuthPages($app, $ctx))->start($req),
            $path === '/oauth/google/callback' => (new OAuthPages($app, $ctx))->callback($req),
            default => Response::html(View::render('error', ['message' => I18n::t('error.not_found')]), 404),
        };
    }

    /** Small clean up now and then, for hosts without cron. */
    private static function housekeeping(App $app): void
    {
        if (random_int(1, 200) !== 1) {
            return;
        }
        try {
            Maintenance::run($app);
        } catch (\Throwable $e) {
            Log::exception($e, 'housekeeping');
        }
    }
}
