<?php
/**
 * Check out in three steps (Checkout board). One form carries the member and the basket; the server checks every rule again at each step.
 * @var int $step 1 member, 2 books, 3 done
 * @var string|null $error
 * @var string $member_input
 * @var array<string,mixed> $member
 * @var array<string,mixed> $card
 * @var array{active:bool,overdue:int,lost:int,open:int,max:int} $checks
 * @var string|null $blocked
 * @var list<array{id:int,barcode:string,book_id:int,title:string,authors:string}> $basket
 * @var string $due
 * @var int $loan_days
 * @var array<string,mixed> $result
 */
$step = (int) $step;
$initials = '';
if ($step === 2) {
    foreach (preg_split('/\s+/u', trim((string) $member['full_name'])) ?: [] as $w) {
        if (mb_strlen($initials) < 2 && $w !== '') {
            $initials .= mb_strtoupper(mb_substr($w, 0, 1));
        }
    }
}
?>
<?= partial('circulation/_tabs', ['current' => 'checkout']) ?>
<div class="ph"><div><h1><?= e(t('Check out')) ?></h1><p><?= e(t('Lend books to a member in three steps.')) ?></p></div></div>
<ol class="steps">
<li class="<?= $step === 1 ? 'on' : 'done' ?>"><?= e(t('Member')) ?></li>
<li class="<?= $step === 1 ? '' : ($step === 2 ? 'on' : 'done') ?>"><?= e(t('Books')) ?></li>
<li class="<?= $step === 3 ? 'done' : '' ?>"><?= e(t('Confirm')) ?></li>
</ol>

<?php if ($step === 1): ?>
<section class="card cb co-narrow">
<h2><?= e(t('Member')) ?></h2>
<?php if ($error !== null): ?><div class="al al-bad mt16" role="alert"><span><?= e($error) ?></span></div><?php endif; ?>
<form method="post" action="/circulation/checkout" novalidate>
<?= csrf_field() ?><input type="hidden" name="action" value="member">
<div class="fx g12 wr mt16">
<div class="scan grow"><input class="in" id="mb" name="member" type="text" autocomplete="off" autofocus maxlength="100" value="<?= e($member_input) ?>" aria-label="<?= e(t('Library card number, member number or email')) ?>" placeholder="<?= e(t('Scan the library card')) ?>"></div>
<button class="btn" type="submit"><?= e(t('Find member')) ?></button>
</div>
<p class="hint"><?= e(t('Scan the library card, or type the member number or email.')) ?></p>
</form>
</section>

<?php elseif ($step === 3): ?>
<section class="card cb co-narrow">
<div class="al al-ok" role="status"><b><?= e(t('Checked out.')) ?></b><span><?= e(t('{n} to {name}. Due {date}.', ['n' => plural((int) $result['count'], 'book'), 'name' => (string) $result['member_name'], 'date' => (string) $result['due']])) ?></span></div>
<ul class="tl mt16">
<?php foreach ($result['books'] as $b): ?>
<li><div class="grow"><b dir="auto"><?= e((string) $b['title']) ?></b><div class="sm mut mono"><?= e((string) $b['barcode']) ?></div></div><span class="bd blue"><?= e(t('Due {date}', ['date' => (string) $result['due']])) ?></span></li>
<?php endforeach; ?>
</ul>
<div class="acts mt24">
<a class="btn" href="/circulation/checkout"><?= e(t('Check out to another member')) ?></a>
<?php if (can('loan.view')): ?><a class="btn2" href="<?= e(url('/loans', ['member' => (string) $result['member_number']])) ?>"><?= e(t('View loans')) ?></a><?php endif; ?>
</div>
</section>

<?php else: ?>
<form method="post" action="/circulation/checkout" class="two" novalidate>
<?= csrf_field() ?>
<input type="hidden" name="member_id" value="<?= (int) $member['id'] ?>">
<?php foreach ($basket as $b): ?><input type="hidden" name="copy_ids[]" value="<?= (int) $b['id'] ?>">
<?php endforeach; ?>
<div class="cm stack">
<section class="card cb">
<h2><?= e(t('Member')) ?></h2>
<div class="fx ac g16 wr mt16">
<span class="av l" aria-hidden="true"><?= e($initials) ?></span>
<div class="grow">
<div class="b" dir="auto"><?= e((string) $member['full_name']) ?></div>
<div class="sm mut"><?= e((string) $member['member_number']) ?> · <?= e(t(\Ulms\Repository\MemberRepository::TYPES[$member['member_type']] ?? (string) $member['member_type'])) ?> · <span dir="auto"><?= e((string) $member['department']) ?></span></div>
<div class="sm mut"><?= e(t('Card {n}', ['n' => (string) $card['card_number']])) ?> · <?= e(t('valid until {date}', ['date' => (string) $member['valid_until']])) ?></div>
</div>
<a class="btn2 s" href="/circulation/checkout"><?= e(t('Change member')) ?></a>
</div>
<div class="fx wr mt16 co-rules">
<span class="rule <?= $checks['active'] ? 'ok' : 'bad' ?>"><?= e(t('Membership active')) ?></span>
<span class="rule <?= $checks['overdue'] === 0 ? 'ok' : 'bad' ?>"><?= e(t('No overdue loans')) ?></span>
<span class="rule <?= $checks['lost'] === 0 ? 'ok' : 'bad' ?>"><?= e(t('No lost book waiting for replacement')) ?></span>
</div>
<?php if ($blocked !== null): ?><div class="al al-bad mt16" role="alert"><b><?= e(t('This member cannot borrow now.')) ?></b><span><?= e($blocked) ?></span></div><?php endif; ?>
</section>

<?php if ($blocked === null): ?>
<section class="card">
<div class="ch"><h2><?= e(t('Books to check out')) ?></h2><span class="bd gray"><?= e(plural(count($basket), 'book')) ?></span></div>
<div class="cb">
<div class="fx g12 wr">
<div class="scan grow"><input class="in" id="sc" name="scan" type="text" autocomplete="off" autofocus maxlength="40" placeholder="<?= e(t('Scan copy barcode')) ?>" aria-label="<?= e(t('Copy barcode')) ?>"<?= $error !== null ? ' aria-describedby="sc-err"' : '' ?>></div>
<button class="btn" type="submit" name="action" value="add"><?= e(t('Add')) ?></button>
</div>
<p class="hint"><?= e(t('Press Enter after scanning.')) ?></p>
<?php if ($error !== null): ?><div class="al al-warn mt16" id="sc-err" role="alert"><span><?= e($error) ?></span></div><?php endif; ?>
</div>
<?php if ($basket !== []): ?>
<ul class="tl co-list">
<?php foreach ($basket as $b): ?>
<li>
<div class="grow"><b dir="auto"><?= e((string) $b['title']) ?></b><?php if ($b['authors'] !== ''): ?><div class="sm mut" dir="auto"><?= e((string) $b['authors']) ?></div><?php endif; ?><div class="sm mut mono"><?= e((string) $b['barcode']) ?></div></div>
<span class="bd blue"><?= e(t('Due {date}', ['date' => $due])) ?></span>
<button class="btn2 s" type="submit" name="remove" value="<?= (int) $b['id'] ?>"><?= e(t('Remove')) ?><span class="sr"> <?= e((string) $b['title']) ?></span></button>
</li>
<?php endforeach; ?>
</ul>
<?php else: ?><div class="empty"><b><?= e(t('No books scanned yet')) ?></b><?= e(t('Scan a copy barcode to add it.')) ?></div><?php endif; ?>
</section>
<?php endif; ?>
</div>
<aside class="cs stack">
<section class="card cb">
<h2><?= e(t('Summary')) ?></h2>
<dl class="dl mt16">
<dt><?= e(t('Member')) ?></dt><dd dir="auto"><?= e((string) $member['full_name']) ?></dd>
<dt><?= e(t('Books')) ?></dt><dd><?= count($basket) ?></dd>
<dt><?= e(t('Due date')) ?></dt><dd><?= e($due) ?> <span class="sm mut">(<?= e(plural($loan_days, 'day')) ?>)</span></dd>
</dl>
<?php $total = $checks['open'] + count($basket); ?>
<div class="mt16"><div class="fx jb sm"><span><?= e(t('Loans after checkout')) ?></span><b><?= e(t('{n} of {max}', ['n' => $total, 'max' => $checks['max']])) ?></b></div>
<progress class="meter mt8" value="<?= min($total, $checks['max']) ?>" max="<?= (int) $checks['max'] ?>"><?= e(t('{n} of {max}', ['n' => $total, 'max' => $checks['max']])) ?></progress></div>
<div class="acts mt24">
<?php if ($basket !== [] && $blocked === null): ?><button class="btn" type="submit" name="action" value="confirm"><?= e(t('Check out {n}', ['n' => plural(count($basket), 'book')])) ?></button>
<?php else: ?><button class="btn" type="button" disabled><?= e(t('Check out')) ?></button><?php endif; ?>
<a class="btn2" href="/circulation/checkout"><?= e(t('Cancel')) ?></a>
</div>
</section>
<p class="sm mut"><?= e(t('Each loan can be renewed while the member has no overdue book. The member sees the due dates under My account.')) ?></p>
</aside>
</form>
<?php endif; ?>
