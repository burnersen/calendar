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
 * Apple iCloud: Apple ID plus an app specific password (appleid.apple.com),
 * Basic auth. Discovery starts at caldav.icloud.com / contacts.icloud.com
 * and Apple answers with the user's own partition host (pXX-caldav...),
 * which is kept. Only *.icloud.com is ever contacted.
 */
final class IcloudProvider extends DavProvider
{
    public const HOSTS = ['*.icloud.com', 'icloud.com'];

    public function id(): string
    {
        return 'icloud';
    }

    protected function allowedHosts(): ?array
    {
        return self::HOSTS;
    }

    protected function auth(array &$account): Auth
    {
        return Auth::basic((string) ($account['username'] ?? ''), (string) ($account['password'] ?? ''));
    }

    public function connect(array $input): array
    {
        $user = trim($input['username'] ?? '');
        $pass = (string) preg_replace('/\s+/', '', $input['password'] ?? '');
        if ($user === '' || $pass === '') {
            throw new DavException('input', 'missing');
        }
        $account = [
            'provider' => 'icloud',
            'label' => trim($input['label'] ?? '') !== '' ? trim($input['label']) : 'iCloud',
            'username' => $user,
            'password' => $pass,
        ];
        return $this->discover($account, 'https://caldav.icloud.com/', 'https://contacts.icloud.com/');
    }
}
