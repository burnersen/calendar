<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Calendar;

use Calendar\Providers\CalendarBackend;
use Calendar\Dav\DavException;
use Calendar\Store\UserStore;

/**
 * Local (encrypted) copy of one calendar and how it is kept fresh.
 *
 * The copy holds the raw objects (href => etag + iCalendar text) and the
 * months that were loaded completely. When the server's ctag or sync token
 * changes:
 *   - with a sync token: sync-collection, then fetch only what changed,
 *   - without one (or an expired token): forget everything; the months
 *     needed are loaded again.
 * Months are loaded one by one, so a request never runs long enough to
 * hit PHP's max_execution_time.
 */
final class CalendarCache
{
    /** Keep at most this many loaded months per calendar. */
    public const MAX_MONTHS = 36;

    /** @var array{ctag:string, sync_token:string, months:list<string>, objects:array<string, array{etag:string, data:string}>} */
    private array $c;

    public function __construct(private readonly UserStore $store, private readonly string $name)
    {
        $d = $store->get($name) ?? [];
        $this->c = [
            'ctag' => (string) ($d['ctag'] ?? ''),
            'sync_token' => (string) ($d['sync_token'] ?? ''),
            'months' => array_values(array_filter((array) ($d['months'] ?? []), 'is_string')),
            'objects' => is_array($d['objects'] ?? null) ? $d['objects'] : [],
        ];
    }

    /** @param array{ctag:string, sync_token:string} $server */
    public function refresh(CalendarBackend $backend, string $calendarUrl, array $server): void
    {
        $changedCtag = $server['ctag'] !== '' && $server['ctag'] !== $this->c['ctag'];
        $changedToken = $server['sync_token'] !== '' && $server['sync_token'] !== $this->c['sync_token'];
        if (!$changedCtag && !$changedToken && ($server['ctag'] !== '' || $server['sync_token'] !== '')) {
            return; // nothing changed on the server
        }
        if ($this->c['sync_token'] !== '' && $server['sync_token'] !== '') {
            try {
                $ch = $backend->changes($calendarUrl, $this->c['sync_token']);
                foreach ($ch['deleted'] as $href) {
                    unset($this->c['objects'][$href]);
                }
                foreach ($backend->get($calendarUrl, $ch['changed']) as $href => $obj) {
                    $this->c['objects'][$href] = $obj;
                }
                $this->c['sync_token'] = $ch['token'] !== '' ? $ch['token'] : $server['sync_token'];
                $this->c['ctag'] = $server['ctag'];
                $this->save();
                return;
            } catch (DavException $e) {
                if ($e->reason !== 'sync_invalid' && $e->reason !== 'protocol' && $e->reason !== 'forbidden') {
                    throw $e;
                }
            }
        }
        // Full reload: forget everything, months are fetched again on demand.
        $this->c = ['ctag' => $server['ctag'], 'sync_token' => $server['sync_token'], 'months' => [], 'objects' => []];
        $this->save();
    }

    /** Makes sure every month of [from, to) is loaded. */
    public function ensure(CalendarBackend $backend, string $calendarUrl, \DateTimeImmutable $from, \DateTimeImmutable $to): void
    {
        $changed = false;
        foreach (Dates::months($from, $to) as $month) {
            if (in_array($month, $this->c['months'], true)) {
                continue;
            }
            $start = new \DateTimeImmutable($month . '-01T00:00:00Z');
            // A little overlap on both ends catches events around midnight in other zones.
            $objects = $backend->range($calendarUrl, $start->modify('-1 day'), $start->modify('+1 month')->modify('+1 day'));
            foreach ($objects as $href => $obj) {
                $this->c['objects'][$href] = $obj;
            }
            $this->c['months'][] = $month;
            $changed = true;
        }
        if (count($this->c['months']) > self::MAX_MONTHS) {
            // Too much history: start fresh next time instead of growing forever.
            $this->c['months'] = array_slice($this->c['months'], -self::MAX_MONTHS);
        }
        if ($changed) {
            $this->save();
        }
    }

    /** @return array<string, array{etag:string, data:string}> */
    public function objects(): array
    {
        return $this->c['objects'];
    }

    /** @return array{etag:string, data:string}|null */
    public function object(string $href): ?array
    {
        return $this->c['objects'][$href] ?? null;
    }

    /** @param array{etag:string, data:string}|null $obj */
    public function setObject(string $href, ?array $obj): void
    {
        if ($obj === null) {
            unset($this->c['objects'][$href]);
        } else {
            $this->c['objects'][$href] = $obj;
        }
        // With a sync token the next check asks for changes since then: cheap, and
        // it also catches foreign changes made at the same time.
        if ($this->c['sync_token'] !== '') {
            $this->c['ctag'] = '';
        }
        $this->save();
    }

    /**
     * After our own write on a server without sync tokens: take its new ctag
     * as known, or the whole calendar would be reloaded for our own change.
     *
     * @param array{ctag:string, sync_token:string} $server
     */
    public function acceptState(array $server): void
    {
        if ($this->c['sync_token'] === '' && $server['sync_token'] === '') {
            $this->c['ctag'] = $server['ctag'];
            $this->save();
        }
    }

    public function invalidate(): void
    {
        $this->c = ['ctag' => '', 'sync_token' => $this->c['sync_token'], 'months' => $this->c['months'], 'objects' => $this->c['objects']];
        $this->save();
    }

    private function save(): void
    {
        $this->store->put($this->name, $this->c);
    }
}
