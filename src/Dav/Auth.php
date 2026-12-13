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

    /** For "any": the scheme that worked ("basic" or "digest"), once known. */
    public ?string $resolved = null;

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

    /**
     * Whatever the server offers. Basic is sent right away (no extra round
     * trip, and many servers delay every failed login by a second); only
     * when the server answers 401 with a Digest challenge does the client
     * switch, and remembers that in $resolved for the following requests.
     */
    public static function any(string $user, string $pass): self
    {
        return new self('any', $user, $pass);
    }

    public static function bearer(string $token): self
    {
        return new self('bearer', '', '', $token);
    }
}
