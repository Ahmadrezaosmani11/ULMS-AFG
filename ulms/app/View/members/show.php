<?php
/**
 * @var array<string,mixed> $m
 * @var array<string,mixed>|null $card
 * @var list<array<string,mixed>> $loans
 * @var int $overdue
 * @var list<array<string,mixed>> $reservations
 * @var list<array<string,mixed>> $lost
 * @var list<array<string,mixed>> $history
 * @var string $today
 * @var int $max_loans
 */
use Ulms\Repository\MemberRepository;
$id = (int) $m['id'];
$initials = '';
foreach (preg_split('/\s+/u', trim((string) $m['full_name'])) ?: [] as $w) {
    if (mb_strlen($initials) < 2 && $w !== '') {
        $initials .= mb_strtoupper(mb_substr($w, 0, 1));
    }
}
?>
<p class="crumbs"><a href="/members"><?= e(t('Members')) ?></a> / <span dir="auto"><?= e((string) $m['full_name']) ?></span></p>
<section class="card cb mb24">
<div class="fx ac g16 wr jb">
<div class="fx ac g16"><span class="av l" aria-hidden="true"><?= e($initials) ?></span><div><h1 dir="auto"><?= e((string) $m['full_name']) ?></h1><div class="sm mut mt8"><?= e((string) $m['member_number']) ?> · <?= e(t('University ID')) ?> <?= e((string) $m['university_id']) ?> · <?= e(t(MemberRepository::TYPES[$m['member_type']] ?? (string) $m['member_type'])) ?> · <span dir="auto"><?= e((string) $m['department']) ?></span></div></div></div>
<div class="acts"><?= partial('members/_badge', ['m' => $m, 'today' => $today]) ?>
<?php if (can('member.edit')): ?><a class="btn2" href="/members/<?= $id ?>/edit"><?= e(t('Edit')) ?></a><?php endif; ?>
<?php if (can('card.print')): ?><a class="btn2" href="/members/<?= $id ?>/card"><?= e(t('Print card')) ?></a><?php endif; ?>
<?php if (can('circulation.checkout') && $card): ?><a class="btn" href="<?= e(url('/circulation/checkout', ['member' => (string) $card['card_number']])) ?>"><?= e(t('Check out')) ?></a><?php endif; ?></div>
</div>
</section>
<div class="tiles mb24">
<div class="card tile"><b><?= count($loans) ?> <span class="sm mut tile-of"><?= e(t('of {n}', ['n' => $max_loans])) ?></span></b><span><?= e(t('Open loans')) ?></span></div>
<div class="card tile"><b><?= $overdue ?></b><span><?= e(t('Overdue')) ?></span></div>
<div class="card tile"><b><?= count($reservations) ?></b><span><?= e(t('Active reservations')) ?></span></div>
<div class="card tile"><b><?= count($lost) ?></b><span><?= e(t('Lost books to replace')) ?></span></div>
</div>
<div class="two">
<div class="cm stack">
<section class="card">
<div class="ch"><h2><?= e(t('Open loans')) ?></h2><?php if (can('loan.view')): ?><a class="lnk sm" href="<?= e(url('/loans', ['member' => (string) $m['member_number']])) ?>"><?= e(t('All loans')) ?></a><?php endif; ?></div>
<?php if ($loans === []): ?><div class="empty"><b><?= e(t('No open loans')) ?></b><?= e(t('Books checked out to this member appear here.')) ?></div>
<?php else: ?>
<div class="tw">
<table class="t" role="table">
<thead role="rowgroup"><tr role="row"><th scope="col" role="columnheader"><?= e(t('Book')) ?></th><th scope="col" role="columnheader"><?= e(t('Checked out')) ?></th><th scope="col" role="columnheader"><?= e(t('Due')) ?></th><th scope="col" role="columnheader"><?= e(t('Status')) ?></th><th scope="col" class="tr" role="columnheader"><?= e(t('Actions')) ?></th></tr></thead>
<tbody role="rowgroup">
<?php foreach ($loans as $l): ?>
<tr role="row">
<td data-label="<?= e(t('Book')) ?>" role="cell"><b dir="auto"><?= e((string) $l['title']) ?></b><div class="sm mut mono"><?= e((string) $l['barcode']) ?></div></td>
<td data-label="<?= e(t('Checked out')) ?>" role="cell"><?= e(fmt_date((string) $l['checked_out_at'])) ?></td>
<td data-label="<?= e(t('Due')) ?>" role="cell"><?= e((string) $l['due_date']) ?></td>
<td data-label="<?= e(t('Status')) ?>" role="cell"><?= partial('members/_loan_badge', ['due' => (string) $l['due_date'], 'today' => $today]) ?></td>
<td class="act" data-label="<?= e(t('Actions')) ?>" role="cell">
<?php if (can('circulation.return')): ?><a class="lnk" href="<?= e(url('/circulation/return', ['code' => (string) $l['barcode']])) ?>"><?= e(t('Return')) ?></a><?php endif; ?>
<?php if (can('circulation.renew')): ?><form class="inline" method="post" action="/loans/<?= (int) $l['id'] ?>/renew"><?= csrf_field() ?><button class="lnk" type="submit"><?= e(t('Renew')) ?><span class="sr"> <?= e((string) $l['title']) ?></span></button></form><?php endif; ?></td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div>
<?php endif; ?>
</section>
<section class="card">
<div class="ch"><h2><?= e(t('Reservations')) ?></h2><?php if (can('reservation.create_any') && $card): ?><a class="btn2 s" href="<?= e(url('/reservations/create', ['member' => (string) $m['member_number']])) ?>"><?= e(t('Reserve for this member')) ?></a><?php endif; ?></div>
<?php if ($reservations === []): ?><div class="empty"><b><?= e(t('No active reservations')) ?></b><?= e(t('Reservations appear here while a title is queued or waiting on the hold shelf.')) ?></div>
<?php else: ?>
<ul class="tl tl-pad">
<?php foreach ($reservations as $x): ?><li><span class="rs-t" dir="auto"><b><?= e((string) $x['title']) ?></b></span><span><?php if ($x['status'] === 'READY'): ?><span class="bd ok"><?= e(t('Ready for pickup until {d}', ['d' => (string) $x['hold_until']])) ?></span><?php else: ?><span class="bd blue"><?= e(t('Queued, place {n}', ['n' => (int) $x['position']])) ?></span><?php endif; ?></span></li>
<?php endforeach; ?>
</ul>
<?php endif; ?>
</section>
<?php if ($lost !== []): ?>
<section class="card cb">
<h2><?= e(t('Lost books to replace')) ?></h2>
<ul class="tl mt8">
<?php foreach ($lost as $x): ?><li><time><?= e(fmt_date((string) $x['declared_at'])) ?></time><span><b dir="auto"><?= e((string) $x['title']) ?></b> · <?= e((string) $x['case_number']) ?></span></li>
<?php endforeach; ?>
</ul>
</section>
<?php endif; ?>
<section class="card cb">
<h2><?= e(t('History')) ?></h2>
<ul class="tl mt8">
<?php foreach ($history as $h): ?><li><time><?= e(fmt_dt((string) $h['occurred_at'])) ?></time><span dir="auto"><?= e((string) $h['summary']) ?><?= $h['actor_name'] ? ' · ' . e(t('by')) . ' <b>' . e((string) $h['actor_name']) . '</b>' : '' ?></span></li>
<?php endforeach; ?>
<?php if ($history === []): ?><li><span class="mut"><?= e(t('No history yet.')) ?></span></li><?php endif; ?>
</ul>
</section>
</div>
<aside class="cs stack">
<section class="card cb">
<h2><?= e(t('Sign-in account')) ?></h2>
<dl class="dl mt16">
<dt><?= e(t('Username')) ?></dt><dd><?= e((string) $m['email']) ?></dd>
<dt><?= e(t('Account name')) ?></dt><dd dir="auto"><?= e((string) $m['account_name']) ?></dd>
<dt><?= e(t('Role')) ?></dt><dd><span class="tag"><?= e(t('Member')) ?></span></dd>
<dt><?= e(t('Last sign-in')) ?></dt><dd><?= $m['last_login_at'] ? e(fmt_dt((string) $m['last_login_at'])) : e(t('Never')) ?></dd>
</dl>
<?php if (can('member.edit_identity') || can('member.reset_password')): ?>
<div class="stack mt16 gap10">
<?php if (can('member.edit_identity')): ?><a class="btn2" href="/members/<?= $id ?>/edit#identity"><?= e(t('Edit email or name')) ?></a><?php endif; ?>
<?php if (can('member.reset_password')): ?><form method="post" action="/members/<?= $id ?>/reset-password" data-sensitive><?= csrf_field() ?><button class="btn2 btn-wide" type="submit"><?= e(t('Reset password')) ?></button></form><?php endif; ?>
</div>
<?php if (can('member.reset_password')): ?><p class="hint"><?= e(t('Reset issues a new 8-character temporary password.')) ?></p><?php endif; ?>
<?php endif; ?>
</section>
<section class="card cb">
<h2><?= e(t('Library card')) ?></h2>
<?php if ($card): ?>
<dl class="dl mt16"><dt><?= e(t('Number')) ?></dt><dd class="mono"><?= e((string) $card['card_number']) ?></dd><dt><?= e(t('Status')) ?></dt><dd><span class="bd ok"><?= e(t('Active')) ?></span></dd><dt><?= e(t('Issued')) ?></dt><dd><?= e(fmt_date((string) $card['issued_at'])) ?></dd></dl>
<?php endif; ?>
<?php if (can('card.print') || can('card.replace')): ?>
<div class="stack mt16 gap10">
<?php if (can('card.print')): ?><a class="btn2" href="/members/<?= $id ?>/card"><?= e(t('Print card')) ?></a><?php endif; ?>
<?php if (can('card.replace')): ?><form method="post" action="/members/<?= $id ?>/card/replace" data-sensitive><?= csrf_field() ?><button class="btn2 btn-wide" type="submit"><?= e(t('Replace card')) ?></button></form><?php endif; ?>
</div>
<?php if (can('card.replace')): ?><p class="hint"><?= e(t('A replaced card stops working at once.')) ?></p><?php endif; ?>
<?php endif; ?>
</section>
<section class="card cb">
<h2><?= e(t('Membership')) ?></h2>
<dl class="dl mt16"><dt><?= e(t('Valid until')) ?></dt><dd><?= e((string) $m['valid_until']) ?></dd><dt><?= e(t('Status')) ?></dt><dd><?= partial('members/_badge', ['m' => $m, 'today' => $today]) ?></dd></dl>
<?php if (can('member.suspend')): ?>
<div class="mt16"><form method="post" action="/members/<?= $id ?>/<?= $m['status'] === 'ACTIVE' ? 'suspend' : 'reactivate' ?>" data-sensitive><?= csrf_field() ?><button class="btn2" type="submit"><?= e(t($m['status'] === 'ACTIVE' ? 'Suspend member' : 'Reactivate member')) ?></button></form></div>
<?php endif; ?>
</section>
</aside>
</div>
