<?php
/**
 * @var array<string,mixed> $c
 * @var list<array<string,mixed>> $loans
 * @var array<string,mixed>|null $open
 * @var array<string,mixed>|null $hold
 * @var list<array<string,mixed>> $history
 * @var list<array{id:int,code:string,description:string}> $shelves
 * @var string $today
 * @var string $barcode inline SVG
 */
use Ulms\Repository\BookRepository;
$id = (int) $c['id'];
$kinds = ['AVAILABLE' => 'ok', 'CHECKED_OUT' => 'warn', 'RESERVED' => 'blue', 'LOST' => 'bad', 'DISCARDED' => 'gray'];
$final = in_array($c['status'], ['LOST', 'DISCARDED'], true);
?>
<p class="crumbs"><a href="/books"><?= e(t('Books')) ?></a> / <a href="/books/<?= (int) $c['book_id'] ?>" dir="auto"><?= e((string) $c['title']) ?></a> / <?= e((string) $c['barcode']) ?></p>
<section class="card cb mb24">
<div class="fx jb g16 wr">
<div><h1 class="mono"><?= e((string) $c['barcode']) ?></h1><div class="sm mut mt8"><a href="/books/<?= (int) $c['book_id'] ?>" dir="auto"><?= e((string) $c['title']) ?></a> · <?= e(t('Accession no.')) ?> <span class="mono"><?= e((string) $c['accession_number']) ?></span></div></div>
<div class="acts"><?= badge(t(BookRepository::STATUSES[$c['status']] ?? (string) $c['status']), $kinds[$c['status']] ?? 'gray') ?>
<?php if (can('copy.print_label') && !$final): ?><a class="btn2" href="/copies/<?= $id ?>/print"><?= e(t('Print label')) ?></a><?php endif; ?>
<?php if (can('copy.manage') && !$final): ?><form class="inl" method="post" action="/copies/<?= $id ?>/withdraw" data-sensitive><?= csrf_field() ?><button class="btn2 btn-danger" type="submit"<?= $c['status'] === 'CHECKED_OUT' ? ' disabled aria-describedby="wd-h"' : '' ?>><?= e(t('Withdraw copy')) ?></button></form><?php endif; ?></div>
</div>
<?php if ($c['status'] === 'CHECKED_OUT' && can('copy.manage')): ?><p class="hint mt8" id="wd-h"><?= e(t('A copy that is on loan can be withdrawn after it is returned.')) ?></p><?php endif; ?>
</section>
<?php if ($c['status'] === 'CHECKED_OUT' && $open !== null): ?>
<div class="al al-warn mb16"><b><?= e(t('On loan to')) ?> <span dir="auto"><?= e((string) $open['full_name']) ?></span></b> <?= e((string) $open['member_number']) ?> · <?= e(t('Due')) ?> <?= e((string) $open['due_date']) ?><?php if (can('member.view')): ?> <a class="lnk" href="/members/<?= (int) $open['member_id'] ?>"><?= e(t('Open profile')) ?></a><?php endif; ?></div>
<?php elseif ($c['status'] === 'RESERVED' && $hold !== null): ?>
<div class="al al-info mb16"><b><?= e(t('On the hold shelf for')) ?> <span dir="auto"><?= e((string) $hold['full_name']) ?></span></b> <?= e((string) $hold['member_number']) ?> · <?= e(t('until')) ?> <?= e((string) $hold['hold_until']) ?></div>
<?php elseif ($c['status'] === 'LOST'): ?>
<div class="al al-bad mb16"><?= e(t('This copy was declared lost. It is no longer in circulation.')) ?></div>
<?php elseif ($c['status'] === 'DISCARDED'): ?>
<div class="al al-info mb16"><?= e(t('This copy was withdrawn from circulation. Its history stays here.')) ?></div>
<?php endif; ?>
<div class="two">
<div class="cm stack">
<section class="card">
<div class="ch"><h2><?= e(t('Loan history')) ?></h2></div>
<?php if ($loans === []): ?><div class="empty"><b><?= e(t('Never borrowed')) ?></b><?= e(t('Loans of this copy appear here.')) ?></div>
<?php else: ?>
<div class="tw">
<table class="t" role="table">
<thead role="rowgroup"><tr role="row"><th scope="col" role="columnheader"><?= e(t('Member')) ?></th><th scope="col" role="columnheader"><?= e(t('Checked out')) ?></th><th scope="col" role="columnheader"><?= e(t('Due')) ?></th><th scope="col" role="columnheader"><?= e(t('Returned')) ?></th></tr></thead>
<tbody role="rowgroup">
<?php foreach ($loans as $l): ?>
<tr role="row">
<td data-label="<?= e(t('Member')) ?>" role="cell"><?php if (can('member.view')): ?><a href="/members/<?= (int) $l['member_id'] ?>" dir="auto"><?= e((string) $l['full_name']) ?></a><?php else: ?><span dir="auto"><?= e((string) $l['full_name']) ?></span><?php endif; ?><div class="sm mut"><?= e((string) $l['member_number']) ?></div></td>
<td data-label="<?= e(t('Checked out')) ?>" role="cell"><?= e(fmt_date((string) $l['checked_out_at'])) ?></td>
<td data-label="<?= e(t('Due')) ?>" role="cell"><?= e((string) $l['due_date']) ?></td>
<td data-label="<?= e(t('Returned')) ?>" role="cell"><?= $l['returned_at'] === null ? ($l['status'] === 'OPEN' ? badge(t('On loan'), 'warn') : '—') : e(fmt_date((string) $l['returned_at'])) ?></td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div>
<?php endif; ?>
</section>
<section class="card">
<div class="ch"><h2><?= e(t('History')) ?></h2></div>
<?php if ($history === []): ?><div class="empty"><b><?= e(t('Nothing recorded yet')) ?></b></div>
<?php else: ?>
<ul class="tl tl-pad">
<?php foreach ($history as $h): ?><li><time><?= e(fmt_date((string) $h['occurred_at'])) ?></time><span><?= e((string) $h['summary']) ?><?php if ($h['actor_name']): ?> <span class="mut">· <span dir="auto"><?= e((string) $h['actor_name']) ?></span></span><?php endif; ?></span></li>
<?php endforeach; ?>
</ul>
<?php endif; ?>
</section>
</div>
<div class="cs stack">
<section class="card cb">
<h2 class="rs-t"><?= e(t('Copy details')) ?></h2>
<?php if (can('copy.manage') && !$final): ?>
<form class="frm mt16" method="post" action="/copies/<?= $id ?>/edit" novalidate>
<?= csrf_field() ?>
<div class="f"><label class="lb" for="sh"><?= e(t('Shelf')) ?></label><select class="in" id="sh" name="shelf_id"<?= aria_err('shelf_id') ?>>
<?php $cur = old('shelf_id', (string) $c['shelf_id']); foreach ($shelves as $s): ?><option value="<?= (int) $s['id'] ?>"<?= selected($cur === (string) $s['id']) ?>><?= e((string) $s['code'] . ' · ' . (string) $s['description']) ?></option>
<?php endforeach; ?></select><?= field_error_html('shelf_id') ?></div>
<div class="f gap14"><label class="lb" for="cn"><?= e(t('Condition')) ?></label><select class="in" id="cn" name="condition"<?= aria_err('condition') ?>>
<?php $cc = old('condition', (string) $c['condition']); foreach (BookRepository::CONDITIONS as $k => $label): ?><option value="<?= $k ?>"<?= selected($cc === $k) ?>><?= e(t($label)) ?></option>
<?php endforeach; ?></select><?= field_error_html('condition') ?></div>
<button class="btn2 btn-wide gap14" type="submit"><?= e(t('Save changes')) ?></button>
</form>
<?php else: ?>
<dl class="dl mt16"><dt><?= e(t('Shelf')) ?></dt><dd><?= e((string) $c['shelf_code'] . ' · ' . (string) $c['shelf_desc']) ?></dd><dt><?= e(t('Condition')) ?></dt><dd><?= e(t(BookRepository::CONDITIONS[$c['condition']] ?? (string) $c['condition'])) ?></dd></dl>
<?php endif; ?>
<dl class="dl mt16"><dt><?= e(t('Acquired on')) ?></dt><dd><?= e((string) $c['acquired_on']) ?></dd><dt><?= e(t('Added by')) ?></dt><dd dir="auto"><?= e((string) ($c['added_by'] ?? '—')) ?></dd></dl>
</section>
<section class="card cb">
<h2 class="rs-t"><?= e(t('Barcode')) ?></h2>
<div class="bc-prev mt16"><?= $barcode ?></div>
<p class="sm mut mt8 mono"><?= e((string) $c['barcode']) ?></p>
</section>
</div>
</div>
