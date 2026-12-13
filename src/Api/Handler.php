<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Api;

use Calendar\App;
use Calendar\Core\Request;
use Calendar\Web\Context;
use Calendar\Web\UserServices;

/** Base of every API handler: access to the app, the caller and their services. */
abstract class Handler
{
    public function __construct(
        protected readonly App $app,
        protected readonly Context $ctx,
        protected readonly ?UserServices $services,
    ) {
    }

    protected function svc(): UserServices
    {
        if ($this->services === null) {
            throw new \LogicException('not signed in');
        }
        return $this->services;
    }

    protected function ip(Request $req): string
    {
        /** @var list<string> $proxies */
        $proxies = (array) $this->app->config->get('trusted_proxies', []);
        return $req->ip($proxies);
    }

    /** @param array<string, mixed> $in */
    protected static function str(array $in, string $key, int $max = 500): string
    {
        $v = $in[$key] ?? '';
        return is_scalar($v) ? mb_substr(trim((string) $v), 0, $max) : '';
    }

    protected static function date(string $s): \DateTimeImmutable
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $s)) {
            throw new \InvalidArgumentException('bad date');
        }
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $s);
        if ($d === false) {
            throw new \InvalidArgumentException('bad date');
        }
        return $d;
    }
}
