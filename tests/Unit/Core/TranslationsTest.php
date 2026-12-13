<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Tests\Unit\Core;

use PHPUnit\Framework\TestCase;

/**
 * Both languages must have the same keys and the same placeholders, and
 * every key the browser code or the PHP code asks for must exist.
 */
final class TranslationsTest extends TestCase
{
    /** @return array<string, string> */
    private static function lang(string $code): array
    {
        return require __DIR__ . '/../../../src/Lang/' . $code . '.php';
    }

    public function testSameKeysAndPlaceholders(): void
    {
        $de = self::lang('de');
        $en = self::lang('en');
        self::assertSame([], array_keys(array_diff_key($de, $en)), 'only in German');
        self::assertSame([], array_keys(array_diff_key($en, $de)), 'only in English');
        foreach ($de as $k => $v) {
            preg_match_all('/%[sd]/', $v, $a);
            preg_match_all('/%[sd]/', $en[$k], $b);
            self::assertSame($a[0], $b[0], 'placeholders differ in ' . $k);
        }
    }

    public function testEveryUsedKeyExists(): void
    {
        $de = self::lang('de');
        $root = dirname(__DIR__, 3);
        $files = array_merge(
            self::files($root . '/public/assets/js', 'js'),
            self::files($root . '/src', 'php'),
        );
        $missing = [];
        foreach ($files as $f) {
            $src = (string) file_get_contents($f);
            preg_match_all("/\\b(?:t|tn|I18n::t|I18n::tn)\\(\\s*'([a-z0-9_]+(?:\\.[a-z0-9_]+)+)'\\s*[,)]/", $src, $m);
            foreach ($m[1] as $key) {
                if (!isset($de[$key]) && !isset($de[$key . '.one'])) {
                    $missing[] = $key . ' in ' . substr($f, strlen($root) + 1);
                }
            }
        }
        self::assertSame([], array_values(array_unique($missing)));
    }

    /** @return list<string> */
    private static function files(string $dir, string $ext): array
    {
        $out = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)) as $f) {
            if ($f instanceof \SplFileInfo && $f->getExtension() === $ext) {
                $out[] = $f->getPathname();
            }
        }
        return $out;
    }
}
