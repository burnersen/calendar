<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Dav;

/**
 * CardDAV, read only: address books and their contacts. The app only needs
 * names and birthdays, so it asks for exactly those properties where the
 * server supports that.
 */
final class CardDav
{
    public function __construct(public readonly DavClient $dav)
    {
    }

    /** @return list<array{url:string, name:string, ctag:string}> */
    public function listAddressBooks(string $home): array
    {
        $out = [];
        foreach ($this->dav->propfind($home, '<d:resourcetype/><d:displayname/><cs:getctag/>', 1) as $r) {
            if (!$r->contains('{' . MultiStatus::DAV . '}resourcetype', MultiStatus::CARDDAV, 'addressbook')) {
                continue;
            }
            $out[] = [
                'url' => DavClient::resolve($this->dav->lastUrl() ?: $home, $r->href),
                'name' => $r->text('{' . MultiStatus::DAV . '}displayname') ?? '',
                'ctag' => $r->text('{' . MultiStatus::CS . '}getctag') ?? '',
            ];
        }
        return $out;
    }

    /** @return list<string> vCards */
    public function fetchAll(string $bookUrl): array
    {
        $body = '<?xml version="1.0" encoding="utf-8"?>'
            . '<card:addressbook-query xmlns:d="DAV:" xmlns:card="' . MultiStatus::CARDDAV . '">'
            . '<d:prop><d:getetag/><card:address-data><card:prop name="UID"/><card:prop name="FN"/><card:prop name="N"/><card:prop name="BDAY"/></card:address-data></d:prop>'
            . '</card:addressbook-query>';
        try {
            return $this->cards($this->dav->report($bookUrl, $body, 1));
        } catch (DavException $e) {
            if (in_array($e->reason, ['auth', 'blocked'], true)) {
                throw $e;
            }
        }
        // Fallback for servers without addressbook-query: list hrefs, then multiget.
        $hrefs = [];
        foreach ($this->dav->propfind($bookUrl, '<d:getetag/>', 1) as $r) {
            if ($r->has('{' . MultiStatus::DAV . '}getetag')) {
                $hrefs[] = $r->href;
            }
        }
        $out = [];
        foreach (array_chunk($hrefs, 100) as $chunk) {
            $h = '';
            foreach ($chunk as $href) {
                $h .= '<d:href>' . MultiStatus::esc($href) . '</d:href>';
            }
            $mg = '<?xml version="1.0" encoding="utf-8"?><card:addressbook-multiget xmlns:d="DAV:" xmlns:card="' . MultiStatus::CARDDAV . '">'
                . '<d:prop><d:getetag/><card:address-data/></d:prop>' . $h . '</card:addressbook-multiget>';
            $out = array_merge($out, $this->cards($this->dav->report($bookUrl, $mg, 1)));
        }
        return $out;
    }

    /**
     * @param list<DavResource> $res
     * @return list<string>
     */
    private function cards(array $res): array
    {
        $out = [];
        foreach ($res as $r) {
            $d = $r->text('{' . MultiStatus::CARDDAV . '}address-data');
            if ($d !== null && $d !== '') {
                $out[] = $d;
            }
        }
        return $out;
    }
}
