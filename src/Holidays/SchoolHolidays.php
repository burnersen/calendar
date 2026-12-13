<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Holidays;

use Calendar\Core\Db;
use Calendar\Core\Log;
use Calendar\Dav\DavException;
use Calendar\Dav\HttpClient;

/**
 * School holidays from the free OpenHolidays API (openholidaysapi.org).
 * Public data, the same for everybody, so it is cached unencrypted in the
 * public_cache table, refreshed at most once a week. If the API is down,
 * the old copy is used; if there is none, the view simply has no school
 * holidays.
 */
final class SchoolHolidays
{
    public const HOST = 'openholidaysapi.org';
    public const MAX_AGE = 7 * 86400;

    public function __construct(private readonly Db $db, private readonly ?HttpClient $http)
    {
    }

    /** @return list<array{from:string, to:string, name:string}> */
    public function forYear(int $year, string $state, string $lang = 'de'): array
    {
        $key = 'school|' . $state . '|' . $year . '|' . $lang;
        $row = $this->db->one('SELECT v, fetched_at FROM public_cache WHERE k = ?', [$key]);
        $fresh = $row !== null && time() - (int) $row['fetched_at'] < self::MAX_AGE;
        if (!$fresh && $this->http !== null) {
            try {
                $data = $this->fetch($year, $state, $lang);
                $this->db->upsert('public_cache', ['k' => $key, 'v' => (string) json_encode($data), 'fetched_at' => time()], 'k');
                return $data;
            } catch (\Throwable $e) {
                Log::warn('school holidays not reachable', ['reason' => $e instanceof DavException ? $e->reason : get_class($e)]);
                if ($row !== null) {
                    // Try again in a day, not on every request.
                    $this->db->exec('UPDATE public_cache SET fetched_at = ? WHERE k = ?', [time() - self::MAX_AGE + 86400, $key]);
                }
            }
        }
        if ($row === null) {
            return [];
        }
        $d = json_decode((string) $row['v'], true);
        return is_array($d) ? $d : [];
    }

    /** @return list<array{from:string, to:string, name:string}> */
    private function fetch(int $year, string $state, string $lang): array
    {
        $url = 'https://' . self::HOST . '/SchoolHolidays?' . http_build_query([
            'countryIsoCode' => 'DE',
            'subdivisionCode' => 'DE-' . $state,
            'languageIsoCode' => strtoupper($lang),
            'validFrom' => $year . '-01-01',
            'validTo' => $year . '-12-31',
        ]);
        /** @var HttpClient $http */
        $http = $this->http;
        $resp = $http->request('GET', $url, ['Accept' => 'application/json']);
        if (!$resp->ok()) {
            throw new DavException('server', 'HTTP ' . $resp->status, $resp->status);
        }
        $d = json_decode($resp->body, true);
        if (!is_array($d)) {
            throw new DavException('protocol', 'not JSON');
        }
        return self::parse($d, $lang);
    }

    /**
     * @param array<mixed> $d
     * @return list<array{from:string, to:string, name:string}>
     */
    public static function parse(array $d, string $lang): array
    {
        $out = [];
        foreach ($d as $h) {
            if (!is_array($h) || !isset($h['startDate'], $h['endDate'])) {
                continue;
            }
            $name = '';
            foreach ((array) ($h['name'] ?? []) as $n) {
                if (is_array($n) && strtolower((string) ($n['language'] ?? '')) === $lang) {
                    $name = (string) ($n['text'] ?? '');
                }
            }
            if ($name === '' && isset($h['name'][0]['text'])) {
                $name = (string) $h['name'][0]['text'];
            }
            $from = (string) $h['startDate'];
            $to = (string) $h['endDate'];
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
                continue;
            }
            $out[] = ['from' => $from, 'to' => $to, 'name' => mb_substr($name, 0, 100)];
        }
        usort($out, static fn (array $a, array $b): int => strcmp($a['from'], $b['from']));
        return $out;
    }
}
