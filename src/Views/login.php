<?php
/*
 * Calendar (https://github.com/burnersen/calendar), AGPL-3.0-only
 */
use Calendar\Core\I18n;
use Calendar\Core\View;

/**
 * @var string $csrf
 * @var string $error
 * @var string $username
 * @var bool $registrationOpen
 */
$title = I18n::t('login.title');
$bye = ($_GET['bye'] ?? '') === '1';
ob_start(); ?>
<form class="auth-form" method="post" action="<?= View::e(View::url('login')) ?>">
  <input type="hidden" name="_csrf" value="<?= View::e($csrf) ?>">
  <?php if ($error !== ''): ?><p class="notice notice--error" role="alert"><?= View::e($error) ?></p><?php elseif ($bye): ?><p class="notice" role="status"><?= View::e(I18n::t('login.bye')) ?></p><?php endif; ?>
  <label class="field"><span class="field-label"><?= View::e(I18n::t('login.username')) ?></span>
    <input class="input" name="username" value="<?= View::e($username) ?>" autocomplete="username" autocapitalize="none" spellcheck="false" required autofocus></label>
  <label class="field"><span class="field-label"><?= View::e(I18n::t('login.password')) ?></span>
    <input class="input" name="password" type="password" autocomplete="current-password" required></label>
  <label class="check"><input type="checkbox" name="remember" value="1"> <span><?= View::e(I18n::t('login.remember')) ?></span></label>
  <button class="btn btn--primary btn--block" type="submit"><?= View::e(I18n::t('login.submit')) ?></button>
</form>
<p class="auth-links">
  <a href="<?= View::e(View::url('recover')) ?>"><?= View::e(I18n::t('login.forgot')) ?></a>
  <?php if ($registrationOpen): ?><a href="<?= View::e(View::url('register')) ?>"><?= View::e(I18n::t('login.register')) ?></a><?php endif; ?>
</p>
<?php $body = (string) ob_get_clean();
require __DIR__ . '/layout.php';
