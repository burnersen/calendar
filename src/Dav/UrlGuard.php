<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Dav;

/**
 * SSRF protection. Users can type any server address for "own CalDAV
 * server", so before every single request (also after each redirect):
 *   - only https, only port 443 (plus ports the admin allowed),
 *   - the host must be on the allow list when there is one,
 *   - the name is resolved and EVERY address must be public; private,
 *     loopback, link local, reserved and multicast ranges are refused,
 *   - the returned address is then pinned for the connection
 *     (CURLOPT_RESOLVE), so a second DNS answer cannot swap in an internal
 *     address between the check and the connect (DNS rebinding).
 */
final class UrlGuard
{
    /** @var \Closure(string): list<string> */
    private \Closure $resolver;

    /**
     * @param list<string>|null $allowedHosts null = any public host; patterns like "*.icloud.com"
     * @param list<int> $extraPorts
     * @param list<string> $internal origins like "http://192.168.1.5:5232" the admin trusts
     *        explicitly (config file only): they skip the public address and https rules
     */
    public function __construct(
        private readonly ?array $allowedHosts = null,
        private readonly array $extraPorts = [],
        ?\Closure $resolver = null,
        private readonly array $internal = [],
    ) {
        $this->resolver = $resolver ?? static function (string $host): array {
            $all = @gethostbynamel($host) ?: [];
            if (function_exists('dns_get_record')) {
                foreach (@dns_get_record($host, DNS_AAAA) ?: [] as $r) {
                    if (!empty($r['ipv6'])) {
                        $all[] = (string) $r['ipv6'];
                    }
                }
            }
            return array_values(array_unique($all));
        };
    }

    /** Checks a URL and returns the address to pin the connection to. */
    public function check(string $url): string
    {
        $p = parse_url($url);
        if (is_array($p) && $this->internal !== [] && !empty($p['host']) && !isset($p['user'])) {
            $scheme = strtolower($p['scheme'] ?? '');
            $origin = $scheme . '://' . strtolower($p['host']) . ':' . (int) ($p['port'] ?? ($scheme === 'http' ? 80 : 443));
            foreach ($this->internal as $o) {
                $op = parse_url(strtolower(trim($o)));
                if (is_array($op) && isset($op['scheme'], $op['host']) && $origin === $op['scheme'] . '://' . $op['host'] . ':' . (int) ($op['port'] ?? ($op['scheme'] === 'http' ? 80 : 443))) {
                    $h = trim($p['host'], '[]');
                    return filter_var($h, FILTER_VALIDATE_IP) ? $h : (($this->resolver)($h)[0] ?? throw new DavException('dns', 'name not found'));
                }
            }
        }
        if (!is_array($p) || strtolower($p['scheme'] ?? '') !== 'https' || empty($p['host'])) {
            throw new DavException('blocked', 'only https');
        }
        if (isset($p['user']) || isset($p['pass'])) {
            throw new DavException('blocked', 'credentials in url');
        }
        $port = (int) ($p['port'] ?? 443);
        if ($port !== 443 && !in_array($port, $this->extraPorts, true)) {
            throw new DavException('blocked', 'port not allowed');
        }
        $host = strtolower(trim($p['host'], '[]'));
        if (preg_match('/[^\x20-\x7e]/', $host) && function_exists('idn_to_ascii')) {
            $a = idn_to_ascii($host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);
            if (is_string($a) && $a !== '') {
                $host = $a;
            }
        }
        if ($this->allowedHosts !== null && !self::hostAllowed($host, $this->allowedHosts)) {
            throw new DavException('blocked', 'host not on allow list');
        }
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            if (!self::ipIsPublic($host)) {
                throw new DavException('blocked', 'private address');
            }
            return $host;
        }
        if ($host === 'localhost' || !str_contains($host, '.') || str_ends_with($host, '.local') || str_ends_with($host, '.internal') || str_ends_with($host, '.localhost')) {
            throw new DavException('blocked', 'local name');
        }
        $ips = ($this->resolver)($host);
        if ($ips === []) {
            throw new DavException('dns', 'name not found');
        }
        foreach ($ips as $ip) {
            if (!self::ipIsPublic($ip)) {
                throw new DavException('blocked', 'private address');
            }
        }
        return $ips[0];
    }

    /** @param list<string> $patterns */
    public static function hostAllowed(string $host, array $patterns): bool
    {
        $host = strtolower(rtrim($host, '.'));
        foreach ($patterns as $pat) {
            $pat = strtolower(trim($pat));
            if ($pat === $host) {
                return true;
            }
            if (str_starts_with($pat, '*.') && str_ends_with($host, substr($pat, 1)) && strlen($host) > strlen($pat) - 1) {
                return true;
            }
        }
        return false;
    }

    /** True only for a public unicast address. IPv4 inside IPv6 is unpacked and checked as IPv4. */
    public static function ipIsPublic(string $ip): bool
    {
        $bin = @inet_pton($ip);
        if ($bin === false) {
            return false;
        }
        if (strlen($bin) === 16) {
            $v4 = null;
            if (strncmp($bin, str_repeat("\0", 10) . "\xff\xff", 12) === 0 || strncmp($bin, str_repeat("\0", 12), 12) === 0
                || strncmp($bin, "\x00\x64\xff\x9b" . str_repeat("\0", 8), 12) === 0) {
                $v4 = substr($bin, 12, 4); // ::ffff:a.b.c.d, ::a.b.c.d, NAT64 64:ff9b::/96
            } elseif (strncmp($bin, "\x00\x64\xff\x9b\x00\x01", 6) === 0) {
                return false; // local NAT64 64:ff9b:1::/48
            } elseif (strncmp($bin, "\x20\x02", 2) === 0) {
                $v4 = substr($bin, 2, 4); // 6to4 2002::/16
            } elseif (strncmp($bin, "\x20\x01\x00\x00", 4) === 0) {
                return false; // Teredo 2001::/32
            } elseif (strncmp($bin, "\x20\x01\x0d\xb8", 4) === 0) {
                return false; // documentation 2001:db8::/32
            }
            if ($v4 !== null) {
                if ($v4 === "\0\0\0\0" || $v4 === "\0\0\0\1") {
                    return false;
                }
                $ip = (string) inet_ntop($v4);
            } else {
                $b0 = ord($bin[0]);
                $b1 = ord($bin[1]);
                if (($b0 & 0xFE) === 0xFC) {
                    return false; // fc00::/7 unique local
                }
                if ($b0 === 0xFE && ($b1 & 0xC0) === 0x80) {
                    return false; // fe80::/10 link local
                }
                if ($b0 === 0xFE && ($b1 & 0xC0) === 0xC0) {
                    return false; // fec0::/10 site local (old)
                }
                if ($b0 === 0xFF) {
                    return false; // multicast
                }
            }
        }
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return false;
        }
        if (!str_contains($ip, ':')) {
            $n = ip2long($ip);
            if ($n === false) {
                return false;
            }
            $ranges = [
                [0x00000000, 0xFF000000], // 0.0.0.0/8
                [0x0A000000, 0xFF000000], // 10/8
                [0x64400000, 0xFFC00000], // 100.64/10 carrier NAT
                [0x7F000000, 0xFF000000], // 127/8
                [0xA9FE0000, 0xFFFF0000], // 169.254/16
                [0xAC100000, 0xFFF00000], // 172.16/12
                [0xC0000000, 0xFFFFFF00], // 192.0.0/24
                [0xC0000200, 0xFFFFFF00], // 192.0.2/24 documentation
                [0xC0A80000, 0xFFFF0000], // 192.168/16
                [0xC6120000, 0xFFFE0000], // 198.18/15 benchmarking
                [0xC6336400, 0xFFFFFF00], // 198.51.100/24 documentation
                [0xCB007100, 0xFFFFFF00], // 203.0.113/24 documentation
                [0xE0000000, 0xF0000000], // 224/4 multicast
                [0xF0000000, 0xF0000000], // 240/4 reserved and broadcast
            ];
            foreach ($ranges as [$net, $mask]) {
                if (($n & $mask) === $net) {
                    return false;
                }
            }
        }
        return true;
    }
}
