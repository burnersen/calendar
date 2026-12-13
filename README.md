# Calendar

A self hosted calendar for the browser and your phone, installable as an app (PWA).
It does not keep your events itself: it reads and writes them directly at your
provider, **iCloud**, **Google** or any **CalDAV** server (Nextcloud, mailbox.org,
Posteo, Fastmail, Synology, Radicale, Baïkal, …). Everything you already use on
your phone keeps working, and the app adds what those calendars lack:

- day, week, month, year and agenda views, a page turning effect, drag and drop,
  dark mode, and a phone layout with a fixed month grid over a scrolling agenda
- recurring events with "only this one", "this and following" and "all",
  time zones and daylight saving handled correctly, conflict handling when an
  event was changed elsewhere meanwhile
- public holidays for all 16 German states, bridge day tips, school holidays
  (OpenHolidays API) and a vacation planner that counts leave days per state
- birthdays from your address book (CardDAV)
- works offline: an encrypted local copy and a queue of changes that are sent
  when you are back online
- several accounts per user, several users per installation
- German and English, ready for more languages

**Deutsch:** [README.de.md](README.de.md)

## Privacy and security

- Every user's provider credentials, settings and cached events are encrypted
  with a key that only exists while that user is signed in (Argon2id from the
  password plus a server secret, XChaCha20-Poly1305). A recovery code is the
  second way to that key. **The administrator cannot read any user's calendar
  data, accounts or settings**, and neither can someone who copies the database.
  Limit: whoever controls the server itself and changes the program code could
  read a password at the next sign in. That is true for every web app you do
  not run yourself, so run it yourself or with someone you trust.
- The offline copy in the browser is encrypted, but its key lives in the same
  browser profile. It protects against foreign scripts, not against someone
  holding your unlocked device. Signing out deletes it.
- Forgotten password without the recovery code means: the account has to be set
  up again. The calendars themselves stay safe at the provider.
- Strict Content Security Policy (no inline scripts), CSRF protection, session
  hardening, optional two factor sign in (TOTP), growing delays per account and
  blocks per address after failed sign ins (a stranger cannot lock your
  account this way), protection against requests into your own network
  (SSRF) for custom server addresses.
- Logs contain no passwords and no event contents.

Details and how to report a problem: [SECURITY.md](SECURITY.md).

## Requirements

- PHP **8.2** or newer with `curl`, `dom`, `json`, `mbstring`, `openssl`,
  `sodium` and `pdo_sqlite` or `pdo_mysql`; `zip` (installer and in app
  updates) and `intl` recommended
- HTTPS (needed for secure cookies, the PWA and the offline store)
- Apache with `mod_rewrite` (any shared hosting) or another web server that
  sends every unknown path to `public/index.php`
- SQLite (default, nothing to set up) or MySQL/MariaDB
- No SSH, no Node, no build step

## Installation

### Option A: single file installer (recommended for shared hosting)

1. Download `calendar-installer.php` from the [latest release](https://github.com/burnersen/calendar/releases/latest).
2. Upload it by FTP into the folder your (sub)domain points to, the web root.
3. Open `https://your-domain/calendar-installer.php`. It creates the file
   `calendar-installer-token.php` next to itself. Open that file by FTP and copy
   the one time code from its second line. This way nobody else can take over a
   fresh installation.
4. Enter the code. The installer contains the whole program (no download
   needed), checks its SHA-256 checksum, puts the program **one level above the web root**
   (`calendar-app/`, or a locked folder inside the web root when the host does
   not allow that) and the public files into the web root.
5. The setup continues by itself: server check, database, your admin account.
   Write down the recovery code it shows.

The web folder should be empty before, leftovers of an earlier try are
overwritten.

### netcup web hosting

1. In the Webhosting Control Panel (WCP), PHP settings: choose PHP 8.2 or newer.
2. SSL/TLS certificates: create a Let's Encrypt certificate for the domain and
   force HTTPS.
3. For a subdomain like `calendar.example.com`, set its own folder as document
   root under Domains, for example `/calendar/web`. The program then ends up in
   `/calendar/calendar-app`, outside the web folder.
4. Continue with option A.

### Option B: release ZIP

1. Unpack `calendar-vX.Y.Z.zip`. It contains a folder `calendar/`.
2. Upload it so that only `calendar/public/` is reachable from the web: point
   the document root of your (sub)domain to `…/calendar/public`.
3. Open `https://your-domain/install.php` and follow the steps. The one time
   code is in `data/install-token.txt`.

### Option C: from Git (developers)

```bash
git clone https://github.com/burnersen/calendar.git
cd calendar
composer install
php -S 127.0.0.1:8080 -t public tools/dev-router.php
```

Then open `http://localhost:8080/install.php`. On `localhost` plain HTTP is
accepted for development.

## Connecting calendars

| Provider | How |
|---|---|
| iCloud | Apple ID e-mail and an **app specific password** (appleid.apple.com, Sign in and security, App specific passwords). Calendars and birthdays from contacts. |
| Google | Sign in with Google. The administrator sets up an OAuth client once, see below. |
| Nextcloud | Server address, user name, an app password (Settings, Security). |
| mailbox.org, Posteo, Fastmail | User name (e-mail) and password or app password, addresses are built in. |
| Synology, Radicale, Baïkal | Server address, user name, password. |
| Any other CalDAV server | The server address is usually enough, the app finds the calendars itself (well-known addresses, DNS SRV records). |

More templates can be added in `config/provider-templates.php` (same format as
`src/Providers/templates.php`).

### Google: setting up the OAuth client (once, by the administrator)

1. [Google Cloud Console](https://console.cloud.google.com/), create a project.
2. APIs and services, Library: enable **CalDAV API**, **Google Calendar API**
   and **Google Contacts CardDAV API**.
3. OAuth consent screen: user type "External", fill in app name and your
   e-mail. Scopes: `.../auth/calendar` and `.../auth/carddav`. As long as the
   app is in "Testing", add every Google account that should use it as a test
   user (or publish the app).
4. Credentials, Create credentials, OAuth client ID, type **Web application**.
   Authorized redirect URI: `https://your-domain/oauth/google/callback`
   (the admin area shows the exact address).
5. Enter client ID and client secret in the app: Administration, Settings.
   The secret is stored encrypted.

## Updates

Administration, System shows when a newer release exists and installs it: it
downloads the ZIP, checks it against `SHA256SUMS.txt`, backs up the program
files into `data/backups/` and replaces only program folders. `config/` and
`data/` are never touched. You can also upload a new release ZIP by FTP over
the old program files.

**Automatic updates** (on by default): whenever the app is opened, at most
every five minutes, the server looks for a newer release after it has
answered and installs it the same way. If anything fails, the backup goes
back at once; if the new version dies with a fatal error before it ever
answered, `public/index.php` puts the backup back by itself. Open apps pick up
the new version on their own as soon as no window is open. Switch it off
under Administration, Settings, or with `'updates' => ['auto' => false]` in
`config/config.php` (`auto_interval` sets the seconds between two looks).

Database changes run by themselves on the next request.

## Cron (optional)

```
php /path/to/calendar-app/bin/cron.php
```

Once an hour is plenty. It removes old failed sign in counters and expired
tokens and refreshes the optional `.htaccess` ban list. Without cron the same
work happens now and then during normal requests.

## Configuration

The installer writes `config/config.php`. Everything not set there falls back
to the defaults; `config/config.example.php` explains every option, among them:

- `throttle`: steps for blocking after failed sign ins, optional `.htaccess` ban
- `dav.extra_ports`: ports besides 443 for custom servers
- `dav.internal_servers`: servers in your own network that may be reached
  without HTTPS or on private addresses, exact origins only, for example
  `['http://192.168.1.20:5232']`
- `trusted_proxies`: only behind a reverse proxy you control
- `updates`: update check and in app installation

User facing settings (open registration, which custom servers are allowed,
Google client) are in the admin area.

## Offline and iPhone notes

The app keeps an encrypted copy of what you have looked at and a queue of
changes made offline. On the iPhone, add it to the home screen (Share, Add to
Home Screen): Safari may delete website storage after some weeks without use,
an installed web app keeps it. Notifications for reminders come from your
provider's own apps, not from this web app.

## Manual test checklist (before a release)

- [ ] Fresh install with the single file installer on shared hosting (SQLite), and once with MySQL
- [ ] Register, sign in, sign out, "stay signed in", forgotten password with the recovery code
- [ ] Two factor: switch on, sign in with code, switch off
- [ ] Connect iCloud, Google and one CalDAV server; birthdays appear
- [ ] Create, edit, move (drag) and delete a single event; all day event over several days
- [ ] Series: change only one, this and following, all; delete only one
- [ ] Change an event on the phone's own calendar meanwhile: conflict dialog offers both versions
- [ ] Time zone: event in another zone, week over the daylight saving change
- [ ] Holidays and bridge days for your state, school holidays, vacation planner counts days
- [ ] Phone: month grid with agenda, fold to one week, week view, bottom sheets, dark mode
- [ ] Offline: open the app without network, create an event, back online, it is sent
- [ ] Admin: users, bans, update check; admin cannot see any user's data
- [ ] German and English

## Development

```bash
composer install
vendor/bin/phpunit                                 # tests
vendor/bin/phpstan analyse --memory-limit=1G       # static analysis, level 6
tools/build-release.sh 1.2.3                       # release files into dist/
```

Code layout: `src/` (PHP, namespace `Calendar\`), `public/` (web root, ES
modules in `public/assets/js` without a build step), `tests/`, `tools/`,
`installer/`. Releases are built by GitHub Actions when a tag `vX.Y.Z` is
pushed, or with Actions, Release, Run workflow (version, dry run on or off),
which creates the tag on `main` itself. Dependabot updates are merged by themselves when the checks pass and
lead to a patch release when they change a shipped dependency.

## License

[GNU Affero General Public License v3.0](LICENSE). If you run a changed version
for others over a network, you have to offer them its source code.
