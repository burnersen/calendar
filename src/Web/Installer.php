<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Web;

use Calendar\Admin\Settings;
use Calendar\Admin\SystemCheck;
use Calendar\Auth\AuthService;
use Calendar\Auth\Throttle;
use Calendar\Auth\Users;
use Calendar\Core\Config;
use Calendar\Core\Db;
use Calendar\Core\Headers;
use Calendar\Core\I18n;
use Calendar\Core\Log;
use Calendar\Core\Migrations;
use Calendar\Core\Request;
use Calendar\Core\Response;
use Calendar\Core\View;
use Calendar\Crypto\KeyManager;
use Calendar\Crypto\Pepper;

/**
 * public/install.php: writes config/config.php and data/secret.key, sets
 * up the database and makes the first user the administrator. Then it
 * locks itself for good.
 *
 * Nobody else may grab a freshly uploaded installation: the first visit
 * writes a random token into data/install-token.txt, which only the owner
 * can read (by FTP). The single file installer passes it on by itself.
 */
final class Installer
{
    public static function run(string $root): void
    {
        $req = Request::fromGlobals();
        View::$base = $req->basePath;
        $https = $req->isHttps();
        Headers::send($https);
        I18n::setLanguage(I18n::negotiate($req->query('lang') ?: $req->cookie('cal_lang'), $req->acceptLanguage()));
        Log::init($root . '/data');
        try {
            self::handle($root, $req, $https)->send();
        } catch (\Throwable $e) {
            Log::exception($e, 'installer');
            Response::html(View::render('error', ['message' => I18n::t('install.failed')]), 500)->send();
        }
    }

    public static function installed(string $root): bool
    {
        if (is_file($root . '/data/installed.lock')) {
            return true;
        }
        $config = Config::load($root);
        if (!$config->isInstalled()) {
            return false;
        }
        try {
            return (new Users(Db::fromConfig($config)))->count() > 0;
        } catch (\Throwable) {
            return false;
        }
    }

    private static function handle(string $root, Request $req, bool $https): Response
    {
        if (self::installed($root)) {
            return Response::html(View::render('message', [
                'title' => I18n::t('install.title'),
                'message' => I18n::t('install.locked'),
                'link' => View::url('login'),
            ]));
        }
        foreach (['data', 'data/logs', 'data/sessions', 'data/backups', 'data/cache'] as $d) {
            if (!is_dir($root . '/' . $d)) {
                @mkdir($root . '/' . $d, 0700, true);
            }
        }
        if (!is_file($root . '/data/.htaccess')) {
            @file_put_contents($root . '/data/.htaccess', "Require all denied\n");
        }
        $tokenFile = $root . '/data/install-token.txt';
        if (!is_file($tokenFile)) {
            @file_put_contents($tokenFile, bin2hex(random_bytes(16)) . "\n");
            @chmod($tokenFile, 0600);
        }
        $token = trim((string) @file_get_contents($tokenFile));
        $publicDir = defined('CAL_PUBLIC') ? (string) constant('CAL_PUBLIC') : $root . '/public';
        // Plain HTTP is only accepted on the own machine (development, tests).
        $local = in_array($req->server('REMOTE_ADDR'), ['127.0.0.1', '::1'], true) && preg_match('/^(localhost|127\.0\.0\.1|\[::1\])(:\d+)?$/', $req->server('HTTP_HOST')) === 1;
        $selfUrl = ($https ? 'https://' : 'http://') . preg_replace('/[^A-Za-z0-9.:\-\[\]]/', '', $req->server('HTTP_HOST')) . rtrim($req->basePath, '/');
        $probe = SystemCheck::webProbe($root . '/data', $selfUrl, $req->server('SERVER_ADDR'));
        $checks = SystemCheck::run($root, $publicDir, $https || $local, time(), $probe);
        $checks = array_values(array_filter($checks, static fn (array $c): bool => $c['id'] !== 'cron'));

        $host = $req->server('HTTP_HOST');
        $vars = [
            'checks' => $checks,
            'canInstall' => SystemCheck::allGood($checks),
            'error' => '',
            'values' => [
                'base_url' => ($https ? 'https://' : 'http://') . preg_replace('/[^A-Za-z0-9.:\-\[\]]/', '', $host) . rtrim($req->basePath, '/'),
                'driver' => extension_loaded('pdo_sqlite') ? 'sqlite' : 'mysql',
                'mysql_host' => 'localhost',
                'mysql_port' => '3306',
                'mysql_name' => '',
                'mysql_user' => '',
                'username' => '',
                'token' => $req->query('token'),
            ],
            'tokenPath' => 'data/install-token.txt',
        ];
        if ($req->method !== 'POST') {
            return Response::html(View::render('install', $vars));
        }
        foreach (['base_url', 'driver', 'mysql_host', 'mysql_port', 'mysql_name', 'mysql_user', 'username', 'token'] as $k) {
            $vars['values'][$k] = trim($req->post($k));
        }
        $fail = static fn (string $key) => Response::html(View::render('install', ['error' => I18n::t($key)] + $vars), 400);

        if ($token === '' || !hash_equals($token, $vars['values']['token'])) {
            return $fail('install.bad_token');
        }
        if (!$vars['canInstall']) {
            return $fail('install.requirements');
        }
        $base = rtrim($vars['values']['base_url'], '/');
        if (!preg_match('~^https?://[^/\s]+(/[^\s]*)?$~', $base)) {
            return $fail('install.bad_url');
        }
        if ($req->post('password') !== $req->post('password2')) {
            return $fail('pw.mismatch');
        }
        $driver = $vars['values']['driver'] === 'mysql' ? 'mysql' : 'sqlite';
        $config = [
            'base_url' => $base,
            'db' => [
                'driver' => $driver,
                'sqlite_path' => null,
                'mysql_host' => $vars['values']['mysql_host'],
                'mysql_port' => (int) $vars['values']['mysql_port'],
                'mysql_name' => $vars['values']['mysql_name'],
                'mysql_user' => $vars['values']['mysql_user'],
                'mysql_pass' => $req->post('mysql_pass'),
            ],
        ];
        // Test the database before anything is written.
        $cfg = new Config($config, $root);
        try {
            $db = Db::fromConfig($cfg);
            Migrations::run($db);
        } catch (\PDOException $e) {
            Log::warn('installer database failed', ['driver' => $driver]);
            return $fail('install.db_failed');
        }
        Pepper::create($root . '/data');
        $keys = new KeyManager(Pepper::load($root . '/data'));
        $settings = new Settings($db, $keys);
        $auth = new AuthService(new Users($db), $keys, new Throttle($db, []), $settings);
        if ((new Users($db))->count() > 0) {
            return $fail('install.locked');
        }
        $r = $auth->register($vars['values']['username'], $req->post('password'), $req->ip(), true);
        if (!$r['ok']) {
            return $fail((string) ($r['error'] ?? 'install.failed'));
        }
        if (!self::writeConfig($root, $config)) {
            (new Users($db))->delete((int) $r['user_id']);
            return $fail('install.config_failed');
        }
        @file_put_contents($root . '/data/installed.lock', gmdate('c') . "\n");
        @unlink($tokenFile);
        return Response::html(View::render('recovery', [
            'code' => (string) $r['recovery'],
            'intro' => I18n::t('install.done'),
            'next' => View::url('login'),
            'csrf' => '',
            'registrationOpen' => false,
        ]));
    }

    /** @param array<string, mixed> $config */
    public static function writeConfig(string $root, array $config): bool
    {
        $php = "<?php\n\n// Written by the installer on " . gmdate('Y-m-d H:i') . " UTC.\n"
            . "// All keys and their defaults: config/config.example.php\n\n"
            . 'return ' . var_export($config, true) . ";\n";
        $file = $root . '/config/config.php';
        if (!is_dir(dirname($file))) {
            @mkdir(dirname($file), 0750, true);
        }
        $tmp = $file . '.tmp';
        if (@file_put_contents($tmp, $php) === false) {
            return false;
        }
        @chmod($tmp, 0600);
        return @rename($tmp, $file);
    }
}
