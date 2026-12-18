<?php
/**
 * New reservation in three steps (ReservationCreate board). Step 1 asks for the member (a GET lookup), step 2 picks the title and reserves.
 * @var int $step
 * @var string|null $error
 * @var string $code
 * @var string $q
 * @var array<string,mixed>|null $member
 * @var array<string,mixed>|null $card
 * @var list<array<string,mixed>> $books
 * @var int $book_id
 * @var bool $eligible
 */
$step = (int) $step;
$initials = '';
if ($member !== null) {
    foreach (preg_split('/\s+/u', trim((string) $member['full_name'])) ?: [] as $w) {
        if (mb_strlen($initials) < 2 && $w !== '') {
            $initials .= mb_strtoupper(mb_substr($w, 0, 1));
        }
    }
}
$authorLine = static function (array $b): string {
    $a = $b['authors_list'];
    if ($a === []) { return ''; }
    return count($a) === 1 ? $a[0] : t('{first} and {n} more', ['first' => $a[0], 'n' => count($a) - 1]);
};
?>
<p class="crumbs"><a href="/reservations"><?= e(t('Reservations')) ?></a> / <?= e(t('New reservation')) ?></p>
<div class="ph"><div><h1><?= e(t('New reservation')) ?></h1><p><?= e(t('Reserve a title for a member who is at the desk. Scan their library card to choose the member.')) ?></p></div></div>
<ol class="steps">
<li class="<?= $step === 1 ? 'on' : 'done' ?>"><?= e(t('Member')) ?></li>
<li class="<?= $step === 2 ? 'on' : '' ?>"><?= e(t('Book')) ?></li>
<li><?= e(t('Confirm')) ?></li>
</ol>

<?php if ($step === 1): ?>
<section class="card cb co-narrow">
<h2><?= e(t('Member')) ?></h2>
<?php if ($error !== null): ?><div class="al al-bad mt16" role="alert"><span><?= e($error) ?></span></div><?php endif; ?>
<form method="get" action="/reservations/create" novalidate>
<div class="fx g12 wr mt16">
<div class="scan grow"><input class="in" id="mc" name="member_code" type="text" autocomplete="off" autofocus maxlength="100" value="<?= e($code) ?>" aria-label="<?= e(t('Library card number or member number')) ?>" placeholder="<?= e(t('Scan the library card')) ?>"></div>
<button class="btn" type="submit"><?= e(t('Find member')) ?></button>
</div>
<p class="hint"><?= e(t('Accepts a card number or a member number. A replaced (old) card is rejected.')) ?></p>
</form>
</section>

<?php else: ?>
<div class="two">
<div class="cm stack">
<section class="card cb">
<h2><?= e(t('Member')) ?></h2>
<div class="fx ac g16 wr mt16 rs-who">
<span class="av l" aria-hidden="true"><?= e($initials) ?></span>
<div class="grow"><div class="b" dir="auto"><?= e((string) $member['full_name']) ?></div>
<div class="sm mut"><?= e((string) $member['member_number']) ?> · <?= e(t(\Ulms\Repository\MemberRepository::TYPES[$member['member_type']] ?? (string) $member['member_type'])) ?> · <span dir="auto"><?= e((string) $member['department']) ?></span></div></div>
<span class="bd ok"><?= e(t('Card active')) ?></span>
<span class="bd <?= $eligible ? 'ok' : 'bad' ?>"><?= e($eligible ? t('Membership active') : t('Membership not active')) ?></span>
<a class="btn2 s" href="/reservations/create"><?= e(t('Change member')) ?></a>
</div>
<?php if (!$eligible): ?><div class="al al-bad mt16" role="alert"><b><?= e(t('This member cannot reserve now.')) ?></b><span><?= e(t('MEMBER_INACTIVE')) ?></span></div><?php endif; ?>
</section>
<section class="card cb">
<h2><?= e(t('Book')) ?></h2>
<form class="mt16" method="get" action="/reservations/create">
<input type="hidden" name="member_code" value="<?= e($code) ?>">
<div class="fx g12 wr"><div class="search grow"><input class="in" name="q" type="search" maxlength="100" autocomplete="off" value="<?= e($q) ?>" aria-label="<?= e(t('Search by title, author or ISBN')) ?>" placeholder="<?= e(t('Search by title, author or ISBN')) ?>"></div><button class="btn2" type="submit"><?= e(t('Search')) ?></button></div>
</form>
<p class="hint"><?= e(t('Only titles with every copy out can be reserved.')) ?></p>
<?php if ($error !== null): ?><div class="al al-bad mt16" role="alert"><span><?= e($error) ?></span></div><?php endif; ?>
<form id="resform" class="rs-pick mt16" method="post" action="/reservations/create" novalidate>
<?= csrf_field() ?><input type="hidden" name="member_code" value="<?= e($code) ?>"><input type="hidden" name="q" value="<?= e($q) ?>">
<?php foreach ($books as $b): $dis = $b['reason'] !== null || !$eligible; ?>
<label class="ck"<?= $dis ? ' aria-disabled="true"' : '' ?>>
<input type="radio" name="book_id" value="<?= (int) $b['id'] ?>" data-title="<?= e((string) $b['title']) ?>" data-queue="<?= (int) $b['queued'] + 1 ?>"<?= $dis ? ' disabled' : '' ?><?= !$dis && (int) $b['id'] === $book_id ? ' checked' : '' ?>>
<span><b dir="auto"><?= e((string) $b['title']) ?></b>
<span class="hint" dir="auto"><?php if ($b['reason'] !== null): ?><?= e(t($b['reason'])) ?><?php else: ?><?= e(trim($authorLine($b) . ' · ' . $b['publication_year'] . ' · ' . ((int) $b['waiting'] === 0 ? t('nobody waiting') : t('{n} waiting', ['n' => (int) $b['waiting']])), ' ·')) ?><?php endif; ?></span></span>
<?php if (!$b['is_active']): ?><span class="bd gray"><?= e(t('Inactive')) ?></span>
<?php else: ?><span class="bd <?= (int) $b['available'] > 0 ? 'ok' : 'warn' ?>"><?= e(t('{a} of {c} available', ['a' => (int) $b['available'], 'c' => (int) $b['circulating']])) ?></span><?php endif; ?>
</label>
<?php endforeach; ?>
<?php if ($books === []): ?><div class="empty"><b><?= e(t('No title to reserve')) ?></b><?= e($q === '' ? t('No title has every copy out right now. Search by name to see a title.') : t('No title matches this search.')) ?></div><?php endif; ?>
</form>
</section>
</div>
<aside class="cs stack">
<section class="card cb">
<h2><?= e(t('Summary')) ?></h2>
<dl class="dl mt16">
<dt><?= e(t('Member')) ?></dt><dd dir="auto"><?= e((string) $member['full_name']) ?></dd>
<dt><?= e(t('Title')) ?></dt><dd dir="auto" data-sum-title><?= e(t('Choose a title')) ?></dd>
<dt><?= e(t('Queue')) ?></dt><dd data-sum-queue>—</dd>
<dt><?= e(t('Made by')) ?></dt><dd dir="auto"><?= e(t('{name}, for the member', ['name' => (string) app()->actor->fullName])) ?></dd>
</dl>
<div class="acts mt24"><button class="btn" type="submit" form="resform"<?= $eligible ? '' : ' disabled' ?>><?= e(t('Reserve')) ?></button><a class="btn2" href="/reservations"><?= e(t('Cancel')) ?></a></div>
</section>
<p class="sm mut"><?= e(t('The reservation is recorded as made on behalf of the member. Members can also reserve for themselves from the catalogue.')) ?></p>
</aside>
</div>
<?php endif; ?>
