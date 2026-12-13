<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\OAuth;

use Calendar\Dav\DavException;
use Calendar\Dav\HttpClient;

/**
 * Google sign in for CalDAV/CardDAV. Google allows these protocols only
 * with OAuth 2.0 (no app passwords). Authorization code flow with PKCE and
 * a random state, offline access for a refresh token, only the two scopes
 * the app needs.
 */
final class GoogleOAuth
{
    public const AUTH_URL = 'https://accounts.google.com/o/oauth2/v2/auth';
    public const TOKEN_URL = 'https://oauth2.googleapis.com/token';
    public const REVOKE_URL = 'https://oauth2.googleapis.com/revoke';
    public const SCOPES = ['https://www.googleapis.com/auth/calendar', 'https://www.googleapis.com/auth/carddav'];
    public const HOSTS = ['accounts.google.com', 'oauth2.googleapis.com', 'www.googleapis.com', 'apidata.googleusercontent.com'];

    public function __construct(
        private readonly HttpClient $http,
        private readonly string $clientId,
        private readonly string $clientSecret,
        private readonly string $redirectUri,
    ) {
    }

    public function authorizeUrl(string $state, string $verifier): string
    {
        return self::AUTH_URL . '?' . http_build_query([
            'client_id' => $this->clientId,
            'redirect_uri' => $this->redirectUri,
            'response_type' => 'code',
            'scope' => implode(' ', self::SCOPES),
            'access_type' => 'offline',
            'prompt' => 'consent', // without it Google sends a refresh token only the very first time
            'include_granted_scopes' => 'false',
            'state' => $state,
            'code_challenge' => Pkce::challenge($verifier),
            'code_challenge_method' => 'S256',
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /** @return array{access_token:string, refresh_token:string, expires_at:int, scope:string} */
    public function exchange(string $code, string $verifier): array
    {
        $d = $this->post([
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $this->redirectUri,
            'client_id' => $this->clientId,
            'client_secret' => $this->clientSecret,
            'code_verifier' => $verifier,
        ]);
        if (empty($d['access_token']) || empty($d['refresh_token'])) {
            throw new DavException('auth', 'no refresh token');
        }
        return [
            'access_token' => (string) $d['access_token'],
            'refresh_token' => (string) $d['refresh_token'],
            'expires_at' => time() + (int) ($d['expires_in'] ?? 3600) - 60,
            'scope' => (string) ($d['scope'] ?? ''),
        ];
    }

    /** @return array{access_token:string, expires_at:int} */
    public function refresh(string $refreshToken): array
    {
        $d = $this->post([
            'grant_type' => 'refresh_token',
            'refresh_token' => $refreshToken,
            'client_id' => $this->clientId,
            'client_secret' => $this->clientSecret,
        ]);
        if (empty($d['access_token'])) {
            throw new DavException('auth', 'refresh failed');
        }
        return ['access_token' => (string) $d['access_token'], 'expires_at' => time() + (int) ($d['expires_in'] ?? 3600) - 60];
    }

    public function revoke(string $token): void
    {
        try {
            $this->http->request('POST', self::REVOKE_URL, ['Content-Type' => 'application/x-www-form-urlencoded'], http_build_query(['token' => $token]));
        } catch (DavException) {
            // Revoking is a courtesy; the account is removed here either way.
        }
    }

    /**
     * @param array<string, string> $form
     * @return array<string, mixed>
     */
    private function post(array $form): array
    {
        $resp = $this->http->request('POST', self::TOKEN_URL, [
            'Content-Type' => 'application/x-www-form-urlencoded',
            'Accept' => 'application/json',
        ], http_build_query($form));
        $d = json_decode($resp->body, true);
        if (!is_array($d)) {
            throw new DavException('protocol', 'token answer not JSON');
        }
        if (!$resp->ok()) {
            // invalid_grant = the user revoked access or the refresh token expired (app still in "testing").
            $err = (string) ($d['error'] ?? '');
            throw new DavException('auth', $err !== '' ? $err : 'HTTP ' . $resp->status, $resp->status);
        }
        return $d;
    }
}
