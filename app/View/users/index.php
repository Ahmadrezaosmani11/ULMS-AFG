<?php
/**
 * @var array{q:string,role:string,status:string} $f
 * @var \Ulms\Core\Paginator $pg
 * @var list<array<string,mixed>> $rows
 */
use Ulms\Service\UserService;
?>
<div class="ph"><div><h1><?= e(t('Users')) ?></h1><p><?= e(t('Sign-in accounts for staff and members. Create staff accounts here. Member accounts are created together with the member record, in Members.')) ?></p></div>
<div class="acts"><a class="btn" href="/users/create"><?= e(t('New staff user')) ?></a></div></div>
<section class="card">
<form class="bar" method="get" action="/users">
<div class="f f3"><label class="lb" for="q"><?= e(t('Search')) ?></label><div class="search"><input class="in" id="q" name="q" type="search" maxlength="100" placeholder="<?= e(t('Email or full name')) ?>" value="<?= e($f['q']) ?>"></div></div>
<div class="f"><label class="lb" for="ro"><?= e(t('Role')) ?></label><select class="in" id="ro" name="role"><option value=""><?= e(t('All roles')) ?></option>
<?php foreach (UserService::ROLE_NAMES as $code => $name): ?><option value="<?= e($code) ?>"<?= selected($f['role'] === $code) ?>><?= e(t($name)) ?></option>
<?php endforeach; ?></select></div>
<div class="f"><label class="lb" for="st"><?= e(t('Status')) ?></label><select class="in" id="st" name="status">
<option value=""><?= e(t('All')) ?></option><option value="active"<?= selected($f['status'] === 'active') ?>><?= e(t('Active')) ?></option><option value="inactive"<?= selected($f['status'] === 'inactive') ?>><?= e(t('Inactive')) ?></option></select></div>
<button class="btn2" type="submit"><?= e(t('Apply')) ?></button>
</form>
<div class="tw">
<table class="t" role="table">
<thead role="rowgroup"><tr role="row"><th scope="col" role="columnheader"><?= e(t('Account')) ?></th><th scope="col" role="columnheader"><?= e(t('Roles')) ?></th><th scope="col" role="columnheader"><?= e(t('Status')) ?></th><th scope="col" role="columnheader"><?= e(t('Last sign-in')) ?></th><th scope="col" class="tr" role="columnheader"><?= e(t('Actions')) ?></th></tr></thead>
<tbody role="rowgroup">
<?php foreach ($rows as $u): $codes = $u['role_codes'] === null ? [] : explode(',', (string) $u['role_codes']); ?>
<tr role="row">
<td data-label="<?= e(t('Account')) ?>" role="cell"><b dir="auto"><?= e((string) $u['full_name']) ?></b><div class="sm mut"><?= e((string) $u['email']) ?></div></td>
<td data-label="<?= e(t('Roles')) ?>" role="cell"><?php foreach ($codes as $c): ?><span class="tag"><?= e(t(UserService::ROLE_NAMES[$c] ?? $c)) ?></span> <?php endforeach; ?></td>
<td data-label="<?= e(t('Status')) ?>" role="cell"><?php if (!$u['is_active']): ?><span class="bd gray"><?= e(t('Inactive')) ?></span><?php elseif ($u['must_change_password']): ?><span class="bd blue"><?= e(t('Must change password')) ?></span><?php else: ?><span class="bd ok"><?= e(t('Active')) ?></span><?php endif; ?></td>
<td data-label="<?= e(t('Last sign-in')) ?>" role="cell"><?= $u['last_login_at'] ? e(fmt_dt((string) $u['last_login_at'])) : e(t('Never')) ?></td>
<td class="act" data-label="<?= e(t('Actions')) ?>" role="cell"><a class="lnk" href="/users/<?= (int) $u['id'] ?>"><?= e(t('Open')) ?><span class="sr"> <?= e((string) $u['full_name']) ?></span></a></td>
</tr>
<?php endforeach; ?>
<?php if ($rows === []): ?><tr role="row"><td colspan="5" role="cell" class="empty"><?= e(t('No accounts match these filters.')) ?></td></tr><?php endif; ?>
</tbody>
</table>
</div>
<?= partial('partials/pager', ['pg' => $pg, 'noun' => 'accounts', 'path' => '/users', 'query' => ['q' => $f['q'], 'role' => $f['role'], 'status' => $f['status']]]) ?>
</section>
