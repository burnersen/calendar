<?php
/*
 * Calendar (https://github.com/burnersen/calendar), AGPL-3.0-only
 * The app shell. Holds nothing personal (the service worker keeps it for
 * offline starts); the user's data comes from the API.
 * Variables: $boot (array), $theme (auto|light|dark), $design (papier|klar|wald|mitternacht)
 */
use Calendar\Core\I18n;
use Calendar\Core\View;

$t = static fn (string $k): string => View::e(I18n::t($k));
$views = ['day' => 'day', 'week' => 'week', 'month' => 'month', 'year' => 'year', 'agenda' => 'agenda'];
?><!DOCTYPE html>
<html lang="<?= View::e(I18n::language()) ?>" class="theme-<?= View::e(in_array($theme, ['light', 'dark'], true) ? $theme : 'auto') ?>" data-design="<?= View::e(in_array($design ?? '', \Calendar\Store\Prefs::DESIGNS, true) ? $design : 'papier') ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<meta name="color-scheme" content="light dark">
<meta name="theme-color" content="#f6f1e8" media="(prefers-color-scheme: light)">
<meta name="theme-color" content="#1b1815" media="(prefers-color-scheme: dark)">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<meta name="apple-mobile-web-app-title" content="<?= $t('app.name') ?>">
<title><?= $t('app.name') ?></title>
<link rel="manifest" href="<?= View::e(View::url('manifest.webmanifest')) ?>">
<link rel="icon" href="<?= View::e(View::url('assets/icons/icon.svg')) ?>" type="image/svg+xml">
<link rel="apple-touch-icon" href="<?= View::e(View::url('assets/icons/apple-touch-icon.png')) ?>">
<?php require __DIR__ . '/_splash.php'; ?>
<link rel="preload" href="<?= View::e(View::url('assets/fonts/inter-latin-wght-normal.woff2')) ?>" as="font" type="font/woff2" crossorigin>
<link rel="preload" href="<?= View::e(View::url('assets/fonts/fraunces-latin-wght-normal.woff2')) ?>" as="font" type="font/woff2" crossorigin>
<script src="<?= View::e(View::asset('js/boot.js')) ?>"></script>
<link rel="stylesheet" href="<?= View::e(View::asset('css/base.css')) ?>">
<link rel="stylesheet" href="<?= View::e(View::asset('css/app.css')) ?>">
<link rel="stylesheet" href="<?= View::e(View::asset('css/views.css')) ?>">
<link rel="modulepreload" href="<?= View::e(View::asset('js/app.js')) ?>">
</head>
<body class="app-body">
<?php require __DIR__ . '/_icons.php'; ?>
<div class="app-shell">
  <aside class="sidebar" id="sidebar" aria-label="<?= $t('nav.sidebar') ?>">
    <div class="side-brand">
      <svg class="brand-mark" viewBox="0 0 48 48" aria-hidden="true"><rect x="7" y="9" width="34" height="32" rx="5" fill="none" stroke="currentColor" stroke-width="2.4"/><path d="M7 18h34M16 5v8M32 5v8" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"/><path d="M29 9v13l3.5-2.4L36 22V9z" class="brand-ribbon"/></svg>
      <span class="brand-name"><?= $t('app.name') ?></span>
    </div>
    <button class="btn btn--primary btn--block side-new" type="button" data-action="new"><svg class="icon" aria-hidden="true"><use href="#i-plus"/></svg><?= $t('event.new') ?></button>
    <nav class="side-links">
      <button type="button" class="side-link" data-page="vacation"><svg class="icon" aria-hidden="true"><use href="#i-sun"/></svg><?= $t('vacation.title') ?></button>
      <button type="button" class="side-link" data-page="settings"><svg class="icon" aria-hidden="true"><use href="#i-settings"/></svg><?= $t('settings.title') ?></button>
      <button type="button" class="side-link" data-page="admin" id="nav-admin" hidden><svg class="icon" aria-hidden="true"><use href="#i-shield"/></svg><?= $t('admin.title') ?></button>
    </nav>
    <div class="side-user">
      <svg class="icon" aria-hidden="true"><use href="#i-user"/></svg><span id="user-name" class="side-user-name"></span>
      <button type="button" class="icon-btn" id="logout-btn" aria-label="<?= $t('nav.logout') ?>" title="<?= $t('nav.logout') ?>"><svg class="icon" aria-hidden="true"><use href="#i-logout"/></svg></button>
    </div>
  </aside>
  <div class="side-scrim" id="side-scrim"></div>

  <div class="main">
    <header class="topbar">
      <button type="button" class="icon-btn menu-btn" id="menu-btn" aria-label="<?= $t('nav.menu') ?>" aria-controls="sidebar"><svg class="icon" aria-hidden="true"><use href="#i-menu"/></svg></button>
      <div class="title-block">
        <h1 class="title-main" id="title-main"></h1>
        <p class="title-sub" id="title-sub"></p>
      </div>
      <div class="nav-group">
        <button type="button" class="icon-btn" data-nav="prev" aria-label="<?= $t('nav.prev') ?>"><svg class="icon" aria-hidden="true"><use href="#i-chevron-left"/></svg></button>
        <button type="button" class="btn btn--small btn--ghost today-btn" data-nav="today"><?= $t('nav.today') ?></button>
        <button type="button" class="icon-btn" data-nav="next" aria-label="<?= $t('nav.next') ?>"><svg class="icon" aria-hidden="true"><use href="#i-chevron-right"/></svg></button>
      </div>
      <div class="view-switch" role="group" aria-label="<?= $t('nav.views') ?>">
        <?php foreach ($views as $id => $icon): ?>
          <button type="button" class="view-btn" data-view="<?= $id ?>" aria-pressed="false"><?= $t('view.' . $id) ?></button>
        <?php endforeach; ?>
      </div>
      <div class="top-actions">
        <button type="button" class="icon-btn offline-btn" id="offline-btn" hidden aria-label="<?= $t('offline.banner') ?>" title="<?= $t('offline.banner') ?>"><svg class="icon" aria-hidden="true"><use href="#i-cloud-off"/></svg></button>
        <button type="button" class="icon-btn" data-action="search" aria-label="<?= $t('search.title') ?>" title="<?= $t('search.title') ?>"><svg class="icon" aria-hidden="true"><use href="#i-search"/></svg></button>
        <button type="button" class="icon-btn" id="refresh-btn" aria-label="<?= $t('nav.refresh') ?>" title="<?= $t('nav.refresh') ?>"><svg class="icon" aria-hidden="true"><use href="#i-refresh"/></svg></button>
        <button type="button" class="btn btn--primary btn--small top-new" data-action="new"><svg class="icon" aria-hidden="true"><use href="#i-plus"/></svg><span><?= $t('event.new_short') ?></span></button>
      </div>
    </header>
    <div class="banner-area" id="banner" hidden></div>
    <main class="stage" id="stage" aria-live="polite">
      <div class="boot-paper" aria-hidden="true"><span class="boot-line"></span><span class="boot-line"></span><span class="boot-line"></span></div>
    </main>
  </div>

  <nav class="tabbar" aria-label="<?= $t('nav.views') ?>">
    <?php foreach (['day', 'week', 'month', 'agenda'] as $id): ?>
      <button type="button" class="tab-btn" data-view="<?= $id ?>" aria-pressed="false"><svg class="icon" aria-hidden="true"><use href="#i-<?= $id ?>"/></svg><span><?= $t('view.' . $id) ?></span></button>
    <?php endforeach; ?>
    <button type="button" class="fab" data-action="new" aria-label="<?= $t('event.new') ?>"><svg class="icon" aria-hidden="true"><use href="#i-plus"/></svg></button>
  </nav>
</div>
<script type="application/json" id="boot"><?= json_encode($boot, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?></script>
<script type="module" src="<?= View::e(View::asset('js/app.js')) ?>"></script>
</body>
</html>
