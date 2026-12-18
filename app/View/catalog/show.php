<?php
/**
 * Public title page (CatalogDetail board). No barcodes, accession numbers, loans or members are shown here.
 * @var array<string,mixed> $book
 * @var list<array{id:int,full_name:string}> $authors
 * @var list<array{id:int,name:string}> $cats
 * @var array{circulating:int,available:int,queued:int,ready:int} $counts
 * @var list<array<string,mixed>> $copies
 * @var array{state:string,info:array<string,mixed>} $reserve
 */
use Ulms\Repository\BookRepository;
$id = (int) $book['id'];
$circ = $counts['circulating'];
$av = $counts['available'];
$kinds = ['AVAILABLE' => 'ok', 'CHECKED_OUT' => 'warn', 'RESERVED' => 'blue'];
$state = $reserve['state'];
?>
<p class="crumbs"><a href="/catalog"><?= e(t('Catalogue')) ?></a> / <span dir="auto"><?= e((string) $book['title']) ?></span></p>
<div class="fx g24 wr">
<span class="cov l cv<?= ($id % 5) + 1 ?>" aria-hidden="true" dir="auto"><?= e((string) $book['title']) ?></span>
<div class="grow cat-head">
<h1 dir="auto"><?= e((string) $book['title']) ?></h1>
<p class="mut mt8" dir="auto"><?= e($authors === [] ? '' : implode(', ', array_column($authors, 'full_name'))) ?></p>
<div class="fx g8 wr mt16"><?php foreach ($cats as $c): ?><span class="tag" dir="auto"><?= e((string) $c['name']) ?></span><?php endforeach; ?><span class="tag"><?= e(BookRepository::languageName((string) $book['language'])) ?></span><span class="tag"><?= (int) $book['publication_year'] ?></span></div>
<?php if ($circ === 0): ?>
<div class="al al-info mt24"><b><?= e(t('No copy of this book is in circulation right now.')) ?></b></div>
<?php elseif ($av > 0): ?>
<div class="al al-ok mt24"><b><?= e(t('{a} of {c} copies are available.', ['a' => $av, 'c' => $circ])) ?></b><span><?= e(t('Borrow at the circulation desk with your library card.')) ?></span></div>
<?php else: ?>
<div class="al al-warn mt24"><b><?= e(t('All copies are out.')) ?></b><span><?= e($counts['queued'] > 0 ? t('{n} waiting in the queue.', ['n' => $counts['queued']]) : t('Nobody is waiting yet.')) ?></span></div>
<?php endif; ?>
</div>
</div>
<div class="two mt24">
<div class="cm stack">
<section class="card cb">
<h2><?= e(t('Details')) ?></h2>
<dl class="dl mt16">
<dt><?= e(t('Publisher')) ?></dt><dd dir="auto"><?= e((string) ($book['publisher_name'] ?? '—')) ?></dd>
<dt><?= e(t('Edition')) ?></dt><dd><?= e((string) ($book['edition'] ?? '—')) ?></dd>
<dt><?= e(t('Language')) ?></dt><dd><?= e(BookRepository::languageName((string) $book['language'])) ?></dd>
<dt><?= e(t('ISBN-13')) ?></dt><dd class="mono"><?= e((string) ($book['isbn_13'] ?? '—')) ?></dd>
<dt><?= e(t('ISBN-10')) ?></dt><dd class="mono"><?= e((string) ($book['isbn_10'] ?? '—')) ?></dd>
</dl>
</section>
<section class="card">
<div class="ch"><h2><?= e(t('Copies')) ?></h2></div>
<?php if ($copies === []): ?><div class="empty"><b><?= e(t('No copies in circulation')) ?></b></div>
<?php else: ?>
<div class="tw">
<table class="t" role="table">
<thead role="rowgroup"><tr role="row"><th scope="col" role="columnheader"><?= e(t('Shelf')) ?></th><th scope="col" role="columnheader"><?= e(t('Status')) ?></th></tr></thead>
<tbody role="rowgroup">
<?php foreach ($copies as $c): ?><tr role="row"><td data-label="<?= e(t('Shelf')) ?>" role="cell"><?= e((string) $c['shelf_code'] . ' · ' . (string) $c['shelf_desc']) ?></td><td data-label="<?= e(t('Status')) ?>" role="cell"><?= badge(t(BookRepository::STATUSES[$c['status']] ?? (string) $c['status']), $kinds[$c['status']] ?? 'gray') ?></td></tr>
<?php endforeach; ?>
</tbody>
</table>
</div>
<?php endif; ?>
</section>
</div>
<aside class="cs card cb">
<h2><?= e(t('Reserve')) ?></h2>
<?php if ($state === 'guest'): ?>
<p class="mt16 sm"><?= e(t('Reserving is possible only when every copy is out.')) ?> <?= e($av > 0 ? t('Copies are available now, so you can borrow one at the desk.') : '') ?></p>
<p class="mt16 sm mut"><?= e(t('Signed-in members reserve from this page. Library staff can also reserve for you at the desk.')) ?></p>
<div class="mt16"><a class="btn2" href="/login"><?= e(t('Sign in')) ?></a></div>
<?php elseif ($state === 'can'): ?>
<p class="mt16 sm"><?= e(t('Every copy is out. Reserve the book and you are told when a copy is held for you on the hold shelf.')) ?></p>
<form class="mt16" method="post" action="/catalog/<?= $id ?>/reserve"><?= csrf_field() ?><button class="btn btn-wide" type="submit"><?= e(t('Reserve this book')) ?></button></form>
<?php elseif ($state === 'reserved'): ?>
<?php if ($reserve['info']['ready']): ?><p class="mt16 sm"><b><?= e(t('A copy is waiting for you.')) ?></b> <?= e(t('Collect it at the desk by {d}.', ['d' => (string) $reserve['info']['hold_until']])) ?></p>
<?php else: ?><p class="mt16 sm"><b><?= e(t('You have reserved this book.')) ?></b> <?= e(t('Your place in the queue: {n}.', ['n' => (int) $reserve['info']['position']])) ?></p><?php endif; ?>
<div class="mt16"><a class="btn2" href="/me"><?= e(t('My account')) ?></a></div>
<?php elseif ($state === 'available'): ?>
<p class="mt16 sm"><?= e(t('Reserving is possible only when every copy is out. Copies are available now, so you can borrow one at the desk.')) ?></p>
<?php elseif ($state === 'has_loan'): ?>
<p class="mt16 sm"><?= e(t('You already have this book on loan.')) ?></p>
<?php elseif ($state === 'inactive'): ?>
<p class="mt16 sm"><?= e(t('Your membership is not active, so you cannot reserve books. Ask at the library desk.')) ?></p>
<?php elseif ($state === 'no_copy'): ?>
<p class="mt16 sm"><?= e(t('No copy of this book is in circulation, so it cannot be reserved.')) ?></p>
<?php else: ?>
<p class="mt16 sm"><?= e(t('Library staff can reserve a book for a member at the reservations page.')) ?></p>
<?php endif; ?>
</aside>
</div>
