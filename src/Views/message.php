<?php
/*
 * Calendar (https://github.com/burnersen/calendar), AGPL-3.0-only
 */
use Calendar\Core\I18n;
use Calendar\Core\View;

/**
 * @var string $title
 * @var string $message
 * @var string|null $link
 */
ob_start(); ?>
<div class="auth-form">
  <p class="auth-text"><?= View::e($message) ?></p>
  <a class="btn btn--primary btn--block" href="<?= View::e($link ?? View::url('login')) ?>"><?= View::e(I18n::t('common.continue')) ?></a>
</div>
<?php $body = (string) ob_get_clean();
require __DIR__ . '/layout.php';
