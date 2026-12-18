<?php
/**
 * One page per catalogue list; the tabs switch between lists (Lookups board).
 * @var string $type
 * @var array<string,mixed> $cfg
 * @var array<string,array<string,mixed>> $tabs
 * @var list<array<string,mixed>> $rows
 * @var int $edit        row shown as an edit form (0 = none)
 * @var string $err_form 'add' or 'rename:ID' when a form was rejected
 */
$fields = array_keys($cfg['fields']);
$labels = ['full_name' => 'Name', 'name' => 'Name', 'code' => 'Shelf code', 'room' => 'Room', 'section' => 'Section'];
$input = static function (string $name, string $form, array $cfg, string $value, string $idp) use ($err_form, $labels): string {
    $max = (int) $cfg['fields'][$name];
    $opt = $name === 'section';
    $val = $err_form === $form ? old($name, $value) : $value;
    $err = $err_form === $form ? field_err($name) : '';
    $id = $idp . '-' . $name;
    return '<div class="f"><label class="lb" for="' . e($id) . '">' . e(t($labels[$name])) . ($opt ? ' <i>(' . e(t('optional')) . ')</i>' : '') . '</label>'
        . '<input class="in" id="' . e($id) . '" name="' . e($name) . '" type="text" maxlength="' . $max . '" dir="auto"' . ($opt ? '' : ' required') . ' value="' . e($val) . '"'
        . ($err !== '' ? ' aria-invalid="true" aria-describedby="' . e($id) . '-err"' : '') . '>'
        . ($err !== '' ? '<div class="err" id="' . e($id) . '-err">' . e($err) . '</div>' : '') . '</div>';
};
?>
<div class="ph"><div><h1><?= e(t('Catalogue lists')) ?></h1><p><?= e(t('Authors, publishers, categories and shelves. Choose from these lists when you add a book or a copy.')) ?></p></div></div>
<nav class="tabs" aria-label="<?= e(t('Lists')) ?>">
<?php foreach ($tabs as $k => $tab): ?><a href="/lookups/<?= e($k) ?>"<?= $k === $type ? ' aria-current="page"' : '' ?>><?= e(t($tab['title'])) ?></a>
<?php endforeach; ?>
</nav>
<div class="two">
<div class="cm stack">
<section class="card">
<div class="ch"><h2><?= e(t($cfg['title'])) ?></h2><span class="bd gray"><?= count($rows) ?></span></div>
<ul class="lk">
<?php foreach ($rows as $r): $rid = (int) $r['id']; ?>
<li class="lkr">
<?php if ($edit === $rid): ?>
<form class="frm" method="post" action="/lookups/<?= e($type) ?>" novalidate>
<?= csrf_field() ?><input type="hidden" name="action" value="rename"><input type="hidden" name="id" value="<?= $rid ?>">
<div class="row">
<?php foreach ($fields as $name): ?><?= $input($name, 'rename:' . $rid, $cfg, (string) $r[$name], 'ed' . $rid) ?>
<?php endforeach; ?>
</div>
<div class="acts mt8"><button class="btn s" type="submit"><?= e(t('Save')) ?></button><a class="btn2 s" href="/lookups/<?= e($type) ?>"><?= e(t('Cancel')) ?></a></div>
</form>
<?php else: ?>
<div class="fx ac g16 wr jb">
<div><b dir="auto"><?= e((string) $r['label']) ?></b><div class="sm mut"><?= $r['used'] > 0 ? e(t($r['used'] === 1 ? 'Used by 1 ' . $cfg['unit'] : 'Used by {n} ' . $cfg['unit'] . 's', ['n' => $r['used']])) : e(t('Not used yet')) ?></div></div>
<div class="acts"><a class="lnk" href="/lookups/<?= e($type) ?>?edit=<?= $rid ?>"><?= e(t('Rename')) ?><span class="sr"> <?= e((string) $r['label']) ?></span></a>
<?php if ($r['used'] === 0): ?><form class="inl" method="post" action="/lookups/<?= e($type) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="remove"><input type="hidden" name="id" value="<?= $rid ?>"><button class="lnk lnk-bad" type="submit"><?= e(t('Remove')) ?><span class="sr"> <?= e((string) $r['label']) ?></span></button></form>
<?php else: ?><span class="sm mut"><?= e(t('In use, cannot be removed')) ?></span><?php endif; ?></div>
</div>
<?php endif; ?>
</li>
<?php endforeach; ?>
<?php if ($rows === []): ?><li class="lkr"><div class="empty"><b><?= e(t('The list is empty')) ?></b><?= e(t('Add the first one on the right.')) ?></div></li><?php endif; ?>
</ul>
</section>
</div>
<aside class="cs stack">
<section class="card cb">
<h2 class="rs-t"><?= e(t('Add')) ?> <?= e(t($cfg['one'])) ?></h2>
<form class="frm mt16" method="post" action="/lookups/<?= e($type) ?>" novalidate>
<?= csrf_field() ?><input type="hidden" name="action" value="add">
<?php foreach ($fields as $name): ?><?= $input($name, 'add', $cfg, '', 'add') ?>
<?php endforeach; ?>
<button class="btn btn-wide gap14" type="submit"><?= e(t('Add')) ?></button>
</form>
</section>
<section class="card cb">
<h2 class="rs-t"><?= e(t('Good to know')) ?></h2>
<ul class="gk mt16">
<li><?= e(t('Names are unique. Capital letters do not make a name different.')) ?></li>
<li><?= e(t('Renaming changes the name everywhere it is used.')) ?></li>
<li><?= e(t('An entry that is in use cannot be removed.')) ?></li>
</ul>
</section>
</aside>
</div>
