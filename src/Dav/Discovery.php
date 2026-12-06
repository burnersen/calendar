<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Dav;

/**
 * Finds where a user's calendars and address books live (RFC 6764 and
 * RFC 4791 section 6):
 *   1. the URL as typed, then /.well-known/caldav (or carddav) on its host,
 *      then the DNS SRV/TXT records of the domain,
 *   2. PROPFIND current-user-principal,
 *   3. PROPFIND calendar-home-set (addressbook-home-set),
 *   4. the actual host from the answer is kept (iCloud: pXX-caldav.icloud.com).
 */
final class Discovery
{
    /** @var \Closure(string, int): array<int, array<string, mixed>> */
    private \Closure $dns;

    public function __construct(private readonly DavClient $dav, ?\Closure $dns = null)
    {
        $this->dns = $dns ?? static fn (string $name, int $type): array => function_exists('dns_get_record') ? (@dns_get_record($name, $type) ?: []) : [];
    }

    /**
     * @param 'caldav'|'carddav' $kind
     * @return array{principal:string, home:string}
     */
    public function find(string $startUrl, string $kind): array
    {
        $homeProp = $kind === 'caldav' ? '{' . MultiStatus::CALDAV . '}calendar-home-set' : '{' . MultiStatus::CARDDAV . '}addressbook-home-set';
        $lastError = null;
        foreach ($this->candidates($startUrl, $kind) as $url) {
            try {
                $principal = $this->principal($url);
                if ($principal === null) {
                    // Some servers answer the home set directly on the start URL.
                    $home = $this->homeSet($url, $kind, $homeProp);
                    if ($home !== null) {
                        return ['principal' => $this->dav->lastUrl() ?: $url, 'home' => $home];
                    }
                    continue;
                }
                $home = $this->homeSet($principal, $kind, $homeProp);
                if ($home !== null) {
                    return ['principal' => $principal, 'home' => $home];
                }
            } catch (DavException $e) {
                if ($e->reason === 'auth' || $e->reason === 'blocked') {
                    throw $e; // wrong password or forbidden address: trying more URLs will not help
                }
                $lastError = $e;
            }
        }
        throw $lastError ?? new DavException('notfound', 'no ' . $kind . ' service found');
    }

    /** @return list<string> */
    public function candidates(string $startUrl, string $kind): array
    {
        $startUrl = trim($startUrl);
        if (!preg_match('~^https?://~i', $startUrl)) {
            $startUrl = 'https://' . $startUrl;
        }
        // A plain http address stays http: the guard refuses it unless the
        // admin listed that exact origin in dav.internal_servers.
        $p = parse_url($startUrl);
        $scheme = strtolower((string) ($p['scheme'] ?? 'https'));
        $host = (string) ($p['host'] ?? '');
        $port = isset($p['port']) ? ':' . $p['port'] : '';
        $out = [$startUrl];
        if ($host !== '') {
            $out[] = $scheme . '://' . $host . $port . '/.well-known/' . $kind;
            foreach ($this->srv($host, $kind) as $u) {
                $out[] = $u;
            }
        }
        return array_values(array_unique($out));
    }

    /**
     * DNS SRV (_caldavs._tcp) with an optional TXT path record.
     *
     * @return list<string>
     */
    private function srv(string $host, string $kind): array
    {
        $out = [];
        foreach (($this->dns)('_' . $kind . 's._tcp.' . $host, DNS_SRV) as $r) {
            $target = rtrim((string) ($r['target'] ?? ''), '.');
            $port = (int) ($r['port'] ?? 443);
            if ($target === '' || $target === '.') {
                continue;
            }
            $path = '/.well-known/' . $kind;
            foreach (($this->dns)('_' . $kind . 's._tcp.' . $host, DNS_TXT) as $t) {
                $txt = (string) ($t['txt'] ?? '');
                if (str_starts_with($txt, 'path=')) {
                    $path = substr($txt, 5);
                }
            }
            $out[] = 'https://' . $target . ($port !== 443 ? ':' . $port : '') . $path;
        }
        return $out;
    }

    private function principal(string $url): ?string
    {
        $res = $this->dav->propfind($url, '<d:current-user-principal/>', 0);
        foreach ($res as $r) {
            $h = $r->href('{' . MultiStatus::DAV . '}current-user-principal');
            if ($h !== null && $h !== '') {
                return DavClient::resolve($this->dav->lastUrl() ?: $url, $h);
            }
        }
        return null;
    }

    private function homeSet(string $principal, string $kind, string $clark): ?string
    {
        $prop = $kind === 'caldav' ? '<c:calendar-home-set/>' : '<card:addressbook-home-set/>';
        foreach ($this->dav->propfind($principal, $prop, 0) as $r) {
            $h = $r->href($clark);
            if ($h !== null && $h !== '') {
                return DavClient::resolve($this->dav->lastUrl() ?: $principal, $h);
            }
        }
        return null;
    }
}
