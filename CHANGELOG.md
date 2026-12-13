# Changelog

All notable changes are listed here. Format: [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
versions follow [Semantic Versioning](https://semver.org/).

## [Unreleased]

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
