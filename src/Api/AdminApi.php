<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 */

declare(strict_types=1);

namespace Calendar\Api;

use Calendar\Admin\SystemCheck;
use Calendar\Admin\AutoUpdate;
use Calendar\Admin\Updater;
use Calendar\Auth\Users;
use Calendar\Core\I18n;
use Calendar\Core\Log;
use Calendar\Core\Request;
use Calendar\Core\Response;

/**
 * The admin area. By design it sees only user names, status, role and
 * dates: never calendars, accounts or settings of anybody (those are
 * encrypted with keys the admin does not have).
 */
final class AdminApi extends Handler
{
    public function users(Request $req): Response
    {
        return Response::json(['ok' => true, 'users' => $this->app->users()->listForAdmin(), 'me' => $this->ctx->userId()]);
    }

    public function userAction(Request $req): Response
    {
        $in = $req->json();
        $id = (int) ($in['id'] ?? 0);
        $action = self::str($in, 'action', 20);
        $users = $this->app->users();
        $user = $users->byId($id);
        if ($user === null) {
            return Response::error('admin.no_user', I18n::t('admin.no_user'), 404);
        }
        if ($id === $this->ctx->userId() && in_array($action, ['lock', 'delete', 'reset', 'demote'], true)) {
            return Response::error('admin.self', I18n::t('admin.self'), 400);
        }
        switch ($action) {
            case 'approve':
            case 'unlock':
                $users->update($id, ['status' => Users::STATUS_ACTIVE, 'approved_at' => $user['approved_at'] ?? time()]);
                break;
            case 'lock':
                $users->update($id, ['status' => Users::STATUS_LOCKED]);
                $this->app->remember()->revokeAll($id);
                break;
            case 'delete':
                $users->delete($id);
                break;
            case 'promote':
                $users->update($id, ['role' => 'admin']);
                break;
            case 'demote':
                $users->update($id, ['role' => 'user']);
                break;
            case 'reset':
                $err = $this->app->auth()->adminReset($id, (string) ($in['password'] ?? ''));
                if ($err !== null) {
                    return Response::error($err, I18n::t($err), 400);
                }
                break;
            default:
                throw new \InvalidArgumentException('action');
        }
        Log::info('admin action', ['action' => $action, 'target' => $id]);
        return Response::json(['ok' => true]);
    }

    public function settings(Request $req): Response
    {
        $s = $this->app->settings();
        return Response::json([
            'ok' => true,
            'settings' => [
                'registration_open' => $s->bool('registration_open'),
                'custom_caldav' => $s->get('custom_caldav'),
                'custom_caldav_domains' => $s->get('custom_caldav_domains'),
                'google_client_id' => $s->get('google_client_id'),
                'google_secret_set' => $s->secret('google_client_secret') !== '',
                'school_holidays' => $s->bool('school_holidays'),
                'update_check' => $s->bool('update_check'),
                'auto_update' => $s->bool('auto_update'),
            ],
            'redirectUri' => rtrim($this->app->config->string('base_url'), '/') . '/oauth/google/callback',
        ]);
    }

    public function saveSettings(Request $req): Response
    {
        $in = $req->json();
        $s = $this->app->settings();
        foreach (['registration_open', 'school_holidays', 'update_check', 'auto_update'] as $k) {
            if (array_key_exists($k, $in)) {
                $s->set($k, !empty($in[$k]) ? '1' : '0');
            }
        }
        if (isset($in['custom_caldav']) && in_array($in['custom_caldav'], ['on', 'off', 'list'], true)) {
            $s->set('custom_caldav', (string) $in['custom_caldav']);
        }
        if (array_key_exists('custom_caldav_domains', $in)) {
            $s->set('custom_caldav_domains', self::str($in, 'custom_caldav_domains', 4000));
        }
        if (array_key_exists('google_client_id', $in)) {
            $id = self::str($in, 'google_client_id', 300);
            if ($id !== '' && !preg_match('/^[A-Za-z0-9._-]+$/', $id)) {
                throw new \InvalidArgumentException('client id');
            }
            $s->set('google_client_id', $id);
        }
        if (isset($in['google_client_secret']) && is_string($in['google_client_secret']) && $in['google_client_secret'] !== '') {
            $s->setSecret('google_client_secret', trim($in['google_client_secret']));
        }
        if (!empty($in['google_clear'])) {
            $s->set('google_client_id', '');
            $s->setSecret('google_client_secret', '');
        }
        return $this->settings($req);
    }

    public function bans(Request $req): Response
    {
        return Response::json(['ok' => true, 'bans' => $this->app->throttle()->listBlocked()]);
    }

    public function unblock(Request $req): Response
    {
        $in = $req->json();
        $scope = self::str($in, 'scope', 16);
        if (!preg_match('/^[a-z]+:(ip|net)$/', $scope)) {
            throw new \InvalidArgumentException('scope');
        }
        $this->app->throttle()->unblock($scope, self::str($in, 'key', 80));
        return Response::json(['ok' => true]);
    }

    public function system(Request $req): Response
    {
        $public = defined('CAL_PUBLIC') ? (string) constant('CAL_PUBLIC') : null;
        $probe = SystemCheck::webProbe($this->app->config->dataDir(), $this->app->config->string('base_url'), $req->server('SERVER_ADDR'));
        $checks = SystemCheck::run($this->app->config->root(), $public, $req->isHttps() || $this->app->https(), (int) $this->app->settings()->get('cron_last_run'), $probe);
        foreach ($checks as &$c) {
            $c['label'] = I18n::t('check.label.' . (str_starts_with($c['id'], 'ext_') ? 'ext' : $c['id']), substr($c['id'], 4));
            $c['hint'] = I18n::t($c['hint']);
        }
        unset($c);
        return Response::json([
            'ok' => true,
            'checks' => $checks,
            'version' => \Calendar\Core\Version::VERSION,
            'db' => $this->app->db()->driver(),
            'users' => $this->app->users()->count(),
        ]);
    }

    private function updater(): Updater
    {
        $public = defined('CAL_PUBLIC') ? (string) constant('CAL_PUBLIC') : null;
        return new Updater($this->app->http(Updater::HOSTS), $this->app->config->string('updates.repository', 'burnersen/calendar'), $this->app->config->root(), $public);
    }

    public function updateCheck(Request $req): Response
    {
        if (!$this->app->config->bool('updates.check') || !$this->app->settings()->bool('update_check')) {
            return Response::json(['ok' => true, 'disabled' => true]);
        }
        $last = json_decode($this->app->settings()->get('update_last'), true);
        return Response::json([
            'ok' => true,
            'install' => $this->app->config->bool('updates.install_from_app'),
            'auto' => (new AutoUpdate($this->app))->enabled(),
            'autoAllowed' => $this->app->config->bool('updates.auto'),
            'last' => is_array($last) ? $last : null,
        ] + $this->updater()->check());
    }

    public function updateInstall(Request $req): Response
    {
        if (!$this->app->config->bool('updates.install_from_app')) {
            return Response::error('forbidden', I18n::t('error.forbidden'), 403);
        }
        try {
            $v = (new AutoUpdate($this->app))->installNow();
        } catch (\Throwable $e) {
            Log::exception($e, 'update');
            return Response::error('update_failed', I18n::t('admin.update_failed'), 500);
        }
        Log::info('updated', ['version' => $v]);
        return Response::json(['ok' => true, 'version' => $v]);
    }
}
