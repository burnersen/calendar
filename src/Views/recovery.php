<?php
/*
 * Calendar (https://github.com/burnersen/calendar), AGPL-3.0-only
 */
use Calendar\Core\I18n;
use Calendar\Core\View;

/**
 * @var string $code
 * @var string $intro
 * @var string $next
 */
$title = I18n::t('recovery.title');
ob_start(); ?>
<div class="auth-form">
  <p class="notice" role="status"><?= View::e($intro) ?></p>
  <p class="auth-text"><?= View::e(I18n::t('recovery.explain')) ?></p>
  <p class="recovery-code" translate="no"><?= View::e($code) ?></p>
  <p class="auth-text auth-text--small"><?= View::e(I18n::t('recovery.warning')) ?></p>
  <a class="btn btn--primary btn--block" href="<?= View::e($next) ?>"><?= View::e(I18n::t('recovery.saved')) ?></a>
</div>
<?php $body = (string) ob_get_clean();
require __DIR__ . '/layout.php';
