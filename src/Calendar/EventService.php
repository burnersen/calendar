<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Calendar;

use Calendar\Accounts\AccountStore;
use Calendar\Core\Log;
use Calendar\Dav\DavException;
use Calendar\Providers\CalDavBackend;
use Calendar\Providers\CalendarBackend;
use Calendar\Providers\Registry;
use Calendar\Store\UserStore;

/**
 * Everything the app does with events of one signed in user, across all
 * connected accounts: list calendars, read a time range (from the local
 * copy, kept fresh with ctag/sync token), create, change, delete, move.
 *
 * Calendars are named by a short key ("a3-1f2e..."), never by their
 * address, so the browser does not need to know server addresses.
 */
final class EventService
{
    /** Seconds between two checks of the same account for changes. */
    public const CHECK_INTERVAL = 20;

    /** @var array<int, array<string, mixed>>|null */
    private ?array $accounts = null;

    /** @var array<int, CalendarBackend> */
    private array $backends = [];

    public function __construct(
        private readonly AccountStore $accountStore,
        private readonly UserStore $store,
        private readonly Registry $providers,
        private readonly \DateTimeZone $tz,
    ) {
    }

    private static function isUuid(string $s): bool
    {
        return (bool) preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $s);
    }

    public static function calendarKey(int $accountId, string $url): string
    {
        return 'a' . $accountId . '-' . substr(hash('sha256', $url), 0, 12);
    }

    /** @return array<int, array<string, mixed>> */
    private function accounts(): array
    {
        if ($this->accounts === null) {
            $this->accounts = [];
            foreach ($this->accountStore->all() as $a) {
                $this->accounts[(int) $a['id']] = $a;
            }
        }
        return $this->accounts;
    }

    private function backend(int $accountId): CalendarBackend
    {
        $this->accounts();
        if (!isset($this->backends[$accountId])) {
            if (!isset($this->accounts[$accountId])) {
                throw new DavException('notfound', 'unknown account');
            }
            $a = &$this->accounts[$accountId];
            $this->backends[$accountId] = $this->providers->get((string) $a['provider'])->calendars($a);
            $this->persistIfDirty($accountId);
        }
        return $this->backends[$accountId];
    }

    /** Saves accounts whose OAuth token was renewed during this request. */
    public function persistDirty(): void
    {
        foreach (array_keys($this->accounts ?? []) as $id) {
            $this->persistIfDirty($id);
        }
    }

    private function persistIfDirty(int $accountId): void
    {
        if (!empty($this->accounts[$accountId]['_dirty'])) {
            unset($this->accounts[$accountId]['_dirty']);
            $this->accountStore->save($this->accounts[$accountId]);
        }
    }

    /**
     * Calendars of all accounts for the sidebar.
     *
     * @return list<array<string, mixed>>
     */
    public function calendars(): array
    {
        $out = [];
        foreach ($this->accounts() as $id => $a) {
            foreach ((array) ($a['calendars'] ?? []) as $c) {
                $out[] = [
                    'key' => self::calendarKey($id, (string) $c['url']),
                    'account' => $id,
                    'accountLabel' => (string) ($a['label'] ?? ''),
                    'provider' => (string) $a['provider'],
                    'name' => (string) $c['name'],
                    'color' => (string) $c['color'],
                    'writable' => (bool) $c['writable'],
                    'order' => (int) $c['order'],
                ];
            }
        }
        return $out;
    }

    /**
     * Looks a calendar key up.
     *
     * @return array{0:int, 1:array<string, mixed>}
     */
    private function findCalendar(string $key): array
    {
        if (preg_match('/^a(\d+)-[0-9a-f]{12}$/', $key, $m)) {
            $id = (int) $m[1];
            $a = $this->accounts()[$id] ?? null;
            if ($a !== null) {
                foreach ((array) ($a['calendars'] ?? []) as $c) {
                    if (self::calendarKey($id, (string) $c['url']) === $key) {
                        return [$id, $c];
                    }
                }
            }
        }
        throw new DavException('notfound', 'unknown calendar');
    }

    private function cache(int $accountId, string $url): CalendarCache
    {
        return new CalendarCache($this->store, 'cal|' . ($this->accounts()[$accountId]['key'] ?? $accountId) . '|' . $url);
    }

    /**
     * Asks the server for the current state of all calendars of an account
     * (one PROPFIND), at most every CHECK_INTERVAL seconds, and syncs the
     * calendars that changed. New or removed calendars show up here too.
     */
    private function checkAccount(int $id, bool $force): void
    {
        $stateName = 'acct-check|' . ($this->accounts[$id]['key'] ?? $id);
        $st = $this->store->get($stateName) ?? [];
        if (!$force && time() - (int) ($st['at'] ?? 0) < self::CHECK_INTERVAL) {
            return;
        }
        $list = $this->backend($id)->calendars();
        $this->accounts[$id]['calendars'] = $list;
        $this->accounts[$id]['status'] = 'ok';
        $this->accountStore->save($this->accounts[$id]);
        foreach ($list as $c) {
            $this->cache($id, $c['url'])->refresh($this->backend($id), $c['url'], ['ctag' => $c['ctag'], 'sync_token' => $c['sync_token']]);
        }
        $this->store->put($stateName, ['at' => time()]);
    }

    /**
     * All occurrences in [from, to) of the given calendars (all when null).
     *
     * @param list<string>|null $keys
     * @return array{events:list<array<string, mixed>>, errors:list<array{account:int, reason:string}>}
     */
    public function events(\DateTimeImmutable $from, \DateTimeImmutable $to, ?array $keys = null, bool $force = false): array
    {
        $events = [];
        $errors = [];
        foreach ($this->accounts() as $id => $a) {
            if (($a['status'] ?? 'ok') === 'auth_error' && !$force) {
                $errors[] = ['account' => $id, 'reason' => 'auth'];
                $offline = true;
            } else {
                $offline = false;
                try {
                    $this->checkAccount($id, $force);
                } catch (DavException $e) {
                    $errors[] = ['account' => $id, 'reason' => $e->reason];
                    $offline = true;
                    $this->noteError($id, $e);
                }
            }
            foreach ((array) ($this->accounts[$id]['calendars'] ?? []) as $c) {
                $key = self::calendarKey($id, (string) $c['url']);
                if ($keys !== null && !in_array($key, $keys, true)) {
                    continue;
                }
                $cache = $this->cache($id, (string) $c['url']);
                if (!$offline) {
                    try {
                        $cache->ensure($this->backend($id), (string) $c['url'], $from, $to);
                    } catch (DavException $e) {
                        $errors[] = ['account' => $id, 'reason' => $e->reason];
                        $offline = true;
                    }
                }
                foreach ($cache->objects() as $href => $obj) {
                    foreach (Expander::expand($obj['data'], $from, $to, $this->tz) as $ev) {
                        $ev['calendar'] = $key;
                        $ev['href'] = $href;
                        $ev['etag'] = $obj['etag'];
                        $ev['readonly'] = !(bool) $c['writable'];
                        $ev['id'] = $key . '|' . $href . '|' . $ev['occurrence'];
                        $events[] = $ev;
                    }
                }
            }
        }
        $this->persistDirty();
        usort($events, static fn (array $a, array $b): int => [$a['startTs'], $a['endTs']] <=> [$b['startTs'], $b['endTs']]);
        return ['events' => $events, 'errors' => self::uniqueErrors($errors)];
    }

    private function noteError(int $id, DavException $e): void
    {
        if ($e->reason === 'auth') {
            $this->accounts[$id]['status'] = 'auth_error';
            $this->accountStore->save($this->accounts[$id]);
        }
        Log::warn('calendar check failed', ['account' => $id, 'reason' => $e->reason, 'status' => $e->status]);
    }

    /**
     * @param list<array{account:int, reason:string}> $errors
     * @return list<array{account:int, reason:string}>
     */
    private static function uniqueErrors(array $errors): array
    {
        $seen = [];
        $out = [];
        foreach ($errors as $e) {
            $k = $e['account'] . $e['reason'];
            if (!isset($seen[$k])) {
                $seen[$k] = true;
                $out[] = $e;
            }
        }
        return $out;
    }

    /**
     * Creates or changes an event.
     *
     * @param array<string, mixed> $in calendar, href?, etag?, occurrence?, scope?, target?, data
     * @return array<string, mixed> ok, or error 'conflict' with the server's current version
     */
    public function save(array $in): array
    {
        $data = is_array($in['data'] ?? null) ? $in['data'] : [];
        [$accId, $cal] = $this->findCalendar((string) ($in['calendar'] ?? ''));
        if (!(bool) $cal['writable']) {
            throw new DavException('forbidden', 'read only calendar');
        }
        $backend = $this->backend($accId);
        $cache = $this->cache($accId, (string) $cal['url']);
        $editor = new SeriesEditor($this->tz);
        $href = isset($in['href']) && is_string($in['href']) && $in['href'] !== '' ? $in['href'] : null;

        if ($href === null) {
            // The app sends its own UUID for new events, so sending the same
            // change twice (an answer lost on a bad connection, then the
            // offline queue) never creates a second event.
            $clientUid = is_string($in['uid'] ?? null) && self::isUuid($in['uid']) ? strtolower($in['uid']) : null;
            $uid = $clientUid ?? CalDavBackend::uuid();
            $ics = $editor->create($data, $uid);
            $target = $this->targetFor($in, $accId, $cal);
            if ($clientUid === null) {
                [$newHref, $etag] = $this->write($target[0], $target[1], null, $ics, null, $uid);
                return ['ok' => true, 'href' => $newHref, 'etag' => $etag];
            }
            $fixed = rtrim((string) parse_url((string) $target[1]['url'], PHP_URL_PATH), '/') . '/' . $clientUid . '.ics';
            try {
                [$newHref, $etag] = $this->write($target[0], $target[1], $fixed, $ics, null, $uid);
            } catch (DavException $e) {
                if ($e->reason !== 'conflict') {
                    throw $e;
                }
                // Already there: the first try went through.
                $have = $this->backend($target[0])->get((string) $target[1]['url'], [$fixed])[$fixed] ?? null;
                if ($have === null) {
                    throw $e;
                }
                return ['ok' => true, 'href' => $fixed, 'etag' => (string) $have['etag']];
            }
            return ['ok' => true, 'href' => $newHref, 'etag' => $etag];
        }

        $obj = $cache->object($href) ?? ($backend->get((string) $cal['url'], [$href])[$href] ?? null);
        if ($obj === null) {
            throw new DavException('notfound', 'event gone');
        }
        $etag = (string) ($in['etag'] ?? $obj['etag']);
        $scope = in_array($in['scope'] ?? 'all', ['single', 'following', 'all'], true) ? (string) ($in['scope'] ?? 'all') : 'all';
        $result = $editor->update($obj['data'], $data, $scope, (string) ($in['occurrence'] ?? ''), CalDavBackend::uuid());

        $target = $this->targetFor($in, $accId, $cal);
        $moving = $target[0] !== $accId || $target[1]['url'] !== $cal['url'];
        try {
            if ($moving && isset($result['update']) && !isset($result['create'])) {
                // Move to another calendar: write there first, then remove here.
                $this->write($target[0], $target[1], null, $result['update'], null, CalDavBackend::uuid());
                $backend->delete((string) $cal['url'], $href, $etag);
                $cache->setObject($href, null);
                return ['ok' => true];
            }
            if (isset($result['update'])) {
                $this->write($accId, $cal, $href, $result['update'], $etag, '');
            }
            if (isset($result['create'])) {
                $this->write($target[0], $target[1], null, $result['create'], null, CalDavBackend::uuid());
            }
        } catch (DavException $e) {
            if ($e->reason === 'conflict') {
                return $this->conflict($accId, $cal, $href, (string) ($in['occurrence'] ?? ''));
            }
            throw $e;
        }
        return ['ok' => true];
    }

    /**
     * @param array<string, mixed> $in calendar, href, etag, occurrence, scope
     * @return array<string, mixed>
     */
    public function delete(array $in): array
    {
        [$accId, $cal] = $this->findCalendar((string) ($in['calendar'] ?? ''));
        if (!(bool) $cal['writable']) {
            throw new DavException('forbidden', 'read only calendar');
        }
        $href = (string) ($in['href'] ?? '');
        $backend = $this->backend($accId);
        $cache = $this->cache($accId, (string) $cal['url']);
        $obj = $cache->object($href) ?? ($backend->get((string) $cal['url'], [$href])[$href] ?? null);
        if ($obj === null) {
            return ['ok' => true]; // already gone
        }
        $etag = (string) ($in['etag'] ?? $obj['etag']);
        $scope = in_array($in['scope'] ?? 'all', ['single', 'following', 'all'], true) ? (string) ($in['scope'] ?? 'all') : 'all';
        $result = (new SeriesEditor($this->tz))->delete($obj['data'], $scope, (string) ($in['occurrence'] ?? ''));
        try {
            if (!empty($result['delete'])) {
                $backend->delete((string) $cal['url'], $href, $etag);
                $cache->setObject($href, null);
                $cache->acceptState($backend->state((string) $cal['url']));
            } elseif (isset($result['update'])) {
                $this->write($accId, $cal, $href, $result['update'], $etag, '');
            }
        } catch (DavException $e) {
            if ($e->reason === 'conflict') {
                return $this->conflict($accId, $cal, $href, (string) ($in['occurrence'] ?? ''));
            }
            throw $e;
        }
        return ['ok' => true];
    }

    /**
     * @param array<string, mixed> $cal
     * @return array{0:string, 1:string}
     */
    private function write(int $accId, array $cal, ?string $href, string $ics, ?string $etag, string $uid): array
    {
        $backend = $this->backend($accId);
        $url = (string) $cal['url'];
        [$newHref, $newEtag] = $backend->put($url, $href, $ics, $etag, $uid);
        // Read back what the server stored: servers normalise data, and this gives the ETag for the next change.
        $fresh = $backend->get($url, [$newHref])[$newHref] ?? ['etag' => $newEtag, 'data' => $ics];
        $cache = $this->cache($accId, $url);
        $cache->setObject($newHref, ['etag' => $fresh['etag'] !== '' ? $fresh['etag'] : $newEtag, 'data' => $fresh['data']]);
        $cache->acceptState($backend->state($url));
        return [$newHref, $fresh['etag'] !== '' ? $fresh['etag'] : $newEtag];
    }

    /**
     * The server has a newer version (HTTP 412). Load it and send it to the
     * browser, which lets the user pick "mine" or "theirs".
     *
     * @param array<string, mixed> $cal
     * @return array<string, mixed>
     */
    private function conflict(int $accId, array $cal, string $href, string $occurrence): array
    {
        $url = (string) $cal['url'];
        $fresh = $this->backend($accId)->get($url, [$href])[$href] ?? null;
        $this->cache($accId, $url)->setObject($href, $fresh);
        $server = null;
        if ($fresh !== null) {
            $from = (new \DateTimeImmutable('now', $this->tz))->modify('-5 years');
            $to = $from->modify('+10 years');
            foreach (Expander::expand($fresh['data'], $from, $to, $this->tz) as $ev) {
                if ($occurrence === '' || $ev['occurrence'] === $occurrence) {
                    $server = $ev + ['href' => $href, 'etag' => $fresh['etag'], 'calendar' => self::calendarKey($accId, $url)];
                    break;
                }
            }
        }
        return ['ok' => false, 'error' => 'conflict', 'server' => $server, 'etag' => $fresh['etag'] ?? ''];
    }

    /**
     * @param array<string, mixed> $in
     * @param array<string, mixed> $cal
     * @return array{0:int, 1:array<string, mixed>}
     */
    private function targetFor(array $in, int $accId, array $cal): array
    {
        $t = (string) ($in['target'] ?? '');
        if ($t === '' || $t === ($in['calendar'] ?? '')) {
            return [$accId, $cal];
        }
        [$tid, $tcal] = $this->findCalendar($t);
        if (!(bool) $tcal['writable']) {
            throw new DavException('forbidden', 'read only calendar');
        }
        return [$tid, $tcal];
    }

    /** Creates a calendar (MKCALENDAR) in an account; null when the server does not allow it. */
    public function createCalendar(int $accountId, string $name, string $color): ?string
    {
        if (!isset($this->accounts()[$accountId])) {
            throw new DavException('notfound', 'unknown account');
        }
        $url = $this->backend($accountId)->createCalendar($name, $color);
        if ($url === null) {
            return null;
        }
        $this->checkAccount($accountId, true);
        return self::calendarKey($accountId, $url);
    }

    /** Drops the local copies, so everything is read fresh from the servers. */
    public function resetCache(): void
    {
        $this->store->clear();
    }
}
