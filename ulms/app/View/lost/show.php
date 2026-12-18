<?php
/**
 * Lost-book case (LostBookDetail board).
 * @var array<string,mixed> $c
 * @var int $days
 * @var list<array{at:string,text:string}> $activity
 * @var list<array<string,mixed>> $shelves
 */
$waiting = $c['status'] === 'WAITING';
$first = (string) (preg_split('/\s+/u', trim((string) $c['full_name']))[0] ?? '');
?>
<p class="crumbs"><a href="/lost-books"><?= e(t('Lost books')) ?></a> / <?= e((string) $c['case_number']) ?></p>
<div class="ph"><div><div class="fx ac g12 wr"><h1><?= e(t('Lost book {no}', ['no' => (string) $c['case_number']])) ?></h1><?= $waiting ? '<span class="bd warn">' . e(t('Waiting')) . '</span>' : '<span class="bd ok">' . e(t('Replaced')) . '</span>' ?></div>
<p dir="auto"><?= e($waiting ? t('{name} has to hand in the same book. Waiting for {n}.', ['name' => (string) $c['full_name'], 'n' => plural($days, 'day')]) : t('{name} handed in the replacement after {n}.', ['name' => (string) $c['full_name'], 'n' => plural($days, 'day')])) ?></p></div>
<div class="acts"><?php if (can('member.view')): ?><a class="btn2" href="/members/<?= (int) $c['member_id'] ?>"><?= e(t('Open member')) ?></a><?php endif; ?></div></div>
<div class="two">
<div class="cm stack">
<section class="card cb">
<h2><?= e(t('Case')) ?></h2>
<dl class="dl mt16">
<dt><?= e(t('Member')) ?></dt><dd><?php if (can('member.view')): ?><a class="lnk" dir="auto" href="/members/<?= (int) $c['member_id'] ?>"><?= e((string) $c['full_name']) ?></a><?php else: ?><span dir="auto"><?= e((string) $c['full_name']) ?></span><?php endif; ?> · <?= e((string) $c['member_number']) ?></dd>
<dt><?= e(t('Book')) ?></dt><dd dir="auto"><?= e((string) $c['title']) ?></dd>
<dt><?= e(t('Lost copy')) ?></dt><dd><?php if (can('catalog.staff_view')): ?><a class="lnk mono" href="/copies/<?= (int) $c['lost_copy'] ?>"><?= e((string) $c['lost_barcode']) ?></a><?php else: ?><span class="mono"><?= e((string) $c['lost_barcode']) ?></span><?php endif; ?></dd>
<dt><?= e(t('Declared lost')) ?></dt><dd><?= e(app()->clock->kabulDate((string) $c['declared_at'])) ?> <?= e(t('by {name}', ['name' => (string) $c['declared_by_name']])) ?></dd>
<dt><?= e($waiting ? t('Waiting') : t('Open for')) ?></dt><dd><?= e(plural($days, 'day')) ?></dd>
<dt><?= e(t('Replacement')) ?></dt><dd><?php if ($waiting): ?><?= e(t('Not received yet')) ?><?php else: ?><?php if (can('catalog.staff_view')): ?><a class="lnk mono" href="/copies/<?= (int) $c['replacement_copy_id'] ?>"><?= e((string) $c['replacement_barcode']) ?></a><?php else: ?><span class="mono"><?= e((string) $c['replacement_barcode']) ?></span><?php endif; ?> · <?= e(app()->clock->kabulDate((string) $c['replaced_at'])) ?> <?= e(t('by {name}', ['name' => (string) $c['replaced_by_name']])) ?><?php endif; ?></dd>
</dl>
<?php if ($waiting): ?><div class="al al-info mt16"><b><?= e(t('Borrowing is on hold.')) ?></b><span dir="auto"><?= e(t('{name} cannot borrow or renew until the replacement is received.', ['name' => $first])) ?></span></div><?php endif; ?>
</section>
<?php if ($waiting): ?>
<section class="card cb">
<h2><?= e(t('What the member has to do')) ?></h2>
<ol class="ln-list">
<li><?= e(t('Buy the same book: same title, author and edition.')) ?></li>
<li><?= e(t('Hand it in at the library desk.')) ?></li>
<li><?= e(t('A librarian checks it and registers it here. Borrowing opens again.')) ?></li>
</ol>
<p class="hint"><?= e(t('The library takes no money and gives none back.')) ?></p>
</section>
<?php endif; ?>
<section class="card">
<div class="ch"><h2><?= e(t('Activity')) ?></h2></div>
<?php if ($activity === []): ?><div class="empty"><b><?= e(t('No activity yet')) ?></b></div>
<?php else: ?>
<ul class="tl ln-pad">
<?php foreach ($activity as $a): ?><li><time><?= e($a['at']) ?></time><span dir="auto"><?= e($a['text']) ?></span></li>
<?php endforeach; ?>
</ul>
<?php endif; ?>
</section>
</div>
<?php if ($waiting && can('lost.register_replacement')): ?>
<aside class="cs stack">
<section class="card cb">
<h2><?= e(t('Register the replacement')) ?></h2>
<p class="sm mut mt8" dir="auto"><?= e(t('When {name} hands in the book, check it and add it as a new copy of the same book.', ['name' => $first])) ?></p>
<form class="stack mt16" method="post" action="/lost-books/<?= (int) $c['id'] ?>/replacement" novalidate>
<?= csrf_field() ?>
<div><label class="lb" for="sh"><?= e(t('Shelf')) ?></label>
<select class="in" id="sh" name="shelf_id"<?= aria_err('shelf_id') ?>>
<?php foreach ($shelves as $s): ?><option value="<?= (int) $s['id'] ?>"<?= selected(old('shelf_id') === (string) $s['id']) ?>><?= e((string) $s['code']) ?> · <?= e((string) $s['description']) ?></option>
<?php endforeach; ?></select><?= field_error_html('shelf_id') ?></div>
<div><label class="lb" for="cn"><?= e(t('Condition')) ?></label>
<select class="in" id="cn" name="condition"<?= aria_err('condition') ?>>
<?php foreach (['NEW' => 'New', 'GOOD' => 'Good', 'FAIR' => 'Fair'] as $k => $label): ?><option value="<?= $k ?>"<?= selected(old('condition', 'NEW') === $k) ?>><?= e(t($label)) ?></option>
<?php endforeach; ?></select><?= field_error_html('condition') ?></div>
<div><label class="chk"><input type="checkbox" name="same_book" value="1"<?= checked(old('same_book') !== '') ?><?= aria_err('same_book') ?>><?= e(t('I checked that it is the same book')) ?></label><?= field_error_html('same_book') ?></div>
<div><button class="btn" type="submit"><?= e(can('copy.print_label') ? t('Register and print label') : t('Register replacement')) ?></button></div>
</form>
</section>
</aside>
<?php endif; ?>
</div>
