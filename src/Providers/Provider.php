<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Providers;

/**
 * One kind of calendar service (iCloud, Google, own CalDAV server, later
 * maybe Microsoft). A provider knows how to set an account up and how to
 * open its backends; everything else in the app only sees the backends.
 *
 * $account is the decrypted account record (see Accounts\AccountStore).
 * Providers may change it (for example a refreshed OAuth token); the
 * caller saves it afterwards when $account['_dirty'] is set.
 */
interface Provider
{
    public function id(): string;

    /** Whether this provider can be used right now (Google needs a client id). */
    public function available(): bool;

    /**
     * Sets up a new account from what the user entered and runs discovery.
     * Throws DavException with a reason the interface can explain.
     *
     * @param array<string, string> $input
     * @return array<string, mixed> the account record to store
     */
    public function connect(array $input): array;

    /** @param array<string, mixed> $account */
    public function calendars(array &$account): CalendarBackend;

    /** @param array<string, mixed> $account */
    public function contacts(array &$account): ?ContactsBackend;
}
