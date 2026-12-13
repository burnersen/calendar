<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Providers;

use Calendar\Dav\Auth;
use Calendar\Dav\CalDav;
use Calendar\Dav\CardDav;
use Calendar\Dav\DavClient;
use Calendar\Dav\DavException;
use Calendar\Dav\Discovery;
use Calendar\Dav\HttpClient;

/**
 * Shared part of every CalDAV/CardDAV provider: discovery, connection test
 * and opening the backends. Subclasses only say where to start, which hosts
 * are allowed and how to authenticate.
 */
abstract class DavProvider implements Provider
{
    /**
     * @param \Closure(?list<string>, list<int>): HttpClient $httpFactory makes a client for a host allow list and extra ports
     * @param \Closure(string): void $rateHook called before each request with the account key
     */
    public function __construct(
        protected readonly \Closure $httpFactory,
        protected readonly \Closure $rateHook,
    ) {
    }

    /** @return list<string>|null hosts this provider may talk to, null = any public host */
    abstract protected function allowedHosts(): ?array;

    /** @param array<string, mixed> $account */
    abstract protected function auth(array &$account): Auth;

    /**
     * Ports besides 443 this account may use (known templates like Posteo).
     *
     * @param array<string, mixed> $account
     * @return list<int>
     */
    protected function extraPorts(array $account): array
    {
        return [];
    }

    /** @param array<string, mixed> $account */
    protected function client(array &$account): DavClient
    {
        $key = (string) ($account['key'] ?? 'new');
        $http = ($this->httpFactory)($this->allowedHosts(), $this->extraPorts($account))->withBeforeRequest(function () use ($key): void {
            ($this->rateHook)($key);
        });
        $client = new DavClient($http, $this->auth($account));
        $this->onClient($client, $account);
        return $client;
    }

    /**
     * Hook for OAuth providers to refresh tokens on 401.
     *
     * @param array<string, mixed> $account
     */
    protected function onClient(DavClient $client, array &$account): void
    {
    }

    /**
     * Runs discovery for both services and stores what was found.
     *
     * @param array<string, mixed> $account
     * @return array<string, mixed>
     */
    protected function discover(array $account, string $caldavStart, ?string $carddavStart): array
    {
        $client = $this->client($account);
        $cal = (new Discovery($client))->find($caldavStart, 'caldav');
        $account['caldav_principal'] = $cal['principal'];
        $account['caldav_home'] = $cal['home'];
        // Calendars are listed right away: this is also the connection test.
        $account['calendars'] = (new CalDav($client))->listCalendars($cal['home']);
        $account['carddav_home'] = null;
        if ($carddavStart !== null) {
            try {
                $card = (new Discovery($client))->find($carddavStart, 'carddav');
                $account['carddav_home'] = $card['home'];
            } catch (DavException $e) {
                // Contacts are optional (birthdays only). The calendar works without them.
                $account['carddav_error'] = $e->reason;
            }
        }
        $account['status'] = 'ok';
        $account['checked_at'] = time();
        return $account;
    }

    public function calendars(array &$account): CalendarBackend
    {
        $home = (string) ($account['caldav_home'] ?? '');
        if ($home === '') {
            throw new DavException('notfound', 'no calendar home');
        }
        return new CalDavBackend(new CalDav($this->client($account)), $home);
    }

    public function contacts(array &$account): ?ContactsBackend
    {
        $home = (string) ($account['carddav_home'] ?? '');
        if ($home === '') {
            return null;
        }
        return new CardDavBackend(new CardDav($this->client($account)), $home);
    }

    public function available(): bool
    {
        return true;
    }
}
