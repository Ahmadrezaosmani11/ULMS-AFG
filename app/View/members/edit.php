<?php
/**
 * @var array<string,mixed> $m
 * @var list<string> $departments
 */
use Ulms\Repository\MemberRepository;
$id = (int) $m['id'];
$dept = old('department', (string) $m['department']);
$depts = $departments;
if (!in_array($dept, $depts, true)) {
    $depts[] = $dept; // a department that was removed from the list stays selectable for this member
}
?>
<p class="crumbs"><a href="/members"><?= e(t('Members')) ?></a> / <a href="/members/<?= $id ?>"><?= e((string) $m['full_name']) ?></a> / <?= e(t('Edit')) ?></p>
<div class="ph"><div><h1><?= e(t('Edit member')) ?></h1><p><?= e((string) $m['member_number']) ?>. <?= e(t('Details and sign-in identity are saved separately.')) ?></p></div></div>
<div class="frm stack">
<form class="stack" method="post" action="/members/<?= $id ?>/edit" novalidate>
<?= csrf_field() ?>
<fieldset class="card fs">
<legend><?= e(t('Member details')) ?></legend>
<div class="row mt8">
<div class="f"><label class="lb" for="ui"><?= e(t('University ID')) ?></label><input class="in" id="ui" name="university_id" type="text" maxlength="30" value="<?= e(old('university_id', (string) $m['university_id'])) ?>" required<?= aria_err('university_id') ?>><?= field_error_html('university_id') ?></div>
<div class="f"><label class="lb" for="mtp"><?= e(t('Member type')) ?></label><select class="in" id="mtp" name="member_type"><?php foreach (MemberRepository::TYPES as $k => $label): ?><option value="<?= $k ?>"<?= selected(old('member_type', (string) $m['member_type']) === $k) ?>><?= e(t($label)) ?></option><?php endforeach; ?></select></div>
<div class="f"><label class="lb" for="dp"><?= e(t('Department')) ?></label><select class="in" id="dp" name="department"><?php foreach ($depts as $d): ?><option<?= selected($dept === $d) ?>><?= e($d) ?></option><?php endforeach; ?></select></div>
<div class="f"><label class="lb" for="ph"><?= e(t('Phone')) ?> <i>(<?= e(t('optional')) ?>)</i></label><input class="in" id="ph" name="phone" type="tel" maxlength="20" value="<?= e(old('phone', (string) ($m['phone'] ?? ''))) ?>"<?= aria_err('phone') ?>><?= field_error_html('phone') ?></div>
<div class="f"><label class="lb" for="ex"><?= e(t('Membership valid until')) ?></label><input class="in" id="ex" name="valid_until" type="date" value="<?= e(old('valid_until', (string) $m['valid_until'])) ?>" required<?= aria_err('valid_until') ?>><?= field_error_html('valid_until') ?></div>
</div>
</fieldset>
<div class="acts"><button class="btn" type="submit"><?= e(t('Save details')) ?></button><a class="btn2" href="/members/<?= $id ?>"><?= e(t('Cancel')) ?></a></div>
</form>
<form method="post" action="/members/<?= $id ?>/identity" data-sensitive novalidate id="identity">
<?= csrf_field() ?>
<fieldset class="card fs">
<legend><?= e(t('Sign-in identity')) ?></legend>
<?php if (can('member.edit_identity')): ?>
<div class="al al-warn mt8"><b><?= e(t('Restricted.')) ?></b><span><?= e(t('Only the Library Manager and the System Admin can change the email or the name. The email is also the username. A reason is required and is written to the audit log.')) ?></span></div>
<div class="row mt16">
<div class="f"><label class="lb" for="em"><?= e(t('Email (username)')) ?></label><input class="in" id="em" name="email" type="email" maxlength="254" value="<?= e(old('email', (string) $m['email'])) ?>" required<?= aria_err('email') ?>><?= field_error_html('email') ?></div>
<div class="f"><label class="lb" for="fn"><?= e(t('Full name')) ?></label><input class="in" id="fn" name="full_name" type="text" maxlength="100" value="<?= e(old('full_name', (string) $m['full_name'])) ?>" required<?= aria_err('full_name') ?>><?= field_error_html('full_name') ?></div>
<div class="f2"><label class="lb" for="rs"><?= e(t('Reason for the change')) ?></label><textarea class="in" id="rs" name="reason" minlength="10" maxlength="1000"><?= e(old('reason')) ?></textarea><p class="hint"><?= e(t('At least 10 characters. Example: "Spelling corrected after checking the university ID card." You can also write it on the next step.')) ?></p></div>
</div>
<div class="acts mt16"><button class="btn" type="submit"><?= e(t('Review and save')) ?></button></div>
<?php else: ?>
<dl class="dl mt16"><dt><?= e(t('Email (username)')) ?></dt><dd><?= e((string) $m['email']) ?></dd><dt><?= e(t('Full name')) ?></dt><dd dir="auto"><?= e((string) $m['full_name']) ?></dd></dl>
<p class="hint"><?= e(t('Only the Library Manager and the System Admin can change these.')) ?></p>
<?php endif; ?>
</fieldset>
</form>
</div>
