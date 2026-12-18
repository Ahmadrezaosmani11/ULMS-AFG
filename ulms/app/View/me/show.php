<?php
/**
 * @var array<string,mixed> $m
 * @var array<string,mixed>|null $card
 * @var list<array<string,mixed>> $loans
 * @var list<array<string,mixed>> $reservations
 * @var list<array<string,mixed>> $lost
 * @var string $today
 * @var int $max_loans
 */
?>
<div class="ph"><div><h1><?= e(t('My account')) ?></h1><p><span dir="auto"><?= e((string) $m['full_name']) ?></span> · <?= e((string) $m['member_number']) ?></p></div></div>
<div class="stack gap16">
<section class="card cb">
<div class="fx jb ac g12"><h2><?= e(t('Library card')) ?></h2><?= partial('members/_badge', ['m' => $m, 'today' => $today]) ?></div>
<dl class="dl mt16"><dt><?= e(t('Card')) ?></dt><dd class="mono"><?= e((string) ($card['card_number'] ?? '—')) ?></dd><dt><?= e(t('Valid until')) ?></dt><dd><?= e((string) $m['valid_until']) ?></dd></dl>
</section>
<section class="card">
<div class="ch"><h2><?= e(t('My loans')) ?></h2><span class="bd gray"><?= e(t('{n} of {max}', ['n' => count($loans), 'max' => $max_loans])) ?></span></div>
<?php foreach ($loans as $l): ?>
<div class="lcard"><div class="fx jb g12"><div><b dir="auto"><?= e((string) $l['title']) ?></b><div class="sm mut"><?= e(t('Checked out')) ?> <?= e(fmt_date((string) $l['checked_out_at'])) ?></div></div><span class="lc-badge"><?= partial('members/_loan_badge', ['due' => (string) $l['due_date'], 'today' => $today]) ?></span></div><div class="sm mut mt8"><?= e(t('Due')) ?> <?= e((string) $l['due_date']) ?></div></div>
<?php endforeach; ?>
<?php if ($loans === []): ?><div class="empty"><b><?= e(t('No books at the moment')) ?></b><?= e(t('Books you borrow appear here with their due dates.')) ?></div><?php endif; ?>
</section>
<section class="card">
<div class="ch"><h2><?= e(t('My reservations')) ?></h2></div>
<?php foreach ($reservations as $x): ?>
<div class="lcard"><div class="fx jb g12"><div><b dir="auto"><?= e((string) $x['title']) ?></b><div class="sm mut"><?= e(t('Reserved')) ?> <?= e(fmt_date((string) $x['created_at'])) ?></div></div><?php if ($x['status'] === 'READY'): ?><span class="bd ok lc-badge"><?= e(t('Ready until {d}', ['d' => (string) $x['hold_until']])) ?></span><?php else: ?><span class="bd blue lc-badge"><?= e(t('Queued, place {n}', ['n' => (int) $x['position']])) ?></span><?php endif; ?></div></div>
<?php endforeach; ?>
<?php if ($reservations === []): ?><div class="empty"><b><?= e(t('None yet')) ?></b><?= e(t('When every copy of a title is out, you can reserve it from the catalogue.')) ?></div><?php endif; ?>
<div class="cb cb-top0"><a class="btn2 btn-wide" href="/catalog"><?= e(t('Search the catalogue')) ?></a></div>
</section>
<section class="card cb">
<div class="fx jb ac g12"><h2><?= e(t('Lost books')) ?></h2><?php if ($lost === []): ?><span class="bd ok"><?= e(t('None')) ?></span><?php else: ?><span class="bd warn"><?= count($lost) ?></span><?php endif; ?></div>
<?php if ($lost === []): ?><p class="sm mut mt8"><?= e(t('You have no book to replace. If you lose a book, buy the same one and hand it in at the library.')) ?></p>
<?php else: ?>
<p class="sm mut mt8"><?= e(t('Buy the same book and hand it in at the library. Until then you cannot borrow or renew.')) ?></p>
<ul class="tl mt8"><?php foreach ($lost as $x): ?><li><time><?= e(fmt_date((string) $x['declared_at'])) ?></time><span><b dir="auto"><?= e((string) $x['title']) ?></b> · <?= e((string) $x['case_number']) ?></span></li><?php endforeach; ?></ul>
<?php endif; ?>
</section>
<a class="btn2" href="/password/change"><?= e(t('Change password')) ?></a>
</div>
