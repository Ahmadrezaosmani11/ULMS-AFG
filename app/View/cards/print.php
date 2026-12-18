<?php
/**
 * Library card (FR-M11): 85.6 x 53.98 mm, black on white, no photo.
 * @var array<string,mixed> $m
 * @var array<string,mixed> $card
 * @var string $library
 * @var string $footer
 * @var string $barcode inline SVG
 */
?>
<div class="cp-screen">
<div class="cp-bar d-print-none">
<p><?= e(t('Prints on one card-size page: 85.6 × 54 mm, black on white. Buttons and menus are hidden on paper.')) ?></p>
<div class="cp-btns"><a class="btn2" href="/members/<?= (int) $m['id'] ?>"><?= e(t('Back to profile')) ?></a><button class="btn hidden-nojs" id="print-btn" type="button" data-print><?= e(t('Print card')) ?></button></div>
</div>
<div class="cp-wrap">
<div class="cp-card">
<div class="cp-hd"><strong dir="auto"><?= e($library) ?></strong><span><?= e(t('LIBRARY CARD')) ?></span></div>
<div>
<p class="cp-nm" dir="auto"><?= e((string) $m['full_name']) ?></p>
<p class="cp-no"><?= e(t('Member')) ?> <?= e((string) $m['member_number']) ?></p>
</div>
<div class="cp-bcw">
<?= $barcode ?>
<span class="cp-cn"><?= e((string) $card['card_number']) ?></span>
</div>
<p class="cp-ft" dir="auto"><?= e($footer) ?></p>
</div>
</div>
</div>
