<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Tests\Unit\Admin;

use Calendar\Admin\Updater;
use PHPUnit\Framework\TestCase;

final class UpdaterTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/cal-upd-' . bin2hex(random_bytes(4));
        foreach (['src/Core', 'public', 'config', 'data', 'vendor'] as $d) {
            mkdir($this->root . '/' . $d, 0777, true);
        }
        file_put_contents($this->root . '/src/Core/Version.php', "<?php const V = '1.0.0';");
        file_put_contents($this->root . '/public/index.php', 'old index');
        file_put_contents($this->root . '/config/config.php', 'my config');
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->root));
    }

    /** @param array<string, string> $files */
    private function zip(array $files): string
    {
        $file = $this->root . '/data/t-' . bin2hex(random_bytes(3)) . '.zip';
        $z = new \ZipArchive();
        $z->open($file, \ZipArchive::CREATE);
        foreach ($files as $name => $data) {
            $z->addFromString($name, $data);
        }
        $z->close();
        return $file;
    }

    public function testUnpackWritesProgramFilesOnly(): void
    {
        Updater::unpack($this->zip([
            'calendar/src/Core/Version.php' => "<?php const V = '1.1.0';",
            'calendar/public/index.php' => 'new index',
            'calendar/config/config.php' => 'evil config',
            'calendar/data/secret.key' => 'evil key',
            'calendar/../escape.php' => 'nope',
        ]), $this->root);
        self::assertStringContainsString('1.1.0', (string) file_get_contents($this->root . '/src/Core/Version.php'));
        self::assertSame('new index', file_get_contents($this->root . '/public/index.php'));
        self::assertSame('my config', file_get_contents($this->root . '/config/config.php'));
        self::assertFileDoesNotExist($this->root . '/data/secret.key');
        self::assertFileDoesNotExist(dirname($this->root) . '/escape.php');
    }

    public function testLeftoversOfOldVersionsAreRemoved(): void
    {
        $data = $this->root . '/data';
        mkdir($data . '/backups/nested', 0777, true);
        mkdir($data . '/cache', 0777, true);
        file_put_contents($data . '/backups/program-1.zip', str_repeat('x', 1000));
        file_put_contents($data . '/backups/nested/a.zip', 'y');
        file_put_contents($data . '/update-pending.json', '{}');
        file_put_contents($data . '/update-rolled-back.json', '{}');
        file_put_contents($data . '/cache/' . Updater::DOWNLOAD, 'zip');
        file_put_contents($data . '/keep.txt', 'stays');
        Updater::cleanLeftovers($data);
        self::assertDirectoryDoesNotExist($data . '/backups');
        self::assertFileDoesNotExist($data . '/update-pending.json');
        self::assertFileDoesNotExist($data . '/update-rolled-back.json');
        self::assertFileDoesNotExist($data . '/cache/' . Updater::DOWNLOAD);
        self::assertSame('stays', file_get_contents($data . '/keep.txt'));
        Updater::cleanLeftovers($data); // nothing left to do: no error
    }

    public function testNoCodeMakesBackupsAnyMore(): void
    {
        $src = dirname(__DIR__, 3) . '/src';
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($src, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            /** @var \SplFileInfo $f */
            if ($f->getExtension() !== 'php' || str_contains($f->getPathname(), '/Lang/')) {
                continue;
            }
            $code = (string) file_get_contents($f->getPathname());
            self::assertDoesNotMatchRegularExpression('~ZipArchive::CREATE~', $code, $f->getPathname() . ' creates ZIP files');
        }
    }

    public function testOldSessionFilesAreRemoved(): void
    {
        $dir = $this->root . '/data/sessions';
        mkdir($dir, 0777, true);
        file_put_contents($dir . '/sess_old', 'a');
        touch($dir . '/sess_old', time() - 10 * 86400);
        file_put_contents($dir . '/sess_new', 'b');
        file_put_contents($dir . '/other', 'c');
        touch($dir . '/other', time() - 10 * 86400);
        self::assertSame(1, \Calendar\Web\Maintenance::cleanSessions($dir, 86400));
        self::assertFileDoesNotExist($dir . '/sess_old');
        self::assertFileExists($dir . '/sess_new');
        self::assertFileExists($dir . '/other');
    }
}
