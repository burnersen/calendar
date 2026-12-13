<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Contacts;

use Calendar\Accounts\AccountStore;
use Calendar\Core\Log;
use Calendar\Dav\DavException;
use Calendar\Providers\Registry;
use Calendar\Store\UserStore;
use Sabre\VObject\Reader;

/**
 * Birthdays from the contacts of every connected account (CardDAV BDAY,
 * also without year as --MM-DD). Read only. The list of names and dates is
 * cached encrypted and refreshed when an address book changes, at most
 * every six hours.
 */
final class Birthdays
{
    public const MAX_AGE = 6 * 3600;

    public function __construct(
        private readonly AccountStore $accounts,
        private readonly UserStore $store,
        private readonly Registry $providers,
    ) {
    }

    /** @return list<array{name:string, month:int, day:int, year:int|null, account:int}> */
    public function all(bool $force = false): array
    {
        $out = [];
        foreach ($this->accounts->all() as $a) {
            $id = (int) $a['id'];
            $name = 'bdays|' . ($a['key'] ?? $id);
            $cached = $this->store->get($name);
            $fresh = $cached !== null && time() - (int) ($cached['at'] ?? 0) < self::MAX_AGE;
            if (!$fresh || $force) {
                try {
                    $backend = $this->providers->get((string) $a['provider'])->contacts($a);
                    if ($backend !== null) {
                        $fp = $backend->fingerprint();
                        if ($cached === null || $force || ($cached['fp'] ?? '') !== $fp || $fp === hash('sha256', '')) {
                            $list = self::parseAll($backend->cards(), $id);
                        } else {
                            $list = (array) ($cached['list'] ?? []);
                        }
                        $cached = ['at' => time(), 'fp' => $fp, 'list' => $list];
                        $this->store->put($name, $cached);
                    }
                    if (!empty($a['_dirty'])) {
                        $this->accounts->save($a);
                    }
                } catch (DavException $e) {
                    Log::warn('contacts not reachable', ['account' => $id, 'reason' => $e->reason]);
                }
            }
            foreach ((array) ($cached['list'] ?? []) as $b) {
                if (is_array($b)) {
                    $out[] = $b;
                }
            }
        }
        return $out;
    }

    /**
     * @param list<string> $cards
     * @return list<array{name:string, month:int, day:int, year:int|null, account:int}>
     */
    public static function parseAll(array $cards, int $account): array
    {
        $out = [];
        foreach ($cards as $card) {
            $b = self::parse($card);
            if ($b !== null) {
                $b['account'] = $account;
                $out[] = $b;
            }
        }
        return $out;
    }

    /** @return array{name:string, month:int, day:int, year:int|null}|null */
    public static function parse(string $vcard): ?array
    {
        try {
            $v = Reader::read($vcard, Reader::OPTION_FORGIVING);
        } catch (\Throwable) {
            return null;
        }
        if (!isset($v->BDAY)) {
            return null;
        }
        $raw = trim((string) $v->BDAY->getValue());
        $year = null;
        if (preg_match('/^--(\d{2})-?(\d{2})/', $raw, $m)) {
            [$month, $day] = [(int) $m[1], (int) $m[2]];
        } elseif (preg_match('/^(\d{4})-?(\d{2})-?(\d{2})/', $raw, $m)) {
            [$year, $month, $day] = [(int) $m[1], (int) $m[2], (int) $m[3]];
            // Apple writes 1604 for "year unknown".
            if ($year <= 1604 || (isset($v->BDAY['X-APPLE-OMIT-YEAR']))) {
                $year = null;
            }
        } else {
            return null;
        }
        if (!checkdate($month, $day, 2000)) {
            return null;
        }
        $name = trim((string) ($v->FN ?? ''));
        if ($name === '' && isset($v->N)) {
            $parts = $v->N->getParts();
            $name = trim(($parts[1] ?? '') . ' ' . ($parts[0] ?? ''));
        }
        if ($name === '') {
            return null;
        }
        return ['name' => mb_substr($name, 0, 200), 'month' => $month, 'day' => $day, 'year' => $year];
    }
}
