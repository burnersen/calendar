<?php
/*
 * Calendar (https://github.com/burnersen/calendar), AGPL-3.0-only
 * The installer form. Variables: $checks, $canInstall, $error, $values, $tokenPath.
 */
use Calendar\Core\I18n;
use Calendar\Core\View;

$title = I18n::t('install.title');
$wide = true;
$v = $values;
ob_start(); ?>
<form class="auth-form install-form" method="post" action="<?= View::e(View::url('install.php')) ?>" autocomplete="off">
  <p class="auth-text"><?= View::e(I18n::t('install.intro')) ?></p>
  <?php if ($error !== ''): ?><p class="notice notice--error" role="alert"><?= View::e($error) ?></p><?php endif; ?>

  <h2 class="form-section"><?= View::e(I18n::t('install.checks')) ?></h2>
  <ul class="checklist">
    <?php foreach ($checks as $c):
        $isExt = str_starts_with($c['id'], 'ext_');
        $label = I18n::t('check.label.' . ($isExt ? 'ext' : $c['id']), $isExt ? substr($c['id'], 4) : ''); ?>
      <li class="check-row check-row--<?= View::e($c['state']) ?>">
        <span class="check-dot" aria-hidden="true"></span>
        <span class="check-name"><?= View::e($label) ?></span>
        <span class="check-value"><?= View::e($c['value']) ?></span>
        <?php if ($c['state'] !== 'ok'): ?><span class="check-hint"><?= View::e(I18n::t($c['hint'])) ?></span><?php endif; ?>
      </li>
    <?php endforeach; ?>
  </ul>

  <?php if ($canInstall): ?>
  <h2 class="form-section"><?= View::e(I18n::t('install.access')) ?></h2>
  <label class="field"><span class="field-label"><?= View::e(I18n::t('install.token')) ?></span>
    <input class="input input--code" name="token" value="<?= View::e($v['token']) ?>" spellcheck="false" required>
    <span class="field-hint"><?= View::e(I18n::t('install.token_hint', $tokenPath)) ?></span></label>
  <label class="field"><span class="field-label"><?= View::e(I18n::t('install.base_url')) ?></span>
    <input class="input" name="base_url" type="url" value="<?= View::e($v['base_url']) ?>" required>
    <span class="field-hint"><?= View::e(I18n::t('install.base_url_hint')) ?></span></label>

  <h2 class="form-section"><?= View::e(I18n::t('install.database')) ?></h2>
  <label class="field"><span class="field-label"><?= View::e(I18n::t('install.driver')) ?></span>
    <select class="input" name="driver">
      <option value="sqlite"<?= $v['driver'] === 'sqlite' ? ' selected' : '' ?><?= extension_loaded('pdo_sqlite') ? '' : ' disabled' ?>><?= View::e(I18n::t('install.sqlite')) ?></option>
      <option value="mysql"<?= $v['driver'] === 'mysql' ? ' selected' : '' ?><?= extension_loaded('pdo_mysql') ? '' : ' disabled' ?>>MySQL / MariaDB</option>
    </select></label>
  <div class="mysql-fields">
    <div class="field-row">
      <label class="field"><span class="field-label"><?= View::e(I18n::t('install.db_host')) ?></span><input class="input" name="mysql_host" value="<?= View::e($v['mysql_host']) ?>"></label>
      <label class="field field--short"><span class="field-label"><?= View::e(I18n::t('install.db_port')) ?></span><input class="input" name="mysql_port" inputmode="numeric" value="<?= View::e($v['mysql_port']) ?>"></label>
    </div>
    <label class="field"><span class="field-label"><?= View::e(I18n::t('install.db_name')) ?></span><input class="input" name="mysql_name" value="<?= View::e($v['mysql_name']) ?>"></label>
    <label class="field"><span class="field-label"><?= View::e(I18n::t('install.db_user')) ?></span><input class="input" name="mysql_user" value="<?= View::e($v['mysql_user']) ?>"></label>
    <label class="field"><span class="field-label"><?= View::e(I18n::t('install.db_pass')) ?></span><input class="input" name="mysql_pass" type="password" autocomplete="off"></label>
  </div>

  <h2 class="form-section"><?= View::e(I18n::t('install.admin')) ?></h2>
  <label class="field"><span class="field-label"><?= View::e(I18n::t('login.username')) ?></span>
    <input class="input" name="username" value="<?= View::e($v['username']) ?>" autocomplete="username" autocapitalize="none" spellcheck="false" required>
    <span class="field-hint"><?= View::e(I18n::t('register.name_hint')) ?></span></label>
  <label class="field"><span class="field-label"><?= View::e(I18n::t('login.password')) ?></span>
    <input class="input" name="password" type="password" autocomplete="new-password" minlength="12" required>
    <span class="field-hint"><?= View::e(I18n::t('pw.hint')) ?></span></label>
  <label class="field"><span class="field-label"><?= View::e(I18n::t('pw.repeat')) ?></span>
    <input class="input" name="password2" type="password" autocomplete="new-password" minlength="12" required></label>
  <button class="btn btn--primary btn--block" type="submit"><?= View::e(I18n::t('install.submit')) ?></button>
  <?php else: ?>
  <p class="notice notice--error"><?= View::e(I18n::t('install.requirements')) ?></p>
  <a class="btn btn--block" href="<?= View::e(View::url('install.php') . ($v['token'] !== '' ? '?token=' . rawurlencode($v['token']) : '')) ?>"><?= View::e(I18n::t('install.recheck')) ?></a>
  <?php endif; ?>
</form>
<?php $body = (string) ob_get_clean();
require __DIR__ . '/layout.php';
