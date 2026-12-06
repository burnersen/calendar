<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Providers;

/**
 * What the app needs from any calendar service. CalDAV (iCloud, Google,
 * Nextcloud, ...) implements it in CalDavBackend. Another protocol, like
 * Microsoft Graph, would be one more class implementing this interface;
 * nothing above it has to change.
 *
 * Calendars and events are addressed by opaque strings (for CalDAV: URLs
 * and hrefs). Event bodies are always iCalendar text.
 */
interface CalendarBackend
{
    /** @return list<array{url:string, name:string, color:string, order:int, writable:bool, ctag:string, sync_token:string}> */
    public function calendars(): array;

    /** @return array{ctag:string, sync_token:string} */
    public function state(string $calendar): array;

    /** @return array<string, array{etag:string, data:string}> */
    public function range(string $calendar, \DateTimeInterface $start, \DateTimeInterface $end): array;

    /**
     * @param list<string> $hrefs
     * @return array<string, array{etag:string, data:string}>
     */
    public function get(string $calendar, array $hrefs): array;

    /** @return array{token:string, changed:list<string>, deleted:list<string>} */
    public function changes(string $calendar, string $token): array;

    /**
     * Creates ($etag null) or updates an event. Returns [href, etag] (etag may be '').
     *
     * @return array{0:string, 1:string}
     */
    public function put(string $calendar, ?string $href, string $ics, ?string $etag, string $uid): array;

    public function delete(string $calendar, string $href, string $etag): void;

    /** Creates a new calendar; returns its address or null when the service does not allow it. */
    public function createCalendar(string $name, string $color): ?string;
}
