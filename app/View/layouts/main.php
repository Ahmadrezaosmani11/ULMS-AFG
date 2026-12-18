<?php
/** @var string $content */
/** @var string|null $title */
use Ulms\Core\Nav;
use Ulms\Core\View;

$actor = app()->actor;
$page = (string) ($page ?? '');
$home = !$actor->isUser() ? '/catalog' : $actor->homePath();
$items = Nav::items($actor);
$staff = $actor->isUser() && $actor->can('dashboard.view');
$flash = app()->session->pullFlash();
$errors = View::shared('errors', []);
$scripts = (array) ($scripts ?? []);
$styles = (array) ($styles ?? []);
$bodyClass = (string) ($body_class ?? '');
$summary = (string) View::shared('summary', 'Please correct the highlighted fields.');
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= e(($title ?? 'Page') . ' · ' . library_name()) ?></title>
<link rel="icon" href="/favicon.svg" type="image/svg+xml">
<link rel="stylesheet" href="<?= e(asset('css/ulms.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
<?php foreach ($styles as $css): ?><link rel="stylesheet" href="<?= e(asset('css/' . $css)) ?>">
<?php endforeach; ?>
<script src="<?= e(asset('js/boot.js')) ?>"></script>
</head>
<body<?= $bodyClass !== '' ? ' class="' . e($bodyClass) . '"' : '' ?>>
<a class="skip" href="#main">Skip to content</a>
<header class="top"><div class="top-in">
<a class="brand" href="<?= e($home) ?>"><span class="logo" aria-hidden="true"></span><span class="bn"><?= e(library_name()) ?></span></a>
<?php if ($items !== []): ?>
<input class="mt" id="mt" type="checkbox" aria-label="Open menu"><label class="menu-btn" for="mt"></label>
<nav class="nav" aria-label="Main">
<?php foreach ($items as $it): ?><a href="<?= e($it['href']) ?>"<?= $it['key'] === $page ? ' aria-current="page"' : '' ?>><?= e(t($it['label'])) ?></a>
<?php endforeach; ?>
<?php if ($staff): ?><a class="mob-only" href="/password/change"<?= $page === 'password' ? ' aria-current="page"' : '' ?>><?= e(t('Change password')) ?></a>
<?php endif; ?>
</nav>
<?php endif; ?>
<div class="who">
<?php if ($actor->isUser()): ?>
<?php if ($staff): ?><a class="who-id" href="/password/change" title="<?= e(t('Change password')) ?>"><b><?= e($actor->fullName) ?></b><small><?= e($actor->roleNames()) ?></small></a>
<?php else: ?><div><b><?= e($actor->fullName) ?></b><small><?= e($actor->roleNames()) ?></small></div><?php endif; ?>
<form class="inline" method="post" action="/logout"><?= csrf_field() ?><button class="btn2 s" type="submit"><?= e(t('Log out')) ?></button></form>
<?php else: ?>
<a class="btn s" href="/login"><?= e(t('Sign in')) ?></a>
<?php endif; ?>
</div>
</div></header>
<main class="main" id="main">
<?php foreach ($flash as $f): $bad = $f['type'] === 'err'; ?>
<div class="al <?= $bad ? 'al-bad' : 'al-ok' ?> mb24 d-print-none" role="<?= $bad ? 'alert' : 'status' ?>"><?php if ($f['title'] !== ''): ?><b><?= e($f['title']) ?></b><?php endif; ?><span><?= e($f['message']) ?></span></div>
<?php endforeach; ?>
<?php if ($errors !== [] && empty($no_error_summary)): ?>
<div class="al al-bad mb24" role="alert"><b><?= e(t($summary)) ?></b>
<ul><?php foreach ($errors as $msg): ?><li><?= e($msg) ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>
<?= $content ?>
</main>
<script src="<?= e(asset('js/app.js')) ?>" defer></script>
<?php if ($actor->isUser()): ?><script src="<?= e(asset('js/confirm.js')) ?>" defer></script>
<?php endif; ?>
<?php foreach ($scripts as $js): ?><script src="<?= e(asset('js/' . $js)) ?>" defer></script>
<?php endforeach; ?>
</body>
</html>
