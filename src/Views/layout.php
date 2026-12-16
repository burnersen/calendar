<?php
/*
 * Calendar (https://github.com/burnersen/calendar), AGPL-3.0-only
 * Frame of the server rendered pages (sign in, registration, installer).
 * Variables: $title, $body (already escaped HTML), $wide (bool).
 */
use Calendar\Core\I18n;
use Calendar\Core\View;

$lang = I18n::language();
?><!DOCTYPE html>
<html lang="<?= View::e($lang) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<meta name="color-scheme" content="light dark">
<meta name="theme-color" content="#f4ede1" media="(prefers-color-scheme: light)">
<meta name="theme-color" content="#1f1b17" media="(prefers-color-scheme: dark)">
<title><?= View::e($title) ?> · <?= View::e(I18n::t('app.name')) ?></title>
<link rel="manifest" href="<?= View::e(View::url('manifest.webmanifest')) ?>">
<link rel="icon" href="<?= View::e(View::url('assets/icons/icon.svg')) ?>" type="image/svg+xml">
<link rel="apple-touch-icon" href="<?= View::e(View::url('assets/icons/apple-touch-icon.png')) ?>">
<?php require __DIR__ . '/_splash.php'; ?>
<script src="<?= View::e(View::asset('js/boot.js')) ?>"></script>
<link rel="stylesheet" href="<?= View::e(View::asset('css/base.css')) ?>">
<link rel="stylesheet" href="<?= View::e(View::asset('css/auth.css')) ?>">
</head>
<body class="auth-body">
<main class="auth-page<?= !empty($wide) ? ' auth-page--wide' : '' ?>">
  <div class="auth-sheet">
    <header class="auth-head">
      <div class="auth-mark" aria-hidden="true">
        <svg viewBox="0 0 48 48" width="44" height="44"><rect x="7" y="9" width="34" height="32" rx="4" fill="none" stroke="currentColor" stroke-width="2"/><path d="M7 17h34M16 5v8M32 5v8" stroke="currentColor" stroke-width="2" stroke-linecap="round"/><path d="M30 9v12l3-2 3 2V9" fill="currentColor" class="auth-ribbon"/></svg>
      </div>
      <p class="auth-brand"><?= View::e(I18n::t('app.name')) ?></p>
      <h1 class="auth-title"><?= View::e($title) ?></h1>
    </header>
    <?= $body ?>
  </div>
  <nav class="auth-lang" aria-label="<?= View::e(I18n::t('settings.language')) ?>">
    <?php foreach (I18n::LANGUAGES as $code => $name): ?>
      <a href="<?= View::e(View::langLink($code)) ?>" hreflang="<?= View::e($code) ?>"<?= $code === $lang ? ' aria-current="true"' : '' ?>><?= View::e($name) ?></a>
    <?php endforeach; ?>
  </nav>
  <p class="auth-foot"><a href="https://github.com/burnersen/calendar" rel="noopener">Calendar</a> · AGPL-3.0</p>
</main>
</body>
</html>
