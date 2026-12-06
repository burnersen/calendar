<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Providers;

/** All providers by id. A new provider is one more entry here. */
final class Registry
{
    /** @var array<string, Provider> */
    private array $providers = [];

    public function add(Provider $p): void
    {
        $this->providers[$p->id()] = $p;
    }

    public function get(string $id): Provider
    {
        if (!isset($this->providers[$id])) {
            throw new \InvalidArgumentException('unknown provider');
        }
        return $this->providers[$id];
    }

    /** @return list<string> ids of providers that can be used now */
    public function available(): array
    {
        $out = [];
        foreach ($this->providers as $id => $p) {
            if ($p->available()) {
                $out[] = $id;
            }
        }
        return $out;
    }
}
