<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Dav;

/**
 * Sends exactly one HTTP request, follows no redirect. Production uses
 * CurlTransport; tests use a fake that answers from recorded fixtures.
 */
interface Transport
{
    /**
     * @param array<string, string> $headers
     * @param array{resolve_ip?:string, auth?:array{type:string, user:string, pass:string}} $options
     */
    public function send(string $method, string $url, array $headers, string $body, array $options = []): HttpResponse;
}
