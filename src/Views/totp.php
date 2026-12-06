<?php
/*
 * Calendar (https://github.com/burnersen/calendar), AGPL-3.0-only
 */
use Calendar\Core\I18n;
use Calendar\Core\View;

/**
 * @var string $csrf
 * @var string $error
 */
$title = I18n::t('totp.title');
ob_start(); ?>
<form class="auth-form" method="post" action="<?= View::e(View::url('login/2fa')) ?>">
  <input type="hidden" name="_csrf" value="<?= View::e($csrf) ?>">
  <p class="auth-text"><?= View::e(I18n::t('totp.intro')) ?></p>
  <?php if ($error !== ''): ?><p class="notice notice--error" role="alert"><?= View::e($error) ?></p><?php endif; ?>
  <label class="field"><span class="field-label"><?= View::e(I18n::t('totp.code')) ?></span>
    <input class="input input--code" name="code" inputmode="numeric" pattern="[0-9 ]{6,8}" maxlength="8" autocomplete="one-time-code" required autofocus></label>
  <button class="btn btn--primary btn--block" type="submit"><?= View::e(I18n::t('totp.submit')) ?></button>
</form>
<p class="auth-links"><a href="<?= View::e(View::url('login')) ?>"><?= View::e(I18n::t('common.back')) ?></a></p>
<?php $body = (string) ob_get_clean();
require __DIR__ . '/layout.php';
