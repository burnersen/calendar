# Calendar

Ein selbst gehosteter Kalender für Browser und Handy, installierbar als App (PWA).
Er speichert deine Termine nicht selbst, sondern liest und schreibt sie direkt
bei deinem Anbieter: **iCloud**, **Google** oder jeder **CalDAV**-Server
(Nextcloud, mailbox.org, Posteo, Fastmail, Synology, Radicale, Baïkal, …).
Alles, was du auf dem Handy schon nutzt, läuft weiter, und die App ergänzt, was
diesen Kalendern fehlt:

- Tag, Woche, Monat, Jahr und Agenda, Umblättern, Ziehen und Ablegen, dunkles
  Design und auf dem Handy ein Monatsraster oben mit scrollbarer Agenda darunter
- Serientermine mit „nur diesen", „diesen und folgende" und „alle", Zeitzonen
  und Sommerzeit korrekt, Konfliktlösung, wenn ein Termin zwischendurch woanders
  geändert wurde
- Feiertage aller 16 Bundesländer, Brückentag-Tipps, Schulferien
  (OpenHolidays API) und ein Urlaubsplaner, der Urlaubstage je Bundesland zählt
- Geburtstage aus dem Adressbuch (CardDAV)
- funktioniert offline: verschlüsselte lokale Kopie und eine Warteschlange für
  Änderungen, die verschickt werden, sobald du wieder online bist
- mehrere Konten pro Nutzer, mehrere Nutzer pro Installation
- Deutsch und Englisch, vorbereitet für weitere Sprachen

**English:** [README.md](README.md)

## Datenschutz und Sicherheit

- Zugangsdaten, Einstellungen und zwischengespeicherte Termine jedes Nutzers
  sind mit einem Schlüssel verschlüsselt, den es nur gibt, solange dieser Nutzer
  angemeldet ist (Argon2id aus Passwort und Server-Geheimnis,
  XChaCha20-Poly1305). Der Wiederherstellungscode ist der zweite Weg zu diesem
  Schlüssel. **Der Administrator kann keine Kalenderdaten, Konten oder
  Einstellungen anderer Nutzer lesen**, und wer die Datenbank kopiert, auch nicht.
  Grenze: Wer den Server selbst kontrolliert und den Programmcode ändert, könnte
  beim nächsten Anmelden das Passwort mitlesen. Das gilt für jede Web-App, die
  du nicht selbst betreibst. Betreibe sie also selbst oder bei jemandem, dem du
  vertraust.
- Die Offline-Kopie im Browser ist verschlüsselt, der Schlüssel liegt aber im
  selben Browserprofil. Sie schützt gegen fremde Skripte, nicht gegen jemanden,
  der dein entsperrtes Gerät in der Hand hat. Beim Abmelden wird sie gelöscht.
- Passwort vergessen und kein Wiederherstellungscode heißt: Das Konto muss neu
  eingerichtet werden. Die Kalender selbst liegen weiter sicher beim Anbieter.
- Strenge Content Security Policy (keine Inline-Skripte), CSRF-Schutz, gehärtete
  Sitzungen, optionale Zwei-Faktor-Anmeldung (TOTP), wachsende Wartezeiten pro
  Konto und Sperren pro Adresse nach Fehlversuchen (ein Fremder kann dein Konto
  so nicht aussperren), Schutz vor Anfragen ins eigene Netz (SSRF) bei
  eigenen Serveradressen.
- Logs enthalten keine Passwörter und keine Termininhalte.

Details und wie du ein Problem meldest: [SECURITY.md](SECURITY.md).

## Voraussetzungen

- PHP **8.2** oder neuer mit `curl`, `dom`, `json`, `mbstring`, `openssl`,
  `sodium` und `pdo_sqlite` oder `pdo_mysql`; empfohlen `zip` (Installer und
  Updates in der App) und `intl`
- HTTPS (nötig für sichere Cookies, die PWA und den Offline-Speicher)
- Apache mit `mod_rewrite` (jedes Webhosting) oder ein anderer Webserver, der
  alle unbekannten Pfade an `public/index.php` gibt
- SQLite (Standard, nichts einzurichten) oder MySQL/MariaDB
- Kein SSH, kein Node, kein Build-Schritt

## Installation

### Weg A: Installer in einer Datei (empfohlen für Webhosting)

1. `calendar-installer.php` aus dem [neuesten Release](https://github.com/burnersen/calendar/releases/latest) herunterladen.
2. Per FTP in den Ordner hochladen, auf den deine (Sub-)Domain zeigt.
3. `https://deine-domain/calendar-installer.php` aufrufen. Der Installer legt
   daneben die Datei `calendar-installer-token.php` an. Öffne sie per FTP und
   kopiere den Einmal-Code aus der zweiten Zeile. So kann niemand sonst eine
   frische Installation übernehmen.
4. Code eingeben. Der Installer enthält das ganze Programm (kein Download
   nötig), prüft die SHA-256-Prüfsumme, legt das Programm **eine Ebene über dem Web-Ordner** ab
   (`calendar-app/`, oder einen gesperrten Ordner im Web-Ordner, wenn der
   Hoster das nicht erlaubt) und die öffentlichen Dateien in den Web-Ordner.
5. Die Einrichtung geht von selbst weiter: Server-Prüfung, Datenbank, dein
   Admin-Konto. Den angezeigten Wiederherstellungscode aufschreiben!

Der Web-Ordner sollte vorher leer sein, Reste früherer Versuche werden
überschrieben.

### netcup Webhosting

1. Im Webhosting Control Panel (WCP) unter PHP-Einstellungen PHP 8.2 oder neuer
   wählen.
2. Unter SSL/TLS-Zertifikate ein Let's-Encrypt-Zertifikat für die Domain
   anlegen und HTTPS erzwingen.
3. Für eine Subdomain wie `kalender.example.de` unter Domains einen eigenen
   Ordner als Dokumentenstamm angeben, zum Beispiel `/kalender/web`. Dann landet
   das Programm in `/kalender/calendar-app` außerhalb des Web-Ordners.
4. Weiter mit Weg A.

### Weg B: Release-ZIP

1. `calendar-vX.Y.Z.zip` entpacken, darin liegt ein Ordner `calendar/`.
2. So hochladen, dass nur `calendar/public/` aus dem Web erreichbar ist: Den
   Dokumentenstamm der (Sub-)Domain auf `…/calendar/public` stellen.
3. `https://deine-domain/install.php` aufrufen und den Schritten folgen. Der
   Einmal-Code steht in `data/install-token.txt`.

### Weg C: aus Git (Entwicklung)

```bash
git clone https://github.com/burnersen/calendar.git
cd calendar
composer install
php -S 127.0.0.1:8080 -t public tools/dev-router.php
```

Dann `http://localhost:8080/install.php` öffnen. Auf `localhost` reicht für die
Entwicklung einfaches HTTP.

## Kalender verbinden

| Anbieter | So geht's |
|---|---|
| iCloud | Apple-ID-E-Mail und ein **app-spezifisches Passwort** (appleid.apple.com, Anmeldung und Sicherheit, App-spezifische Passwörter). Kalender und Geburtstage aus den Kontakten. |
| Google | Mit Google anmelden. Der Administrator richtet einmal einen OAuth-Client ein, siehe unten. |
| Nextcloud | Serveradresse, Benutzername, ein App-Passwort (Einstellungen, Sicherheit). |
| mailbox.org, Posteo, Fastmail | Benutzername (E-Mail) und Passwort oder App-Passwort, die Adressen sind eingebaut. |
| Synology, Radicale, Baïkal | Serveradresse, Benutzername, Passwort. |
| Jeder andere CalDAV-Server | Meist reicht die Serveradresse, die App findet die Kalender selbst (Well-Known-Adressen, DNS-SRV-Einträge). |

Weitere Vorlagen kannst du in `config/provider-templates.php` ergänzen (gleiches
Format wie `src/Providers/templates.php`).

### Google: OAuth-Client einrichten (einmal, durch den Administrator)

1. [Google Cloud Console](https://console.cloud.google.com/), Projekt anlegen.
2. APIs und Dienste, Bibliothek: **CalDAV API**, **Google Calendar API** und
   **Google Contacts CardDAV API** aktivieren.
3. OAuth-Zustimmungsbildschirm: Nutzertyp „Extern", App-Name und deine E-Mail
   eintragen. Bereiche: `.../auth/calendar` und `.../auth/carddav`. Solange die
   App im Status „Test" ist, jedes Google-Konto, das sie nutzen soll, als
   Testnutzer eintragen (oder die App veröffentlichen).
4. Anmeldedaten, Anmeldedaten erstellen, OAuth-Client-ID, Typ
   **Webanwendung**. Autorisierte Weiterleitungs-URI:
   `https://deine-domain/oauth/google/callback` (die genaue Adresse steht im
   Admin-Bereich).
5. Client-ID und Clientschlüssel in der App eintragen: Verwaltung,
   Einstellungen. Der Schlüssel wird verschlüsselt gespeichert.

## Updates

Unter Verwaltung, System siehst du, wenn es ein neueres Release gibt, und
kannst es installieren: Die App lädt das ZIP, prüft es gegen
`SHA256SUMS.txt`, sichert die Programmdateien nach `data/backups/` und ersetzt
nur Programmordner. `config/` und `data/` werden nie angefasst. Alternativ ein
neues Release-ZIP per FTP über die alten Programmdateien laden.

**Automatische Updates** (standardmäßig an): Wann immer die App aufgerufen
wird, höchstens alle fünf Minuten, schaut der Server nach der Antwort nach
einem neueren Release und installiert es genauso. Geht dabei etwas schief,
kommt die Sicherung sofort zurück; stirbt die neue Version mit einem
schweren Fehler, bevor sie je geantwortet hat, spielt `public/index.php` die
Sicherung von selbst zurück. Offene Apps holen sich die neue Version von
selbst, sobald kein Fenster offen ist. Abschalten unter Verwaltung,
Einstellungen, oder mit `'updates' => ['auto' => false]` in
`config/config.php` (`auto_interval` legt die Sekunden zwischen zwei
Nachfragen fest).

Datenbankänderungen laufen beim nächsten Aufruf von selbst.

## Cron (optional)

```
php /pfad/zu/calendar-app/bin/cron.php
```

Einmal pro Stunde reicht völlig. Räumt alte Fehlversuche und abgelaufene Tokens
weg und erneuert die optionale `.htaccess`-Sperrliste. Ohne Cron passiert das
ab und zu bei normalen Aufrufen.

## Konfiguration

Der Installer schreibt `config/config.php`. Was dort nicht steht, nimmt den
Standardwert; `config/config.example.php` erklärt jede Option, unter anderem:

- `throttle`: Stufen für Sperren nach Fehlversuchen, optionale `.htaccess`-Sperre
- `dav.extra_ports`: Ports neben 443 für eigene Server
- `dav.internal_servers`: Server im eigenen Netz, die ohne HTTPS oder unter
  privaten Adressen erreichbar sein dürfen, nur exakte Ursprünge, zum Beispiel
  `['http://192.168.1.20:5232']`
- `trusted_proxies`: nur hinter einem Reverse Proxy, den du selbst betreibst
- `updates`: Update-Prüfung und Installation in der App

Einstellungen für Nutzer (offene Registrierung, welche eigenen Server erlaubt
sind, Google-Client) liegen im Admin-Bereich.

## Offline und iPhone

Die App hält eine verschlüsselte Kopie von dem, was du angesehen hast, und eine
Warteschlange für offline gemachte Änderungen. Auf dem iPhone über Teilen, „Zum
Home-Bildschirm" hinzufügen: Safari löscht Website-Speicher manchmal nach
einigen Wochen ohne Nutzung, eine installierte Web-App behält ihn.
Erinnerungen kommen von den Apps deines Anbieters, nicht von dieser Web-App.

## Manuelle Test-Checkliste (vor einem Release)

- [ ] Frische Installation mit dem Installer auf Webhosting (SQLite), einmal mit MySQL
- [ ] Registrieren, anmelden, abmelden, „angemeldet bleiben", Passwort vergessen mit Wiederherstellungscode
- [ ] Zwei-Faktor: einschalten, mit Code anmelden, ausschalten
- [ ] iCloud, Google und einen CalDAV-Server verbinden; Geburtstage erscheinen
- [ ] Einzeltermin anlegen, ändern, verschieben (ziehen) und löschen; Ganztagstermin über mehrere Tage
- [ ] Serie: nur diesen, diesen und folgende, alle ändern; nur diesen löschen
- [ ] Termin zwischendurch im Handykalender ändern: Konfliktdialog bietet beide Fassungen an
- [ ] Zeitzone: Termin in anderer Zone, Woche über die Zeitumstellung
- [ ] Feiertage und Brückentage fürs eigene Bundesland, Schulferien, Urlaubsplaner zählt richtig
- [ ] Handy: Monatsraster mit Agenda, auf eine Woche einklappen, Wochenansicht, Bottom Sheets, dunkles Design
- [ ] Offline: App ohne Netz öffnen, Termin anlegen, wieder online, er wird verschickt
- [ ] Admin: Nutzer, Sperren, Update-Prüfung; Admin sieht keine Daten anderer Nutzer
- [ ] Deutsch und Englisch

## Entwicklung

```bash
composer install
vendor/bin/phpunit                                 # Tests
vendor/bin/phpstan analyse --memory-limit=1G       # statische Analyse, Level 6
tools/build-release.sh 1.2.3                       # Release-Dateien nach dist/
```

Aufbau: `src/` (PHP, Namespace `Calendar\`), `public/` (Web-Ordner,
ES-Module in `public/assets/js` ohne Build-Schritt), `tests/`, `tools/`,
`installer/`. Releases baut GitHub Actions, sobald ein Tag `vX.Y.Z` gepusht
wird, oder über Actions, Release, Run workflow (Version, Probelauf an oder
aus), das legt das Tag auf `main` selbst an. Dependabot-Updates werden von selbst übernommen, wenn die Prüfungen grün
sind, und führen zu einem Patch-Release, wenn sie eine mitgelieferte
Abhängigkeit ändern.

## Lizenz

[GNU Affero General Public License v3.0](LICENSE). Wer eine geänderte Fassung
für andere übers Netz betreibt, muss ihnen den Quellcode anbieten.
