# Changelog

All notable changes are listed here. Format: [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
versions follow [Semantic Versioning](https://semver.org/).

## [Unreleased]

## [1.1.22] - 2026-12-17

### Fixed
- Saving failed with "Die Seite war zu lange offen" after the app had been
  closed (session over, signed in again by "stay signed in"). The new
  session got its CSRF token only after it was already closed, so the token
  the app received was never stored. The token is now stored first. Since
  1.1.19 the app starts from its copy, so this sign in happens on API
  requests; 1.1.21 added one more request at the start, which made it
  happen nearly every time.
- If a change is still refused for its token, the app fetches the current
  token once and sends the change again, without a message.

## [1.1.21] - 2026-12-16

### Fixed
- The app could stop opening at all (a browser error page, even online)
  when a new version arrived while you were signed out: the service worker
  kept the redirect to the sign in page as "the app page". It now keeps only
  the real app page and repairs an affected copy by itself.
- First start after an update on a poor connection no longer waits for the
  texts of the new version: the service worker now stores them with the
  update, and otherwise the app starts with the texts it has after 2.5 s.
- Requests now give up after a while (reads 10 s, event changes 15 s, event
  loads 30 s) on a connection that has bars but brings nothing through. The
  app then works from its copy and queues changes, instead of waiting.
- New events carry their own ID from the device, so a change that is sent
  twice (answer lost, then sent again from the queue) never creates a
  second event.
- Old copies of the texts no longer pile up in the browser storage with
  every release.

### Added
- Launch screens for the iPhone and iPad home screen app, light and dark,
  in the colour of the app, instead of a white screen while it starts.
  Re-add the app to the home screen once to get them.
- The installed app asks the device to keep its offline copy even when
  space runs low.

### Changed
- Offline is shown quietly: a small cloud in the top bar (tap it for the
  explanation). The banner only appears while changes are waiting.

## [1.1.20] - 2026-12-16

### Fixed
- Updates no longer make backups. Each update zipped the program folders,
  including the whole web folder; with the single file installer the program
  sits inside the web folder, so every backup also held all earlier backups
  and grew to gigabytes within days, until the host locked the web space.
- Updates now simply overwrite the program files: no backup, no rollback, no
  pending marker. The download goes to one fixed file in data/cache/ that is
  deleted right after.
- On the first request the new version deletes data/backups/ and the old
  rollback markers by itself.
- Old PHP session files in data/sessions/ are now deleted by the regular
  clean up (many hosts never run PHP's own session clean up there).

## [1.1.19] - 2026-12-16

### Changed
- The app starts from the copy on the device at once (page, texts, session,
  calendars, events) and talks to the server alongside, instead of waiting
  for it first. No more white screen for a few seconds on a slow network;
  the sign in page still comes when the session has ended.

## [1.1.18] - 2026-12-13

### Fixed
- Swipe to delete: the row always springs back fully (with a visible bounce)
  when the delete is cancelled or the swipe is too short, also when the
  phone loses the end of the touch.

## [1.1.17] - 2026-12-13

### Changed
- Swipe to delete is smoother: the row moves once per frame over a solid red
  layer, slides out before the question and folds away when deleted.

## [1.1.16] - 2026-12-13

### Fixed
- The update button in Administration is more reliable: it waits for an
  automatic update that is running (same lock), runs free of the PHP time
  limit and goes on when the browser leaves, and when the connection drops
  on a long update, the page checks for a few seconds whether the new
  version runs before it reports an error.

## [1.1.15] - 2026-12-13

### Fixed
- Scrolling back in the lists no longer races through years on iPhones: the
  lists start a year back, add six months above at a time and only once the
  list stands still (Safari ignores position fixes while it glides).
- No pull-to-refresh sign in the list view while scrolling up.

## [1.1.14] - 2026-12-13

### Fixed
- Scrolling the lists no longer reloads and redraws loaded months over and
  over: months count as changed only when their events changed, only those
  are drawn again, and older months are checked again after 5 minutes.

## [1.1.13] - 2026-12-13

### Changed
- Lists (under the phone month and the list view): swipe an event to the
  left to delete it, after one question. The month changes only by swiping
  the grid on top.
- A place in an event offers Apple Maps, Google Maps and OpenStreetMap.

## [1.1.12] - 2026-12-13

### Changed
- The browser loads two years back and ahead in one request right after the
  start, and a year at a time beyond that, instead of one request per month.
  Scrolling the list or the month view no longer waits for data.

## [1.1.11] - 2026-12-13

### Changed
- Each calendar is loaded completely once (past and future, one request)
  and kept up to date with sync tokens. Scrolling far back or ahead needs no
  more requests to the provider, so quick scrolling no longer runs into
  "not reachable". Providers that refuse such a wide range are loaded month
  by month as before (another try after a day).

## [1.1.10] - 2026-12-13

### Changed
- Double tap on the title opens the month sheet again (as in 1.1.6); the
  system date picker there did not open reliably on iPhones.

## [1.1.9] - 2026-12-13

### Fixed
- Double tap on the title: a slower second tap counts too (650 ms), and the
  date field stays ready long enough for it.

## [1.1.8] - 2026-12-13

### Fixed
- The date picker on a double tap of the title opens on iPhones too (Safari
  opens it only when the date field itself is tapped).

## [1.1.7] - 2026-12-13

### Changed
- A double tap on the month title opens the system date picker, the same
  one the editor uses (the month sheet stays as a fallback).

## [1.1.6] - 2026-12-13

### Fixed
- One swipe on the phone month grid moves exactly one month. The list below
  could hand control back while it was still gliding (Safari has no
  `scrollend`), which moved the grid again.

## [1.1.5] - 2026-12-13

### Changed
- The phone menu no longer has the "Calendars" entry that opened the side
  panel; calendars are shown and hidden in Settings.

## [1.1.4] - 2026-12-13

### Changed
- The calendar list in the side menu is gone; showing and hiding calendars
  lives in Settings, Calendars.
- Swiping through months glides longer and softer and springs back gently.

## [1.1.3] - 2026-12-13

### Changed
- The list view scrolls without end into the future and the past, month by
  month, with the month at the top in the title. A sideways swipe goes a
  month on, "Today" scrolls back.
- "Today" is bigger and bolder and swells briefly when tapped.
- Tapping the month title goes back to today and fetches fresh data; a double
  tap opens a month picker (year switch plus twelve months).
- The small month calendar in the side menu is gone (the views do its job).

### Added
- The first day of school holidays gets a label in the lists, so the green
  marks in the month grid explain themselves.

## [1.1.2] - 2026-12-13

### Fixed
- The update button in Administration did nothing after confirming (the
  button was gone after the confirmation sheet). Same guard for every button
  that asks first.

### Added
- The single file installer also updates: put the newer
  `calendar-installer.php` into the web folder of an existing installation and
  open it; it replaces the program files, keeps settings and data, and deletes
  itself.

## [1.1.1] - 2026-12-13

### Changed
- A version that was rolled back after a fatal error is not installed again
  by itself (the button in Administration still can).

## [1.1.0] - 2026-12-13

### Added
- Four designs, each light and dark: Papier, Klar (cool white and blue, system
  font), Wald (green) and Mitternacht (night blue, violet). Settings, Display.
- Automatic updates: when the app is opened (at most every five minutes) the
  server installs a newer release by itself, with backup, check and rollback;
  a fatal error of a fresh version puts the backup back too. Open apps switch
  to the new version by themselves. Can be switched off by the administrator.
- Phone month view: swipe the grid left and right through the months, it
  follows the finger; the list below scrolls without end into the future and
  the past, and grid and list stay in step. Pull the grid up to fold it to one
  week, down to unfold it and down once more to refresh.
- Every view follows the finger when swiping, with the next and previous page
  already beside it, and glides on or back on release.
- Faster sync: a quiet check every 30 seconds while the app is open, a fresh
  one when it comes back to the front, on pull to refresh and on "Today".
  Views redraw only when something changed.
- Haptic feedback on phones (Android vibration, iPhone Safari 18+), can be
  switched off.
- Phones: the menu button opens a small pop-up menu (views, calendars,
  vacation, search, settings).

### Changed
- No zooming any more (pinch and double tap, iOS too); controls react at once
  and do not keep a hover look after a tap.
- Page turns slide instead of the paper page flip.
- The app always starts today, in the start view (now month by default).
- More compact month grid on phones, the current week as a band.

### Fixed
- Admin and settings tabs on phones no longer stretch into giant pills.
- Wide sheets (settings, editor) use their width on large screens again.
- Toasts no longer pile up and sit above the tab bar on phones.
- The title in the top bar no longer disappears on tablets.

## [1.0.4] - 2026-12-13

### Changed
- The single file installer now contains the whole program (about 1 MB):
  no download from GitHub during the installation, works on hosts without
  outgoing connections too.

## [1.0.3] - 2026-12-13

### Fixed
- The single file installer no longer stops with "already unpacked" when only
  leftovers of an earlier try lie in the web folder (an `index.php` without
  the program); it installs over them.
- The page "program files not found" now says what to do, in English and
  German.

## [1.0.2] - 2026-12-13

### Fixed
- Installation on hosts where PHP may not write above the web root: the
  installer puts the program into a locked folder inside the web root, and the
  server check then refused to go on ("data folder inside the web folder").
  The check now asks the own web server for a test file in `data/`: refused
  means a warning only and the installation goes on, readable still stops it.

## [1.0.1] - 2026-12-13

### Fixed
- Following a link from another site, or coming back from Google after
  connecting an account, no longer signs you out: session cookies are now
  `SameSite=Lax` instead of `Strict`. Connecting Google works again.
- "This and following" on a recurring event keeps occurrences deleted before
  as deleted, moves them along when the new part starts at another day or
  time, counts them right for series with a fixed number of occurrences, and
  starts the new part at the chosen occurrence when only the title changed.
- Occurrences of a series are no longer all shown as "changed": only real
  single changes are.
- Credentials are no longer sent on a redirect to another domain under the same
  country second level (a.co.uk to b.co.uk) or to another IP address.

### Changed
- Wrong passwords only slow down further tries for that user name and never
  block it; blocks apply to the address and address block. Nobody can lock
  another user out anymore. Second factor tries are still blocked per user.
- README and SECURITY.md state the limits of the encryption honestly.

## [1.0.0] - 2026-12-13

First release.

### Added
- Calendars from iCloud, Google (OAuth with PKCE) and any CalDAV server, with
  templates for Nextcloud, mailbox.org, Posteo, Fastmail, Synology, Radicale
  and Baïkal and automatic discovery (well-known, DNS SRV)
- Birthdays from CardDAV address books
- Day, week, month, year and agenda views, drag and drop, page turning effect,
  light and dark design; phone month view with a fixed grid over a scrolling
  agenda, foldable to one week
- Recurring events: change or delete one, this and following, or all;
  conflict dialog when an event changed at the provider meanwhile
- German public holidays for all states, bridge day tips, school holidays,
  vacation planner
- Per user encryption of accounts, settings and cache (Argon2id,
  XChaCha20-Poly1305), recovery code; the administrator cannot read user data
- Two factor sign in (TOTP), sign in throttling with optional `.htaccess` ban,
  strict CSP, CSRF protection, SSRF guard for custom servers
- Installable web app with offline copy and offline change queue
- Admin area: users, settings, bans, system check, in app updates with backup
- Single file installer with one time code and checksum check, release ZIP
- German and English user interface
