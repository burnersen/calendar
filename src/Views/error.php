<?php
/*
 * Calendar (https://github.com/burnersen/calendar), AGPL-3.0-only
 */
use Calendar\Core\I18n;
use Calendar\Core\View;

/** @var string $message */
$title = I18n::t('error.title');
ob_start(); ?>
<div class="auth-form">
  <p class="notice notice--error" role="alert"><?= View::e($message) ?></p>
  <a class="btn btn--block" href="<?= View::e(View::url('')) ?>"><?= View::e(I18n::t('error.home')) ?></a>
</div>
<?php $body = (string) ob_get_clean();
require __DIR__ . '/layout.php';
