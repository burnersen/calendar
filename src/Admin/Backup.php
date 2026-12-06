<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Admin;

/**
 * ZIP backups in data/backups/ before an update. Program files only by
 * default; config/ and data/ are not changed by updates anyway, and the
 * user data in data/ is encrypted. Keeps the newest five backups.
 */
final class Backup
{
    public const KEEP = 5;

    public static function programFiles(string $root, ?string $publicDir = null): string
    {
        if (!class_exists(\ZipArchive::class)) {
            throw new \RuntimeException('zip extension missing');
        }
        $dir = $root . '/data/backups';
        if (!is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }
        $file = $dir . '/program-' . gmdate('Ymd-His') . '.zip';
        $z = new \ZipArchive();
        if ($z->open($file, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('cannot create backup');
        }
        foreach (Updater::PROGRAM_DIRS as $sub) {
            $src = $sub === 'public' && $publicDir !== null ? $publicDir : $root . '/' . $sub;
            if (!is_dir($src)) {
                continue;
            }
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($src, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) {
                /** @var \SplFileInfo $f */
                if ($f->isFile()) {
                    $z->addFile($f->getPathname(), 'calendar/' . $sub . substr($f->getPathname(), strlen($src)));
                }
            }
        }
        $z->close();
        @chmod($file, 0600);
        $all = glob($dir . '/program-*.zip') ?: [];
        sort($all);
        foreach (array_slice($all, 0, max(0, count($all) - self::KEEP)) as $old) {
            @unlink($old);
        }
        return $file;
    }
}
