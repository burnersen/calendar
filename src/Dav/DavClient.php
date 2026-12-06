<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Dav;

/**
 * The WebDAV verbs CalDAV and CardDAV need, for one account (one set of
 * credentials). Turns HTTP status codes into DavException reasons, so the
 * layers above only deal with "what went wrong", not with numbers.
 */
final class DavClient
{
    /** @var (\Closure(): Auth)|null */
    private ?\Closure $refreshAuth = null;

    /** Where the last request really ended up (after redirects), to resolve relative hrefs. */
    private string $lastUrl = '';

    public function __construct(private readonly HttpClient $http, private Auth $auth)
    {
    }

    /** For OAuth: called once on a 401 to get a fresh token, then the request is repeated. */
    public function onUnauthorized(\Closure $refresh): void
    {
        $this->refreshAuth = $refresh;
    }

    /** @param array<string, string> $headers */
    public function send(string $method, string $url, array $headers = [], string $body = ''): HttpResponse
    {
        $resp = $this->http->request($method, $url, $headers, $body, $this->auth);
        if ($resp->status === 401 && $this->refreshAuth !== null) {
            $this->auth = ($this->refreshAuth)();
            $this->refreshAuth = null;
            $resp = $this->http->request($method, $url, $headers, $body, $this->auth);
        }
        $this->lastUrl = $resp->url !== '' ? $resp->url : $url;
        return $resp;
    }

    public function lastUrl(): string
    {
        return $this->lastUrl;
    }

    /** @return list<DavResource> */
    public function propfind(string $url, string $props, int $depth = 0): array
    {
        $body = '<?xml version="1.0" encoding="utf-8"?>'
            . '<d:propfind xmlns:d="DAV:" xmlns:c="' . MultiStatus::CALDAV . '" xmlns:card="' . MultiStatus::CARDDAV . '"'
            . ' xmlns:cs="' . MultiStatus::CS . '" xmlns:ic="' . MultiStatus::APPLE . '"><d:prop>' . $props . '</d:prop></d:propfind>';
        $resp = $this->send('PROPFIND', $url, [
            'Depth' => (string) $depth,
            'Content-Type' => 'application/xml; charset=utf-8',
        ], $body);
        $this->expect($resp, [207]);
        return MultiStatus::parse($resp->body);
    }

    /** @return list<DavResource> */
    public function report(string $url, string $body, int $depth = 1): array
    {
        $resp = $this->send('REPORT', $url, [
            'Depth' => (string) $depth,
            'Content-Type' => 'application/xml; charset=utf-8',
        ], $body);
        $this->expect($resp, [207]);
        return MultiStatus::parse($resp->body);
    }

    public function get(string $url): HttpResponse
    {
        $resp = $this->send('GET', $url);
        $this->expect($resp, [200]);
        return $resp;
    }

    /**
     * Writes a resource. $etag null = must be new (If-None-Match: *),
     * otherwise only if unchanged (If-Match). Returns the new ETag or ''
     * when the server did not send one (iCloud often does not).
     */
    public function put(string $url, string $body, string $contentType, ?string $etag): string
    {
        $headers = ['Content-Type' => $contentType];
        if ($etag === null) {
            $headers['If-None-Match'] = '*';
        } elseif ($etag !== '') {
            $headers['If-Match'] = $etag;
        }
        $resp = $this->send('PUT', $url, $headers, $body);
        $this->expect($resp, [200, 201, 204]);
        return $resp->header('etag');
    }

    public function delete(string $url, ?string $etag): void
    {
        $headers = [];
        if ($etag !== null && $etag !== '') {
            $headers['If-Match'] = $etag;
        }
        $resp = $this->send('DELETE', $url, $headers);
        if ($resp->status === 404 || $resp->status === 410) {
            return; // already gone: that is what we wanted
        }
        $this->expect($resp, [200, 202, 204]);
    }

    public function mkcalendar(string $url, string $name, string $color): void
    {
        $body = '<?xml version="1.0" encoding="utf-8"?>'
            . '<c:mkcalendar xmlns:d="DAV:" xmlns:c="' . MultiStatus::CALDAV . '" xmlns:ic="' . MultiStatus::APPLE . '"><d:set><d:prop>'
            . '<d:displayname>' . MultiStatus::esc($name) . '</d:displayname>'
            . '<ic:calendar-color>' . MultiStatus::esc($color) . '</ic:calendar-color>'
            . '<c:supported-calendar-component-set><c:comp name="VEVENT"/></c:supported-calendar-component-set>'
            . '</d:prop></d:set></c:mkcalendar>';
        $resp = $this->send('MKCALENDAR', $url, ['Content-Type' => 'application/xml; charset=utf-8'], $body);
        $this->expect($resp, [201]);
    }

    /** @param list<int> $ok */
    private function expect(HttpResponse $resp, array $ok): void
    {
        if (in_array($resp->status, $ok, true)) {
            return;
        }
        $s = $resp->status;
        $reason = match (true) {
            $s === 401 => 'auth',
            $s === 403 => 'forbidden',
            $s === 404, $s === 410 => 'notfound',
            $s === 412 => 'conflict',
            $s === 409 => 'conflict',
            $s === 429 => 'ratelimit',
            $s >= 500 => 'server',
            default => 'protocol',
        };
        throw new DavException($reason, 'HTTP ' . $s, $s);
    }

    /** Turns an href from an answer into a full URL on the same server as $base. */
    public static function resolve(string $base, string $href): string
    {
        return HttpClient::absolute($base, $href);
    }
}
