<?php
/**
 * @var array<string,mixed> $book
 * @var list<array{id:int,full_name:string}> $authors
 * @var list<array{id:int,name:string}> $cats
 * @var list<array<string,mixed>> $copies
 * @var array{circulating:int,available:int,queued:int,ready:int} $counts
 * @var list<int> $new     copies that were just added (shown with a Print labels button)
 * @var list<int> $print_ids  copies that can get a label
 */
use Ulms\Repository\BookRepository;
$id = (int) $book['id'];
$kinds = ['AVAILABLE' => 'ok', 'CHECKED_OUT' => 'warn', 'RESERVED' => 'blue', 'LOST' => 'bad', 'DISCARDED' => 'gray'];
?>
<p class="crumbs"><a href="/books"><?= e(t('Books')) ?></a> / <span dir="auto"><?= e((string) $book['title']) ?></span></p>
<?php if ($new !== [] && can('copy.print_label')): ?>
<div class="al al-ok mb16" role="status"><b><?= e(t(count($new) === 1 ? '1 copy added.' : '{n} copies added.', ['n' => count($new)])) ?></b> <?= e(t('Print the labels and stick one on each book.')) ?> <a class="btn2 s" href="<?= e(url('/copies/' . $new[0] . '/print', ['ids' => implode(',', $new)])) ?>"><?= e(t('Print labels')) ?></a></div>
<?php endif; ?>
<section class="card cb mb24">
<div class="fx jb g16 wr">
<div><h1 dir="auto"><?= e((string) $book['title']) ?></h1>
<div class="sm mut mt8" dir="auto"><?= e($authors === [] ? '—' : implode(', ', array_column($authors, 'full_name'))) ?></div></div>
<div class="acts"><?= $book['is_active'] ? '<span class="bd ok">' . e(t('Active')) . '</span>' : '<span class="bd gray">' . e(t('Inactive')) . '</span>' ?>
<?php if (can('book.manage')): ?><a class="btn2" href="/books/<?= $id ?>/edit"><?= e(t('Edit')) ?></a>
<form class="inl" method="post" action="/books/<?= $id ?>/<?= $book['is_active'] ? 'deactivate' : 'reactivate' ?>" data-sensitive><?= csrf_field() ?><button class="btn2" type="submit"><?= e(t($book['is_active'] ? 'Deactivate' : 'Reactivate')) ?></button></form>
<?php if ($book['is_active']): ?><a class="btn" href="/books/<?= $id ?>/copies/create"><?= e(t('Add copies')) ?></a><?php endif; ?><?php endif; ?></div>
</div>
</section>
<div class="tiles mb24">
<div class="card tile"><b><?= $counts['circulating'] ?></b><span><?= e(t('Copies in circulation')) ?></span></div>
<div class="card tile tile-ok"><b><?= $counts['available'] ?></b><span><?= e(t('Available now')) ?></span></div>
<div class="card tile"><b><?= $counts['queued'] ?></b><span><?= e(t('Waiting in the queue')) ?></span></div>
<div class="card tile"><b><?= $counts['ready'] ?></b><span><?= e(t('On the hold shelf')) ?></span></div>
</div>
<div class="two">
<div class="cm stack">
<section class="card">
<div class="ch"><h2><?= e(t('Copies')) ?></h2><?php if (can('copy.print_label') && $print_ids !== []): ?><a class="lnk sm" href="<?= e(url('/copies/' . $print_ids[0] . '/print', ['ids' => implode(',', array_slice($print_ids, 0, 50))])) ?>"><?= e(t('Print all labels (A5)')) ?></a><?php endif; ?></div>
<?php if ($copies === []): ?><div class="empty"><b><?= e(t('No copies yet')) ?></b><?= e(t('Add the first copy so members can borrow this book.')) ?></div>
<?php else: ?>
<div class="tw">
<table class="t" role="table">
<thead role="rowgroup"><tr role="row"><th scope="col" role="columnheader"><?= e(t('Barcode')) ?></th><th scope="col" role="columnheader"><?= e(t('Accession no.')) ?></th><th scope="col" role="columnheader"><?= e(t('Shelf')) ?></th><th scope="col" role="columnheader"><?= e(t('Condition')) ?></th><th scope="col" role="columnheader"><?= e(t('Status')) ?></th><th scope="col" class="tr" role="columnheader"><?= e(t('Actions')) ?></th></tr></thead>
<tbody role="rowgroup">
<?php foreach ($copies as $c): ?>
<tr role="row">
<td class="mono" data-label="<?= e(t('Barcode')) ?>" role="cell"><?= e((string) $c['barcode']) ?></td>
<td class="mono" data-label="<?= e(t('Accession no.')) ?>" role="cell"><?= e((string) $c['accession_number']) ?></td>
<td data-label="<?= e(t('Shelf')) ?>" role="cell"><?= e((string) $c['shelf_code']) ?></td>
<td data-label="<?= e(t('Condition')) ?>" role="cell"><?= e(t(BookRepository::CONDITIONS[$c['condition']] ?? (string) $c['condition'])) ?></td>
<td data-label="<?= e(t('Status')) ?>" role="cell"><?= badge(t(BookRepository::STATUSES[$c['status']] ?? (string) $c['status']), $kinds[$c['status']] ?? 'gray') ?></td>
<td class="act" data-label="<?= e(t('Actions')) ?>" role="cell"><a class="lnk" href="/copies/<?= (int) $c['id'] ?>"><?= e(t('Open')) ?><span class="sr"> <?= e((string) $c['barcode']) ?></span></a><?php if (can('copy.print_label') && !in_array($c['status'], ['LOST', 'DISCARDED'], true)): ?><a class="lnk" href="/copies/<?= (int) $c['id'] ?>/print"><?= e(t('Print label')) ?><span class="sr"> <?= e((string) $c['barcode']) ?></span></a><?php endif; ?></td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div>
<?php endif; ?>
</section>
</div>
<div class="cs stack">
<section class="card cb">
<h2 class="rs-t"><?= e(t('Details')) ?></h2>
<dl class="dl mt16">
<dt><?= e(t('Publisher')) ?></dt><dd dir="auto"><?= e((string) ($book['publisher_name'] ?? '—')) ?></dd>
<dt><?= e(t('Edition')) ?></dt><dd><?= e((string) ($book['edition'] ?? '—')) ?></dd>
<dt><?= e(t('Language')) ?></dt><dd><?= e(BookRepository::languageName((string) $book['language'])) ?></dd>
<dt><?= e(t('Year')) ?></dt><dd><?= (int) $book['publication_year'] ?></dd>
<dt><?= e(t('ISBN-13')) ?></dt><dd class="mono"><?= e((string) ($book['isbn_13'] ?? '—')) ?></dd>
<dt><?= e(t('ISBN-10')) ?></dt><dd class="mono"><?= e((string) ($book['isbn_10'] ?? '—')) ?></dd>
<dt><?= e(t('Categories')) ?></dt><dd dir="auto"><?= e($cats === [] ? '—' : implode(', ', array_column($cats, 'name'))) ?></dd>
</dl>
</section>
<section class="card cb">
<h2 class="rs-t"><?= e(t('Reservation queue')) ?></h2>
<p class="sm mut mt8"><?php if ($counts['queued'] + $counts['ready'] === 0): ?><?= e(t('Nobody is waiting for this book.')) ?><?php else: ?><?= e(t('{q} waiting in the queue, {r} on the hold shelf.', ['q' => $counts['queued'], 'r' => $counts['ready']])) ?><?php endif; ?></p>
<?php if (can('reservation.view')): ?><a class="lnk sm lnk-block" href="<?= e(url('/reservations', ['book' => (string) $id])) ?>"><?= e(t('Open reservations')) ?></a><?php endif; ?>
</section>
</div>
</div>
