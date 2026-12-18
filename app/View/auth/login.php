<?php
/** @var string $next */
?>
<h1><?= e(t('Sign in')) ?></h1>
<p class="mut mt8"><?= e(t('Use the email address your library account was created with.')) ?></p>
<?php if (field_err('_') !== ''): ?>
<div class="al al-bad mt16" role="alert"><span><?= e(field_err('_')) ?></span></div>
<?php endif; ?>
<form class="stack mt24" method="post" action="/login" novalidate>
<?= csrf_field() ?>
<input type="hidden" name="next" value="<?= e($next) ?>">
<div><label class="lb" for="em"><?= e(t('Email')) ?></label><input class="in" id="em" name="email" type="email" autocomplete="username" placeholder="name@university.edu" value="<?= e(old('email')) ?>" maxlength="254" required<?= aria_err('email') ?>><?= field_error_html('email') ?></div>
<?= partial('partials/pwfield', ['id' => 'pw', 'name' => 'password', 'label' => 'Password', 'autocomplete' => 'current-password', 'eye_label' => 'Show password']) ?>
<button class="btn" type="submit"><?= e(t('Sign in')) ?></button>
</form>
<p class="hint mt16"><?= e(t('After 5 failed attempts this account and device are locked for 15 minutes.')) ?></p>
<div class="al al-info mt24"><b><?= e(t('Forgot your password?')) ?></b><span><?= e(t('Ask the Library Manager or System Admin to issue a temporary password.')) ?></span></div>
