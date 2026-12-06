<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Core;

/**
 * Security headers for every response. public/.htaccess sets the same
 * headers again, so static files (CSS, JS, fonts) get them too and a page
 * stays protected even if PHP fails before this runs.
 */
final class Headers
{
    /**
     * No inline scripts, no inline style attributes, nothing from other
     * hosts. Positions and colours are set from JavaScript through the CSSOM
     * (element.style), which a CSP without 'unsafe-inline' allows.
     */
    public const CSP = "default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; font-src 'self'; "
        . "connect-src 'self'; manifest-src 'self'; worker-src 'self'; object-src 'none'; base-uri 'none'; "
        . "form-action 'self'; frame-ancestors 'none'";

    /** @return array<string, string> */
    public static function all(bool $https): array
    {
        $h = [
            'Content-Security-Policy' => self::CSP,
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            // same-origin, not no-referrer: with no-referrer browsers send "Origin: null" on form posts,
            // which the CSRF origin check must refuse.
            'Referrer-Policy' => 'same-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=(), usb=(), interest-cohort=()',
            'Cross-Origin-Opener-Policy' => 'same-origin',
            'Cross-Origin-Resource-Policy' => 'same-origin',
            'X-Robots-Tag' => 'noindex, nofollow',
        ];
        if ($https) {
            $h['Strict-Transport-Security'] = 'max-age=31536000; includeSubDomains';
        }
        return $h;
    }

    public static function send(bool $https): void
    {
        if (headers_sent()) {
            return;
        }
        header_remove('X-Powered-By');
        foreach (self::all($https) as $k => $v) {
            header($k . ': ' . $v);
        }
    }
}
