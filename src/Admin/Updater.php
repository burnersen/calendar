<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Admin;

use Calendar\Core\Version;
use Calendar\Dav\DavException;
use Calendar\Dav\HttpClient;

/**
 * Update from inside the app (admin only, can be switched off):
 *   1. ask GitHub for the newest release,
 *   2. download calendar-vX.Y.Z.zip and SHA256SUMS.txt from that release,
 *   3. compare the checksum, refuse on any difference,
 *   4. unpack over the program folders, file by file, through temporary names
 *      (config/ and data/ are never touched),
 *   5. check that the new files are there.
 * No backups and no rollback, on purpose: a backup per update filled a
 * shared web space with gigabytes and got it locked (1.1.19). The download
 * goes to one fixed file, data/cache/update.zip, which is deleted right
 * after. Nothing the updater writes can grow with the number of updates.
 * GitHub's download servers are on a fixed allow list.
 */
final class Updater
{
    public const HOSTS = ['api.github.com', 'github.com', 'objects.githubusercontent.com', 'release-assets.githubusercontent.com', 'codeload.github.com'];

    /** Folders that belong to the program and are replaced by an update. */
    public const PROGRAM_DIRS = ['src', 'vendor', 'public', 'installer', 'bin'];

    public function __construct(private readonly HttpClient $http, private readonly string $repo, private readonly string $root, private readonly ?string $publicDir = null)
    {
    }

    /** @return array{current:string, latest:string, newer:bool, notes:string, url:string} */
    public function check(): array
    {
        $resp = $this->http->request('GET', 'https://api.github.com/repos/' . $this->repo . '/releases/latest', [
            'Accept' => 'application/vnd.github+json',
            'User-Agent' => 'calendar-updater',
        ]);
        if (!$resp->ok()) {
            throw new DavException('server', 'HTTP ' . $resp->status, $resp->status);
        }
        $d = json_decode($resp->body, true);
        if (!is_array($d)) {
            throw new DavException('protocol', 'not JSON');
        }
        $latest = ltrim((string) ($d['tag_name'] ?? ''), 'v');
        $current = Version::current();
        return [
            'current' => $current,
            'latest' => $latest,
            'newer' => !Version::isDev() && $latest !== '' && version_compare($latest, $current, '>'),
            'notes' => mb_substr((string) ($d['body'] ?? ''), 0, 4000),
            'url' => (string) ($d['html_url'] ?? ''),
        ];
    }

    /** Downloads, verifies and installs the latest release. Returns the version now installed. */
    public function install(): string
    {
        if (!class_exists(\ZipArchive::class)) {
            throw new \RuntimeException('zip extension missing');
        }
        $info = $this->check();
        if (!$info['newer']) {
            return $info['current'];
        }
        $tag = 'v' . $info['latest'];
        $zipName = 'calendar-' . $tag . '.zip';
        $base = 'https://github.com/' . $this->repo . '/releases/download/' . $tag . '/';
        $sums = $this->download($base . 'SHA256SUMS.txt', 100_000);
        $expected = null;
        foreach (explode("\n", $sums) as $line) {
            if (preg_match('/^([0-9a-f]{64})\s+\*?' . preg_quote($zipName, '/') . '$/', trim($line), $m)) {
                $expected = $m[1];
            }
        }
        if ($expected === null) {
            throw new \RuntimeException('checksum missing');
        }
        $zip = $this->download($base . $zipName, 60_000_000);
        if (!hash_equals($expected, hash('sha256', $zip))) {
            throw new \RuntimeException('checksum mismatch');
        }
        $tmp = $this->root . '/data/cache/' . self::DOWNLOAD;
        @mkdir(dirname($tmp), 0700, true);
        try {
            if (file_put_contents($tmp, $zip) !== strlen($zip)) {
                throw new \RuntimeException('cannot write download');
            }
            unset($zip);
            self::unpack($tmp, $this->root, $this->publicDir);
            $this->verify($info['latest']);
        } finally {
            @unlink($tmp);
        }
        return $info['latest'];
    }

    /** The files of the new version are really there and say the right version. */
    private function verify(string $version): void
    {
        $v = (string) @file_get_contents($this->root . '/src/Core/Version.php');
        if (!str_contains($v, "'" . $version . "'")) {
            throw new \RuntimeException('version file does not match');
        }
        $public = $this->publicDir ?? $this->root . '/public';
        foreach ([$this->root . '/vendor/autoload.php', $this->root . '/src/Web/Kernel.php', $public . '/index.php'] as $f) {
            if (!is_file($f) || filesize($f) === 0) {
                throw new \RuntimeException('missing ' . basename($f));
            }
        }
    }

    /** The one file a download is kept in while it is unpacked (in data/cache/). */
    public const DOWNLOAD = 'update.zip';

    /**
     * Removes what older versions left behind: data/backups/ (one ZIP per
     * update, see the class comment), the rollback markers and a download
     * that was cut off. Cheap when there is nothing to do.
     */
    public static function cleanLeftovers(string $dataDir): void
    {
        if (is_dir($dataDir . '/backups') && !is_link($dataDir . '/backups')) {
            @set_time_limit(300);
            self::removeTree($dataDir . '/backups');
        }
        foreach (['update-pending.json', 'update-rolled-back.json', 'cache/' . self::DOWNLOAD] as $f) {
            if (is_file($dataDir . '/' . $f)) {
                @unlink($dataDir . '/' . $f);
            }
        }
    }

    /** Deletes a folder with everything in it; links are removed, never followed. */
    private static function removeTree(string $dir): void
    {
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $f) {
            /** @var \SplFileInfo $f */
            if ($f->isDir() && !$f->isLink()) {
                @rmdir($f->getPathname());
            } else {
                @unlink($f->getPathname());
            }
        }
        @rmdir($dir);
    }

    private function download(string $url, int $limit): string
    {
        $resp = $this->http->request('GET', $url, ['Accept' => 'application/octet-stream', 'User-Agent' => 'calendar-updater']);
        if (!$resp->ok() || strlen($resp->body) > $limit) {
            throw new DavException('server', 'download failed', $resp->status);
        }
        return $resp->body;
    }

    /**
     * Unpacks a release ZIP (top folder "calendar/") over the installation.
     * Only program folders are written; config/ and data/ inside the ZIP
     * are skipped, whatever it contains.
     */
    public static function unpack(string $zipFile, string $root, ?string $publicDir = null): void
    {
        $z = new \ZipArchive();
        if ($z->open($zipFile) !== true) {
            throw new \RuntimeException('zip unreadable');
        }
        $writes = [];
        for ($i = 0; $i < $z->numFiles; $i++) {
            $name = (string) $z->getNameIndex($i);
            $rel = (string) preg_replace('~^calendar/~', '', $name);
            if ($rel === '' || str_ends_with($rel, '/') || str_contains($rel, '..') || str_starts_with($rel, '/')) {
                continue;
            }
            $top = explode('/', $rel)[0];
            if (!in_array($top, self::PROGRAM_DIRS, true) && !in_array($rel, ['composer.json', 'composer.lock', 'LICENSE', 'README.md', 'README.de.md', 'CHANGELOG.md', 'SECURITY.md'], true)) {
                continue;
            }
            $target = $top === 'public' && $publicDir !== null ? $publicDir . substr($rel, 6) : $root . '/' . $rel;
            $data = $z->getFromIndex($i);
            if ($data === false) {
                throw new \RuntimeException('zip entry unreadable');
            }
            $writes[$target] = $data;
        }
        $z->close();
        // Write all to temporary names first, then rename: a failure midway leaves the old version working.
        $tmp = [];
        foreach ($writes as $target => $data) {
            $dir = dirname($target);
            if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
                throw new \RuntimeException('cannot create folder');
            }
            if (@file_put_contents($target . '.upd-tmp', $data) !== strlen($data)) {
                foreach (array_keys($tmp) as $t) {
                    @unlink($t);
                }
                throw new \RuntimeException('cannot write file');
            }
            $tmp[$target . '.upd-tmp'] = $target;
        }
        foreach ($tmp as $t => $target) {
            // .htaccess files the admin may have changed (ban list) keep their app managed block.
            if (basename($target) === '.htaccess' && is_file($target)) {
                $old = (string) file_get_contents($target);
                if (preg_match('/' . preg_quote(HtaccessBan::BEGIN, '/') . '.*?' . preg_quote(HtaccessBan::END, '/') . '/s', $old, $m)) {
                    file_put_contents($t, rtrim((string) file_get_contents($t)) . "\n\n" . $m[0] . "\n");
                }
            }
            @rename($t, $target);
            if (function_exists('opcache_invalidate')) {
                @opcache_invalidate($target, true);
            }
        }
    }
}
