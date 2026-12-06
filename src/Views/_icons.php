<?php
/*
 * Calendar (https://github.com/burnersen/calendar), AGPL-3.0-only
 * The icon sprite of the app: simple 24px line icons, referenced as <use href="#i-name">.
 */
$icons = [
    'menu' => '<path d="M4 7h16M4 12h16M4 17h16"/>',
    'x' => '<path d="M6 6l12 12M18 6L6 18"/>',
    'plus' => '<path d="M12 5v14M5 12h14"/>',
    'check' => '<path d="M5 12.5l4.5 4.5L19 7.5"/>',
    'chevron-left' => '<path d="M14.5 5.5L8 12l6.5 6.5"/>',
    'chevron-right' => '<path d="M9.5 5.5L16 12l-6.5 6.5"/>',
    'search' => '<circle cx="11" cy="11" r="6.5"/><path d="M16 16l4.5 4.5"/>',
    'calendar' => '<rect x="3.5" y="5" width="17" height="15.5" rx="2.5"/><path d="M3.5 10h17M8 3v4M16 3v4"/>',
    'event' => '<rect x="3.5" y="5" width="17" height="15.5" rx="2.5"/><path d="M3.5 10h17M8 3v4M16 3v4"/><rect x="7.5" y="13" width="4" height="3.5" rx=".8"/>',
    'today' => '<rect x="3.5" y="5" width="17" height="15.5" rx="2.5"/><path d="M8 3v4M16 3v4"/><circle cx="12" cy="13.5" r="2.5"/>',
    'day' => '<rect x="4" y="4" width="16" height="16" rx="2.5"/><path d="M8 9h8M8 13h5"/>',
    'week' => '<rect x="3.5" y="4" width="17" height="16" rx="2.5"/><path d="M8.5 4v16M12 4v16M15.5 4v16"/>',
    'month' => '<rect x="3.5" y="4" width="17" height="16" rx="2.5"/><path d="M3.5 9.5h17M3.5 15h17M9 4v16M15 4v16"/>',
    'year' => '<rect x="3.5" y="3.5" width="7" height="7" rx="1.5"/><rect x="13.5" y="3.5" width="7" height="7" rx="1.5"/><rect x="3.5" y="13.5" width="7" height="7" rx="1.5"/><rect x="13.5" y="13.5" width="7" height="7" rx="1.5"/>',
    'agenda' => '<path d="M9 6h11M9 12h11M9 18h11"/><circle cx="4.5" cy="6" r="1"/><circle cx="4.5" cy="12" r="1"/><circle cx="4.5" cy="18" r="1"/>',
    'repeat' => '<path d="M17 3l3 3-3 3"/><path d="M4 11V9a3 3 0 013-3h13"/><path d="M7 21l-3-3 3-3"/><path d="M20 13v2a3 3 0 01-3 3H4"/>',
    'forward' => '<path d="M5 12h12M13 7l5 5-5 5"/>',
    'bell' => '<path d="M6 16V11a6 6 0 0112 0v5l1.5 2h-15z"/><path d="M10 20.5a2 2 0 004 0"/>',
    'pin' => '<path d="M12 21s-6.5-6-6.5-11a6.5 6.5 0 0113 0c0 5-6.5 11-6.5 11z"/><circle cx="12" cy="10" r="2.3"/>',
    'link' => '<path d="M10 14a4 4 0 005.7 0l3-3a4 4 0 00-5.7-5.7l-1 1"/><path d="M14 10a4 4 0 00-5.7 0l-3 3a4 4 0 005.7 5.7l1-1"/>',
    'notes' => '<path d="M6 3.5h9l4 4V20a.5.5 0 01-.5.5h-12.5a.5.5 0 01-.5-.5V4a.5.5 0 01.5-.5z"/><path d="M14.5 3.5V8H19M8.5 12h7M8.5 16h5"/>',
    'people' => '<circle cx="9" cy="8.5" r="3.2"/><path d="M3 20c.6-3.4 3-5.5 6-5.5s5.4 2.1 6 5.5"/><path d="M15.5 5.6a3 3 0 010 5.8M17.5 14.8c1.8.7 3 2.5 3.5 5.2"/>',
    'user' => '<circle cx="12" cy="8.5" r="3.8"/><path d="M4.5 20.5c.8-4 3.7-6.3 7.5-6.3s6.7 2.3 7.5 6.3"/>',
    'sun' => '<circle cx="12" cy="12" r="4"/><path d="M12 2.5v2.3M12 19.2v2.3M2.5 12h2.3M19.2 12h2.3M5.3 5.3l1.6 1.6M17.1 17.1l1.6 1.6M5.3 18.7l1.6-1.6M17.1 6.9l1.6-1.6"/>',
    'moon' => '<path d="M19.5 14.5A8 8 0 019.5 4.5a8 8 0 1010 10z"/>',
    'contrast' => '<circle cx="12" cy="12" r="8.5"/><path d="M12 3.5v17a8.5 8.5 0 000-17z" fill="currentColor" stroke="none"/>',
    'coffee' => '<path d="M4.5 9h12v5a5 5 0 01-5 5h-2a5 5 0 01-5-5z"/><path d="M16.5 10.5h1.5a2.5 2.5 0 010 5h-1.8M8 3.5v2.5M12 3.5v2.5"/>',
    'cake' => '<path d="M4.5 20.5v-6.5a2 2 0 012-2h11a2 2 0 012 2v6.5z"/><path d="M4.5 16c1.5 1.2 3 1.2 4.5 0s3-1.2 4.5 0 3 1.2 4.5 0 1.5-.6 1.5-.6M12 12V8.5"/><path d="M12 3.5c1 1.2 1.2 2.2 0 3.2-1.2-1-1-2 0-3.2z"/>',
    'flag' => '<path d="M5.5 21V4M5.5 4.5h11l-2 4 2 4h-11"/>',
    'trash' => '<path d="M4.5 6.5h15M9.5 6.5V4.5h5v2M6.5 6.5l1 13.5h9l1-13.5M10 10.5v6M14 10.5v6"/>',
    'edit' => '<path d="M15 5l4 4L8.5 19.5H4.5v-4z"/><path d="M13 7l4 4"/>',
    'copy' => '<rect x="8.5" y="8.5" width="11.5" height="11.5" rx="2"/><path d="M15.5 8.5V6a2 2 0 00-2-2H6a2 2 0 00-2 2v7.5a2 2 0 002 2h2.5"/>',
    'lock' => '<rect x="5" y="10.5" width="14" height="10" rx="2"/><path d="M8 10.5V8a4 4 0 018 0v2.5"/>',
    'unlock' => '<rect x="5" y="10.5" width="14" height="10" rx="2"/><path d="M8 10.5V8a4 4 0 017.6-1.7"/>',
    'key' => '<circle cx="8" cy="15" r="4"/><path d="M11 12.2L19.5 3.7M16.5 6.7l2.5 2.5M14 9.2l2 2"/>',
    'shield' => '<path d="M12 3l7.5 3v5.5c0 4.7-3.2 8.2-7.5 9.5-4.3-1.3-7.5-4.8-7.5-9.5V6z"/><path d="M8.8 12.2l2.3 2.3 4.2-4.5"/>',
    'settings' => '<circle cx="12" cy="12" r="3"/><path d="M12 2.8l1.6 2.4 2.8-.7.7 2.8 2.4 1.6-1.3 2.6 1.3 2.6-2.4 1.6-.7 2.8-2.8-.7L12 21.2l-1.6-2.4-2.8.7-.7-2.8-2.4-1.6 1.3-2.6L4.5 9.9l2.4-1.6.7-2.8 2.8.7z"/>',
    'eye' => '<path d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12z"/><circle cx="12" cy="12" r="3"/>',
    'cloud' => '<path d="M7 18.5h10.5a4 4 0 00.5-8 6 6 0 00-11.5-1.5A4.8 4.8 0 007 18.5z"/>',
    'cloud-off' => '<path d="M7 18.5h10.5M20.3 16.5a4 4 0 00-2.3-6 6 6 0 00-9-4.2M6.5 9A4.8 4.8 0 007 18.5M3.5 3.5l17 17"/>',
    'sync' => '<path d="M19.5 12a7.5 7.5 0 01-13 5.1M4.5 12a7.5 7.5 0 0113-5.1"/><path d="M17.5 3.5v3.6h-3.6M6.5 20.5v-3.6h3.6"/>',
    'refresh' => '<path d="M19.5 12a7.5 7.5 0 11-2.2-5.3"/><path d="M19.5 4v4h-4"/>',
    'alert' => '<path d="M12 3.5l9.5 16.5h-19z"/><path d="M12 10v4.5M12 17.3v.2"/>',
    'info' => '<circle cx="12" cy="12" r="8.5"/><path d="M12 11v5.5M12 7.8v.2"/>',
    'more' => '<circle cx="5.5" cy="12" r="1.2"/><circle cx="12" cy="12" r="1.2"/><circle cx="18.5" cy="12" r="1.2"/>',
    'logout' => '<path d="M14 4.5H6a1.5 1.5 0 00-1.5 1.5v12A1.5 1.5 0 006 19.5h8M10 12h10.5M17 8.5l3.5 3.5-3.5 3.5"/>',
    'download' => '<path d="M12 4v11M7.5 11l4.5 4.5 4.5-4.5M4.5 19.5h15"/>',
    'block' => '<circle cx="12" cy="12" r="8.5"/><path d="M6 6l12 12"/>',
    'server' => '<rect x="4" y="4" width="16" height="7" rx="1.8"/><rect x="4" y="13" width="16" height="7" rx="1.8"/><path d="M7.5 7.5h.1M7.5 16.5h.1M11 7.5h5M11 16.5h5"/>',
    'apple' => '<path d="M16.4 12.6c0-2.3 1.9-3.4 2-3.5-1.1-1.6-2.8-1.8-3.4-1.8-1.4-.2-2.8.9-3.5.9s-1.8-.8-3-.8C7 7.4 5.5 8.3 4.7 9.7c-1.7 2.9-.4 7.3 1.2 9.6.8 1.2 1.8 2.4 3 2.4s1.7-.8 3.1-.8 1.9.8 3.1.8 2.1-1.2 2.8-2.4c.9-1.3 1.3-2.6 1.3-2.7-.1 0-2.7-1-2.8-4z"/><path d="M14.2 5.4c.6-.8 1.1-1.9.9-2.9-.9 0-2 .6-2.7 1.4-.6.7-1.1 1.8-1 2.8 1 .1 2.1-.5 2.8-1.3z"/>',
    'google' => '<path d="M20.5 12.2c0-.6-.1-1.2-.2-1.7H12v3.3h4.8a4.1 4.1 0 01-1.8 2.7v2.2h2.9c1.7-1.6 2.6-3.9 2.6-6.5z"/><path d="M12 21c2.4 0 4.4-.8 5.9-2.2l-2.9-2.2c-.8.5-1.8.9-3 .9-2.3 0-4.3-1.6-5-3.7h-3v2.3A9 9 0 0012 21z"/><path d="M7 13.8a5.4 5.4 0 010-3.5V8H4a9 9 0 000 8z"/><path d="M12 6.6c1.3 0 2.5.5 3.4 1.3l2.5-2.5A9 9 0 004 8l3 2.3c.7-2.1 2.7-3.7 5-3.7z"/>',
];
?>
<svg xmlns="http://www.w3.org/2000/svg" class="sprite" aria-hidden="true" focusable="false">
<?php foreach ($icons as $name => $paths): ?>
  <symbol id="i-<?= $name ?>" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><?= $paths ?></symbol>
<?php endforeach; ?>
</svg>
