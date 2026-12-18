<?php
/** @var list<string> $selected_roles */
use Ulms\Service\UserService;
?>
<p class="crumbs"><a href="/users"><?= e(t('Users')) ?></a> / <?= e(t('New staff user')) ?></p>
<div class="ph"><div><h1><?= e(t('New staff user')) ?></h1><p><?= e(t('For librarians, assistants, managers and administrators. To give a student or lecturer an account, register them as a member instead.')) ?></p></div></div>
<form class="frm stack" method="post" action="/users/create" novalidate>
<?= csrf_field() ?>
<fieldset class="card fs">
<legend><?= e(t('Account')) ?></legend>
<div class="row mt8">
<div class="f"><label class="lb" for="em"><?= e(t('Email (this is the username)')) ?></label><input class="in" id="em" name="email" type="email" maxlength="254" autocomplete="off" placeholder="name@university.edu" value="<?= e(old('email')) ?>" required<?= aria_err('email', 'em-h') ?>><?= field_error_html('email') ?><p class="hint" id="em-h"><?= e(t('Only the System Admin can change it later.')) ?></p></div>
<div class="f"><label class="lb" for="fn"><?= e(t('Full name')) ?></label><input class="in" id="fn" name="full_name" type="text" maxlength="100" value="<?= e(old('full_name')) ?>" required<?= aria_err('full_name') ?>><?= field_error_html('full_name') ?></div>
</div>
</fieldset>
<fieldset class="card fs">
<legend><?= e(t('Roles')) ?></legend>
<p class="hint"><?= e(t('Choose at least one. Only the System Admin can assign roles.')) ?></p>
<?php if (field_err('roles') !== ''): ?><p class="err" id="err-roles" role="alert"><?= e(field_err('roles')) ?></p><?php endif; ?>
<div class="row mt8 gap10">
<?php foreach (UserService::STAFF_ROLES as $code): ?>
<label class="ck ck-full"><input type="checkbox" name="roles[]" value="<?= e($code) ?>"<?= checked(in_array($code, $selected_roles, true)) ?>><span><b><?= e(t(UserService::ROLE_NAMES[$code])) ?></b><span class="hint hint-in"><?= e(t(UserService::ROLE_HINTS[$code])) ?></span></span></label>
<?php endforeach; ?>
</div>
</fieldset>
<div class="al al-info"><b><?= e(t('Temporary password.')) ?></b><span><?= e(t('An 8-character password is generated and shown once after saving. The user must change it at first sign-in.')) ?></span></div>
<div class="acts"><button class="btn" type="submit"><?= e(t('Create user')) ?></button><a class="btn2" href="/users"><?= e(t('Cancel')) ?></a></div>
</form>
