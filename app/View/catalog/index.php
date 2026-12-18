<?php
/**
 * Public catalogue list (CatalogGuest board).
 * @var array{q:string,category:int,avail:bool} $f
 * @var \Ulms\Core\Paginator $pg
 * @var list<array<string,mixed>> $rows
 * @var list<array{id:int,name:string}> $categories
 */
use Ulms\Repository\BookRepository;
?>
<div class="ph"><div><h1><?= e(t('Find a book')) ?></h1><p><?= e(t('Search the library catalogue. You do not need to sign in.')) ?></p></div></div>
<section class="card">
<form class="bar" method="get" action="/catalog">
<div class="f f3"><label class="lb" for="q"><?= e(t('Title, author or subject')) ?></label><div class="search"><input class="in" id="q" name="q" type="search" maxlength="100" autocomplete="off" placeholder="<?= e(t('For example: algorithms')) ?>" value="<?= e($f['q']) ?>"></div></div>
<div class="f"><label class="lb" for="ca"><?= e(t('Category')) ?></label><select class="in" id="ca" name="category">
<option value=""><?= e(t('All categories')) ?></option>
<?php foreach ($categories as $c): ?><option value="<?= (int) $c['id'] ?>"<?= selected($f['category'] === (int) $c['id']) ?>><?= e((string) $c['name']) ?></option>
<?php endforeach; ?></select></div>
<label class="chk chk-auto"><input type="checkbox" name="available" value="1"<?= checked($f['avail']) ?>><?= e(t('Available now')) ?></label>
<button class="btn2" type="submit"><?= e(t('Search')) ?></button>
</form>
<p class="sm mut cnt" aria-live="polite"><?= e(t($pg->total === 1 ? '1 book found' : '{n} books found', ['n' => $pg->total])) ?></p>
</section>
<?php if ($rows !== []): ?>
<ul class="cat-list mt16">
<?php foreach ($rows as $b): $circ = (int) $b['circulating']; $av = (int) $b['available']; ?>
<li><article class="card fx g16 rs cat-item">
<span class="cov cv<?= ((int) $b['id'] % 5) + 1 ?>" aria-hidden="true" dir="auto"><?= e((string) $b['title']) ?></span>
<div class="grow"><h2><a class="lnk cat-t" href="/catalog/<?= (int) $b['id'] ?>" dir="auto"><?= e((string) $b['title']) ?></a></h2>
<div class="sm mut" dir="auto"><?= e(implode(' · ', array_filter([BookRepository::authorLine($b['authors']), (string) $b['publication_year'], BookRepository::languageName((string) $b['language'])]))) ?></div>
<div class="mt8"><?php foreach ($b['categories'] as $cn): ?><span class="tag" dir="auto"><?= e((string) $cn) ?></span> <?php endforeach; ?></div></div>
<div class="rside">
<?php if ($circ === 0): ?><span class="bd gray"><?= e(t('No copy in circulation')) ?></span>
<?php elseif ($av > 0): ?><span class="bd ok"><?= e(t('{a} of {c} available', ['a' => $av, 'c' => $circ])) ?></span><?php if ($b['shelves'] !== []): ?><div class="sm mut mt8"><?= e(t(count($b['shelves']) === 1 ? 'Shelf {s}' : 'Shelves {s}', ['s' => implode(', ', $b['shelves'])])) ?></div><?php endif; ?>
<?php else: ?><span class="bd warn"><?= e(t('All copies out')) ?><?= (int) $b['waiting'] > 0 ? ' · ' . e(t('{n} waiting', ['n' => (int) $b['waiting']])) : '' ?></span><?php if (!$actor_is_user): ?><div class="mt8"><a class="lnk sm" href="/login"><?= e(t('Sign in to reserve')) ?></a></div><?php endif; ?>
<?php endif; ?>
</div>
</article></li>
<?php endforeach; ?>
</ul>
<?= partial('partials/pager', ['pg' => $pg, 'noun' => 'books', 'path' => '/catalog', 'query' => ['q' => $f['q'], 'category' => $f['category'] ?: null, 'available' => $f['avail'] ? '1' : null]]) ?>
<?php else: ?>
<section class="card mt16"><div class="empty"><b><?= e(t('No books match your search')) ?></b><?= e(t('Try a shorter word, or clear the filters.')) ?></div></section>
<?php endif; ?>
