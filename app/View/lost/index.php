<?php
/**
 * Lost-book cases (LostBooks board).
 * @var array{status:string,q:string} $f
 * @var \Ulms\Core\Paginator $pg
 * @var array{waiting:int,replaced:int,all:int,longest:int,replaced_month:int} $stats
 * @var list<array<string,mixed>> $rows
 * @var string $today
 */
$q = $f['q'] !== '' ? $f['q'] : null;
$seg = ['waiting' => t('Waiting ({n})', ['n' => $stats['waiting']]), 'replaced' => t('Replaced ({n})', ['n' => $stats['replaced']]), 'all' => t('All ({n})', ['n' => $stats['all']])];
?>
<div class="ph"><div><h1><?= e(t('Lost books')) ?></h1><p><?= e(t('Books declared lost and the replacements members still owe. The library takes no money: the member buys the same book and hands it in.')) ?></p></div>
<div class="seg" role="group" aria-label="<?= e(t('Case status')) ?>">
<?php foreach ($seg as $k => $label): ?><a href="<?= e(url('/lost-books', ['status' => $k !== 'waiting' ? $k : null, 'q' => $q])) ?>"<?= $f['status'] === $k ? ' aria-current="true"' : '' ?>><?= e($label) ?></a>
<?php endforeach; ?></div></div>
<div class="tiles mb24">
<div class="card tile"><b><?= (int) $stats['waiting'] ?></b><span><?= e(t('Waiting for replacement')) ?></span></div>
<div class="card tile"><b><?= e(plural((int) $stats['longest'], 'day')) ?></b><span><?= e(t('Longest wait so far')) ?></span></div>
<div class="card tile"><b><?= (int) $stats['replaced_month'] ?></b><span><?= e(t('Replaced this month')) ?></span></div>
</div>
<section class="card">
<form class="bar" method="get" action="/lost-books">
<?php if ($f['status'] !== 'waiting'): ?><input type="hidden" name="status" value="<?= e($f['status']) ?>"><?php endif; ?>
<div class="f"><label class="lb" for="q"><?= e(t('Search')) ?></label><div class="search"><input class="in" id="q" name="q" type="search" maxlength="100" autocomplete="off" placeholder="<?= e(t('Member name, member no., case no. or book')) ?>" value="<?= e($f['q']) ?>"></div></div>
<button class="btn2" type="submit"><?= e(t('Search')) ?></button>
</form>
<div class="tw">
<table class="t" role="table">
<thead role="rowgroup"><tr role="row"><th scope="col" role="columnheader"><?= e(t('Case no.')) ?></th><th scope="col" role="columnheader"><?= e(t('Member')) ?></th><th scope="col" role="columnheader"><?= e(t('Book')) ?></th><th scope="col" role="columnheader"><?= e(t('Declared lost')) ?></th><th scope="col" role="columnheader"><?= e(t('Status')) ?></th><th scope="col" class="tr" role="columnheader"><?= e(t('Days open')) ?></th><th scope="col" class="tr" role="columnheader"><?= e(t('Actions')) ?></th></tr></thead>
<tbody role="rowgroup">
<?php foreach ($rows as $c): $waiting = $c['status'] === 'WAITING';
    $from = app()->clock->kabulDate((string) $c['declared_at']);
    $to = $waiting ? $today : app()->clock->kabulDate((string) $c['replaced_at']);
    $days = max(0, app()->clock->daysBetween($from, $to)); ?>
<tr role="row">
<td class="mono" data-label="<?= e(t('Case no.')) ?>" role="cell"><?= e((string) $c['case_number']) ?></td>
<td data-label="<?= e(t('Member')) ?>" role="cell"><b dir="auto"><?= e((string) $c['full_name']) ?></b><div class="sm mut"><?= e((string) $c['member_number']) ?></div></td>
<td data-label="<?= e(t('Book')) ?>" role="cell"><span dir="auto"><?= e((string) $c['title']) ?></span><div class="sm mut mono"><?= e((string) $c['barcode']) ?></div></td>
<td data-label="<?= e(t('Declared lost')) ?>" role="cell"><?= e($from) ?></td>
<td data-label="<?= e(t('Status')) ?>" role="cell"><?= $waiting ? '<span class="bd warn">' . e(t('Waiting')) . '</span>' : '<span class="bd ok">' . e(t('Replaced')) . '</span>' ?></td>
<td class="tr b" data-label="<?= e(t('Days open')) ?>" role="cell"><?= $days ?></td>
<td class="act" data-label="<?= e(t('Actions')) ?>" role="cell"><a class="lnk" href="/lost-books/<?= (int) $c['id'] ?>"><?= e(t('Open')) ?><span class="sr"> <?= e((string) $c['case_number']) ?></span></a></td>
</tr>
<?php endforeach; ?>
<?php if ($rows === []): ?><tr role="row"><td colspan="7" role="cell"><div class="empty"><b><?= e(t('No cases match')) ?></b><?= e(t('Try another status, or clear the search.')) ?></div></td></tr><?php endif; ?>
</tbody>
</table>
</div>
<?= partial('partials/pager', ['pg' => $pg, 'noun' => 'cases', 'path' => '/lost-books', 'query' => ['status' => $f['status'] !== 'waiting' ? $f['status'] : null, 'q' => $q]]) ?>
</section>
<div class="al al-info mt16"><b><?= e(t('How lost books work.')) ?></b><span><?= e(t('When a loan is declared lost, the member buys the same book (same title, author and edition) and hands it in at the desk. The library takes no money. Until the replacement is received the member cannot borrow or renew. The replacement is registered as a new copy of the book.')) ?></span></div>
