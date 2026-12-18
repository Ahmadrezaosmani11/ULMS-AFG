<?php
/** @var bool $forced */
$forced = !empty($forced);
?>
<div class="ph"><div><h1><?= e(t('Change password')) ?></h1><p><?= e($forced
    ? t('You are using a temporary password. Choose a password only you know before you continue.')
    : t('Choose a password only you know. Library staff will never ask you for it.')) ?></p></div></div>
<div class="two">
<div class="cm">
<form class="card fs" method="post" action="/password/change" novalidate data-pw-form>
<?= csrf_field() ?>
<div class="stack gap18">
<?= partial('partials/pwfield', ['id' => 'cp', 'name' => 'current_password', 'label' => 'Current password', 'autocomplete' => 'current-password', 'eye_label' => 'Show current password']) ?>
<?= partial('partials/pwfield', ['id' => 'np', 'name' => 'new_password', 'label' => 'New password', 'autocomplete' => 'new-password', 'eye_label' => 'Show new password']) ?>
<?= partial('partials/pwfield', ['id' => 'cf', 'name' => 'confirm_password', 'label' => 'Confirm new password', 'autocomplete' => 'new-password', 'eye_label' => 'Show the confirmation']) ?>
</div>
<ul class="mt16 rules" aria-live="polite">
<li class="rule" data-rule="len"><?= e(t('At least 8 characters')) ?></li>
<li class="rule" data-rule="diff"><?= e(t('Different from your current password')) ?></li>
<li class="rule" data-rule="match"><?= e(t('Matches the confirmation')) ?></li>
</ul>
<div class="acts mt24"><button class="btn" type="submit"><?= e(t('Change password')) ?></button><?php if (!$forced): ?><a class="btn2" href="<?= e(app()->actor->homePath()) ?>"><?= e(t('Cancel')) ?></a><?php endif; ?></div>
</form>
</div>
<aside class="cs card cb">
<h2><?= e(t('Tips')) ?></h2>
<ul class="sm mut mt8 tips">
<li><?= e(t('Use a phrase of three or four words that you can remember.')) ?></li>
<li><?= e(t('Do not reuse a password from another website.')) ?></li>
<li><?= e(t('If you forget it, ask at the library desk. Staff will give you a temporary password.')) ?></li>
</ul>
</aside>
</div>
