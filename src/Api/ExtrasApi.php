<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Api;

use Calendar\Core\I18n;
use Calendar\Core\Request;
use Calendar\Core\Response;
use Calendar\Holidays\BridgeDays;
use Calendar\Holidays\GermanHolidays;
use Calendar\Holidays\VacationCalculator;
use Calendar\Holidays\WorkDays;

/** Holidays, bridge days, school holidays, birthdays and the vacation planner. */
final class ExtrasApi extends Handler
{
    private function year(Request $req): int
    {
        $y = (int) $req->query('year');
        if ($y < 1900 || $y > 2200) {
            throw new \InvalidArgumentException('year');
        }
        return $y;
    }

    public function holidays(Request $req): Response
    {
        $year = $this->year($req);
        $prefs = $this->svc()->prefs();
        $state = (string) $prefs->get('state');
        $hol = [];
        foreach (GermanHolidays::forYear($year, $state) as $h) {
            $hol[] = ['date' => $h['date'], 'name' => I18n::t($h['key']), 'partial' => $h['partial']];
        }
        $school = [];
        if ((bool) $prefs->get('show_school') && $this->app->settings()->bool('school_holidays')) {
            $school = $this->svc()->school()->forYear($year, $state, I18n::language());
        }
        return Response::json([
            'ok' => true,
            'year' => $year,
            'state' => $state,
            'holidays' => $hol,
            'bridges' => BridgeDays::forYear($year, $state),
            'best' => BridgeDays::best($year, $state, 8),
            'school' => $school,
        ]);
    }

    public function birthdays(Request $req): Response
    {
        return Response::json(['ok' => true, 'birthdays' => $this->svc()->birthdays()->all($req->query('force') === '1')]);
    }

    /**
     * Vacation summary of a year. The entries are the events marked as
     * vacation in the user's calendars, so they live at the provider.
     */
    public function vacation(Request $req): Response
    {
        $year = $this->year($req);
        $prefs = $this->svc()->prefs();
        $tz = $prefs->timezone();
        $entries = [];
        $seen = [];
        $errors = [];
        // Load in quarters to stay below the per request range limit.
        for ($q = 0; $q < 4; $q++) {
            $from = new \DateTimeImmutable(sprintf('%d-%02d-01', $year, $q * 3 + 1), $tz);
            $r = $this->svc()->events()->events($from, $from->modify('+3 months'));
            $errors = array_merge($errors, $r['errors']);
            foreach ($r['events'] as $ev) {
                if (!is_array($ev['vacation'] ?? null) || isset($seen[$ev['id']])) {
                    continue;
                }
                $seen[$ev['id']] = true;
                $entries[] = [
                    'id' => $ev['id'],
                    'calendar' => $ev['calendar'],
                    'href' => $ev['href'],
                    'etag' => $ev['etag'],
                    'title' => $ev['title'],
                    'start' => substr((string) $ev['start'], 0, 10),
                    'end' => substr((string) $ev['end'], 0, 10),
                    'half' => (bool) $ev['vacation']['half'],
                    'status' => (string) $ev['vacation']['status'],
                ];
            }
        }
        $ent = ((array) $prefs->get('vacation'))[(string) $year] ?? ['base' => 0.0, 'carry' => 0.0, 'special' => 0.0];
        $calc = new VacationCalculator(new WorkDays((string) $prefs->get('state')));
        foreach ($entries as &$e) {
            $e['days'] = $calc->days($e['start'], $e['end'], $e['half'], $year);
        }
        unset($e);
        return Response::json([
            'ok' => true,
            'year' => $year,
            'entitlement' => $ent,
            'entries' => $entries,
            'summary' => $calc->summary($year, $ent, $entries),
            'errors' => $errors,
        ]);
    }

    public function entitlement(Request $req): Response
    {
        $in = $req->json();
        $year = (int) ($in['year'] ?? 0);
        if ($year < 1900 || $year > 2200) {
            throw new \InvalidArgumentException('year');
        }
        $prefs = $this->svc()->prefs();
        $all = (array) $prefs->get('vacation');
        $all[(string) $year] = [
            'base' => (float) ($in['base'] ?? 0),
            'carry' => (float) ($in['carry'] ?? 0),
            'special' => (float) ($in['special'] ?? 0),
        ];
        $prefs->update(['vacation' => $all]);
        return Response::json(['ok' => true]);
    }
}
