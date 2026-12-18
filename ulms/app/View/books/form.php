<?php
/**
 * Add and edit share this form (BookForm board).
 * @var array<string,mixed>|null $book
 * @var list<array{id:int,full_name:string}> $authors
 * @var list<array{id:int,name:string}> $publishers
 * @var list<array{id:int,name:string}> $categories
 * @var list<int> $sel_authors
 * @var list<int> $sel_cats
 * @var int $max_year
 * @var int $max_authors
 */
$edit = $book !== null;
$action = $edit ? '/books/' . (int) $book['id'] . '/edit' : '/books/create';
$val = static fn (string $k) => $edit ? (string) ($book[$k] ?? '') : '';
$isbnShown = $val('isbn_13') !== '' ? $val('isbn_13') : $val('isbn_10');
$slots = max(3, min($max_authors, count($sel_authors) + 1));
?>
<p class="crumbs"><a href="/books"><?= e(t('Books')) ?></a> / <?= $edit ? '<a href="/books/' . (int) $book['id'] . '" dir="auto">' . e((string) $book['title']) . '</a> / ' . e(t('Edit')) : e(t('New book')) ?></p>
<div class="ph"><div><h1><?= e(t($edit ? 'Edit book' : 'Add book')) ?></h1><p><?= e(t($edit ? 'Change the title record. Copies, barcodes and accession numbers are not touched.' : 'This is the title record. Physical copies, each with its own barcode, are added afterwards on the book page.')) ?></p></div></div>
<form class="frm stack" method="post" action="<?= e($action) ?>" novalidate>
<?= csrf_field() ?>
<fieldset class="card fs">
<legend><?= e(t('Title details')) ?></legend>
<div class="row mt8">
<div class="f2"><label class="lb" for="ti"><?= e(t('Title')) ?></label><input class="in" id="ti" name="title" type="text" maxlength="300" dir="auto" required value="<?= e(old('title', $val('title'))) ?>"<?= aria_err('title') ?>><?= field_error_html('title') ?></div>
<div class="f"><label class="lb" for="pu"><?= e(t('Publisher')) ?> <i>(<?= e(t('optional')) ?>)</i></label><select class="in" id="pu" name="publisher_id"<?= aria_err('publisher_id') ?>>
<option value=""><?= e(t('None')) ?></option>
<?php $pubSel = old('publisher_id', $val('publisher_id')); foreach ($publishers as $p): ?><option value="<?= (int) $p['id'] ?>"<?= selected($pubSel === (string) $p['id']) ?>><?= e((string) $p['name']) ?></option>
<?php endforeach; ?></select><?= field_error_html('publisher_id') ?></div>
<div class="f"><label class="lb" for="ed"><?= e(t('Edition')) ?> <i>(<?= e(t('optional')) ?>)</i></label><input class="in" id="ed" name="edition" type="text" maxlength="50" placeholder="4th" value="<?= e(old('edition', $val('edition'))) ?>"<?= aria_err('edition') ?>><?= field_error_html('edition') ?></div>
<div class="f f-fixed"><label class="lb" for="la"><?= e(t('Language code')) ?></label><input class="in" id="la" name="language" type="text" maxlength="10" placeholder="en" required value="<?= e(old('language', $val('language'))) ?>"<?= aria_err('language', 'la-h') ?>><p class="hint" id="la-h">en, fa, ps</p><?= field_error_html('language') ?></div>
<div class="f f-fixed"><label class="lb" for="yr"><?= e(t('Publication year')) ?></label><input class="in" id="yr" name="publication_year" type="number" min="1000" max="<?= (int) $max_year ?>" required value="<?= e(old('publication_year', $val('publication_year'))) ?>"<?= aria_err('publication_year') ?>><?= field_error_html('publication_year') ?></div>
<div class="f2"><label class="lb" for="is"><?= e(t('ISBN')) ?> <i>(<?= e(t('optional')) ?>)</i></label><input class="in mono" id="is" name="isbn" type="text" maxlength="40" placeholder="978-0-13-235088-4" value="<?= e(old('isbn', $isbnShown)) ?>"<?= aria_err('isbn', 'is-h') ?>><p class="hint" id="is-h"><?= e(t('Type ISBN-10 or ISBN-13. Spaces and hyphens are removed, the check digit is verified, and the other format is filled in for you.')) ?></p><?= field_error_html('isbn') ?></div>
</div>
</fieldset>
<fieldset class="card fs"<?= aria_err('author_ids') ?>>
<legend><?= e(t('Authors')) ?></legend>
<p class="hint"><?= e(t('At least one, up to ten. The order here is the order shown in the catalogue.')) ?></p>
<?= field_error_html('author_ids') ?>
<div class="stack mt16 slots" data-slots>
<?php for ($i = 0; $i < $max_authors; $i++): $cur = $sel_authors[$i] ?? 0; $extra = $i >= $slots; ?>
<div class="fx ac g12 slot<?= $extra ? ' slot-extra' : '' ?>"><span class="av av-s" aria-hidden="true"><?= $i + 1 ?></span><select class="in" name="author_ids[]" aria-label="<?= e(t('Author {n}', ['n' => $i + 1])) ?>">
<option value=""><?= e(t($i === 0 ? 'Select author' : 'None')) ?></option>
<?php foreach ($authors as $a): ?><option value="<?= (int) $a['id'] ?>"<?= selected($cur === (int) $a['id']) ?>><?= e((string) $a['full_name']) ?></option>
<?php endforeach; ?></select></div>
<?php endfor; ?>
</div>
<div class="acts mt16"><button class="btn2 s hidden-nojs" type="button" data-add-slot><?= e(t('Add another author')) ?></button><span class="hint hint-flush"><?= e(t('Need a new author?')) ?> <?php if (can('lookup.manage')): ?><a href="/lookups/authors"><?= e(t('Add one in Authors')) ?></a> <?= e(t('first.')) ?><?php else: ?><?= e(t('Ask the Library Manager or a librarian to add one.')) ?><?php endif; ?></span></div>
</fieldset>
<fieldset class="card fs"<?= aria_err('category_ids') ?>>
<legend><?= e(t('Categories')) ?> <i class="lg-opt">(<?= e(t('optional')) ?>)</i></legend>
<?= field_error_html('category_ids') ?>
<div class="row mt8 g10">
<?php foreach ($categories as $c): ?><label class="ck"><input type="checkbox" name="category_ids[]" value="<?= (int) $c['id'] ?>"<?= checked(in_array((int) $c['id'], $sel_cats, true)) ?>> <span dir="auto"><?= e((string) $c['name']) ?></span></label>
<?php endforeach; ?>
<?php if ($categories === []): ?><p class="hint"><?= e(t('There are no categories yet.')) ?></p><?php endif; ?>
</div>
</fieldset>
<div class="acts"><button class="btn" type="submit"><?= e(t('Save book')) ?></button><a class="btn2" href="<?= $edit ? '/books/' . (int) $book['id'] : '/books' ?>"><?= e(t('Cancel')) ?></a></div>
</form>
