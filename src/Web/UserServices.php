<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Web;

use Calendar\Accounts\AccountStore;
use Calendar\App;
use Calendar\Calendar\EventService;
use Calendar\Contacts\Birthdays;
use Calendar\Core\RateLimiter;
use Calendar\Crypto\Vault;
use Calendar\Dav\DavException;
use Calendar\Holidays\SchoolHolidays;
use Calendar\OAuth\GoogleOAuth;
use Calendar\Providers\GenericCalDavProvider;
use Calendar\Providers\GoogleProvider;
use Calendar\Providers\IcloudProvider;
use Calendar\Providers\Registry;
use Calendar\Providers\Templates;
use Calendar\Store\Prefs;
use Calendar\Store\UserStore;

/** The services of one signed in user, wired on first use. */
final class UserServices
{
    private ?AccountStore $accounts = null;
    private ?UserStore $store = null;
    private ?Prefs $prefs = null;
    private ?Registry $registry = null;
    private ?EventService $events = null;

    public function __construct(public readonly App $app, public readonly Vault $vault)
    {
    }

    public function accounts(): AccountStore
    {
        return $this->accounts ??= new AccountStore($this->app->db(), $this->vault);
    }

    public function store(): UserStore
    {
        return $this->store ??= new UserStore($this->app->db(), $this->vault);
    }

    public function prefs(): Prefs
    {
        return $this->prefs ??= new Prefs($this->app->db(), $this->vault);
    }

    public function providers(): Registry
    {
        return $this->registry ??= self::buildRegistry($this->app);
    }

    public static function googleOAuth(App $app): ?GoogleOAuth
    {
        $s = $app->settings();
        if (!$s->googleConfigured()) {
            return null;
        }
        return new GoogleOAuth(
            $app->http(GoogleOAuth::HOSTS),
            $s->get('google_client_id'),
            $s->secret('google_client_secret'),
            rtrim($app->config->string('base_url'), '/') . '/oauth/google/callback'
        );
    }

    public static function buildRegistry(App $app): Registry
    {
        Templates::setExtraFile($app->config->root() . '/config/provider-templates.php');
        $factory = static fn (?array $hosts, array $ports) => $app->http($hosts, $ports);
        $limiter = new RateLimiter($app->db(), $app->config->int('dav.requests_per_minute', 120));
        $rate = static function (string $key) use ($limiter): void {
            if (!$limiter->hit('acct|' . $key)) {
                throw new DavException('ratelimit', 'local limit');
            }
        };
        $s = $app->settings();
        $r = new Registry();
        $r->add(new IcloudProvider($factory, $rate));
        $r->add(new GoogleProvider($factory, $rate, self::googleOAuth($app)));
        $r->add(new GenericCalDavProvider($factory, $rate, $s->get('custom_caldav'), $s->customDomains()));
        return $r;
    }

    public function events(): EventService
    {
        return $this->events ??= new EventService($this->accounts(), $this->store(), $this->providers(), $this->prefs()->timezone());
    }

    public function birthdays(): Birthdays
    {
        return new Birthdays($this->accounts(), $this->store(), $this->providers());
    }

    public function school(): SchoolHolidays
    {
        return new SchoolHolidays($this->app->db(), $this->app->http([SchoolHolidays::HOST]));
    }
}
