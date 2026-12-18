<?php
/**
 * Loans list (Loans board).
 * @var array{tab:string,q:string,member:string,due_to:string} $f
 * @var string $due_err
 * @var \Ulms\Core\Paginator $pg
 * @var list<array<string,mixed>> $rows
 * @var array{open:int,overdue:int} $tabs
 * @var string $today
 */
$keep = ['q' => $f['q'] !== '' ? $f['q'] : null, 'member' => $f['member'] !== '' ? $f['member'] : null, 'due_to' => $f['due_to'] !== '' ? $f['due_to'] : null];
$seg = ['open' => t('Open ({n})', ['n' => $tabs['open']]), 'overdue' => t('Overdue ({n})', ['n' => $tabs['overdue']]), 'returned' => t('Returned'), 'lost' => t('Lost')];
$nouns = ['open' => 'open loans', 'overdue' => 'overdue loans', 'returned' => 'returned loans', 'lost' => 'lost loans'];
?>
<?= partial('circulation/_tabs', ['current' => 'loans']) ?>
<div class="ph"><div><h1><?= e(t('Loans')) ?></h1><p><?= e(t('Every book that is out, oldest due date first.')) ?></p></div>
<div class="seg" role="group" aria-label="<?= e(t('Loan status')) ?>">
<?php foreach ($seg as $k => $label): ?><a href="<?= e(url('/loans', $keep + ['tab' => $k !== 'open' ? $k : null])) ?>"<?= $f['tab'] === $k ? ' aria-current="true"' : '' ?>><?= e($label) ?></a>
<?php endforeach; ?></div></div>
<section class="card">
<form class="bar" method="get" action="/loans">
<input type="hidden" name="tab" value="<?= e($f['tab']) ?>">
<?php if ($f['member'] !== ''): ?><input type="hidden" name="member" value="<?= e($f['member']) ?>"><?php endif; ?>
<div class="f"><label class="lb" for="q"><?= e(t('Search')) ?></label><div class="search"><input class="in" id="q" name="q" type="search" maxlength="100" autocomplete="off" placeholder="<?= e(t('Member name, member no. or copy barcode')) ?>" value="<?= e($f['q']) ?>"></div></div>
<div class="f"><label class="lb" for="du"><?= e(t('Due on or before')) ?></label><input class="in" id="du" name="due_to" type="date" value="<?= e($f['due_to']) ?>"<?= $due_err !== '' ? ' aria-describedby="du-err"' : '' ?>><?php if ($due_err !== ''): ?><p class="err" id="du-err" role="alert"><?= e($due_err) ?></p><?php endif; ?></div>
<button class="btn2" type="submit"><?= e(t('Apply')) ?></button>
</form>
<?php if ($f['member'] !== ''): ?><p class="sm mut ln-filter"><?= e(t('Showing loans of {no}.', ['no' => $f['member']])) ?> <a class="lnk" href="<?= e(url('/loans', ['tab' => $f['tab'] !== 'open' ? $f['tab'] : null])) ?>"><?= e(t('Show all')) ?></a></p><?php endif; ?>
<div class="tw">
<table class="t" role="table">
<thead role="rowgroup"><tr role="row"><th scope="col" role="columnheader"><?= e(t('Member')) ?></th><th scope="col" role="columnheader"><?= e(t('Book')) ?></th><th scope="col" role="columnheader"><?= e(t('Checked out')) ?></th><th scope="col" class="asc" role="columnheader"><?= e(t($f['tab'] === 'returned' ? 'Returned' : 'Due')) ?></th><th scope="col" role="columnheader"><?= e(t('Status')) ?></th><th scope="col" class="tr" role="columnheader"><?= e(t('Actions')) ?></th></tr></thead>
<tbody role="rowgroup">
<?php foreach ($rows as $l): $open = $l['status'] === 'OPEN'; ?>
<tr role="row">
<td data-label="<?= e(t('Member')) ?>" role="cell"><?php if (can('member.view')): ?><a class="lnk" dir="auto" href="/members/<?= (int) $l['member_id'] ?>"><b><?= e((string) $l['full_name']) ?></b></a><?php else: ?><b dir="auto"><?= e((string) $l['full_name']) ?></b><?php endif; ?><div class="sm mut"><?= e((string) $l['member_number']) ?></div></td>
<td data-label="<?= e(t('Book')) ?>" role="cell"><span dir="auto"><?= e((string) $l['title']) ?></span><div class="sm mut mono"><?= e((string) $l['barcode']) ?></div></td>
<td data-label="<?= e(t('Checked out')) ?>" role="cell"><?= e(fmt_date((string) $l['checked_out_at'])) ?></td>
<td data-label="<?= e(t($f['tab'] === 'returned' ? 'Returned' : 'Due')) ?>" role="cell"><?= e($f['tab'] === 'returned' ? fmt_date((string) $l['returned_at']) : (string) $l['due_date']) ?></td>
<td data-label="<?= e(t('Status')) ?>" role="cell"><?php
    if ($open) { echo partial('members/_loan_badge', ['due' => (string) $l['due_date'], 'today' => $today]); }
    elseif ($l['status'] === 'RETURNED') { echo '<span class="bd ok">', e(t('Returned')), '</span>'; }
    else { echo '<span class="bd bad">', e(t('Lost')), '</span>'; }
?><?php if ((int) $l['renewal_count'] > 0): ?><div class="sm mut"><?= e(t('Renewed {n}', ['n' => plural((int) $l['renewal_count'], 'time')])) ?></div><?php endif; ?></td>
<td class="act" data-label="<?= e(t('Actions')) ?>" role="cell">
<?php if ($open): ?>
<?php if (can('circulation.return')): ?><a class="lnk" href="<?= e(url('/circulation/return', ['code' => (string) $l['barcode']])) ?>"><?= e(t('Return')) ?><span class="sr"> <?= e((string) $l['title']) ?></span></a><?php endif; ?>
<?php if (can('circulation.renew')): ?><form class="inline" method="post" action="/loans/<?= (int) $l['id'] ?>/renew"><?= csrf_field() ?><button class="lnk" type="submit"><?= e(t('Renew')) ?><span class="sr"> <?= e((string) $l['title']) ?></span></button></form><?php endif; ?>
<?php if (can('loan.declare_lost')): ?><form class="inline" method="post" action="/loans/<?= (int) $l['id'] ?>/lost" data-sensitive><?= csrf_field() ?><button class="lnk" type="submit"><?= e(t('Declare lost')) ?><span class="sr"> <?= e((string) $l['title']) ?></span></button></form><?php endif; ?>
<?php endif; ?>
</td>
</tr>
<?php endforeach; ?>
<?php if ($rows === []): ?><tr role="row"><td colspan="6" role="cell"><div class="empty"><b><?= e(t('No loans match')) ?></b><?= e(t('Try another status, or clear the filters.')) ?></div></td></tr><?php endif; ?>
</tbody>
</table>
</div>
<?= partial('partials/pager', ['pg' => $pg, 'noun' => $nouns[$f['tab']], 'path' => '/loans', 'query' => $keep + ['tab' => $f['tab'] !== 'open' ? $f['tab'] : null]]) ?>
</section>
<p class="hint mt16"><?= e(t('Overdue members cannot borrow or renew until the book is returned.')) ?></p>
