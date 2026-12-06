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
$title = I18n::t('pw.change_title');
ob_start(); ?>
<form class="auth-form" method="post" action="<?= View::e(View::url('change-password')) ?>">
  <input type="hidden" name="_csrf" value="<?= View::e($csrf) ?>">
  <p class="auth-text"><?= View::e(I18n::t('pw.change_intro')) ?></p>
  <?php if ($error !== ''): ?><p class="notice notice--error" role="alert"><?= View::e($error) ?></p><?php endif; ?>
  <label class="field"><span class="field-label"><?= View::e(I18n::t('pw.old')) ?></span>
    <input class="input" name="old" type="password" autocomplete="current-password" required autofocus></label>
  <label class="field"><span class="field-label"><?= View::e(I18n::t('pw.new')) ?></span>
    <input class="input" name="password" type="password" autocomplete="new-password" minlength="12" required>
    <span class="field-hint"><?= View::e(I18n::t('pw.hint')) ?></span></label>
  <label class="field"><span class="field-label"><?= View::e(I18n::t('pw.repeat')) ?></span>
    <input class="input" name="password2" type="password" autocomplete="new-password" minlength="12" required></label>
  <button class="btn btn--primary btn--block" type="submit"><?= View::e(I18n::t('pw.change_submit')) ?></button>
</form>
<?php $body = (string) ob_get_clean();
require __DIR__ . '/layout.php';
