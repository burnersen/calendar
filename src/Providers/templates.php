<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 *
 * Ready made settings for well known CalDAV servers. "url" is where
 * discovery starts; {user} is replaced with the user name, {server} means
 * the user types their own server address. Add your own servers in
 * config/provider-templates.php with the same layout; they are merged in
 * and survive updates.
 */

return [
    [
        'id' => 'nextcloud',
        'name' => 'Nextcloud',
        'url' => '{server}/remote.php/dav',
        'carddav' => '',
        'needs_server' => true,
        'hint' => 'tpl.nextcloud',
    ],
    [
        'id' => 'mailbox',
        'name' => 'mailbox.org',
        'url' => 'https://dav.mailbox.org/',
        'carddav' => 'https://dav.mailbox.org/',
        'needs_server' => false,
        'hint' => 'tpl.mailbox',
    ],
    [
        'id' => 'posteo',
        'name' => 'Posteo',
        'url' => 'https://posteo.de:8443/',
        'carddav' => 'https://posteo.de:8843/',
        'needs_server' => false,
        'hint' => 'tpl.posteo',
    ],
    [
        'id' => 'fastmail',
        'name' => 'Fastmail',
        'url' => 'https://caldav.fastmail.com/',
        'carddav' => 'https://carddav.fastmail.com/',
        'needs_server' => false,
        'hint' => 'tpl.fastmail',
    ],
    [
        'id' => 'synology',
        'name' => 'Synology',
        'url' => '{server}/',
        'carddav' => '',
        'needs_server' => true,
        'hint' => 'tpl.synology',
    ],
    [
        'id' => 'radicale',
        'name' => 'Radicale',
        'url' => '{server}/{user}/',
        'carddav' => '',
        'needs_server' => true,
        'hint' => 'tpl.radicale',
    ],
    [
        'id' => 'baikal',
        'name' => 'Baïkal',
        'url' => '{server}/dav.php',
        'carddav' => '',
        'needs_server' => true,
        'hint' => 'tpl.baikal',
    ],
];
