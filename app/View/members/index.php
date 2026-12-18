<?php
/**
 * @var array{q:string,status:string,type:string} $f
 * @var \Ulms\Core\Paginator $pg
 * @var list<array<string,mixed>> $rows
 * @var int $max_loans
 * @var string $today
 */
use Ulms\Repository\MemberRepository;
?>
<div class="ph"><div><h1><?= e(t('Members')) ?></h1><p><?= e(t('Search by name, member number, university ID or email. Only the Library Manager and the System Admin can register members.')) ?></p></div>
<?php if (can('member.create')): ?><div class="acts"><a class="btn" href="/members/create"><?= e(t('Register member')) ?></a></div><?php endif; ?></div>
<section class="card">
<form class="bar" method="get" action="/members">
<div class="f f3"><label class="lb" for="q"><?= e(t('Search')) ?></label><div class="search"><input class="in" id="q" name="q" type="search" maxlength="100" autocomplete="off" placeholder="<?= e(t('Name, member no., university ID or email')) ?>" value="<?= e($f['q']) ?>"></div></div>
<div class="f"><label class="lb" for="st"><?= e(t('Status')) ?></label><select class="in" id="st" name="status">
<option value=""><?= e(t('All statuses')) ?></option>
<?php foreach (['active' => 'Active', 'suspended' => 'Suspended', 'expired' => 'Expired'] as $k => $label): ?><option value="<?= $k ?>"<?= selected($f['status'] === $k) ?>><?= e(t($label)) ?></option>
<?php endforeach; ?></select></div>
<div class="f"><label class="lb" for="ty"><?= e(t('Type')) ?></label><select class="in" id="ty" name="type">
<option value=""><?= e(t('All types')) ?></option>
<?php foreach (MemberRepository::TYPES as $k => $label): ?><option value="<?= $k ?>"<?= selected($f['type'] === $k) ?>><?= e(t($label)) ?></option>
<?php endforeach; ?></select></div>
<button class="btn2" type="submit"><?= e(t('Apply')) ?></button>
</form>
<div class="tw">
<table class="t" role="table">
<thead role="rowgroup"><tr role="row"><th scope="col" role="columnheader"><?= e(t('Member')) ?></th><th scope="col" role="columnheader"><?= e(t('Member no.')) ?></th><th scope="col" role="columnheader"><?= e(t('University ID')) ?></th><th scope="col" role="columnheader"><?= e(t('Type')) ?></th><th scope="col" role="columnheader"><?= e(t('Department')) ?></th><th scope="col" role="columnheader"><?= e(t('Status')) ?></th><th scope="col" role="columnheader"><?= e(t('Open loans')) ?></th><th scope="col" class="tr" role="columnheader"><?= e(t('Actions')) ?></th></tr></thead>
<tbody role="rowgroup">
<?php foreach ($rows as $m): ?>
<tr role="row">
<td data-label="<?= e(t('Member')) ?>" role="cell"><b dir="auto"><?= e((string) $m['full_name']) ?></b><div class="sm mut"><?= e((string) $m['email']) ?></div></td>
<td class="mono" data-label="<?= e(t('Member no.')) ?>" role="cell"><?= e((string) $m['member_number']) ?></td>
<td data-label="<?= e(t('University ID')) ?>" role="cell"><?= e((string) $m['university_id']) ?></td>
<td data-label="<?= e(t('Type')) ?>" role="cell"><?= e(t(MemberRepository::TYPES[$m['member_type']] ?? (string) $m['member_type'])) ?></td>
<td data-label="<?= e(t('Department')) ?>" role="cell" dir="auto"><?= e((string) $m['department']) ?></td>
<td data-label="<?= e(t('Status')) ?>" role="cell"><?= partial('members/_badge', ['m' => $m, 'today' => $today]) ?></td>
<td data-label="<?= e(t('Open loans')) ?>" role="cell"><?= (int) $m['open_loans'] ?> / <?= (int) $max_loans ?><?php if ((int) $m['overdue_loans'] > 0): ?> <span class="bd bad"><?= e(t('{n} overdue', ['n' => (int) $m['overdue_loans']])) ?></span><?php endif; ?></td>
<td class="act" data-label="<?= e(t('Actions')) ?>" role="cell"><a class="lnk" href="/members/<?= (int) $m['id'] ?>"><?= e(t('View')) ?><span class="sr"> <?= e((string) $m['full_name']) ?></span></a><?php if (can('member.edit')): ?><a class="lnk" href="/members/<?= (int) $m['id'] ?>/edit"><?= e(t('Edit')) ?><span class="sr"> <?= e((string) $m['full_name']) ?></span></a><?php endif; ?></td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div>
<?php if ($rows === []): ?><div class="empty"><b><?= e(t('No members match your search')) ?></b><?= e(t('Check the spelling, or search by member number or university ID.')) ?></div><?php endif; ?>
<?= partial('partials/pager', ['pg' => $pg, 'noun' => 'members', 'path' => '/members', 'query' => ['q' => $f['q'], 'status' => $f['status'], 'type' => $f['type']]]) ?>
</section>
