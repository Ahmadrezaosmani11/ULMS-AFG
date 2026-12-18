<?php
/** @var list<string> $departments */
use Ulms\Repository\MemberRepository;
?>
<p class="crumbs"><a href="/members"><?= e(t('Members')) ?></a> / <?= e(t('Register')) ?></p>
<div class="ph"><div><h1><?= e(t('Register member')) ?></h1><p><?= e(t('One form creates the member record, the library card and the sign-in account together. Everything is saved in one step, or nothing is saved.')) ?></p></div></div>
<form class="two" method="post" action="/members/create" novalidate>
<?= csrf_field() ?>
<div class="cm stack">
<fieldset class="card fs">
<legend><?= e(t('Member details')) ?></legend>
<div class="row mt8">
<div class="f"><label class="lb" for="fn"><?= e(t('Full name')) ?></label><input class="in" id="fn" name="full_name" type="text" maxlength="100" autocomplete="off" value="<?= e(old('full_name')) ?>" required<?= aria_err('full_name') ?>><?= field_error_html('full_name') ?></div>
<div class="f"><label class="lb" for="ui"><?= e(t('University ID')) ?></label><input class="in" id="ui" name="university_id" type="text" maxlength="30" autocomplete="off" value="<?= e(old('university_id')) ?>" required<?= aria_err('university_id', 'ui-h') ?>><?= field_error_html('university_id') ?><p class="hint" id="ui-h"><?= e(t('Must be unique, for example 2023-CS-0412.')) ?></p></div>
<div class="f"><label class="lb" for="mtp"><?= e(t('Member type')) ?></label><select class="in" id="mtp" name="member_type"><?php foreach (MemberRepository::TYPES as $k => $label): ?><option value="<?= $k ?>"<?= selected(old('member_type') === $k) ?>><?= e(t($label)) ?></option><?php endforeach; ?></select><?= field_error_html('member_type') ?></div>
<div class="f"><label class="lb" for="dp"><?= e(t('Department')) ?></label><select class="in" id="dp" name="department"><?php foreach ($departments as $d): ?><option<?= selected(old('department') === $d) ?>><?= e($d) ?></option><?php endforeach; ?></select><?= field_error_html('department') ?></div>
<div class="f"><label class="lb" for="ph"><?= e(t('Phone')) ?> <i>(<?= e(t('optional')) ?>)</i></label><input class="in" id="ph" name="phone" type="tel" inputmode="tel" maxlength="20" value="<?= e(old('phone')) ?>"<?= aria_err('phone') ?>><?= field_error_html('phone') ?></div>
<div class="f"><label class="lb" for="ex"><?= e(t('Membership valid until')) ?></label><input class="in" id="ex" name="valid_until" type="date" value="<?= e(old('valid_until')) ?>" required<?= aria_err('valid_until', 'ex-h') ?>><?= field_error_html('valid_until') ?><p class="hint" id="ex-h"><?= e(t('After this date the member cannot borrow.')) ?></p></div>
</div>
</fieldset>
<fieldset class="card fs">
<legend><?= e(t('Sign-in account')) ?></legend>
<div class="row mt8">
<div class="f"><label class="lb" for="em"><?= e(t('Email (this is the username)')) ?></label><input class="in" id="em" name="email" type="email" maxlength="254" autocomplete="off" placeholder="name@university.edu" value="<?= e(old('email')) ?>" required<?= aria_err('email', 'em-h') ?>><?= field_error_html('email') ?><p class="hint" id="em-h"><?= e(t('Only the Library Manager and the System Admin can change it later.')) ?></p></div>
<div class="f"><label class="lb" for="an"><?= e(t('Account full name')) ?></label><input class="in" id="an" name="account_full_name" type="text" maxlength="100" value="<?= e(old('account_full_name')) ?>" required<?= aria_err('account_full_name', 'an-h') ?>><?= field_error_html('account_full_name') ?><p class="hint" id="an-h"><?= e(t('Shown in the top bar after sign-in. Usually the same as the member name.')) ?></p></div>
<div class="f"><label class="lb" for="ro"><?= e(t('Role')) ?></label><input class="in" id="ro" type="text" value="<?= e(t('Member')) ?>" readonly><p class="hint"><?= e(t('Staff accounts are created in Users, not here.')) ?></p></div>
</div>
<div class="al al-info mt16"><b><?= e(t('Temporary password.')) ?></b><span><?= e(t('The system generates an 8-character password and shows it once after saving. The member sets a new one (at least 8 characters) at first sign-in.')) ?></span></div>
</fieldset>
<div class="acts"><button class="btn" type="submit"><?= e(t('Register member')) ?></button><a class="btn2" href="/members"><?= e(t('Cancel')) ?></a></div>
</div>
<aside class="cs card cb">
<h2><?= e(t('When you save')) ?></h2>
<ol class="steps mt16">
<li><?= e(t('A member number and a library card number are generated.')) ?></li>
<li><?= e(t('The member and the sign-in account are created together.')) ?></li>
<li><?= e(t('The temporary password is shown once, with a print slip.')) ?></li>
<li><?= e(t('You can print the library card from the member profile.')) ?></li>
</ol>
</aside>
</form>
