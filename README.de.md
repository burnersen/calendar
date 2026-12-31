# Calendar

### Dein eigener Kalender für Browser und Handy, verbunden mit iCloud, Google und CalDAV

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

<p align="center"><img src="screenshots/month.png" alt="Monatsansicht mit Feiertagen" width="720"></p>
<p align="center"><img src="screenshots/week.png" alt="Wochenansicht" width="470"> <img src="screenshots/phone.png" alt="Auf dem Handy: Monatsraster mit Agenda" width="200"></p>

## Datenschutz in Kürze

Zugangsdaten, Einstellungen und zwischengespeicherte Termine jedes Nutzers sind mit einem Schlüssel verschlüsselt, den es nur gibt, solange er angemeldet ist. **Der Administrator kann keine Kalenderdaten der Nutzer lesen.** Details: [Anleitung](ANLEITUNG.md#datenschutz-und-sicherheit) und [SECURITY.md](SECURITY.md).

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

## Mehr

**[Ausführliche Anleitung](ANLEITUNG.md):** Datenschutz und Sicherheit im Detail, Updates, Cron, Konfiguration, Offline und iPhone, die Test-Checkliste vor einem Release und Entwicklung.

## Haftungsausschluss

Calendar ist kostenlose Hobby-Software ohne jede Gewähr, Nutzung auf eigene Gefahr. Deine Termine bleiben bei deinem Anbieter; soweit gesetzlich zulässig, haftet der Autor nicht für Schäden oder Datenverlust. Siehe [Lizenz](LICENSE).

## Lizenz

[GNU Affero General Public License v3.0](LICENSE). Wer eine geänderte Fassung
für andere übers Netz betreibt, muss ihnen den Quellcode anbieten.
