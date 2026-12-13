<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 *
 * Single file installer. Upload only this file into the web root (the
 * folder your domain points to) and open it in the browser. It
 *   1. asks for a one time code it writes into a file next to itself
 *      (only you can read it by FTP, so nobody else can take over),
 *   2. downloads exactly the release it was built for and checks its
 *      SHA-256 checksum, which is part of this file,
 *   3. puts the program one level above the web root when possible
 *      ("calendar-app"), otherwise into a locked folder inside it,
 *   4. puts the public files into the web root and continues with the
 *      normal setup (install.php). It deletes itself at the end.
 *
 * Without outbound access on the host, upload calendar-vX.Y.Z.zip from the
 * same release next to this file: it is used instead (checksum still checked).
 *
 * Built by tools/build-release.sh; the placeholders below are filled then.
 */

declare(strict_types=1);

const CAL_VERSION = '__CAL_VERSION__';
const CAL_ZIP_SHA256 = '__CAL_ZIP_SHA256__';
const CAL_REPOSITORY = '__CAL_REPOSITORY__';
const CAL_TOKEN_FILE = __DIR__ . '/calendar-installer-token.php';

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header('Cache-Control: no-store');

if (($_GET['css'] ?? '') === '1') {
    header('Content-Type: text/css; charset=utf-8');
    echo cal_css();
    exit;
}

$lang = cal_lang();
$t = static fn (string $key, string ...$args): string => vsprintf(cal_texts()[$lang][$key] ?? $key, $args);

if (version_compare(PHP_VERSION, '8.2.0', '<')) {
    cal_page($t('title'), '<p class="notice notice--error">' . cal_e($t('php_old', PHP_VERSION)) . '</p>', $lang);
    exit;
}
if (str_starts_with(CAL_VERSION, '__')) {
    cal_page($t('title'), '<p class="notice notice--error">' . cal_e($t('not_built')) . '</p>', $lang);
    exit;
}
if (is_file(__DIR__ . '/index.php') && is_file(__DIR__ . '/app-root.php') && cal_app_found()) {
    // Already here: an older version is brought up to this one (config/ and data/ stay as they are).
    $root = cal_app_root();
    $installed = $root !== null ? cal_installed_version($root) : null;
    if ($root !== null && $installed !== null && version_compare(CAL_VERSION, $installed, '>')) {
        $error = '';
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['update'] ?? '') === '1') {
            try {
                $zip = cal_download($t);
                cal_unpack($zip, $root, $t);
                @unlink($zip);
                if (function_exists('opcache_reset')) {
                    @opcache_reset();
                }
                @unlink(CAL_TOKEN_FILE);
                @unlink(__FILE__);
                cal_page($t('title_update'), '<p class="notice">' . cal_e($t('updated', CAL_VERSION)) . '</p><p><a class="btn btn--primary" href="./">' . cal_e($t('open_app')) . '</a></p>', $lang);
                exit;
            } catch (Throwable $e) {
                $error = $e->getMessage();
            }
        }
        cal_page($t('title_update'), '<p>' . cal_e($t('update_text', $installed, CAL_VERSION)) . '</p>'
            . ($error !== '' ? '<p class="notice notice--error">' . cal_e($error) . '</p>' : '')
            . '<form method="post" action="' . cal_e(basename(__FILE__)) . '?lang=' . $lang . '"><input type="hidden" name="update" value="1">'
            . '<button class="btn btn--primary" type="submit">' . cal_e($t('update_btn', CAL_VERSION)) . '</button></form>', $lang);
        exit;
    }
    cal_page($t('title'), '<p class="notice">' . cal_e($t('already')) . '</p><p><a class="btn btn--primary" href="install.php">' . cal_e($t('continue')) . '</a></p>', $lang);
    exit;
}

$token = cal_token();
$checks = cal_checks($t);
$ok = !in_array(false, array_column($checks, 'ok'), true);
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $ok) {
    $given = trim((string) ($_POST['token'] ?? ''));
    if ($token === '' || !hash_equals($token, $given)) {
        sleep(1);
        $error = $t('bad_token');
    } else {
        try {
            $appDir = cal_app_dir();
            $zip = cal_download($t);
            cal_unpack($zip, $appDir, $t);
            @unlink($zip);
            // The normal installer accepts this code, so the user does not type it twice.
            @file_put_contents($appDir . '/data/install-token.txt', $token . "\n");
            @chmod($appDir . '/data/install-token.txt', 0600);
            @unlink(CAL_TOKEN_FILE);
            @unlink(__FILE__);
            header('Location: install.php?token=' . rawurlencode($token) . '&lang=' . $lang, true, 303);
            exit;
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }
    }
}

$rows = '';
foreach ($checks as $c) {
    $rows .= '<li class="' . ($c['ok'] ? 'ok' : 'bad') . '"><span>' . ($c['ok'] ? '✓' : '✕') . '</span>' . cal_e($c['label']) . '</li>';
}
$body = '<p>' . cal_e($t('intro', CAL_VERSION)) . '</p>'
    . '<ul class="checks">' . $rows . '</ul>'
    . ($error !== '' ? '<p class="notice notice--error">' . cal_e($error) . '</p>' : '');
if ($ok) {
    $body .= '<form method="post" action="' . cal_e(basename(__FILE__)) . '?lang=' . $lang . '">'
        . '<label class="field"><span>' . cal_e($t('token')) . '</span>'
        . '<input name="token" required autocomplete="off" spellcheck="false" autofocus></label>'
        . '<p class="hint">' . cal_e($t('token_hint', basename(CAL_TOKEN_FILE))) . '</p>'
        . '<p class="hint">' . cal_e($t('where', cal_app_dir())) . '</p>'
        . '<button class="btn btn--primary" type="submit">' . cal_e($t('install')) . '</button></form>';
} else {
    $body .= '<p class="notice notice--error">' . cal_e($t('fix_first')) . '</p><p><a class="btn" href="?lang=' . $lang . '">' . cal_e($t('recheck')) . '</a></p>';
}
cal_page($t('title'), $body, $lang);

// ---------------------------------------------------------------------------

/** The one time code, created on the first visit. The file is PHP, so the web server never shows its content. */
function cal_token(): string
{
    if (!is_file(CAL_TOKEN_FILE)) {
        $code = strtoupper(substr(bin2hex(random_bytes(10)), 0, 16));
        $code = implode('-', str_split($code, 4));
        @file_put_contents(CAL_TOKEN_FILE, "<?php http_response_code(404); exit; ?>\n" . $code . "\n");
        @chmod(CAL_TOKEN_FILE, 0600);
    }
    $raw = (string) @file_get_contents(CAL_TOKEN_FILE);
    return preg_match('/^([A-F0-9]{4}(?:-[A-F0-9]{4}){3})$/m', $raw, $m) ? $m[1] : '';
}

/** The release ZIP appended to this file by the build, or '' when there is none. */
function cal_embedded(): string
{
    $fh = @fopen(__FILE__, 'rb');
    if ($fh === false) {
        return '';
    }
    fseek($fh, __COMPILER_HALT_OFFSET__);
    $data = (string) stream_get_contents($fh);
    fclose($fh);
    return $data;
}

/**
 * True when the public files left here find their program, like app-root.php
 * does. Leftovers of an earlier try (index.php without the program) do not
 * count as installed, so the installer simply runs again over them.
 */
/** The folder of the installed program (with vendor/ and src/), or null. */
function cal_app_root(): ?string
{
    $candidates = [dirname(__DIR__), dirname(__DIR__) . '/calendar-app', __DIR__ . '/calendar-app'];
    if (is_file(__DIR__ . '/app-root.local.php')) {
        $local = @include __DIR__ . '/app-root.local.php';
        if (is_string($local)) {
            array_unshift($candidates, $local);
        }
    }
    foreach ($candidates as $c) {
        if (@is_file($c . '/vendor/autoload.php') && @is_dir($c . '/src')) {
            return $c;
        }
    }
    return null;
}

/** The version of an installed program, from its src/Core/Version.php (null for a Git checkout). */
function cal_installed_version(string $root): ?string
{
    $src = (string) @file_get_contents($root . '/src/Core/Version.php');
    return preg_match("/const VERSION = '(\\d+\\.\\d+\\.\\d+)'/", $src, $m) ? $m[1] : null;
}

function cal_app_found(): bool
{
    $candidates = [dirname(__DIR__), dirname(__DIR__) . '/calendar-app', __DIR__ . '/calendar-app'];
    if (is_file(__DIR__ . '/app-root.local.php')) {
        $local = @include __DIR__ . '/app-root.local.php';
        if (is_string($local)) {
            array_unshift($candidates, $local);
        }
    }
    foreach ($candidates as $c) {
        if (@is_file($c . '/vendor/autoload.php') && @is_dir($c . '/src')) {
            return true;
        }
    }
    return false;
}

/** One level above the web root when PHP may write there, else a locked folder inside it. */
function cal_app_dir(): string
{
    $up = dirname(__DIR__);
    $base = ini_get('open_basedir');
    $allowed = true;
    if (is_string($base) && $base !== '') {
        $allowed = false;
        foreach (explode(PATH_SEPARATOR, $base) as $b) {
            $b = rtrim($b, '/');
            if ($b !== '' && str_starts_with($up . '/', $b . '/')) {
                $allowed = true;
            }
        }
    }
    if ($allowed && $up !== __DIR__ && @is_writable($up)) {
        return $up . '/calendar-app';
    }
    return __DIR__ . '/calendar-app';
}

/** @return list<array{label:string, ok:bool}> */
function cal_checks(Closure $t): array
{
    $tokenOk = cal_token() !== '';
    return [
        ['label' => $t('chk_php', PHP_VERSION), 'ok' => true],
        ['label' => $t('chk_ext', 'zip'), 'ok' => class_exists(ZipArchive::class)],
        ['label' => $t('chk_ext', 'curl'), 'ok' => function_exists('curl_init')],
        ['label' => $t('chk_ext', 'sodium'), 'ok' => function_exists('sodium_crypto_aead_xchacha20poly1305_ietf_encrypt')],
        ['label' => $t('chk_ext', 'pdo_sqlite / pdo_mysql'), 'ok' => extension_loaded('pdo_sqlite') || extension_loaded('pdo_mysql')],
        ['label' => $t('chk_write'), 'ok' => is_writable(__DIR__) && $tokenOk],
    ];
}

function cal_download(Closure $t): string
{
    $tag = 'v' . CAL_VERSION;
    // The release build appends the whole ZIP after __halt_compiler(): no download needed.
    $embedded = cal_embedded();
    if ($embedded !== '') {
        if (!hash_equals(CAL_ZIP_SHA256, hash('sha256', $embedded))) {
            throw new RuntimeException($t('err_checksum'));
        }
        $file = __DIR__ . '/calendar-embedded-' . bin2hex(random_bytes(6)) . '.zip';
        if (@file_put_contents($file, $embedded) !== strlen($embedded)) {
            @unlink($file);
            throw new RuntimeException($t('err_write'));
        }
        return $file;
    }
    // Hosts without outbound access: the ZIP may be uploaded next to this file by FTP.
    $local = __DIR__ . '/calendar-' . $tag . '.zip';
    if (is_file($local)) {
        if (!hash_equals(CAL_ZIP_SHA256, (string) hash_file('sha256', $local))) {
            throw new RuntimeException($t('err_checksum'));
        }
        return $local;
    }
    $url = 'https://github.com/' . CAL_REPOSITORY . '/releases/download/' . $tag . '/calendar-' . $tag . '.zip';
    $file = __DIR__ . '/calendar-download-' . bin2hex(random_bytes(6)) . '.zip';
    $fh = fopen($file, 'wb');
    if ($fh === false) {
        throw new RuntimeException($t('err_write'));
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_FILE => $fh,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 5,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_CONNECTTIMEOUT => 20,
        CURLOPT_TIMEOUT => 300,
        CURLOPT_USERAGENT => 'Calendar-Installer/' . CAL_VERSION,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ]);
    $ok = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    fclose($fh);
    if ($ok !== true || $status !== 200) {
        @unlink($file);
        throw new RuntimeException($t('err_download', (string) $status));
    }
    if (!hash_equals(CAL_ZIP_SHA256, (string) hash_file('sha256', $file))) {
        @unlink($file);
        throw new RuntimeException($t('err_checksum'));
    }
    return $file;
}

/** Program files to $appDir, public files to the web root. config/ and data/ of an existing install are never touched. */
function cal_unpack(string $zipFile, string $appDir, Closure $t): void
{
    $z = new ZipArchive();
    if ($z->open($zipFile) !== true) {
        throw new RuntimeException($t('err_zip'));
    }
    $files = [];
    for ($i = 0; $i < $z->numFiles; $i++) {
        $name = (string) $z->getNameIndex($i);
        if (!str_starts_with($name, 'calendar/') || str_ends_with($name, '/') || str_contains($name, '..') || str_contains($name, '\\')) {
            continue;
        }
        $rel = substr($name, strlen('calendar/'));
        if (str_starts_with($rel, 'public/')) {
            $target = __DIR__ . '/' . substr($rel, strlen('public/'));
        } else {
            $target = $appDir . '/' . $rel;
            if ((str_starts_with($rel, 'data/') || $rel === 'config/config.php') && is_file($target)) {
                continue;
            }
        }
        $files[$target] = $i;
    }
    foreach ($files as $target => $i) {
        $dir = dirname($target);
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new RuntimeException($t('err_write'));
        }
        $data = $z->getFromIndex($i);
        if ($data === false || @file_put_contents($target, $data) !== strlen($data)) {
            throw new RuntimeException($t('err_write'));
        }
    }
    $z->close();
    @chmod($appDir . '/data', 0700);
    if (str_starts_with($appDir, __DIR__ . '/')) {
        // Inside the web root: nothing of the program may be reachable.
        @file_put_contents($appDir . '/.htaccess', "Require all denied\n");
    }
}

function cal_lang(): string
{
    $q = (string) ($_GET['lang'] ?? '');
    if (in_array($q, ['de', 'en'], true)) {
        return $q;
    }
    return str_starts_with(strtolower((string) ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '')), 'de') ? 'de' : 'en';
}

function cal_e(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function cal_page(string $title, string $body, string $lang): void
{
    header('Content-Type: text/html; charset=utf-8');
    $other = $lang === 'de' ? 'en' : 'de';
    echo '<!doctype html><html lang="' . $lang . '"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">'
        . '<title>' . cal_e($title) . '</title><link rel="stylesheet" href="?css=1"></head><body><main class="card">'
        . '<p class="lang"><a href="?lang=' . $other . '">' . ($other === 'de' ? 'Deutsch' : 'English') . '</a></p>'
        . '<h1>' . cal_e($title) . '</h1>' . $body . '</main></body></html>';
}

function cal_css(): string
{
    return <<<'CSS'
:root { color-scheme: light dark; --paper: #f7f3ea; --card: #fffdf8; --ink: #2b2620; --ink-2: #6b6258; --line: #e4dccd; --accent: #b4553b; --ok: #4d7a3a; --bad: #b03a2e; }
@media (prefers-color-scheme: dark) { :root { --paper: #171513; --card: #211e1b; --ink: #eee7dc; --ink-2: #a89f93; --line: #38332d; --accent: #e07a5c; --ok: #8fbf73; --bad: #ee7b6d; } }
* { box-sizing: border-box; }
body { margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 24px 14px; background: var(--paper); color: var(--ink); font: 16px/1.5 system-ui, -apple-system, "Segoe UI", sans-serif; }
.card { width: min(560px, 100%); background: var(--card); border: 1px solid var(--line); border-radius: 22px; padding: 28px 26px; box-shadow: 0 20px 50px -30px rgba(40, 30, 20, .45); }
h1 { font-family: Georgia, "Times New Roman", serif; font-size: 30px; margin: 0 0 12px; }
.lang { float: right; margin: 0; font-size: 14px; }
a { color: var(--accent); }
.checks { list-style: none; padding: 0; margin: 16px 0; display: grid; gap: 6px; }
.checks li { display: flex; gap: 10px; align-items: baseline; }
.checks .ok span { color: var(--ok); font-weight: 700; }
.checks .bad span { color: var(--bad); font-weight: 700; }
.field { display: grid; gap: 6px; font-weight: 600; margin-top: 18px; }
input { font: inherit; font-family: ui-monospace, Menlo, Consolas, monospace; letter-spacing: .08em; padding: 12px 14px; border-radius: 12px; border: 1px solid var(--line); background: var(--paper); color: var(--ink); }
.hint { color: var(--ink-2); font-size: 14px; margin: 6px 0; }
.btn { display: inline-block; margin-top: 14px; padding: 12px 22px; border-radius: 999px; border: 1px solid var(--line); background: var(--card); color: var(--ink); font: inherit; font-weight: 650; text-decoration: none; cursor: pointer; }
.btn--primary { background: var(--accent); border-color: var(--accent); color: #fff; }
.notice { padding: 12px 14px; border-radius: 12px; background: var(--paper); border: 1px solid var(--line); }
.notice--error { color: var(--bad); border-color: currentColor; }
CSS;
}

/** @return array<string, array<string, string>> */
function cal_texts(): array
{
    return [
        'de' => [
            'title' => 'Kalender installieren',
            'intro' => 'Dieser Assistent enthält Kalender %s komplett, prüft alles und richtet es ein. Danach geht es mit der normalen Einrichtung weiter.',
            'php_old' => 'Kalender braucht PHP 8.2 oder neuer. Hier läuft PHP %s. Stell die PHP-Version in deinem Hosting-Menü um.',
            'not_built' => 'Diese Datei ist die Vorlage aus dem Quellcode. Lade calendar-installer.php aus einem Release herunter.',
            'already' => 'Kalender ist hier schon entpackt.',
            'title_update' => 'Kalender aktualisieren',
            'update_text' => 'Hier ist Kalender %s installiert. Diese Datei enthält Version %s. Programmdateien werden ersetzt, Einstellungen und Daten bleiben, wie sie sind.',
            'update_btn' => 'Auf Version %s aktualisieren',
            'updated' => 'Fertig, Kalender ist jetzt auf Version %s. Diese Datei hat sich selbst gelöscht.',
            'open_app' => 'Kalender öffnen',
            'continue' => 'Weiter zur Einrichtung',
            'chk_php' => 'PHP %s',
            'chk_ext' => 'PHP-Erweiterung %s',
            'chk_write' => 'Schreibrechte in diesem Ordner',
            'token' => 'Einmal-Code',
            'token_hint' => 'Der Code steht in der Datei %s, die gerade neben diesem Installer angelegt wurde. Öffne sie per FTP. So kann niemand sonst deine Installation übernehmen.',
            'where' => 'Das Programm kommt nach: %s',
            'install' => 'Herunterladen und installieren',
            'fix_first' => 'Bitte behebe erst die markierten Punkte (meist im Hosting-Menü unter PHP-Einstellungen).',
            'recheck' => 'Nochmal prüfen',
            'bad_token' => 'Der Einmal-Code stimmt nicht.',
            'err_download' => 'Download von GitHub fehlgeschlagen (Status %s). Versuch es gleich nochmal.',
            'err_checksum' => 'Die heruntergeladene Datei ist nicht die erwartete (Prüfsumme falsch). Abgebrochen, nichts wurde verändert.',
            'err_zip' => 'Die heruntergeladene Datei lässt sich nicht öffnen.',
            'err_write' => 'Dateien konnten nicht geschrieben werden. Prüfe die Schreibrechte.',
        ],
        'en' => [
            'title' => 'Install Calendar',
            'intro' => 'This assistant contains Calendar %s in full, checks everything and sets it up. Then the normal setup continues.',
            'php_old' => 'Calendar needs PHP 8.2 or newer. This server runs PHP %s. Please switch the PHP version in your hosting panel.',
            'not_built' => 'This file is the template from the source code. Download calendar-installer.php from a release.',
            'already' => 'Calendar is already unpacked here.',
            'title_update' => 'Update Calendar',
            'update_text' => 'Calendar %s is installed here. This file contains version %s. Program files are replaced, settings and data stay as they are.',
            'update_btn' => 'Update to version %s',
            'updated' => 'Done, Calendar is now at version %s. This file has deleted itself.',
            'open_app' => 'Open Calendar',
            'continue' => 'Continue with the setup',
            'chk_php' => 'PHP %s',
            'chk_ext' => 'PHP extension %s',
            'chk_write' => 'Write access to this folder',
            'token' => 'One time code',
            'token_hint' => 'The code is in the file %s, which was just created next to this installer. Open it by FTP. This way nobody else can take over your installation.',
            'where' => 'The program goes to: %s',
            'install' => 'Download and install',
            'fix_first' => 'Please fix the marked items first (usually in your hosting panel, PHP settings).',
            'recheck' => 'Check again',
            'bad_token' => 'The one time code is wrong.',
            'err_download' => 'Download from GitHub failed (status %s). Please try again in a moment.',
            'err_checksum' => 'The downloaded file is not the expected one (wrong checksum). Stopped, nothing was changed.',
            'err_zip' => 'The downloaded file cannot be opened.',
            'err_write' => 'Files could not be written. Please check the write permissions.',
        ],
    ];
}

// The release build appends the program ZIP right after this line.
__halt_compiler();