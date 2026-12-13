<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Api;

use Calendar\Core\Request;
use Calendar\Core\Response;

final class EventsApi extends Handler
{
    /** Longest range one request may load; the browser splits longer ones. */
    private const MAX_DAYS = 1600;

    public function calendars(Request $req): Response
    {
        return Response::json(['ok' => true, 'calendars' => $this->svc()->events()->calendars()]);
    }

    public function events(Request $req): Response
    {
        $tz = $this->svc()->prefs()->timezone();
        $from = self::date($req->query('from'))->setTimezone($tz);
        $to = self::date($req->query('to'));
        $from = new \DateTimeImmutable($from->format('Y-m-d') . ' 00:00:00', $tz);
        $to = new \DateTimeImmutable($to->format('Y-m-d') . ' 00:00:00', $tz);
        if ($to <= $from || $from->diff($to)->days > self::MAX_DAYS) {
            throw new \InvalidArgumentException('range');
        }
        $keys = $req->query('calendars') !== '' ? explode(',', $req->query('calendars')) : null;
        $r = $this->svc()->events()->events($from, $to, $keys, $req->query('force') === '1');
        return Response::json(['ok' => true, 'from' => $req->query('from'), 'to' => $req->query('to')] + $r);
    }

    public function save(Request $req): Response
    {
        $r = $this->svc()->events()->save($req->json());
        $this->svc()->events()->persistDirty();
        return Response::json($r, ($r['ok'] ?? false) ? 200 : 409);
    }

    public function delete(Request $req): Response
    {
        $r = $this->svc()->events()->delete($req->json());
        $this->svc()->events()->persistDirty();
        return Response::json($r, ($r['ok'] ?? false) ? 200 : 409);
    }

    public function createCalendar(Request $req): Response
    {
        $in = $req->json();
        $name = self::str($in, 'name', 80);
        $color = preg_match('/^#[0-9a-f]{6}$/i', self::str($in, 'color', 7)) ? self::str($in, 'color', 7) : '#b5654a';
        if ($name === '') {
            throw new \InvalidArgumentException('name');
        }
        $key = $this->svc()->events()->createCalendar((int) ($in['account'] ?? 0), $name, $color);
        return Response::json(['ok' => $key !== null, 'key' => $key, 'error' => $key === null ? 'mkcalendar_unsupported' : null]);
    }

    public function resetCache(Request $req): Response
    {
        $this->svc()->events()->resetCache();
        return Response::json(['ok' => true]);
    }
}
