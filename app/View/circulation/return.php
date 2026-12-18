<?php
/**
 * Return a book (Return board).
 * @var array<string,mixed>|null $result
 * @var string $code
 * @var string|null $error
 * @var string $today
 * @var list<array<string,mixed>> $returned_today
 * @var int $returned_count
 */
?>
<?= partial('circulation/_tabs', ['current' => 'return']) ?>
<div class="ph"><div><h1><?= e(t('Return a book')) ?></h1><p><?= e(t('Scan the copy barcode. The loan and any shelf instruction appear straight away.')) ?></p></div></div>
<div class="two">
<div class="cm stack">
<section class="card cb">
<h2><?= e(t('Scan copy')) ?></h2>
<form method="post" action="/circulation/return" novalidate>
<?= csrf_field() ?>
<div class="fx g12 wr mt16">
<div class="scan grow"><input class="in" id="rc" name="code" type="text" autocomplete="off" autofocus maxlength="40" value="<?= e($code) ?>" aria-label="<?= e(t('Copy barcode')) ?>" placeholder="<?= e(t('Scan copy barcode')) ?>"<?= $error !== null ? ' aria-describedby="rc-err"' : '' ?>></div>
<button class="btn" type="submit"><?= e(t('Return')) ?></button>
</div>
<?php if ($error !== null): ?><div class="al al-bad mt16" id="rc-err" role="alert"><span><?= e($error) ?></span></div><?php endif; ?>
</form>
</section>

<?php if ($result !== null): ?>
<section class="card cb">
<div class="al al-ok" role="status"><b><?= e(t('Returned.')) ?></b><span dir="auto"><?= e((string) $result['title']) ?> · <?= e((string) $result['barcode']) ?></span></div>
<?php if ($result['hold'] !== null): ?>
<div class="al al-info mt16"><b><?= e(t('Place this copy on the hold shelf.')) ?></b><span><?= e(t('It is reserved for {name} ({no}). Hold until {date}.', ['name' => (string) $result['hold']['name'], 'no' => (string) $result['hold']['number'], 'date' => (string) $result['hold']['until']])) ?></span></div>
<?php endif; ?>
<dl class="dl mt24">
<dt><?= e(t('Borrower')) ?></dt><dd><?php if (can('member.view')): ?><a class="lnk" dir="auto" href="/members/<?= (int) $result['member_id'] ?>"><?= e((string) $result['member_name']) ?></a><?php else: ?><span dir="auto"><?= e((string) $result['member_name']) ?></span><?php endif; ?> · <?= e((string) $result['member_number']) ?></dd>
<dt><?= e(t('Checked out')) ?></dt><dd><?= e((string) $result['checked_out']) ?></dd>
<dt><?= e(t('Due')) ?></dt><dd><?= e((string) $result['due']) ?></dd>
<dt><?= e(t('Returned')) ?></dt><dd><?= e((string) $result['returned']) ?><?php if ((int) $result['late'] > 0): ?> <span class="bd warn"><?= e(t('{n} late', ['n' => plural((int) $result['late'], 'day')])) ?></span><?php endif; ?></dd>
</dl>
<?php $first = (string) (preg_split('/\s+/u', trim((string) $result['member_name']))[0] ?? ''); ?>
<p class="hint mt16" dir="auto"><?= e(match ($result['borrower']) {
    'overdue' => t('{name} still has an overdue book, so cannot borrow yet.', ['name' => $first]),
    'inactive' => t('{name} is not an active member, so cannot borrow.', ['name' => $first]),
    'lost' => t('{name} still has a lost book to replace, so cannot borrow yet.', ['name' => $first]),
    default => t('{name} has no other overdue book, so can borrow again.', ['name' => $first]),
}) ?></p>
</section>
<?php if ((int) $result['copy_id'] > 0): ?>
<section class="card cb">
<label class="chk"><input type="checkbox" id="dm" data-damage-toggle><b><?= e(t('This copy came back damaged')) ?></b></label>
<form class="row mt16" id="damage-form" method="post" action="/copies/<?= (int) $result['copy_id'] ?>/condition" novalidate>
<?= csrf_field() ?>
<div class="f"><label class="lb" for="cd"><?= e(t('New condition')) ?></label>
<select class="in" id="cd" name="condition"><option value="FAIR"><?= e(t('Fair')) ?></option><option value="POOR"><?= e(t('Poor')) ?></option></select></div>
<div class="f2"><label class="lb" for="dn"><?= e(t('What is damaged?')) ?></label>
<textarea class="in" id="dn" name="note" maxlength="500" rows="3" dir="auto"></textarea>
<p class="hint"><?= e(t('Saved in the copy history and the audit log.')) ?></p></div>
<div class="acts"><button class="btn" type="submit"><?= e(t('Save condition')) ?></button></div>
</form>
</section>
<?php endif; ?>
<?php endif; ?>
</div>
<aside class="cs stack">
<section class="card">
<div class="ch"><h2><?= e(t('Returned today')) ?></h2><span class="bd gray"><?= (int) $returned_count ?></span></div>
<?php if ($returned_today === []): ?><div class="empty"><b><?= e(t('Nothing returned yet today')) ?></b><?= e(t('Books you return appear here.')) ?></div>
<?php else: ?>
<ul class="tl ln-pad">
<?php foreach ($returned_today as $x): $late = max(0, app()->clock->daysBetween((string) $x['due_date'], app()->clock->kabulDate((string) $x['returned_at']))); ?>
<li><time><?= e(substr(app()->clock->kabul((string) $x['returned_at']), 11, 5)) ?></time><span><b dir="auto"><?= e((string) $x['title']) ?></b><div class="sm mut"><span dir="auto"><?= e((string) $x['full_name']) ?></span> · <?= e($late > 0 ? t('{n} late', ['n' => plural($late, 'day')]) : t('on time')) ?></div></span></li>
<?php endforeach; ?>
</ul>
<?php endif; ?>
</section>
<?php if (can('loan.declare_lost')): ?><p class="sm mut"><?= e(t('Lost a book? Open the loan and choose Declare lost. The member must then hand in the same book again.')) ?></p><?php endif; ?>
</aside>
</div>
