<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Tests\Unit\Admin;

use Calendar\Admin\Backup;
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

    public function testBackupCanBeUnpackedAgainForARollback(): void
    {
        $backup = Backup::programFiles($this->root);
        Updater::unpack($this->zip(['calendar/public/index.php' => 'broken']), $this->root);
        self::assertSame('broken', file_get_contents($this->root . '/public/index.php'));
        Updater::unpack($backup, $this->root);
        self::assertSame('old index', file_get_contents($this->root . '/public/index.php'));
        self::assertStringContainsString('1.0.0', (string) file_get_contents($this->root . '/src/Core/Version.php'));
    }

    public function testPendingMarkerIsRemovedOnceTheNewVersionRuns(): void
    {
        Updater::markPending($this->root, $this->root . '/data/backups/program-x.zip', '1.0.0', '1.1.0');
        $marker = $this->root . '/data/' . Updater::PENDING;
        self::assertFileExists($marker);
        $info = json_decode((string) file_get_contents($marker), true);
        self::assertSame('program-x.zip', $info['backup']);
        Updater::confirmRunning($this->root);
        self::assertFileDoesNotExist($marker);
    }
}
