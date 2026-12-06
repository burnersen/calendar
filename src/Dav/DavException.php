<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Dav;

/**
 * A failure talking to a calendar server. $reason is a stable code the
 * interface turns into a readable message:
 *   blocked     address not allowed (private network, wrong port, not https)
 *   dns         name not found
 *   network     no connection, timeout, TLS error
 *   auth        401: access invalid or revoked
 *   forbidden   403
 *   notfound    404 / 410
 *   conflict    412: changed elsewhere meanwhile
 *   ratelimit   429 after all retries, or our own per account limit
 *   server      5xx after all retries
 *   redirects   too many redirects
 *   protocol    answer we cannot understand
 */
final class DavException extends \RuntimeException
{
    public function __construct(public readonly string $reason, string $message = '', public readonly int $status = 0)
    {
        parent::__construct($message !== '' ? $message : $reason);
    }
}
