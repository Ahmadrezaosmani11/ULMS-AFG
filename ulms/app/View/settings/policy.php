<?php
/**
 * @var array{loan_period_days:int,max_active_loans:int,max_renewals:int,hold_shelf_days:int} $policy
 * @var array<string,mixed>|null $meta
 * @var bool $editable
 * @var bool $has_system
 * @var list<array{when:string,who:string,text:string}> $changes
 */
$fields = [
    ['loan_period_days', 'lp', 'Loan period (days)', 'How long a member may keep a book. 1 to 90.'],
    ['max_active_loans', 'ml', 'Books at once', 'Most books one member can have out. 1 to 20.'],
    ['max_renewals', 'mr', 'Renewals per loan', 'How often a loan can be extended. 0 turns renewals off. 0 to 5.'],
    ['hold_shelf_days', 'hd', 'Hold shelf (days)', 'How long a reserved book waits for the member. 1 to 14.'],
];
?>
<?php if (!$editable): ?>
<div class="ph"><div><h1><?= e(t('Settings')) ?></h1><p><?= e(t('Names and texts printed on library cards, and how long a session stays open.')) ?></p></div></div>
<nav class="tabs" aria-label="<?= e(t('Settings')) ?>">
<?php if ($has_system): ?><a href="/settings/system"><?= e(t('System settings')) ?></a><?php endif; ?>
<a href="/settings/policy" aria-current="page"><?= e(t('Library policy (view only)')) ?></a>
</nav>
<div class="two"><div class="cm">
<section class="card cb">
<h2><?= e(t('Current policy')) ?></h2>
<dl class="dl mt16">
<dt><?= e(t('Loan period')) ?></dt><dd><?= e(plural($policy['loan_period_days'], 'day')) ?></dd>
<dt><?= e(t('Books at once')) ?></dt><dd><?= (int) $policy['max_active_loans'] ?></dd>
<dt><?= e(t('Renewals per loan')) ?></dt><dd><?= (int) $policy['max_renewals'] ?></dd>
<dt><?= e(t('Hold shelf')) ?></dt><dd><?= e(plural($policy['hold_shelf_days'], 'day')) ?></dd>
</dl>
<div class="al al-info mt16"><b><?= e(t('View only.')) ?></b><span><?= e(t('The Library Manager changes the policy. Every change is written to the audit log.')) ?></span></div>
<?php if (can('audit.view')): ?><div class="mt16"><a class="btn2" href="/audit"><?= e(t('See policy changes in the audit log')) ?></a></div><?php endif; ?>
</section>
</div></div>
<?php else: ?>
<div class="ph"><div><h1><?= e(t('Library policy')) ?></h1><p><?= e(t('The four rules that decide how borrowing works. Only the Library Manager can change them.')) ?></p></div></div>
<div class="two">
<div class="cm">
<form class="card fs" method="post" action="/settings/policy" novalidate data-policy-form>
<?= csrf_field() ?>
<div class="row">
<?php foreach ($fields as [$key, $id, $label, $hint]): ?>
<div class="f"><label class="lb" for="<?= $id ?>"><?= e(t($label)) ?></label><input class="in" id="<?= $id ?>" name="<?= $key ?>" type="text" inputmode="numeric" value="<?= e(old($key, (string) $policy[$key])) ?>" autocomplete="off" data-policy="<?= $key ?>" required<?= aria_err($key, $id . '-h') ?>><?= field_error_html($key) ?><p class="hint" id="<?= $id ?>-h"><?= e(t($hint)) ?></p></div>
<?php endforeach; ?>
</div>
<div class="acts mt24"><button class="btn" type="submit"><?= e(t('Save policy')) ?></button><a class="btn2" href="/settings/policy"><?= e(t('Reset')) ?></a></div>
<p class="hint"><?= e(t('New values apply from the next check-out or renewal. Due dates that are already set do not change. Every change is written to the audit log.')) ?></p>
</form>
</div>
<aside class="cs stack">
<section class="card cb">
<h2><?= e(t('What members will see')) ?></h2>
<ul class="pv mt8" aria-live="polite">
<li data-pv="1"><?= e(t('You can borrow up to {n} books for {d} days.', ['n' => $policy['max_active_loans'], 'd' => $policy['loan_period_days']])) ?></li>
<li data-pv="2"><?= e($policy['max_renewals'] === 0 ? t('Renewals are turned off.') : t('Each loan can be renewed up to {n} times when nobody is waiting for the book.', ['n' => $policy['max_renewals']])) ?></li>
<li data-pv="3"><?= e(t('A reserved book waits for you on the hold shelf for {n} days.', ['n' => $policy['hold_shelf_days']])) ?></li>
<li><?= e(t('A member with an overdue book cannot borrow or renew until it is returned.')) ?></li>
</ul>
</section>
<section class="card">
<div class="ch"><h2><?= e(t('Recent changes')) ?></h2><?php if (can('audit.view')): ?><a class="lnk sm" href="/audit"><?= e(t('Audit log')) ?></a><?php endif; ?></div>
<ul class="tl tl-pad tl-narrow">
<?php foreach ($changes as $c): ?><li><time><?= e($c['when']) ?></time><span><b dir="auto"><?= e($c['who']) ?></b> <?= e($c['text']) ?></span></li>
<?php endforeach; ?>
<?php if ($changes === []): ?><li><span class="mut"><?= e(t('No changes yet.')) ?></span></li><?php endif; ?>
</ul>
</section>
</aside>
</div>
<?php endif; ?>
