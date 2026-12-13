<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Dav;

/**
 * Reads a WebDAV multistatus answer (207). Every response becomes one
 * DavResource with its href, its found (200) properties and a status.
 * Parsing never loads external entities or touches the network.
 */
final class MultiStatus
{
    public const DAV = 'DAV:';
    public const CALDAV = 'urn:ietf:params:xml:ns:caldav';
    public const CARDDAV = 'urn:ietf:params:xml:ns:carddav';
    public const CS = 'http://calendarserver.org/ns/';
    public const APPLE = 'http://apple.com/ns/ical/';

    /** @return list<DavResource> */
    public static function parse(string $xml): array
    {
        if (trim($xml) === '') {
            return [];
        }
        $doc = new \DOMDocument();
        $prev = libxml_use_internal_errors(true);
        $ok = $doc->loadXML($xml, LIBXML_NONET | LIBXML_NOCDATA | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        if (!$ok || $doc->documentElement === null) {
            throw new DavException('protocol', 'invalid XML');
        }
        $out = [];
        foreach (self::children($doc->documentElement, self::DAV, 'response') as $resp) {
            $hrefEl = self::children($resp, self::DAV, 'href')[0] ?? null;
            if ($hrefEl === null) {
                continue;
            }
            $props = [];
            $status = 200;
            $direct = self::children($resp, self::DAV, 'status')[0] ?? null;
            if ($direct !== null) {
                $status = self::statusCode($direct->textContent);
            }
            foreach (self::children($resp, self::DAV, 'propstat') as $ps) {
                $st = self::children($ps, self::DAV, 'status')[0] ?? null;
                $code = $st !== null ? self::statusCode($st->textContent) : 200;
                if ($code < 200 || $code >= 300) {
                    continue;
                }
                foreach (self::children($ps, self::DAV, 'prop') as $prop) {
                    foreach ($prop->childNodes as $p) {
                        if ($p instanceof \DOMElement) {
                            $props['{' . ($p->namespaceURI ?? '') . '}' . $p->localName] = $p;
                        }
                    }
                }
            }
            $out[] = new DavResource(trim($hrefEl->textContent), $props, $status);
        }
        return $out;
    }

    /** @return list<\DOMElement> */
    public static function children(\DOMElement $el, string $ns, string $name): array
    {
        $out = [];
        foreach ($el->childNodes as $c) {
            if ($c instanceof \DOMElement && $c->namespaceURI === $ns && $c->localName === $name) {
                $out[] = $c;
            }
        }
        return $out;
    }

    private static function statusCode(string $line): int
    {
        return preg_match('~HTTP/\S+\s+(\d{3})~', $line, $m) ? (int) $m[1] : 0;
    }

    /** XML escaping for values put into request bodies. */
    public static function esc(string $s): string
    {
        return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
