<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Providers;

use Calendar\Dav\Auth;
use Calendar\Dav\DavException;

/**
 * Any standard CalDAV/CardDAV server (Nextcloud, mailbox.org, Posteo,
 * Fastmail, Synology, Radicale, Baikal, ...). The user types a server
 * address or just a domain; discovery does the rest. The admin can switch
 * this off or limit it to a list of domains.
 */
final class GenericCalDavProvider extends DavProvider
{
    /**
     * @param 'on'|'off'|'list'|string $policy
     * @param list<string> $domains
     */
    public function __construct(\Closure $httpFactory, \Closure $rateHook, private readonly string $policy, private readonly array $domains)
    {
        parent::__construct($httpFactory, $rateHook);
    }

    public function id(): string
    {
        return 'caldav';
    }

    public function available(): bool
    {
        return $this->policy !== 'off';
    }

    protected function allowedHosts(): ?array
    {
        if ($this->policy !== 'list') {
            return null;
        }
        $out = [];
        foreach ($this->domains as $d) {
            $out[] = $d;
            $out[] = '*.' . $d;
        }
        return $out;
    }

    protected function extraPorts(array $account): array
    {
        // Ports of a built in template are known good; anything else needs the admin's extra_ports.
        $t = Templates::find((string) ($account['template'] ?? ''));
        if ($t === null) {
            return [];
        }
        $ports = [];
        foreach ([$t['url'], $t['carddav']] as $u) {
            $port = parse_url(str_replace('{server}', 'https://x.invalid', $u), PHP_URL_PORT);
            if (is_int($port) && !str_contains($u, '{server}')) {
                $ports[] = $port;
            }
        }
        return $ports;
    }

    protected function auth(array &$account): Auth
    {
        $type = (string) ($account['auth_type'] ?? 'any');
        $user = (string) ($account['username'] ?? '');
        $pass = (string) ($account['password'] ?? '');
        return match ($type) {
            'basic' => Auth::basic($user, $pass),
            'digest' => Auth::digest($user, $pass),
            'bearer' => Auth::bearer($pass),
            default => Auth::any($user, $pass),
        };
    }

    public function connect(array $input): array
    {
        if (!$this->available()) {
            throw new DavException('blocked', 'custom servers disabled');
        }
        $url = trim($input['url'] ?? '');
        $user = trim($input['username'] ?? '');
        $pass = (string) ($input['password'] ?? '');
        $type = in_array($input['auth_type'] ?? 'any', ['any', 'basic', 'digest', 'bearer'], true) ? ($input['auth_type'] ?? 'any') : 'any';
        if ($url === '' || $pass === '' || ($user === '' && $type !== 'bearer')) {
            throw new DavException('input', 'missing');
        }
        $template = Templates::find($input['template'] ?? '');
        $url = Templates::fillUrl($url, $user);
        $host = (string) parse_url(preg_match('~^https?://~i', $url) ? $url : 'https://' . $url, PHP_URL_HOST);
        $account = [
            'provider' => 'caldav',
            'label' => trim($input['label'] ?? '') !== '' ? trim($input['label']) : ($template['name'] ?? $host),
            'template' => $template['id'] ?? '',
            'server_url' => $url,
            'username' => $user,
            'password' => $pass,
            'auth_type' => $type,
        ];
        $cardStart = $template !== null && ($template['carddav'] ?? '') !== '' ? Templates::fillUrl((string) $template['carddav'], $user) : $url;
        return $this->discover($account, $url, $cardStart);
    }
}
