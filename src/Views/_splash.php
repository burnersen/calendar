<?php
/*
 * Calendar (https://github.com/burnersen/calendar), AGPL-3.0-only
 * Launch screens for the iOS home screen app (see Calendar\Web\Splash).
 */
use Calendar\Core\View;
use Calendar\Web\Splash;

foreach (Splash::all() as $splash): ?>
<link rel="apple-touch-startup-image" media="<?= View::e($splash['media']) ?>" href="<?= View::e(View::url('splash/' . $splash['file'])) ?>">
<?php endforeach;
