<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Dav;

/**
 * The real network: cURL with TLS checks always on, no automatic redirects,
 * the connection pinned to the address UrlGuard checked (CURLOPT_RESOLVE),
 * and a size limit so a hostile server cannot fill the memory.
 */
final class CurlTransport implements Transport
{
    private const MAX_BODY = 20_000_000;

    public function __construct(private readonly int $timeout = 20)
    {
    }

    public function send(string $method, string $url, array $headers, string $body, array $options = []): HttpResponse
    {
        $ch = curl_init($url);
        if ($ch === false) {
            throw new DavException('network');
        }
        $h = [];
        foreach ($headers as $k => $v) {
            $h[] = $k . ': ' . $v;
        }
        $h[] = 'Expect:'; // no "100 continue" round trip
        $respHeaders = [];
        $respBody = '';
        $opts = [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $h,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_CONNECTTIMEOUT => min(10, $this->timeout),
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_ENCODING => '',
            CURLOPT_USERAGENT => 'Calendar/' . \Calendar\Core\Version::VERSION . ' (+https://github.com/burnersen/calendar)',
            CURLOPT_PROTOCOLS => str_starts_with(strtolower($url), 'http://') ? CURLPROTO_HTTP : CURLPROTO_HTTPS, // http only reaches here for an admin listed internal server
            CURLOPT_HEADERFUNCTION => static function ($c, string $line) use (&$respHeaders): int {
                $p = strpos($line, ':');
                if ($p !== false) {
                    $respHeaders[strtolower(trim(substr($line, 0, $p)))] = trim(substr($line, $p + 1));
                } elseif (str_starts_with($line, 'HTTP/')) {
                    $respHeaders = []; // a new response (after 100 continue) starts fresh
                }
                return strlen($line);
            },
            CURLOPT_WRITEFUNCTION => static function ($c, string $data) use (&$respBody): int {
                $respBody .= $data;
                return strlen($respBody) > self::MAX_BODY ? 0 : strlen($data);
            },
        ];
        if (defined('CURLOPT_REDIR_PROTOCOLS')) {
            $opts[CURLOPT_REDIR_PROTOCOLS] = CURLPROTO_HTTPS;
        }
        if ($body !== '' || in_array($method, ['PUT', 'POST', 'PROPFIND', 'REPORT', 'MKCALENDAR', 'PROPPATCH'], true)) {
            $opts[CURLOPT_POSTFIELDS] = $body;
        }
        if (isset($options['resolve_ip'])) {
            $host = (string) parse_url($url, PHP_URL_HOST);
            $port = (int) (parse_url($url, PHP_URL_PORT) ?: (str_starts_with(strtolower($url), 'http://') ? 80 : 443));
            $ip = $options['resolve_ip'];
            $opts[CURLOPT_RESOLVE] = [trim($host, '[]') . ':' . $port . ':' . (str_contains($ip, ':') ? '[' . $ip . ']' : $ip)];
        }
        if (isset($options['auth'])) {
            $a = $options['auth'];
            $opts[CURLOPT_USERPWD] = $a['user'] . ':' . $a['pass'];
            $opts[CURLOPT_HTTPAUTH] = $a['type'] === 'digest' ? CURLAUTH_DIGEST : ($a['type'] === 'any' ? CURLAUTH_BASIC | CURLAUTH_DIGEST : CURLAUTH_BASIC);
        }
        curl_setopt_array($ch, $opts);
        $ok = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $errno = curl_errno($ch);
        if ($ok === false && $status === 0) {
            throw new DavException($errno === CURLE_OPERATION_TIMEDOUT ? 'network' : 'network', 'curl error ' . $errno);
        }
        return new HttpResponse($status, $respHeaders, $respBody, $url);
    }
}
