<?php
/**
 * @var array{q:string,category:int,status:string} $f
 * @var string $qerr
 * @var \Ulms\Core\Paginator $pg
 * @var list<array<string,mixed>> $rows
 * @var list<array{id:int,name:string}> $categories
 */
use Ulms\Repository\BookRepository;
?>
<div class="ph"><div><h1><?= e(t('Books')) ?></h1><p><?= e(t('Title records. Each title can have many physical copies, each with its own barcode.')) ?></p></div>
<div class="acts"><?php if (can('lookup.manage')): ?><a class="btn2" href="/lookups/authors"><?= e(t('Authors, publishers, shelves')) ?></a><?php endif; ?><?php if (can('book.manage')): ?><a class="btn" href="/books/create"><?= e(t('Add book')) ?></a><?php endif; ?></div></div>
<section class="card">
<form class="bar" method="get" action="/books">
<div class="f f3"><label class="lb" for="q"><?= e(t('Search')) ?></label><div class="search"><input class="in" id="q" name="q" type="search" maxlength="100" autocomplete="off" placeholder="<?= e(t('Title, author, ISBN, barcode or accession no.')) ?>" value="<?= e($f['q']) ?>"<?= $qerr !== '' ? ' aria-describedby="q-err"' : '' ?>><?php if ($qerr !== ''): ?><p class="err" id="q-err" role="alert"><?= e($qerr) ?></p><?php endif; ?></div></div>
<div class="f"><label class="lb" for="ca"><?= e(t('Category')) ?></label><select class="in" id="ca" name="category">
<option value=""><?= e(t('All categories')) ?></option>
<?php foreach ($categories as $c): ?><option value="<?= (int) $c['id'] ?>"<?= selected($f['category'] === (int) $c['id']) ?>><?= e((string) $c['name']) ?></option>
<?php endforeach; ?></select></div>
<div class="f"><label class="lb" for="st"><?= e(t('Status')) ?></label><select class="in" id="st" name="status">
<?php foreach (['active' => 'Active', 'inactive' => 'Inactive', 'all' => 'All'] as $k => $label): ?><option value="<?= $k ?>"<?= selected($f['status'] === $k) ?>><?= e(t($label)) ?></option>
<?php endforeach; ?></select></div>
<button class="btn2" type="submit"><?= e(t('Apply')) ?></button>
</form>
<div class="tw">
<table class="t" role="table">
<thead role="rowgroup"><tr role="row"><th scope="col" role="columnheader"><?= e(t('Title')) ?></th><th scope="col" role="columnheader"><?= e(t('ISBN-13')) ?></th><th scope="col" role="columnheader"><?= e(t('Year')) ?></th><th scope="col" role="columnheader"><?= e(t('Category')) ?></th><th scope="col" class="tr" role="columnheader"><?= e(t('Copies')) ?></th><th scope="col" class="tr" role="columnheader"><?= e(t('Available')) ?></th><th scope="col" role="columnheader"><?= e(t('Status')) ?></th><th scope="col" class="tr" role="columnheader"><?= e(t('Actions')) ?></th></tr></thead>
<tbody role="rowgroup">
<?php foreach ($rows as $b): ?>
<tr role="row">
<td data-label="<?= e(t('Title')) ?>" role="cell"><b dir="auto"><?= e((string) $b['title']) ?></b><div class="sm mut" dir="auto"><?= e(BookRepository::authorLine($b['authors'])) ?></div></td>
<td class="mono" data-label="<?= e(t('ISBN-13')) ?>" role="cell"><?= e((string) ($b['isbn_13'] ?? '—')) ?></td>
<td data-label="<?= e(t('Year')) ?>" role="cell"><?= (int) $b['publication_year'] ?></td>
<td data-label="<?= e(t('Category')) ?>" role="cell" dir="auto"><?= e($b['categories'] === [] ? '—' : implode(', ', $b['categories'])) ?></td>
<td class="tr" data-label="<?= e(t('Copies')) ?>" role="cell"><?= (int) $b['circulating'] ?></td>
<td class="tr" data-label="<?= e(t('Available')) ?>" role="cell"><span class="bd <?= (int) $b['available'] > 0 ? 'ok' : 'gray' ?>"><?= (int) $b['available'] ?></span></td>
<td data-label="<?= e(t('Status')) ?>" role="cell"><?= $b['is_active'] ? '<span class="bd ok">' . e(t('Active')) . '</span>' : '<span class="bd gray">' . e(t('Inactive')) . '</span>' ?></td>
<td class="act" data-label="<?= e(t('Actions')) ?>" role="cell"><a class="lnk" href="/books/<?= (int) $b['id'] ?>"><?= e(t('Open')) ?><span class="sr"> <?= e((string) $b['title']) ?></span></a><?php if (can('book.manage')): ?><a class="lnk" href="/books/<?= (int) $b['id'] ?>/edit"><?= e(t('Edit')) ?><span class="sr"> <?= e((string) $b['title']) ?></span></a><?php endif; ?></td>
</tr>
<?php endforeach; ?>
<?php if ($rows === []): ?><tr role="row"><td colspan="8" role="cell"><div class="empty"><b><?= e(t('No books match')) ?></b><?= e(t('Try a shorter word, or clear the filters.')) ?></div></td></tr><?php endif; ?>
</tbody>
</table>
</div>
<?= partial('partials/pager', ['pg' => $pg, 'noun' => 'titles', 'path' => '/books', 'query' => ['q' => $f['q'], 'category' => $f['category'] ?: null, 'status' => $f['status'] !== 'active' ? $f['status'] : null]]) ?>
</section>
