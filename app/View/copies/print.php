<?php
/**
 * Spine label sheets (FR-P03): one A5 landscape page per copy, black on white.
 * @var list<array{c:array<string,mixed>,barcode:string}> $labels
 * @var string $library
 * @var string $back
 */
?>
<div class="lb-screen">
<div class="lb-bar d-print-none">
<p><?= e(t('Prints one A5 landscape page for each copy: {n} page(s). Buttons and menus are hidden on paper.', ['n' => count($labels)])) ?></p>
<div class="lb-btns"><a class="btn2" href="<?= e($back) ?>"><?= e(t('Back to book')) ?></a><button class="btn hidden-nojs" id="print-btn" type="button" data-print><?= e(t('Print labels')) ?></button></div>
</div>
<?php foreach ($labels as $l): $c = $l['c']; ?>
<div class="lb-wrap"><div class="lb-sheet">
<div class="lb-hd"><strong dir="auto"><?= e($library) ?></strong><span><?= e(t('COPY LABEL')) ?></span></div>
<p class="lb-ti" dir="auto"><?= e((string) $c['title']) ?></p>
<div class="lb-mid"><div class="lb-shelf"><span><?= e(t('Shelf')) ?></span><b><?= e((string) $c['shelf_code']) ?></b><small dir="auto"><?= e((string) $c['shelf_desc']) ?></small></div>
<div class="lb-bcw"><?= $l['barcode'] ?><span class="lb-cn"><?= e((string) $c['barcode']) ?></span></div></div>
<p class="lb-ft"><?= e(t('Accession no.')) ?> <?= e((string) $c['accession_number']) ?></p>
</div></div>
<?php endforeach; ?>
</div>
