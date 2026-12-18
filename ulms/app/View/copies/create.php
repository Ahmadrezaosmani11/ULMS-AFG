<?php
/**
 * @var array<string,mixed> $book
 * @var list<array{id:int,code:string,description:string}> $shelves
 * @var string $today
 */
use Ulms\Repository\BookRepository;
$id = (int) $book['id'];
?>
<p class="crumbs"><a href="/books"><?= e(t('Books')) ?></a> / <a href="/books/<?= $id ?>" dir="auto"><?= e((string) $book['title']) ?></a> / <?= e(t('Add copies')) ?></p>
<div class="ph"><div><h1><?= e(t('Add copies')) ?></h1><p dir="auto"><?= e((string) $book['title']) ?></p></div></div>
<div class="two">
<form class="cm frm" method="post" action="/books/<?= $id ?>/copies/create" novalidate>
<?= csrf_field() ?>
<fieldset class="card fs">
<legend><?= e(t('New copies')) ?></legend>
<div class="row mt8">
<div class="f2"><label class="lb" for="sh"><?= e(t('Shelf')) ?></label><select class="in" id="sh" name="shelf_id" required<?= aria_err('shelf_id') ?>>
<option value=""><?= e(t('Select shelf')) ?></option>
<?php foreach ($shelves as $s): ?><option value="<?= (int) $s['id'] ?>"<?= selected(old('shelf_id') === (string) $s['id']) ?>><?= e((string) $s['code'] . ' · ' . (string) $s['description']) ?></option>
<?php endforeach; ?></select><?= field_error_html('shelf_id') ?></div>
<div class="f"><label class="lb" for="cn"><?= e(t('Condition')) ?></label><select class="in" id="cn" name="condition"<?= aria_err('condition') ?>>
<?php $cond = old('condition', 'NEW'); foreach (BookRepository::CONDITIONS as $k => $label): ?><option value="<?= $k ?>"<?= selected($cond === $k) ?>><?= e(t($label)) ?></option>
<?php endforeach; ?></select><?= field_error_html('condition') ?></div>
<div class="f"><label class="lb" for="ao"><?= e(t('Acquired on')) ?></label><input class="in" id="ao" name="acquired_on" type="date" max="<?= e($today) ?>" required value="<?= e(old('acquired_on', $today)) ?>"<?= aria_err('acquired_on') ?>><?= field_error_html('acquired_on') ?></div>
<div class="f f-fixed"><label class="lb" for="qt"><?= e(t('Number of copies')) ?></label><input class="in" id="qt" name="quantity" type="number" min="1" max="50" required value="<?= e(old('quantity', '1')) ?>"<?= aria_err('quantity', 'qt-h') ?>><p class="hint" id="qt-h"><?= e(t('1 to 50')) ?></p><?= field_error_html('quantity') ?></div>
</div>
</fieldset>
<div class="acts mt16"><button class="btn" type="submit"><?= e(t('Add copies')) ?></button><a class="btn2" href="/books/<?= $id ?>"><?= e(t('Cancel')) ?></a></div>
</form>
<aside class="cs">
<section class="card cb">
<h2 class="rs-t"><?= e(t('What happens when you save')) ?></h2>
<ul class="sv-list mt16">
<li><?= e(t('Every copy gets its own barcode and accession number. The system makes them, so there are no duplicates and no gaps.')) ?></li>
<li><?= e(t('The copies are available at once. Anyone waiting in the reservation queue gets the first free copy.')) ?></li>
<li><?= e(t('After saving, a Print labels button opens one A5 label for each new copy.')) ?></li>
</ul>
</section>
</aside>
</div>
