<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar;

use Calendar\Admin\Settings;
use Calendar\Auth\AuthService;
use Calendar\Auth\RememberMe;
use Calendar\Auth\Throttle;
use Calendar\Auth\Users;
use Calendar\Core\Config;
use Calendar\Core\Db;
use Calendar\Crypto\KeyManager;
use Calendar\Crypto\Pepper;
use Calendar\Dav\CurlTransport;
use Calendar\Dav\HttpClient;
use Calendar\Dav\Transport;
use Calendar\Dav\UrlGuard;

/**
 * The one place where services are built and wired. Each service is made
 * on first use, so a request only pays for what it needs. Tests build the
 * same classes by hand with fakes instead of using this.
 */
final class App
{
    private ?Db $db = null;
    private ?KeyManager $keys = null;
    private ?Settings $settings = null;
    private ?Throttle $throttle = null;
    private ?Users $users = null;
    private ?AuthService $auth = null;
    private ?RememberMe $remember = null;
    private ?Transport $transport = null;

    public function __construct(public readonly Config $config)
    {
    }

    public function db(): Db
    {
        return $this->db ??= Db::fromConfig($this->config);
    }

    public function keys(): KeyManager
    {
        return $this->keys ??= new KeyManager(Pepper::load($this->config->dataDir()));
    }

    public function settings(): Settings
    {
        return $this->settings ??= new Settings($this->db(), $this->keys());
    }

    public function throttle(): Throttle
    {
        /** @var list<array{fails:int, minutes:int}> $steps */
        $steps = (array) $this->config->get('throttle.steps', []);
        return $this->throttle ??= new Throttle($this->db(), $steps, $this->config->int('throttle.window_hours', 24));
    }

    public function users(): Users
    {
        return $this->users ??= new Users($this->db());
    }

    public function auth(): AuthService
    {
        return $this->auth ??= new AuthService($this->users(), $this->keys(), $this->throttle(), $this->settings());
    }

    public function remember(): RememberMe
    {
        return $this->remember ??= new RememberMe($this->db(), $this->keys());
    }

    public function transport(): Transport
    {
        return $this->transport ??= new CurlTransport($this->config->int('dav.timeout', 20));
    }

    /** A guard for the given host policy (see UrlGuard). */
    /**
     * @param list<string>|null $allowedHosts
     * @param list<int> $extraPorts
     */
    public function guard(?array $allowedHosts = null, array $extraPorts = []): UrlGuard
    {
        $ports = array_values(array_map('intval', (array) $this->config->get('dav.extra_ports', [])));
        /** @var list<string> $internal */
        $internal = array_values(array_filter((array) $this->config->get('dav.internal_servers', []), 'is_string'));
        return new UrlGuard($allowedHosts, array_values(array_unique([...$ports, ...$extraPorts])), null, $internal);
    }

    /**
     * @param list<string>|null $allowedHosts
     * @param list<int> $extraPorts
     */
    public function http(?array $allowedHosts = null, array $extraPorts = []): HttpClient
    {
        return new HttpClient($this->transport(), $this->guard($allowedHosts, $extraPorts));
    }

    public function https(): bool
    {
        return str_starts_with($this->config->string('base_url'), 'https://');
    }
}
