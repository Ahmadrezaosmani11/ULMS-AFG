<?php
/**
 * List footer (UI-11): "N of M things shown" and the page links.
 * @var \Ulms\Core\Paginator $pg
 * @var string $noun         e.g. "accounts"
 * @var string $path         e.g. "/users"
 * @var array<string,mixed> $query  the current filters (page is added here)
 */
$query = (array) ($query ?? []);
$shown = max(0, $pg->to() - $pg->from() + 1);
if ($pg->total === 0) {
    $shown = 0;
}
$link = static function (int $page) use ($path, $query, $pg): string {
    return url($path, array_merge($query, ['page' => $page > 1 ? $page : null, 'per_page' => $pg->perPage !== \Ulms\Core\Paginator::DEFAULT_SIZE ? $pg->perPage : null]));
};
$pages = [];
for ($i = 1; $i <= $pg->pages; $i++) {
    if ($i === 1 || $i === $pg->pages || abs($i - $pg->page) <= 2) {
        $pages[] = $i;
    }
}
?>
<div class="pg"><span><?= e(t('{n} of {total} {noun} shown', ['n' => $shown, 'total' => $pg->total, 'noun' => t($noun)])) ?></span>
<?php if ($pg->pages > 1): ?>
<nav aria-label="<?= e(t('Pages')) ?>">
<?php if ($pg->page > 1): ?><a href="<?= e($link($pg->page - 1)) ?>" rel="prev"><?= e(t('Previous')) ?></a><?php endif; ?>
<?php $prev = 0; foreach ($pages as $i): if ($i - $prev > 1): ?><span class="pg-gap" aria-hidden="true">…</span><?php endif; $prev = $i; ?>
<a href="<?= e($link($i)) ?>"<?= $i === $pg->page ? ' aria-current="page"' : '' ?>><?= $i ?></a>
<?php endforeach; ?>
<?php if ($pg->page < $pg->pages): ?><a href="<?= e($link($pg->page + 1)) ?>" rel="next"><?= e(t('Next')) ?></a><?php endif; ?>
</nav>
<?php endif; ?>
</div>
