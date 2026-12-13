<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Providers;

use Calendar\Dav\CardDav;

/** ContactsBackend for every CardDAV server. */
final class CardDavBackend implements ContactsBackend
{
    /** @var list<array{url:string, name:string, ctag:string}>|null */
    private ?array $books = null;

    public function __construct(private readonly CardDav $carddav, private readonly string $home)
    {
    }

    /** @return list<array{url:string, name:string, ctag:string}> */
    private function books(): array
    {
        return $this->books ??= $this->carddav->listAddressBooks($this->home);
    }

    public function fingerprint(): string
    {
        $parts = [];
        foreach ($this->books() as $b) {
            $parts[] = $b['url'] . '=' . $b['ctag'];
        }
        // Without a ctag nothing tells us about changes: then the cache simply expires by age.
        return hash('sha256', implode('|', $parts));
    }

    public function cards(): array
    {
        $out = [];
        foreach ($this->books() as $b) {
            $out = array_merge($out, $this->carddav->fetchAll($b['url']));
        }
        return $out;
    }
}
