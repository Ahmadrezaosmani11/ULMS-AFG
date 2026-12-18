<?php
/**
 * Audit log (Audit board).
 * @var array{q:string,area:string,from:string,to:string,error:?string} $f
 * @var array<string,string> $areas
 * @var \Ulms\Core\Paginator $pg
 * @var list<array<string,mixed>> $rows
 */
/** The Details column: the reason first, then a few plain facts from the entry. Ids, lists and secrets are never shown (secrets are never stored). */
$details = static function (array $r): array {
    $out = [];
    if ($r['success'] === false || $r['success'] === 'f') {
        $out[] = t('Did not succeed.');
    }
    if ($r['reason'] !== null && $r['reason'] !== '') {
        $out[] = t('Reason: {reason}', ['reason' => (string) $r['reason']]);
    }
    foreach ($r['details'] as $k => $v) {
        if (count($out) >= 5) {
            break;
        }
        if (!is_scalar($v) || $v === '' || $v === null || str_ends_with((string) $k, '_id') || $k === 'id') {
            continue;
        }
        $label = ucfirst(str_replace('_', ' ', (string) $k));
        $out[] = $label . ': ' . (is_bool($v) ? ($v ? t('yes') : t('no')) : (string) $v);
    }
    return $out;
};
$person = static function (array $r): string {
    if ($r['actor_type'] === 'SYSTEM') {
        return t('System');
    }
    if ($r['actor_type'] === 'ANONYMOUS' || $r['full_name'] === null) {
        return t('Not signed in');
    }
    return (string) $r['full_name'];
};
?>
<div class="ph"><div><div class="fx ac g12 wr"><h1><?= e(t('Audit log')) ?></h1><span class="bd gray"><?= e(t('Append-only')) ?></span></div><p><?= e(t('Who did what, and when. Entries are written by the system. Nobody can edit or delete them, not even the System Admin.')) ?></p></div></div>
<section class="card">
<form class="bar au-bar" method="get" action="/audit">
<div class="f au-q"><label class="lb" for="q"><?= e(t('Search')) ?></label><div class="search"><input class="in" id="q" name="q" type="search" maxlength="100" autocomplete="off" placeholder="<?= e(t('Person, action, member or case number')) ?>" value="<?= e($f['q']) ?>"></div></div>
<div class="f"><label class="lb" for="ca"><?= e(t('Area')) ?></label><select class="in" id="ca" name="area">
<?php foreach ($areas as $k => $label): ?><option value="<?= e($k) ?>"<?= $f['area'] === $k ? ' selected' : '' ?>><?= e(t($label)) ?></option>
<?php endforeach; ?></select></div>
<div class="f"><label class="lb" for="fr"><?= e(t('From')) ?></label><input class="in" id="fr" name="from" type="date" value="<?= e($f['from']) ?>"></div>
<div class="f"><label class="lb" for="to"><?= e(t('To')) ?></label><input class="in" id="to" name="to" type="date" value="<?= e($f['to']) ?>"></div>
<button class="btn2" type="submit"><?= e(t('Apply')) ?></button>
</form>
<?php if ($f['error'] !== null): ?><div class="al al-bad rp-err" role="alert"><span><?= e($f['error']) ?></span></div><?php endif; ?>
<p class="sm mut au-count" aria-live="polite"><?= e(plural($pg->total, t('entry'), t('entries'))) ?></p>
<div class="tw">
<table class="t" role="table">
<thead role="rowgroup"><tr role="row"><th scope="col" class="desc" role="columnheader"><?= e(t('Time')) ?></th><th scope="col" role="columnheader"><?= e(t('Person')) ?></th><th scope="col" role="columnheader"><?= e(t('Action')) ?></th><th scope="col" role="columnheader"><?= e(t('About')) ?></th><th scope="col" role="columnheader"><?= e(t('Details')) ?></th></tr></thead>
<tbody role="rowgroup">
<?php foreach ($rows as $r): ?>
<tr role="row"><td class="nw" data-label="<?= e(t('Time')) ?>" role="cell"><?= e(app()->clock->kabul((string) $r['occurred_at'])) ?></td><td data-label="<?= e(t('Person')) ?>" role="cell"><b dir="auto"><?= e($person($r)) ?></b></td><td data-label="<?= e(t('Action')) ?>" role="cell"><span class="kbd mono"><?= e((string) $r['action']) ?></span></td><td data-label="<?= e(t('About')) ?>" role="cell"><span dir="auto"><?= e((string) $r['summary']) ?></span></td><td class="au-det" data-label="<?= e(t('Details')) ?>" role="cell"><?php foreach ($details($r) as $line): ?><span class="sm" dir="auto"><?= e($line) ?></span><?php endforeach; ?></td></tr>
<?php endforeach; ?>
<?php if ($rows === []): ?><tr role="row"><td colspan="5" role="cell"><div class="empty"><b><?= e(t('No entries match')) ?></b><?= e(t('Try another word, area or date range.')) ?></div></td></tr><?php endif; ?>
</tbody>
</table>
</div>
<?= partial('partials/pager', ['pg' => $pg, 'noun' => 'entries', 'path' => '/audit', 'query' => ['q' => $f['q'] !== '' ? $f['q'] : null, 'area' => $f['area'] !== 'all' ? $f['area'] : null, 'from' => $f['from'] !== '' ? $f['from'] : null, 'to' => $f['to'] !== '' ? $f['to'] : null]]) ?>
</section>
