<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Providers;

use Calendar\Dav\CalDav;
use Calendar\Dav\DavClient;
use Calendar\Dav\DavException;

/** CalendarBackend for every CalDAV server. */
final class CalDavBackend implements CalendarBackend
{
    public function __construct(private readonly CalDav $caldav, private readonly string $home)
    {
    }

    public function calendars(): array
    {
        return $this->caldav->listCalendars($this->home);
    }

    public function state(string $calendar): array
    {
        return $this->caldav->state($calendar);
    }

    public function range(string $calendar, \DateTimeInterface $start, \DateTimeInterface $end): array
    {
        return $this->caldav->queryRange($calendar, $start, $end);
    }

    public function get(string $calendar, array $hrefs): array
    {
        return $hrefs === [] ? [] : $this->caldav->multiget($calendar, $hrefs);
    }

    public function changes(string $calendar, string $token): array
    {
        return $this->caldav->syncCollection($calendar, $token);
    }

    /** @return array{0:string, 1:string} */
    public function put(string $calendar, ?string $href, string $ics, ?string $etag, string $uid): array
    {
        if ($href === null) {
            // New events get a fresh UUID file name; the UID inside may differ (imports), that is fine.
            $href = rtrim((string) parse_url($calendar, PHP_URL_PATH), '/') . '/' . self::uuid() . '.ics';
            $etag = null;
        }
        $url = DavClient::resolve($calendar, $href);
        self::assertInside($calendar, $url);
        $newEtag = $this->caldav->dav->put($url, $ics, 'text/calendar; charset=utf-8', $etag ?? null);
        if ($newEtag === '') {
            // iCloud often answers a PUT without ETag: ask for it, or the next change would fail.
            $obj = $this->caldav->fetch($calendar, $href);
            $newEtag = $obj['etag'] ?? '';
        }
        return [$href, $newEtag];
    }

    public function delete(string $calendar, string $href, string $etag): void
    {
        $url = DavClient::resolve($calendar, $href);
        self::assertInside($calendar, $url);
        $this->caldav->dav->delete($url, $etag);
    }

    public function createCalendar(string $name, string $color): ?string
    {
        $url = rtrim($this->home, '/') . '/' . self::uuid() . '/';
        try {
            $this->caldav->dav->mkcalendar($url, $name, $color);
        } catch (DavException $e) {
            if (in_array($e->reason, ['forbidden', 'protocol', 'notfound'], true) || $e->status === 405) {
                return null;
            }
            throw $e;
        }
        return $url;
    }

    /**
     * An event address must lie inside its calendar on the same server.
     * The browser sends hrefs back to us; this stops it from pointing a
     * write with the user's credentials anywhere else.
     */
    public static function assertInside(string $calendar, string $url): void
    {
        $c = parse_url($calendar);
        $u = parse_url($url);
        $cPath = rtrim(rawurldecode((string) ($c['path'] ?? '')), '/') . '/';
        $uPath = rawurldecode((string) ($u['path'] ?? ''));
        if (strtolower((string) ($c['host'] ?? '')) !== strtolower((string) ($u['host'] ?? ''))
            || ($c['port'] ?? 443) !== ($u['port'] ?? 443)
            || !str_starts_with($uPath, $cPath) || str_contains($uPath, '/../') || str_contains(substr($uPath, strlen($cPath)), '/')) {
            throw new DavException('blocked', 'href outside calendar');
        }
    }

    public static function uuid(): string
    {
        $b = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
    }
}
