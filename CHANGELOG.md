# Changelog

All notable changes are listed here. Format: [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
versions follow [Semantic Versioning](https://semver.org/).

## [Unreleased]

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
