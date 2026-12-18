<?php
/** @var string $content */
// Print pages (library card, copy labels, temp-password slip): no header, white page, print button handled by app.js.
$scripts = (array) ($scripts ?? []);
$styles = (array) ($styles ?? []);
$flash = app()->session->pullFlash();
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= e(($title ?? 'Print') . ' · ' . library_name()) ?></title>
<link rel="stylesheet" href="<?= e(asset('css/ulms.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
<?php foreach ($styles as $css): ?><link rel="stylesheet" href="<?= e(asset('css/' . $css)) ?>">
<?php endforeach; ?>
<script src="<?= e(asset('js/boot.js')) ?>"></script>
</head>
<body class="<?= e((string) ($body_class ?? 'print-page')) ?>">
<a class="skip" href="#main">Skip to content</a>
<main class="main" id="main">
<?php foreach ($flash as $f): $bad = $f['type'] === 'err'; ?>
<div class="al <?= $bad ? 'al-bad' : 'al-ok' ?> mb24 d-print-none" role="<?= $bad ? 'alert' : 'status' ?>"><?php if ($f['title'] !== ''): ?><b><?= e($f['title']) ?></b><?php endif; ?><span><?= e($f['message']) ?></span></div>
<?php endforeach; ?>
<?= $content ?>
</main>
<script src="<?= e(asset('js/app.js')) ?>" defer></script>
<?php foreach ($scripts as $js): ?><script src="<?= e(asset('js/' . $js)) ?>" defer></script>
<?php endforeach; ?>
</body>
</html>
