<?php
/**
 * Staff dashboard (Dashboard board).
 * @var string $today
 * @var string $weekday
 * @var string $tomorrow
 * @var array{checked_out:int,returned:int,due_today:int,overdue:int,ready:int,lost_waiting:int} $tiles
 * @var list<array<string,mixed>> $overdue
 * @var list<array<string,mixed>> $hold
 * @var list<array{time:string,who:string,text:string}> $recent
 */
$actions = [];
if (can('circulation.checkout')) { $actions[] = ['/circulation/checkout', 'Check out', 'Scan a card, then the books']; }
if (can('circulation.return')) { $actions[] = ['/circulation/return', 'Return', 'Scan the book barcode']; }
if (can('member.create')) { $actions[] = ['/members/create', 'Register member', 'Member and account in one form']; }
if (can('reservation.create_any')) { $actions[] = ['/reservations/create', 'New reservation', "Scan the member's card"]; }
if (can('book.manage')) { $actions[] = ['/books/create', 'Add book', 'Then add its copies']; }
$tile = static function (string $n, string $label, ?string $href, bool $warn = false): string {
    $body = '<b' . ($warn ? ' class="warn-n"' : '') . '>' . e($n) . '</b><span>' . e(t($label)) . '</span>';
    return $href !== null ? '<a class="card tile" href="' . e($href) . '">' . $body . '</a>' : '<div class="card tile">' . $body . '</div>';
};
?>
<div class="ph"><div><h1><?= e(t('Dashboard')) ?></h1><p><?= e(t('Today at the library · {day} {date}', ['day' => t($weekday), 'date' => $today])) ?></p></div></div>
<?php if ($actions !== []): ?>
<div class="qa-grid mb24">
<?php foreach ($actions as [$href, $label, $hint]): ?><a class="card qa" href="<?= e($href) ?>"><b><?= e(t($label)) ?></b><span><?= e(t($hint)) ?></span></a>
<?php endforeach; ?>
</div>
<?php endif; ?>
<div class="tiles mb24">
<?= $tile((string) $tiles['checked_out'], 'Checked out today', null) ?>
<?= $tile((string) $tiles['returned'], 'Returned today', null) ?>
<?= $tile((string) $tiles['due_today'], 'Due today', can('loan.view') ? '/loans?due_to=' . $today : null) ?>
<?= $tile((string) $tiles['overdue'], 'Overdue loans', can('loan.view') ? '/loans?tab=overdue' : null, $tiles['overdue'] > 0) ?>
<?= $tile((string) $tiles['ready'], 'Ready for pickup', can('reservation.view') ? '/reservations' : null) ?>
<?= $tile((string) $tiles['lost_waiting'], 'Lost books waiting for replacement', can('lost.view') ? '/lost-books' : null) ?>
</div>
<div class="two">
<div class="cm">
<section class="card">
<div class="ch"><h2><?= e(t('Overdue loans')) ?></h2><?php if (can('loan.view') && $tiles['overdue'] > 0): ?><a class="lnk sm" href="/loans?tab=overdue"><?= e(t('View all {n}', ['n' => $tiles['overdue']])) ?></a><?php endif; ?></div>
<div class="tw">
<table class="t" role="table">
<thead role="rowgroup"><tr role="row"><th scope="col" role="columnheader"><?= e(t('Member')) ?></th><th scope="col" role="columnheader"><?= e(t('Book')) ?></th><th scope="col" role="columnheader"><?= e(t('Due')) ?></th><th scope="col" role="columnheader"><?= e(t('Overdue')) ?></th><th scope="col" class="tr" role="columnheader"><?= e(t('Actions')) ?></th></tr></thead>
<tbody role="rowgroup">
<?php foreach ($overdue as $l): $days = max(1, app()->clock->daysBetween((string) $l['due_date'], $today)); ?>
<tr role="row">
<td data-label="<?= e(t('Member')) ?>" role="cell"><b dir="auto"><?= e((string) $l['full_name']) ?></b><div class="sm mut"><?= e((string) $l['member_number']) ?></div></td>
<td data-label="<?= e(t('Book')) ?>" role="cell"><span dir="auto"><?= e((string) $l['title']) ?></span><div class="sm mut mono"><?= e((string) $l['barcode']) ?></div></td>
<td data-label="<?= e(t('Due')) ?>" role="cell"><?= e((string) $l['due_date']) ?></td>
<td data-label="<?= e(t('Overdue')) ?>" role="cell"><span class="bd <?= $days >= 3 ? 'bad' : 'warn' ?>"><?= e(plural($days, 'day')) ?></span></td>
<td class="act" data-label="<?= e(t('Actions')) ?>" role="cell"><?php if (can('member.view')): ?><a class="lnk" href="/members/<?= (int) $l['member_id'] ?>"><?= e(t('Open member')) ?><span class="sr"> <?= e((string) $l['full_name']) ?></span></a><?php endif; ?></td>
</tr>
<?php endforeach; ?>
<?php if ($overdue === []): ?><tr role="row"><td colspan="5" role="cell"><div class="empty"><b><?= e(t('No overdue loans')) ?></b><?= e(t('Every book that is out is still within its due date.')) ?></div></td></tr><?php endif; ?>
</tbody>
</table>
</div>
<p class="hint dash-hint"><?= e(t('A member with an overdue book cannot borrow or renew until it is returned.')) ?></p>
</section>
</div>
<aside class="cs stack">
<section class="card">
<div class="ch"><h2><?= e(t('Hold shelf')) ?></h2><?php if (can('reservation.view')): ?><a class="lnk sm" href="/reservations"><?= e(t('Open')) ?></a><?php endif; ?></div>
<?php if ($hold === []): ?><div class="empty"><b><?= e(t('The hold shelf is empty')) ?></b><?= e(t('Books waiting for a member appear here.')) ?></div>
<?php else: ?>
<ul class="tl dash-list">
<?php foreach ($hold as $h): ?><li><div><b dir="auto"><?= e((string) $h['full_name']) ?></b><div class="sm mut" dir="auto"><?= e((string) $h['title']) ?></div></div><span class="bd <?= (string) $h['hold_until'] <= $tomorrow ? 'warn' : 'blue' ?>"><?= e(t('Until {date}', ['date' => (string) $h['hold_until']])) ?></span></li>
<?php endforeach; ?>
</ul>
<?php endif; ?>
</section>
<section class="card">
<div class="ch"><h2><?= e(t('Recent activity')) ?></h2><?php if (can('audit.view')): ?><a class="lnk sm" href="/audit"><?= e(t('Audit log')) ?></a><?php endif; ?></div>
<?php if ($recent === []): ?><div class="empty"><b><?= e(t('No activity yet')) ?></b></div>
<?php else: ?>
<ul class="tl dash-list">
<?php foreach ($recent as $a): ?><li><time><?= e($a['time']) ?></time><span><b dir="auto"><?= e($a['who']) ?></b> <span dir="auto"><?= e($a['text']) ?></span></span></li>
<?php endforeach; ?>
</ul>
<?php endif; ?>
</section>
</aside>
</div>
