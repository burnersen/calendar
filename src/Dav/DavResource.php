<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Dav;

/** One response of a multistatus: href, properties (Clark notation) and status. */
final class DavResource
{
    /** @param array<string, \DOMElement> $props */
    public function __construct(
        public readonly string $href,
        public readonly array $props,
        public readonly int $status,
    ) {
    }

    public function has(string $clark): bool
    {
        return isset($this->props[$clark]);
    }

    public function text(string $clark): ?string
    {
        return isset($this->props[$clark]) ? trim($this->props[$clark]->textContent) : null;
    }

    /** The href inside a property like current-user-principal or calendar-home-set. */
    public function href(string $clark): ?string
    {
        $all = $this->hrefs($clark);
        return $all[0] ?? null;
    }

    /** @return list<string> */
    public function hrefs(string $clark): array
    {
        if (!isset($this->props[$clark])) {
            return [];
        }
        $out = [];
        foreach ($this->props[$clark]->getElementsByTagNameNS(MultiStatus::DAV, 'href') as $h) {
            $out[] = trim($h->textContent);
        }
        return $out;
    }

    /** Whether a property contains an element, e.g. resourcetype contains {caldav}calendar. */
    public function contains(string $clark, string $childNs, string $childName): bool
    {
        if (!isset($this->props[$clark])) {
            return false;
        }
        return $this->props[$clark]->getElementsByTagNameNS($childNs, $childName)->length > 0;
    }

    /** supported-calendar-component-set as a list like ['VEVENT', 'VTODO']. */
    public function components(): ?array
    {
        $clark = '{' . MultiStatus::CALDAV . '}supported-calendar-component-set';
        if (!isset($this->props[$clark])) {
            return null;
        }
        $out = [];
        foreach ($this->props[$clark]->getElementsByTagNameNS(MultiStatus::CALDAV, 'comp') as $c) {
            if ($c instanceof \DOMElement) {
                $out[] = strtoupper($c->getAttribute('name'));
            }
        }
        return $out;
    }

    /** current-user-privilege-set: may the user write here? */
    public function canWrite(): bool
    {
        $clark = '{' . MultiStatus::DAV . '}current-user-privilege-set';
        if (!isset($this->props[$clark])) {
            return true; // servers that do not say usually allow it; a 403 later is handled
        }
        foreach (['write', 'write-content', 'all', 'bind'] as $priv) {
            if ($this->props[$clark]->getElementsByTagNameNS(MultiStatus::DAV, $priv)->length > 0) {
                return true;
            }
        }
        return false;
    }
}
