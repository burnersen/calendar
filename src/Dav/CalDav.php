<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Dav;

/**
 * CalDAV operations (RFC 4791, RFC 6578) on top of DavClient: list the
 * calendars of a home, read a time range, read by href, incremental sync,
 * write and delete events, create a calendar.
 */
final class CalDav
{
    public function __construct(public readonly DavClient $dav)
    {
    }

    /**
     * Calendars below a calendar home. Task lists, inbox/outbox and
     * notification collections are left out: only collections that can hold
     * VEVENT remain.
     *
     * @return list<array{url:string, name:string, color:string, order:int, writable:bool, ctag:string, sync_token:string}>
     */
    public function listCalendars(string $home): array
    {
        $props = '<d:resourcetype/><d:displayname/><c:supported-calendar-component-set/><ic:calendar-color/><ic:calendar-order/>'
            . '<d:current-user-privilege-set/><cs:getctag/><d:sync-token/>';
        $out = [];
        foreach ($this->dav->propfind($home, $props, 1) as $r) {
            $rt = '{' . MultiStatus::DAV . '}resourcetype';
            if (!$r->contains($rt, MultiStatus::CALDAV, 'calendar')) {
                continue;
            }
            if ($r->contains($rt, MultiStatus::CALDAV, 'schedule-inbox') || $r->contains($rt, MultiStatus::CALDAV, 'schedule-outbox')) {
                continue;
            }
            $comps = $r->components();
            if ($comps !== null && !in_array('VEVENT', $comps, true)) {
                continue;
            }
            $url = DavClient::resolve($this->dav->lastUrl() ?: $home, $r->href);
            $name = $r->text('{' . MultiStatus::DAV . '}displayname') ?? '';
            if (stripos($r->href, 'notification') !== false && $comps === null) {
                continue;
            }
            $out[] = [
                'url' => $url,
                'name' => $name !== '' ? $name : rawurldecode(basename(rtrim(parse_url($url, PHP_URL_PATH) ?: '', '/'))),
                'color' => self::normalizeColor($r->text('{' . MultiStatus::APPLE . '}calendar-color') ?? ''),
                'order' => (int) ($r->text('{' . MultiStatus::APPLE . '}calendar-order') ?? 0),
                'writable' => $r->canWrite(),
                'ctag' => $r->text('{' . MultiStatus::CS . '}getctag') ?? '',
                'sync_token' => $r->text('{' . MultiStatus::DAV . '}sync-token') ?? '',
            ];
        }
        usort($out, static fn (array $a, array $b): int => [$a['order'], $a['name']] <=> [$b['order'], $b['name']]);
        return $out;
    }

    /** Apple sends #RRGGBBAA, some servers #RGB. Always #rrggbb, '' when unknown. */
    public static function normalizeColor(string $c): string
    {
        $c = trim($c);
        if (preg_match('/^#([0-9a-f]{6})([0-9a-f]{2})?$/i', $c, $m)) {
            return '#' . strtolower($m[1]);
        }
        if (preg_match('/^#([0-9a-f])([0-9a-f])([0-9a-f])$/i', $c, $m)) {
            return strtolower('#' . $m[1] . $m[1] . $m[2] . $m[2] . $m[3] . $m[3]);
        }
        return '';
    }

    /** @return array{ctag:string, sync_token:string} */
    public function state(string $calendarUrl): array
    {
        foreach ($this->dav->propfind($calendarUrl, '<cs:getctag/><d:sync-token/>', 0) as $r) {
            return [
                'ctag' => $r->text('{' . MultiStatus::CS . '}getctag') ?? '',
                'sync_token' => $r->text('{' . MultiStatus::DAV . '}sync-token') ?? '',
            ];
        }
        return ['ctag' => '', 'sync_token' => ''];
    }

    /**
     * All events that touch [start, end) (UTC). Recurring events come back
     * as their master with all overrides; expansion happens here, not on
     * the server, because servers differ too much in <expand>.
     *
     * @return array<string, array{etag:string, data:string}> keyed by href
     */
    public function queryRange(string $calendarUrl, \DateTimeInterface $start, \DateTimeInterface $end): array
    {
        $body = '<?xml version="1.0" encoding="utf-8"?>'
            . '<c:calendar-query xmlns:d="DAV:" xmlns:c="' . MultiStatus::CALDAV . '">'
            . '<d:prop><d:getetag/><c:calendar-data/></d:prop>'
            . '<c:filter><c:comp-filter name="VCALENDAR"><c:comp-filter name="VEVENT">'
            . '<c:time-range start="' . self::utc($start) . '" end="' . self::utc($end) . '"/>'
            . '</c:comp-filter></c:comp-filter></c:filter></c:calendar-query>';
        return $this->objects($this->dav->report($calendarUrl, $body, 1));
    }

    /**
     * @param list<string> $hrefs
     * @return array<string, array{etag:string, data:string}>
     */
    public function multiget(string $calendarUrl, array $hrefs): array
    {
        $out = [];
        foreach (array_chunk($hrefs, 50) as $chunk) {
            $h = '';
            foreach ($chunk as $href) {
                $h .= '<d:href>' . MultiStatus::esc($href) . '</d:href>';
            }
            $body = '<?xml version="1.0" encoding="utf-8"?>'
                . '<c:calendar-multiget xmlns:d="DAV:" xmlns:c="' . MultiStatus::CALDAV . '">'
                . '<d:prop><d:getetag/><c:calendar-data/></d:prop>' . $h . '</c:calendar-multiget>';
            $out += $this->objects($this->dav->report($calendarUrl, $body, 1));
        }
        return $out;
    }

    /**
     * Changes since a sync token (RFC 6578). Throws DavException('sync_invalid')
     * when the server no longer knows the token: then a full reload follows.
     *
     * @return array{token:string, changed:list<string>, deleted:list<string>}
     */
    public function syncCollection(string $calendarUrl, string $token): array
    {
        $body = '<?xml version="1.0" encoding="utf-8"?>'
            . '<d:sync-collection xmlns:d="DAV:"><d:sync-token>' . MultiStatus::esc($token) . '</d:sync-token>'
            . '<d:sync-level>1</d:sync-level><d:prop><d:getetag/></d:prop></d:sync-collection>';
        $resp = $this->dav->send('REPORT', $calendarUrl, ['Content-Type' => 'application/xml; charset=utf-8', 'Depth' => '1'], $body);
        if (in_array($resp->status, [403, 409, 400], true) || ($resp->status === 207 && str_contains($resp->body, 'valid-sync-token') && !str_contains($resp->body, 'multistatus'))) {
            throw new DavException('sync_invalid', 'HTTP ' . $resp->status, $resp->status);
        }
        if ($resp->status === 401) {
            throw new DavException('auth', 'HTTP 401', 401);
        }
        if ($resp->status !== 207) {
            throw new DavException($resp->status >= 500 ? 'server' : 'protocol', 'HTTP ' . $resp->status, $resp->status);
        }
        $newToken = '';
        $doc = new \DOMDocument();
        if (@$doc->loadXML($resp->body, LIBXML_NONET) && $doc->documentElement !== null) {
            foreach (MultiStatus::children($doc->documentElement, MultiStatus::DAV, 'sync-token') as $t) {
                $newToken = trim($t->textContent);
            }
        }
        $changed = [];
        $deleted = [];
        $self = rtrim((string) parse_url($calendarUrl, PHP_URL_PATH), '/');
        foreach (MultiStatus::parse($resp->body) as $r) {
            if (rtrim(rawurldecode((string) parse_url($r->href, PHP_URL_PATH) ?: $r->href), '/') === rawurldecode($self)) {
                continue;
            }
            if ($r->status === 404 || $r->status === 410) {
                $deleted[] = $r->href;
            } elseif ($r->has('{' . MultiStatus::DAV . '}getetag')) {
                $changed[] = $r->href;
            } elseif ($r->props === [] && $r->status === 200) {
                $deleted[] = $r->href; // some servers mark deletions only by an empty propstat
            }
        }
        return ['token' => $newToken, 'changed' => $changed, 'deleted' => $deleted];
    }

    /**
     * @param list<DavResource> $res
     * @return array<string, array{etag:string, data:string}>
     */
    private function objects(array $res): array
    {
        $out = [];
        foreach ($res as $r) {
            $data = $r->text('{' . MultiStatus::CALDAV . '}calendar-data');
            if ($data === null || $data === '') {
                continue;
            }
            $out[$r->href] = ['etag' => $r->text('{' . MultiStatus::DAV . '}getetag') ?? '', 'data' => $data];
        }
        return $out;
    }

    /**
     * Fetches one object; used after a PUT that returned no ETag.
     *
     * @return array{etag:string, data:string}|null
     */
    public function fetch(string $calendarUrl, string $href): ?array
    {
        $all = $this->multiget($calendarUrl, [$href]);
        return $all[$href] ?? (array_values($all)[0] ?? null);
    }

    public static function utc(\DateTimeInterface $d): string
    {
        return (new \DateTimeImmutable('@' . $d->getTimestamp()))->format('Ymd\THis\Z');
    }
}
