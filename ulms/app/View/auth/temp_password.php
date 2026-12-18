<?php
/**
 * One-time display of a temporary password (SEC-20, FR-A10).
 * @var string $pw
 * @var array<string,mixed> $info kind (member|staff), name, number, username, intro, back_url, back_label, next (list of [label, url])
 */
$next = (array) ($info['next'] ?? []);
?>
<?php if (!empty($info['crumb'])): ?><p class="crumbs d-print-none"><?= e((string) $info['crumb']) ?></p><?php endif; ?>
<?php if (!empty($info['intro'])): ?><div class="al al-ok mb24 d-print-none" role="status"><b><?= e((string) $info['intro']) ?></b><?php if (!empty($info['intro_detail'])): ?><span><?= e((string) $info['intro_detail']) ?></span><?php endif; ?></div><?php endif; ?>
<div class="two">
<div class="cm">
<article class="card cb slip" aria-label="<?= e(t('Temporary password slip')) ?>">
<div class="fx ac g12"><span class="logo" aria-hidden="true"></span><b class="slip-lib"><?= e(library_name()) ?></b></div>
<h1 class="mt24 slip-h"><?= e(t('Temporary password')) ?></h1>
<p class="mut mt8"><?= e(t($info['kind'] === 'member' ? 'Give this slip to the member in person. The password is shown only once.' : 'Give this slip to the user in person. The password is shown only once.')) ?></p>
<dl class="dl mt24">
<dt><?= e(t($info['kind'] === 'member' ? 'Member' : 'User')) ?></dt><dd dir="auto"><?= e((string) $info['name']) ?><?= !empty($info['number']) ? ' · ' . e((string) $info['number']) : '' ?></dd>
<dt><?= e(t('Username')) ?></dt><dd><?= e((string) $info['username']) ?></dd>
<dt><?= e(t('Password')) ?></dt><dd><span class="pw" id="tp" aria-label="<?= e(t('Temporary password')) ?>"><?= e($pw) ?></span></dd>
</dl>
<ol>
<li><?= e(t('Sign in on the library website with the email and password above.')) ?></li>
<li><?= e(t('Choose your own password. It must have at least 8 characters.')) ?></li>
<li><?= e(t('Keep your new password to yourself.')) ?></li>
</ol>
</article>
</div>
<aside class="cs stack d-print-none">
<section class="card cb">
<h2><?= e(t('Hand it over')) ?></h2>
<p class="sm mut mt8"><?= e(t('Print the slip, or copy the password if the person is waiting at the desk.')) ?></p>
<div class="stack mt16 gap10"><button class="btn hidden-nojs" type="button" data-copy="#tp" data-copied="<?= e(t('Copied')) ?>"><?= e(t('Copy password')) ?></button><button class="btn2 hidden-nojs" id="print-btn" type="button" data-print><?= e(t('Print slip')) ?></button></div>
<p class="sm mt8" role="status" data-copy-note></p>
</section>
<div class="al al-warn"><b><?= e(t('Shown once.')) ?></b><span><?= e(t('When you leave this page the password cannot be shown again. If it is lost, reset it again from the profile page.')) ?></span></div>
<?php if ($next !== []): ?>
<section class="card cb">
<h2><?= e(t('Next')) ?></h2>
<div class="stack mt16 gap10">
<?php foreach ($next as [$label, $href]): ?><a class="btn2" href="<?= e((string) $href) ?>"><?= e(t((string) $label)) ?></a>
<?php endforeach; ?>
</div>
</section>
<?php endif; ?>
</aside>
</div>
