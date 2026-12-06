<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Core;

/** What came in: method, path below the app's base, parameters, client address. */
final class Request
{
    /** @var array<string, mixed>|null */
    private ?array $json = null;

    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $post
     * @param array<string, mixed> $server
     * @param array<string, string> $cookies
     */
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly string $basePath,
        private readonly array $query,
        private readonly array $post,
        private readonly array $server,
        private readonly array $cookies,
        private readonly string $body = '',
    ) {
    }

    /** @param list<string> $trustedProxies */
    public static function fromGlobals(): self
    {
        $script = (string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php');
        $base = rtrim(str_replace('\\', '/', dirname($script)), '/');
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $path = (string) parse_url($uri, PHP_URL_PATH);
        if ($base !== '' && str_starts_with($path, $base)) {
            $path = substr($path, strlen($base));
        }
        if ($path === '' || $path === '/index.php') {
            $path = '/';
        }
        /** @var array<string, string> $cookies */
        $cookies = array_filter($_COOKIE, 'is_string');
        $body = '';
        $ctype = (string) ($_SERVER['CONTENT_TYPE'] ?? '');
        if (str_contains($ctype, 'application/json')) {
            $body = (string) file_get_contents('php://input', false, null, 0, 2_000_000);
        }
        return new self(
            strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')),
            '/' . ltrim($path, '/'),
            $base,
            $_GET,
            $_POST,
            $_SERVER,
            $cookies,
            $body
        );
    }

    public function query(string $key, string $default = ''): string
    {
        $v = $this->query[$key] ?? $default;
        return is_string($v) ? $v : $default;
    }

    public function post(string $key, string $default = ''): string
    {
        $v = $this->post[$key] ?? $default;
        return is_string($v) ? $v : $default;
    }

    /** @return array<string, mixed> */
    public function json(): array
    {
        if ($this->json === null) {
            $d = $this->body !== '' ? json_decode($this->body, true) : null;
            $this->json = is_array($d) ? $d : [];
        }
        return $this->json;
    }

    public function header(string $name): string
    {
        $key = 'HTTP_' . strtoupper(str_replace('-', '_', $name));
        $v = $this->server[$key] ?? '';
        return is_string($v) ? $v : '';
    }

    public function cookie(string $name): string
    {
        return $this->cookies[$name] ?? '';
    }

    public function server(string $name): string
    {
        $v = $this->server[$name] ?? '';
        return is_scalar($v) ? (string) $v : '';
    }

    public function isHttps(): bool
    {
        $https = strtolower($this->server('HTTPS'));
        return ($https !== '' && $https !== 'off') || $this->server('SERVER_PORT') === '443'
            || strtolower($this->server('HTTP_X_FORWARDED_PROTO')) === 'https';
    }

    /**
     * The visitor's address. X-Forwarded-For is only believed when the
     * direct peer is a proxy the admin listed; otherwise anyone could fake
     * an address and dodge the brake.
     *
     * @param list<string> $trustedProxies
     */
    public function ip(array $trustedProxies = []): string
    {
        $remote = $this->server('REMOTE_ADDR');
        if ($trustedProxies !== [] && in_array($remote, $trustedProxies, true)) {
            $fwd = array_map('trim', explode(',', $this->server('HTTP_X_FORWARDED_FOR')));
            for ($i = count($fwd) - 1; $i >= 0; $i--) {
                if (filter_var($fwd[$i], FILTER_VALIDATE_IP) && !in_array($fwd[$i], $trustedProxies, true)) {
                    return $fwd[$i];
                }
            }
        }
        return filter_var($remote, FILTER_VALIDATE_IP) ? $remote : '0.0.0.0';
    }

    public function userAgent(): string
    {
        return substr($this->server('HTTP_USER_AGENT'), 0, 300);
    }

    public function acceptLanguage(): string
    {
        return $this->server('HTTP_ACCEPT_LANGUAGE');
    }
}
