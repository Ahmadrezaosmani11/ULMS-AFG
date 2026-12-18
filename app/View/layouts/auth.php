<?php
/** @var string $content */
use Ulms\Core\View;

$flash = app()->session->pullFlash();
$scripts = (array) ($scripts ?? []);
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= e(($title ?? 'Sign in') . ' · ' . library_name()) ?></title>
<link rel="icon" href="/favicon.svg" type="image/svg+xml">
<link rel="stylesheet" href="<?= e(asset('css/ulms.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
<script src="<?= e(asset('js/boot.js')) ?>"></script>
</head>
<body>
<a class="skip" href="#main">Skip to content</a>
<div class="auth">
<section class="auth-brand">
<a class="brand" href="/catalog"><span class="logo" aria-hidden="true"></span><span class="bn"><?= e(library_name()) ?></span></a>
<div>
<h1><?= e(t('Your university library, in one place.')) ?></h1>
<p class="mt16"><?= e(t('Circulation, catalogue, reservations and lost books for the university library. Sign in to see your loans, or to work at the circulation desk.')) ?></p>
<div class="acts mt24"><a class="btn2" href="/catalog"><?= e(t('Browse the catalogue')) ?></a><span class="sm"><?= e(t('No sign-in needed to search.')) ?></span></div>
</div>
<p class="sm"><?= e(t('University Library Management System')) ?></p>
</section>
<main class="auth-form" id="main">
<div class="auth-card">
<?php foreach ($flash as $f): $bad = $f['type'] === 'err'; ?>
<div class="al <?= $bad ? 'al-bad' : 'al-ok' ?> mb24" role="<?= $bad ? 'alert' : 'status' ?>"><?php if ($f['title'] !== ''): ?><b><?= e($f['title']) ?></b><?php endif; ?><span><?= e($f['message']) ?></span></div>
<?php endforeach; ?>
<?= $content ?>
</div>
</main>
</div>
<script src="<?= e(asset('js/app.js')) ?>" defer></script>
<?php foreach ($scripts as $js): ?><script src="<?= e(asset('js/' . $js)) ?>" defer></script>
<?php endforeach; ?>
</body>
</html>
