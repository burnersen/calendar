<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Api;

use Calendar\App;
use Calendar\Core\Csrf;
use Calendar\Core\I18n;
use Calendar\Core\Log;
use Calendar\Core\Request;
use Calendar\Core\Response;
use Calendar\Core\Session;
use Calendar\Dav\DavException;
use Calendar\Web\Context;
use Calendar\Web\UserServices;

/**
 * The JSON API of the app. One table maps "METHOD /path" to a handler
 * and says who may call it. Every request that changes something needs the
 * CSRF token header. Errors go out as {ok:false, error, message}; details
 * only go to the log.
 */
final class ApiRouter
{
    private const PUBLIC = 0;
    private const USER = 1;
    private const ADMIN = 2;

    /** @var array<string, array{0:class-string, 1:string, 2:int}> */
    private const ROUTES = [
        'GET /api/i18n' => [SessionApi::class, 'i18n', self::PUBLIC],
        'GET /api/ping' => [SessionApi::class, 'ping', self::PUBLIC],
        'GET /api/session' => [SessionApi::class, 'session', self::USER],
        'POST /api/prefs' => [SessionApi::class, 'savePrefs', self::USER],

        'GET /api/providers' => [AccountsApi::class, 'providers', self::USER],
        'GET /api/accounts' => [AccountsApi::class, 'list', self::USER],
        'POST /api/accounts' => [AccountsApi::class, 'connect', self::USER],
        'POST /api/accounts/delete' => [AccountsApi::class, 'delete', self::USER],
        'POST /api/accounts/rename' => [AccountsApi::class, 'rename', self::USER],
        'POST /api/accounts/refresh' => [AccountsApi::class, 'refresh', self::USER],

        'GET /api/calendars' => [EventsApi::class, 'calendars', self::USER],
        'POST /api/calendars/create' => [EventsApi::class, 'createCalendar', self::USER],
        'GET /api/events' => [EventsApi::class, 'events', self::USER],
        'POST /api/events/save' => [EventsApi::class, 'save', self::USER],
        'POST /api/events/delete' => [EventsApi::class, 'delete', self::USER],
        'POST /api/cache/reset' => [EventsApi::class, 'resetCache', self::USER],

        'GET /api/holidays' => [ExtrasApi::class, 'holidays', self::USER],
        'GET /api/birthdays' => [ExtrasApi::class, 'birthdays', self::USER],
        'GET /api/vacation' => [ExtrasApi::class, 'vacation', self::USER],
        'POST /api/vacation/entitlement' => [ExtrasApi::class, 'entitlement', self::USER],

        'POST /api/security/password' => [SecurityApi::class, 'password', self::USER],
        'POST /api/security/recovery' => [SecurityApi::class, 'recovery', self::USER],
        'POST /api/security/totp/setup' => [SecurityApi::class, 'totpSetup', self::USER],
        'POST /api/security/totp/enable' => [SecurityApi::class, 'totpEnable', self::USER],
        'POST /api/security/totp/disable' => [SecurityApi::class, 'totpDisable', self::USER],
        'GET /api/security/status' => [SecurityApi::class, 'status', self::USER],
        'POST /api/security/delete-account' => [SecurityApi::class, 'deleteAccount', self::USER],
        'POST /api/security/sign-out-everywhere' => [SecurityApi::class, 'signOutEverywhere', self::USER],

        'GET /api/admin/users' => [AdminApi::class, 'users', self::ADMIN],
        'POST /api/admin/users/action' => [AdminApi::class, 'userAction', self::ADMIN],
        'GET /api/admin/settings' => [AdminApi::class, 'settings', self::ADMIN],
        'POST /api/admin/settings' => [AdminApi::class, 'saveSettings', self::ADMIN],
        'GET /api/admin/bans' => [AdminApi::class, 'bans', self::ADMIN],
        'POST /api/admin/bans/unblock' => [AdminApi::class, 'unblock', self::ADMIN],
        'GET /api/admin/system' => [AdminApi::class, 'system', self::ADMIN],
        'GET /api/admin/update' => [AdminApi::class, 'updateCheck', self::ADMIN],
        'POST /api/admin/update' => [AdminApi::class, 'updateInstall', self::ADMIN],
    ];

    public function __construct(private readonly App $app, private readonly Context $ctx)
    {
    }

    public function handle(Request $req): Response
    {
        $route = self::ROUTES[$req->method . ' ' . rtrim($req->path, '/')] ?? null;
        if ($route === null) {
            return Response::error('not_found', I18n::t('error.not_found'), 404);
        }
        [$class, $method, $level] = $route;
        if ($level >= self::USER && !$this->ctx->signedIn()) {
            return Response::error('auth', I18n::t('error.signed_out'), 401);
        }
        if ($level === self::ADMIN && !$this->ctx->isAdmin()) {
            return Response::error('forbidden', I18n::t('error.forbidden'), 403);
        }
        if ($req->method !== 'GET' && (!Csrf::check($req) || !Csrf::sameOrigin($req))) {
            return Response::error('csrf', I18n::t('error.csrf'), 403);
        }
        $services = $this->ctx->signedIn() ? new UserServices($this->app, $this->ctx->vault()) : null;
        if ($services !== null) {
            I18n::setLanguage((string) $services->prefs()->get('lang'));
        }
        // Calendar requests can take seconds; release the session lock so they run side by side.
        // The CSRF token must be in the session before it is closed: a session
        // just restored from the "stay signed in" cookie has none yet, and a
        // token made after closing would be sent out but never stored.
        if ($this->ctx->signedIn()) {
            Csrf::token();
        }
        if (!in_array($method, ['totpSetup', 'totpEnable', 'deleteAccount', 'signOutEverywhere'], true)) {
            Session::close();
        }
        try {
            $handler = new $class($this->app, $this->ctx, $services);
            /** @var Response $resp */
            $resp = $handler->{$method}($req);
            return $resp;
        } catch (DavException $e) {
            return self::davError($e);
        } catch (\InvalidArgumentException $e) {
            return Response::error('input', I18n::t('error.input'), 400);
        } catch (\Throwable $e) {
            Log::exception($e, 'api ' . $req->path);
            return Response::error('server', I18n::t('error.server'), 500);
        }
    }

    public static function davError(DavException $e): Response
    {
        $status = match ($e->reason) {
            'auth' => 409, // not 401: that would look like "this app's session ended"
            'blocked', 'input' => 400,
            'forbidden' => 403,
            'notfound' => 404,
            'conflict' => 409,
            'ratelimit' => 429,
            default => 502,
        };
        if (!in_array($e->reason, ['input', 'conflict'], true)) {
            Log::info('dav error', ['reason' => $e->reason, 'detail' => $e->getMessage(), 'status' => $e->status]);
        }
        return Response::error('dav_' . $e->reason, I18n::t('dav.' . $e->reason), $status);
    }
}
