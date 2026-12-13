<?php

/*
 * Calendar (https://github.com/burnersen/calendar)
 * Copyright (C) 2026 burnersen
 * SPDX-License-Identifier: AGPL-3.0-only
 *
 * Optional cron job (for example once an hour):
 *   php /path/to/calendar/bin/cron.php
 * Cleans old failed tries and tokens and refreshes the optional ban list.
 * It can never read user data: that is encrypted with keys only a signed
 * in user has. Without cron the same work happens now and then during
 * normal requests.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
$calRoot = dirname(__DIR__);
require $calRoot . '/vendor/autoload.php';
$config = Calendar\Core\Config::load($calRoot);
if (!$config->isInstalled()) {
    fwrite(STDERR, "not installed\n");
    exit(1);
}
Calendar\Core\Log::init($config->dataDir());
$app = new Calendar\App($config);
Calendar\Core\Migrations::run($app->db());
Calendar\Web\Maintenance::run($app, true);
echo "ok\n";
