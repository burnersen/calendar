<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Providers;

/** Read only access to contacts, for birthdays. */
interface ContactsBackend
{
    /** A cheap fingerprint that changes when any address book changes. */
    public function fingerprint(): string;

    /** @return list<string> vCards */
    public function cards(): array;
}
