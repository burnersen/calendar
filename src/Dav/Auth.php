<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Dav;

/** How to authenticate against a server: none, basic, digest, either (any) or a bearer token. */
final class Auth
{
    private function __construct(
        public readonly string $type,
        public readonly string $user = '',
        public readonly string $pass = '',
        public readonly string $token = '',
    ) {
    }

    public static function none(): self
    {
        return new self('none');
    }

    public static function basic(string $user, string $pass): self
    {
        return new self('basic', $user, $pass);
    }

    public static function digest(string $user, string $pass): self
    {
        return new self('digest', $user, $pass);
    }

    /** Let cURL pick basic or digest, whatever the server offers. */
    public static function any(string $user, string $pass): self
    {
        return new self('any', $user, $pass);
    }

    public static function bearer(string $token): self
    {
        return new self('bearer', '', '', $token);
    }
}
