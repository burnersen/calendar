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
use Calendar\Dav\DavException;
use Calendar\Providers\GoogleProvider;
use Calendar\Providers\Templates;

/** Connecting, listing and removing calendar accounts. Secrets never leave the server. */
final class AccountsApi extends Handler
{
    public function providers(Request $req): Response
    {
        $tpl = [];
        foreach (Templates::all() as $t) {
            $tpl[] = ['id' => $t['id'], 'name' => $t['name'], 'url' => $t['url'], 'needsServer' => $t['needs_server'], 'hint' => $t['hint']];
        }
        return Response::json([
            'ok' => true,
            'available' => $this->svc()->providers()->available(),
            'templates' => $tpl,
        ]);
    }

    public function list(Request $req): Response
    {
        $out = [];
        foreach ($this->svc()->accounts()->all() as $a) {
            $out[] = [
                'id' => (int) $a['id'],
                'provider' => (string) $a['provider'],
                'label' => (string) ($a['label'] ?? ''),
                'status' => (string) ($a['status'] ?? 'ok'),
                'calendars' => count((array) ($a['calendars'] ?? [])),
                'contacts' => !empty($a['carddav_home']),
                'checkedAt' => (int) ($a['checked_at'] ?? 0),
                'server' => $a['provider'] === 'caldav' ? (string) parse_url((string) ($a['caldav_home'] ?? ''), PHP_URL_HOST) : '',
            ];
        }
        return Response::json(['ok' => true, 'accounts' => $out]);
    }

    /** Connects iCloud or a CalDAV server: discovery, test and save in one step. */
    public function connect(Request $req): Response
    {
        $in = $req->json();
        $provider = self::str($in, 'provider', 20);
        if (!in_array($provider, ['icloud', 'caldav'], true)) {
            throw new \InvalidArgumentException('provider');
        }
        $input = [];
        foreach (['label', 'username', 'password', 'url', 'auth_type', 'template'] as $k) {
            $input[$k] = self::str($in, $k, $k === 'password' ? 2000 : 500);
        }
        $account = $this->svc()->providers()->get($provider)->connect($input);
        $id = $this->svc()->accounts()->save($account);
        return Response::json([
            'ok' => true,
            'id' => $id,
            'calendars' => count((array) ($account['calendars'] ?? [])),
            'contacts' => !empty($account['carddav_home']),
        ]);
    }

    public function delete(Request $req): Response
    {
        $id = (int) ($req->json()['id'] ?? 0);
        $acc = $this->svc()->accounts()->get($id);
        if ($acc === null) {
            return Response::json(['ok' => true]);
        }
        $p = $this->svc()->providers()->get((string) $acc['provider']);
        if ($p instanceof GoogleProvider) {
            $p->revoke($acc); // be polite: tell Google the app no longer needs access
        }
        $this->svc()->accounts()->delete($id);
        return Response::json(['ok' => true]);
    }

    public function rename(Request $req): Response
    {
        $in = $req->json();
        $acc = $this->svc()->accounts()->get((int) ($in['id'] ?? 0));
        $label = self::str($in, 'label', 80);
        if ($acc === null || $label === '') {
            throw new \InvalidArgumentException('account');
        }
        $acc['label'] = $label;
        $this->svc()->accounts()->save($acc);
        return Response::json(['ok' => true]);
    }

    /** Lists the calendars again (new ones, colours, names); also the connection test for an existing account. */
    public function refresh(Request $req): Response
    {
        $acc = $this->svc()->accounts()->get((int) ($req->json()['id'] ?? 0));
        if ($acc === null) {
            throw new \InvalidArgumentException('account');
        }
        try {
            $backend = $this->svc()->providers()->get((string) $acc['provider'])->calendars($acc);
            $acc['calendars'] = $backend->calendars();
            $acc['status'] = 'ok';
            $acc['checked_at'] = time();
        } catch (DavException $e) {
            if ($e->reason === 'auth') {
                $acc['status'] = 'auth_error';
                $this->svc()->accounts()->save($acc);
            }
            throw $e;
        }
        $this->svc()->accounts()->save($acc);
        return Response::json(['ok' => true, 'calendars' => count($acc['calendars'])]);
    }
}
