<?php
/**
 * @var array<string,mixed> $u
 * @var list<string> $roles current role codes
 * @var list<string> $selected_roles
 * @var bool $is_member
 * @var bool $is_self
 * @var list<array<string,mixed>> $activity
 */
use Ulms\Service\UserService;
$active = (bool) $u['is_active'];
$id = (int) $u['id'];
?>
<p class="crumbs"><a href="/users"><?= e(t('Users')) ?></a> / <span dir="auto"><?= e((string) $u['full_name']) ?></span></p>
<div class="ph"><div><div class="fx ac g12 wr"><h1 dir="auto"><?= e((string) $u['full_name']) ?></h1><?php if ($active): ?><span class="bd ok"><?= e(t('Active')) ?></span><?php else: ?><span class="bd gray"><?= e(t('Inactive')) ?></span><?php endif; ?></div><p><?= e((string) $u['email']) ?></p></div></div>
<div class="two">
<div class="cm stack">
<section class="card cb">
<h2><?= e(t('Account')) ?></h2>
<dl class="dl mt16">
<dt><?= e(t('Email (username)')) ?></dt><dd><?= e((string) $u['email']) ?></dd>
<dt><?= e(t('Full name')) ?></dt><dd dir="auto"><?= e((string) $u['full_name']) ?></dd>
<dt><?= e(t('Status')) ?></dt><dd><?php if ($active): ?><span class="bd ok"><?= e(t('Active')) ?></span><?php else: ?><span class="bd gray"><?= e(t('Inactive')) ?></span><?php endif; ?><?php if ($u['must_change_password']): ?> <span class="bd blue"><?= e(t('Must change password')) ?></span><?php endif; ?></dd>
<dt><?= e(t('Created')) ?></dt><dd><?= e(fmt_date((string) $u['created_at'])) ?><?= $u['created_by_name'] ? ' ' . e(t('by')) . ' ' . e((string) $u['created_by_name']) : '' ?></dd>
<dt><?= e(t('Last sign-in')) ?></dt><dd><?= $u['last_login_at'] ? e(fmt_dt((string) $u['last_login_at'])) : e(t('Never')) ?></dd>
<dt><?= e(t('Password')) ?></dt><dd><?php if ($u['must_change_password']): ?><?= e(t('Temporary password, not changed yet')) ?><?php elseif ($u['password_changed_at']): ?><?= e(t('Changed by the user on')) ?> <?= e(fmt_date((string) $u['password_changed_at'])) ?><?php else: ?>—<?php endif; ?> <span class="sm mut">(<?= e(t('passwords are never shown')) ?>)</span></dd>
</dl>
</section>
<?php if ($is_member): ?>
<section class="card cb">
<h2><?= e(t('Member account')) ?></h2>
<p class="sm mut mt8"><?= e(t('This account belongs to a member. Its details, status and password are managed from the member record.')) ?></p>
<?php if (!empty($u['member_id']) && can('member.view')): ?><div class="mt16"><a class="btn2" href="/members/<?= (int) $u['member_id'] ?>"><?= e(t('Open member record')) ?></a></div><?php endif; ?>
</section>
<?php else: ?>
<section class="card cb">
<h2><?= e(t('Roles')) ?></h2>
<p class="sm mut mt8"><?= e(t('Only the System Admin can change roles. A person can hold more than one.')) ?></p>
<?php if (can('role.assign')): ?>
<form method="post" action="/users/<?= $id ?>/roles" data-sensitive novalidate>
<?= csrf_field() ?>
<?php if (field_err('roles') !== ''): ?><p class="err mt8" id="err-roles" role="alert"><?= e(field_err('roles')) ?></p><?php endif; ?>
<div class="stack mt16 gap10">
<?php foreach (UserService::STAFF_ROLES as $code): $on = in_array($code, $selected_roles, true); ?>
<label class="role<?= $on ? ' on' : '' ?>"><input type="checkbox" name="roles[]" value="<?= e($code) ?>"<?= checked($on) ?>><div><b><?= e(t(UserService::ROLE_NAMES[$code])) ?></b><span><?= e(t(UserService::ROLE_HINTS[$code])) ?></span></div></label>
<?php endforeach; ?>
</div>
<div class="acts mt16"><button class="btn" type="submit"><?= e(t('Review role changes')) ?></button></div>
<p class="hint"><?= e(t('Changing roles needs a reason. You will be asked on the next step.')) ?></p>
</form>
<?php else: ?>
<div class="mt16"><?php foreach ($roles as $c): ?><span class="tag"><?= e(t(UserService::ROLE_NAMES[$c] ?? $c)) ?></span> <?php endforeach; ?></div>
<?php endif; ?>
</section>
<?php endif; ?>
<section class="card">
<div class="ch"><h2><?= e(t('Recent activity')) ?></h2><?php if (can('audit.view')): ?><a class="lnk sm" href="/audit"><?= e(t('Audit log')) ?></a><?php endif; ?></div>
<ul class="tl tl-pad">
<?php foreach ($activity as $a): ?><li><time><?= e(fmt_dt((string) $a['occurred_at'])) ?></time><span dir="auto"><?= e((string) $a['summary']) ?></span></li>
<?php endforeach; ?>
<?php if ($activity === []): ?><li><span class="mut"><?= e(t('No activity yet.')) ?></span></li><?php endif; ?>
</ul>
</section>
</div>
<?php if (!$is_member): ?>
<aside class="cs stack">
<?php if (can('user.edit_identity')): ?>
<section class="card cb">
<h2><?= e(t('Email and name')) ?></h2>
<p class="sm mut mt8"><?= e(t('Restricted. Both are changed together with a reason, and the change is written to the audit log. Changing the email also changes the username.')) ?></p>
<form class="stack mt16 gap14" method="post" action="/users/<?= $id ?>/identity" data-sensitive novalidate>
<?= csrf_field() ?>
<div><label class="lb" for="em"><?= e(t('Email (username)')) ?></label><input class="in" id="em" name="email" type="email" maxlength="254" value="<?= e(old('email', (string) $u['email'])) ?>" required<?= aria_err('email') ?>><?= field_error_html('email') ?></div>
<div><label class="lb" for="fn"><?= e(t('Full name')) ?></label><input class="in" id="fn" name="full_name" type="text" maxlength="100" value="<?= e(old('full_name', (string) $u['full_name'])) ?>" required<?= aria_err('full_name') ?>><?= field_error_html('full_name') ?></div>
<div><label class="lb" for="rs"><?= e(t('Reason for the change')) ?></label><textarea class="in" id="rs" name="reason" minlength="10" maxlength="1000"><?= e(old('reason')) ?></textarea><p class="hint"><?= e(t('At least 10 characters. You can also write it on the next step.')) ?></p></div>
<div><button class="btn" type="submit"><?= e(t('Review and save')) ?></button></div>
</form>
</section>
<?php endif; ?>
<?php if (can('user.reset_password')): ?>
<section class="card cb">
<h2><?= e(t('Password')) ?></h2>
<p class="sm mut mt8"><?= e(t('Create a new temporary password of 8 characters. It is shown once, and the person must choose their own at the next sign-in.')) ?></p>
<form class="mt16" method="post" action="/users/<?= $id ?>/reset-password" data-sensitive><?= csrf_field() ?><button class="btn2" type="submit"><?= e(t('Reset password')) ?></button></form>
</section>
<?php endif; ?>
<?php if (can('user.manage')): ?>
<section class="card cb">
<?php if ($active): ?>
<h2><?= e(t('Deactivate account')) ?></h2>
<p class="sm mut mt8"><?= e(t('A deactivated person cannot sign in. Their history stays in the system and you can reactivate the account at any time.')) ?></p>
<?php if ($is_self): ?><p class="hint mt16"><?= e(t('You cannot deactivate your own account.')) ?></p>
<?php else: ?><form class="mt16" method="post" action="/users/<?= $id ?>/deactivate" data-sensitive><?= csrf_field() ?><button class="btn-d" type="submit"><?= e(t('Deactivate account')) ?></button></form><?php endif; ?>
<?php else: ?>
<h2><?= e(t('Reactivate account')) ?></h2>
<p class="sm mut mt8"><?= e(t('This person cannot sign in. Reactivating the account lets them sign in again.')) ?></p>
<form class="mt16" method="post" action="/users/<?= $id ?>/reactivate" data-sensitive><?= csrf_field() ?><button class="btn" type="submit"><?= e(t('Reactivate account')) ?></button></form>
<?php endif; ?>
</section>
<?php endif; ?>
</aside>
<?php endif; ?>
</div>
