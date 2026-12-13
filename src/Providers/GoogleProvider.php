<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Providers;

use Calendar\Dav\Auth;
use Calendar\Dav\DavClient;
use Calendar\Dav\DavException;
use Calendar\OAuth\GoogleOAuth;

/**
 * Google Calendar and Contacts through CalDAV/CardDAV with OAuth 2.0.
 * The access token is renewed automatically before it runs out and once
 * more when Google answers 401. If the refresh token was revoked, the
 * account is marked and the user sees "connect again".
 */
final class GoogleProvider extends DavProvider
{
    public const CALDAV_ROOT = 'https://apidata.googleusercontent.com/caldav/v2/';
    public const CARDDAV_WELLKNOWN = 'https://www.googleapis.com/.well-known/carddav';

    public function __construct(\Closure $httpFactory, \Closure $rateHook, private readonly ?GoogleOAuth $oauth)
    {
        parent::__construct($httpFactory, $rateHook);
    }

    public function id(): string
    {
        return 'google';
    }

    public function available(): bool
    {
        return $this->oauth !== null;
    }

    protected function allowedHosts(): array
    {
        return GoogleOAuth::HOSTS;
    }

    protected function auth(array &$account): Auth
    {
        if ((int) ($account['expires_at'] ?? 0) <= time()) {
            $this->refresh($account);
        }
        return Auth::bearer((string) ($account['access_token'] ?? ''));
    }

    /** @param array<string, mixed> $account */
    private function refresh(array &$account): void
    {
        if ($this->oauth === null) {
            throw new DavException('auth', 'google not configured');
        }
        try {
            $t = $this->oauth->refresh((string) ($account['refresh_token'] ?? ''));
        } catch (DavException $e) {
            if ($e->reason === 'auth') {
                $account['status'] = 'auth_error';
                $account['_dirty'] = true;
            }
            throw $e;
        }
        $account['access_token'] = $t['access_token'];
        $account['expires_at'] = $t['expires_at'];
        $account['_dirty'] = true;
    }

    /** @param array<string, mixed> $account */
    protected function onClient(DavClient $client, array &$account): void
    {
        $client->onUnauthorized(function () use (&$account): Auth {
            $this->refresh($account);
            return Auth::bearer((string) $account['access_token']);
        });
    }

    /** @param array<string, string> $input tokens from the OAuth callback */
    public function connect(array $input): array
    {
        $account = [
            'provider' => 'google',
            'label' => trim($input['label'] ?? '') !== '' ? trim($input['label']) : 'Google',
            'access_token' => (string) ($input['access_token'] ?? ''),
            'refresh_token' => (string) ($input['refresh_token'] ?? ''),
            'expires_at' => (int) ($input['expires_at'] ?? 0),
        ];
        // The address of the primary calendar is the Google account's e-mail address;
        // with it the principal URL is known and discovery does not depend on root PROPFIND.
        $email = $this->primaryEmail($account);
        if ($email !== '') {
            $account['email'] = $email;
            $account['label'] = trim($input['label'] ?? '') !== '' ? trim($input['label']) : 'Google (' . $email . ')';
        }
        $calStart = $email !== '' ? self::CALDAV_ROOT . rawurlencode($email) . '/user' : self::CALDAV_ROOT;
        return $this->discover($account, $calStart, self::CARDDAV_WELLKNOWN);
    }

    /** @param array<string, mixed> $account */
    private function primaryEmail(array &$account): string
    {
        $http = ($this->httpFactory)(GoogleOAuth::HOSTS, []);
        try {
            $resp = $http->request('GET', 'https://www.googleapis.com/calendar/v3/calendars/primary?fields=id', ['Accept' => 'application/json'], '', $this->auth($account));
        } catch (DavException) {
            return '';
        }
        $d = json_decode($resp->body, true);
        $id = is_array($d) ? (string) ($d['id'] ?? '') : '';
        return filter_var($id, FILTER_VALIDATE_EMAIL) ? $id : '';
    }

    /** @param array<string, mixed> $account */
    public function revoke(array $account): void
    {
        if ($this->oauth !== null && ($account['refresh_token'] ?? '') !== '') {
            $this->oauth->revoke((string) $account['refresh_token']);
        }
    }
}
