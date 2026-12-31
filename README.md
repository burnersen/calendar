# Calendar

### Your own calendar for browser and phone, connected to iCloud, Google and CalDAV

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

<p align="center"><img src="screenshots/month.png" alt="Month view with holidays" width="720"></p>
<p align="center"><img src="screenshots/week.png" alt="Week view" width="470"> <img src="screenshots/phone.png" alt="On the phone: month grid with agenda" width="200"></p>

## Privacy in short

Every user's credentials, settings and cached events are encrypted with a key that only exists while that user is signed in. **The administrator cannot read any user's calendar data.** Details: [full guide](MANUAL.md#privacy-and-security) and [SECURITY.md](SECURITY.md).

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

## More

**[Full guide](MANUAL.md):** privacy and security in detail, updates, cron, configuration, offline and iPhone notes, the release test checklist and development.

## Disclaimer

Calendar is free hobby software without any warranty, at your own risk. Your events stay at your provider; as far as the law allows, the author is not liable for any damages or data loss. See the [license](LICENSE).

## License

[GNU Affero General Public License v3.0](LICENSE). If you run a changed version
for others over a network, you have to offer them its source code.
