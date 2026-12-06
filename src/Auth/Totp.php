<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Auth;

/**
 * Two factor codes as every authenticator app shows them (TOTP, RFC 6238,
 * SHA1, 6 digits, 30 seconds). A code that was used once is refused after
 * that: the last used time step is stored with the user.
 */
final class Totp
{
    private const ABC = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function base32Encode(string $bin): string
    {
        $bits = '';
        foreach (str_split($bin) as $c) {
            $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 5) as $chunk) {
            if ($chunk !== '') {
                $out .= self::ABC[bindec(str_pad($chunk, 5, '0'))];
            }
        }
        return $out;
    }

    public static function base32Decode(string $s): string
    {
        $s = strtoupper((string) preg_replace('/[^A-Za-z2-7]/', '', $s));
        $bits = '';
        foreach (str_split($s) as $c) {
            $p = strpos(self::ABC, $c);
            if ($p !== false) {
                $bits .= str_pad(decbin($p), 5, '0', STR_PAD_LEFT);
            }
        }
        $out = '';
        foreach (str_split($bits, 8) as $chunk) {
            if (strlen($chunk) === 8) {
                $out .= chr((int) bindec($chunk));
            }
        }
        return $out;
    }

    public static function newSecret(): string
    {
        return self::base32Encode(random_bytes(20));
    }

    public static function uri(string $secret, string $issuer, string $account): string
    {
        return 'otpauth://totp/' . rawurlencode($issuer) . ':' . rawurlencode($account)
            . '?secret=' . $secret . '&issuer=' . rawurlencode($issuer) . '&algorithm=SHA1&digits=6&period=30';
    }

    public static function codeAt(string $secretBin, int $counter): string
    {
        $h = hash_hmac('sha1', pack('N2', $counter >> 32, $counter & 0xffffffff), $secretBin, true);
        $o = ord($h[19]) & 0x0f;
        $part = unpack('N', substr($h, $o, 4));
        $n = (((int) ($part[1] ?? 0)) & 0x7fffffff) % 1000000;
        return str_pad((string) $n, 6, '0', STR_PAD_LEFT);
    }

    /**
     * Checks a code with one step of tolerance either way (clocks drift).
     * Returns the matching time step, or 0. Store it and pass it as
     * $lastCounter next time.
     */
    public static function verify(string $secret, string $code, int $lastCounter, ?int $now = null): int
    {
        $code = (string) preg_replace('/\D/', '', $code);
        $bin = self::base32Decode($secret);
        if (strlen($code) !== 6 || strlen($bin) < 10) {
            return 0;
        }
        $step = intdiv($now ?? time(), 30);
        $hit = 0;
        for ($c = $step - 1; $c <= $step + 1; $c++) {
            if (hash_equals(self::codeAt($bin, $c), $code) && $c > $lastCounter) {
                $hit = $c;
            }
        }
        return $hit;
    }

    /** QR code as SVG markup, made on the server: the secret never goes to a foreign service. */
    public static function qrSvg(string $uri): string
    {
        $renderer = new \BaconQrCode\Renderer\ImageRenderer(
            new \BaconQrCode\Renderer\RendererStyle\RendererStyle(220, 2),
            new \BaconQrCode\Renderer\Image\SvgImageBackEnd()
        );
        $svg = (new \BaconQrCode\Writer($renderer))->writeString($uri);
        // Drop the XML prolog so it can sit inside the HTML page.
        return (string) preg_replace('~^<\?xml[^>]*>\s*~', '', $svg);
    }
}
