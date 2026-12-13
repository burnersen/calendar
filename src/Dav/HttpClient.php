<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Dav;

/**
 * HTTP on top of a Transport, with the rules every outgoing request needs:
 *   - UrlGuard check and address pinning before every hop,
 *   - redirects followed by hand (at most 5), each hop checked again,
 *     credentials only sent along when the redirect stays on the same site,
 *   - retry with backoff on 5xx and 429 (Retry-After honoured up to 8 s),
 *   - an optional hook that runs before each request (per account limit).
 */
final class HttpClient
{
    private const MAX_REDIRECTS = 5;
    private const MAX_TRIES = 3;

    /** @var \Closure(int): void */
    private \Closure $sleep;

    /** @var (\Closure(): void)|null */
    private ?\Closure $beforeRequest = null;

    public function __construct(
        private readonly Transport $transport,
        private readonly UrlGuard $guard,
        ?\Closure $sleep = null,
    ) {
        $this->sleep = $sleep ?? static function (int $ms): void {
            usleep($ms * 1000);
        };
    }

    public function withBeforeRequest(\Closure $hook): self
    {
        $c = clone $this;
        $c->beforeRequest = $hook;
        return $c;
    }

    /** @param array<string, string> $headers */
    public function request(string $method, string $url, array $headers = [], string $body = '', ?Auth $auth = null): HttpResponse
    {
        $auth ??= Auth::none();
        $origHost = strtolower((string) parse_url($url, PHP_URL_HOST));
        for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
            $ip = $this->guard->check($url);
            $sendAuth = self::sameSite($origHost, strtolower((string) parse_url($url, PHP_URL_HOST))) ? $auth : Auth::none();
            $resp = $this->withRetry($method, $url, $headers, $body, $sendAuth, $ip);
            if (!$resp->isRedirect()) {
                return $resp;
            }
            $url = self::absolute($url, $resp->header('location'));
            // 303 turns any method into GET; 301/302 for PROPFIND/REPORT keep the method (DAV servers expect that).
            if ($resp->status === 303) {
                $method = 'GET';
                $body = '';
            }
        }
        throw new DavException('redirects');
    }

    /** @param array<string, string> $headers */
    private function withRetry(string $method, string $url, array $headers, string $body, Auth $auth, string $ip): HttpResponse
    {
        $opts = ['resolve_ip' => $ip];
        if (in_array($auth->type, ['basic', 'digest', 'any'], true)) {
            $type = $auth->type === 'any' ? ($auth->resolved ?? 'basic') : $auth->type;
            $opts['auth'] = ['type' => $type, 'user' => $auth->user, 'pass' => $auth->pass];
        } elseif ($auth->type === 'bearer') {
            $headers['Authorization'] = 'Bearer ' . $auth->token;
        }
        $resp = null;
        for ($try = 1; $try <= self::MAX_TRIES; $try++) {
            if ($this->beforeRequest !== null) {
                ($this->beforeRequest)();
            }
            $resp = $this->transport->send($method, $url, $headers, $body, $opts);
            if ($resp->status === 401 && $auth->type === 'any' && $auth->resolved === null) {
                // Basic was refused: if the server asks for Digest, try that once.
                $auth->resolved = 'basic';
                if (stripos($resp->header('www-authenticate'), 'digest') !== false) {
                    $auth->resolved = 'digest';
                    $opts['auth']['type'] = 'digest';
                    $resp = $this->transport->send($method, $url, $headers, $body, $opts);
                }
            } elseif ($resp->status < 400 && $auth->type === 'any') {
                $auth->resolved ??= $opts['auth']['type'] ?? null;
            }
            if ($resp->status !== 429 && $resp->status < 500) {
                return $resp;
            }
            if ($try < self::MAX_TRIES) {
                $retryAfter = $resp->header('retry-after');
                $ms = is_numeric($retryAfter) ? min(8000, (int) $retryAfter * 1000) : 500 * (2 ** ($try - 1));
                ($this->sleep)($ms);
            }
        }
        /** @var HttpResponse $resp */
        return $resp;
    }

    /**
     * Same site: identical host or the same last two labels (dav.example.org
     * and example.org). Apple and Google hand out numbered hosts below their
     * own domains (p42-caldav.icloud.com), which this keeps working.
     * Country domains with a second level for everybody (example.co.uk,
     * example.com.au) need three labels, so a.co.uk and b.co.uk differ.
     * IP addresses only match themselves.
     */
    public static function sameSite(string $a, string $b): bool
    {
        $a = rtrim($a, '.');
        $b = rtrim($b, '.');
        if ($a === $b) {
            return true;
        }
        if (filter_var(trim($a, '[]'), FILTER_VALIDATE_IP) || filter_var(trim($b, '[]'), FILTER_VALIDATE_IP)) {
            return false;
        }
        $base = static function (string $h): string {
            $parts = explode('.', $h);
            $n = count($parts);
            $take = 2;
            if ($n >= 3 && strlen($parts[$n - 1]) === 2 && in_array($parts[$n - 2], ['co', 'com', 'net', 'org', 'gov', 'edu', 'ac', 'or', 'ne', 'go', 'gv', 'priv'], true)) {
                $take = 3;
            }
            return $n > $take - 1 ? implode('.', array_slice($parts, -$take)) : '';
        };
        $ba = $base($a);
        return $ba !== '' && substr_count($ba, '.') >= 1 && $ba === $base($b);
    }

    public static function absolute(string $base, string $loc): string
    {
        $loc = trim($loc);
        if (preg_match('~^[a-z][a-z0-9+.\-]*:~i', $loc)) {
            return $loc;
        }
        $b = parse_url($base);
        $origin = ($b['scheme'] ?? 'https') . '://' . ($b['host'] ?? '') . (isset($b['port']) ? ':' . $b['port'] : '');
        if (str_starts_with($loc, '//')) {
            return ($b['scheme'] ?? 'https') . ':' . $loc;
        }
        if ($loc !== '' && $loc[0] === '/') {
            return $origin . $loc;
        }
        $path = $b['path'] ?? '/';
        $dir = substr($path, 0, (int) strrpos($path, '/') + 1);
        return $origin . ($dir !== '' ? $dir : '/') . $loc;
    }
}
