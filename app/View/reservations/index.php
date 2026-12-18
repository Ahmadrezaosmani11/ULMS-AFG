<?php
/**
 * Reservations list (Reservations board).
 * @var string $tab
 * @var \Ulms\Core\Paginator $pg
 * @var list<array<string,mixed>> $rows
 * @var int $active
 * @var string $today
 * @var string $tomorrow
 * @var int $hold_days
 */
$seg = ['active' => t('Active ({n})', ['n' => $active]), 'fulfilled' => t('Fulfilled'), 'expired' => t('Expired'), 'cancelled' => t('Cancelled')];
?>
<div class="ph"><div><h1><?= e(t('Reservations')) ?></h1><p><?= e(t('Members reserve a title when every copy is out. Staff can also reserve for a member at the desk by scanning the library card.')) ?></p></div>
<?php if (can('reservation.create_any')): ?><div class="acts"><a class="btn" href="/reservations/create"><?= e(t('New reservation')) ?></a></div><?php endif; ?></div>
<div class="mb16"><div class="seg" role="group" aria-label="<?= e(t('Reservation status')) ?>">
<?php foreach ($seg as $k => $label): ?><a href="<?= e(url('/reservations', ['tab' => $k !== 'active' ? $k : null])) ?>"<?= $tab === $k ? ' aria-current="true"' : '' ?>><?= e($label) ?></a>
<?php endforeach; ?></div></div>
<section class="card">
<div class="tw">
<table class="t" role="table">
<thead role="rowgroup"><tr role="row"><th scope="col" role="columnheader"><?= e(t('Title')) ?></th><th scope="col" role="columnheader"><?= e(t('Member')) ?></th><th scope="col" role="columnheader"><?= e(t('Reserved')) ?></th><th scope="col" role="columnheader"><?= e(t('Status')) ?></th><th scope="col" role="columnheader"><?= e(t('Made by')) ?></th><th scope="col" class="tr" role="columnheader"><?= e(t('Actions')) ?></th></tr></thead>
<tbody role="rowgroup">
<?php foreach ($rows as $x): $ready = $x['status'] === 'READY'; ?>
<tr<?= $ready ? ' class="hl"' : '' ?> role="row">
<td data-label="<?= e(t('Title')) ?>" role="cell"><b dir="auto"><?= e((string) $x['title']) ?></b></td>
<td data-label="<?= e(t('Member')) ?>" role="cell"><?php if (can('member.view')): ?><a class="lnk" dir="auto" href="/members/<?= (int) $x['member_id'] ?>"><?= e((string) $x['full_name']) ?></a><?php else: ?><span dir="auto"><?= e((string) $x['full_name']) ?></span><?php endif; ?><div class="sm mut"><?= e((string) $x['member_number']) ?></div></td>
<td data-label="<?= e(t('Reserved')) ?>" role="cell"><?= e(fmt_date((string) $x['created_at'])) ?></td>
<td data-label="<?= e(t('Status')) ?>" role="cell"><?php
    if ($ready) {
        $until = (string) $x['hold_until'];
        if ($until === $today) { echo '<span class="bd warn">', e(t('Expires today')), '</span>'; }
        elseif ($until === $tomorrow) { echo '<span class="bd warn">', e(t('Expires tomorrow')), '</span>'; }
        else { echo '<span class="bd blue">', e(t('Ready for pickup')), '</span>'; }
        echo '<div class="sm mut">', e(t('Hold until {date}', ['date' => $until])), '</div>';
    } elseif ($x['status'] === 'QUEUED') {
        echo '<span class="bd gray">', e(t('Queued · no. {n}', ['n' => (int) $x['position']])), '</span>';
    } elseif ($x['status'] === 'FULFILLED') {
        echo '<span class="bd ok">', e(t('Fulfilled')), '</span><div class="sm mut">', e(fmt_date((string) $x['closed_at'])), '</div>';
    } elseif ($x['status'] === 'EXPIRED') {
        echo '<span class="bd gray">', e(t('Expired')), '</span><div class="sm mut">', e(fmt_date((string) $x['closed_at'])), '</div>';
    } else {
        echo '<span class="bd gray">', e(t('Cancelled')), '</span><div class="sm mut">', e(fmt_date((string) $x['closed_at'])), '</div>';
    }
?></td>
<td data-label="<?= e(t('Made by')) ?>" role="cell"><?= $x['on_behalf'] ? e(t('Desk · {name}', ['name' => (string) $x['made_by']])) : e(t('The member')) ?></td>
<td class="act" data-label="<?= e(t('Actions')) ?>" role="cell">
<?php if ($ready && can('circulation.checkout')): ?><a class="lnk" href="<?= e(url('/circulation/checkout', ['member' => (string) $x['member_number']])) ?>"><?= e(t('Check out')) ?><span class="sr"> <?= e((string) $x['title']) ?></span></a><?php endif; ?>
<?php if (in_array($x['status'], ['QUEUED', 'READY'], true) && can('reservation.cancel')): ?><form class="inline" method="post" action="/reservations/<?= (int) $x['id'] ?>/cancel" data-sensitive><?= csrf_field() ?><button class="lnk" type="submit"><?= e(t('Cancel')) ?><span class="sr"> <?= e((string) $x['title']) ?></span></button></form><?php endif; ?>
</td>
</tr>
<?php endforeach; ?>
<?php if ($rows === []): ?><tr role="row"><td colspan="6" role="cell"><div class="empty"><b><?= e(t('No reservations here')) ?></b><?= e(t('Nothing to show for this status.')) ?></div></td></tr><?php endif; ?>
</tbody>
</table>
</div>
<?= partial('partials/pager', ['pg' => $pg, 'noun' => 'reservations', 'path' => '/reservations', 'query' => ['tab' => $tab !== 'active' ? $tab : null]]) ?>
</section>
<p class="hint mt16"><?= e(t('A reservation becomes Ready for pickup when a copy comes back or is added. The copy is kept on the hold shelf for {n} days, then the reservation expires and the next member in the queue is served.', ['n' => $hold_days])) ?></p>
