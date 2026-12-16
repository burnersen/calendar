<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Web;

use Calendar\Core\I18n;
use Calendar\Core\Response;
use Calendar\Core\Version;

/**
 * Serves the service worker with the current version and the list of app
 * files filled in. So every update gets a new cache name, old caches are
 * removed, and nobody has to maintain a file list by hand.
 */
final class ServiceWorker
{
    public static function response(): Response
    {
        $public = defined('CAL_PUBLIC') ? (string) constant('CAL_PUBLIC') : dirname(__DIR__, 2) . '/public';
        $files = ['./', 'manifest.webmanifest'];
        foreach (self::assetFiles($public) as $rel) {
            $files[] = $rel;
        }
        // The texts of this version, so the first start after an update needs no network.
        foreach (array_keys(I18n::LANGUAGES) as $code) {
            $files[] = 'api/i18n?lang=' . $code;
        }
        $version = Version::isDev() ? 'dev-' . self::devStamp($public) : Version::current();
        $tpl = (string) file_get_contents(__DIR__ . '/sw.template.js');
        $js = strtr($tpl, [
            '__VERSION__' => json_encode($version),
            '__FILES__' => json_encode($files, JSON_UNESCAPED_SLASHES),
        ]);
        return new Response($js, 200, [
            'Content-Type' => 'application/javascript; charset=utf-8',
            'Cache-Control' => 'no-cache',
            'Service-Worker-Allowed' => '/',
        ]);
    }

    /**
     * All files below public/assets that the app needs offline.
     *
     * @return list<string> paths relative to public/
     */
    public static function assetFiles(string $public): array
    {
        $dir = $public . '/assets';
        if (!is_dir($dir)) {
            return [];
        }
        $out = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            /** @var \SplFileInfo $f */
            if ($f->isFile() && in_array(strtolower($f->getExtension()), ['css', 'js', 'woff2', 'svg', 'png', 'webp'], true)) {
                $out[] = 'assets' . str_replace('\\', '/', substr($f->getPathname(), strlen($dir)));
            }
        }
        sort($out);
        return $out;
    }

    /** In a Git checkout the cache name follows the newest file, so changes show up while developing. */
    private static function devStamp(string $public): string
    {
        $t = 0;
        foreach (self::assetFiles($public) as $rel) {
            $t = max($t, (int) filemtime($public . '/' . $rel));
        }
        return (string) $t;
    }
}
