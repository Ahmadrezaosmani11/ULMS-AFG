<?php
/** @var int $status */
/** @var string $request_id */
/** @var string $message */
$actor = app()->actor;
$heads = [
    403 => ['You do not have access to this page', 'Your account does not have the permission this page needs. If you think this is a mistake, ask the Library Manager.'],
    404 => ['We cannot find that page', 'The address may be wrong, or the record was removed. Check the link and try again.'],
    405 => ['This page does not accept that request', 'Go back and use the buttons on the page.'],
    413 => ['That request was too large', 'Send a shorter text and try again.'],
    415 => ['That kind of content is not accepted', 'Go back and use the form on the page.'],
    419 => ['Your session has expired', 'For your safety, a form stops working after a long time without activity. Sign in again and repeat what you were doing. Nothing was saved.'],
    422 => ['We could not process that', 'Go back, check what you entered and try again.'],
    500 => ['Something went wrong on our side', 'The problem has been recorded. Try again in a few minutes. If it keeps happening, tell the System Admin and give this reference.'],
];
[$head, $text] = $heads[$status] ?? $heads[500];
$home = $actor->isUser() ? $actor->homePath() : '/login';
?>
<section class="card errpage cb" aria-labelledby="eh">
<div class="code" aria-hidden="true"><?= e((string) $status) ?></div>
<h1 id="eh"><?= e(t($head)) ?></h1>
<p class="mut"><?= e($status === 500 ? t('500', ['request_id' => $request_id]) : t((string) $status)) ?></p>
<?php if ($message !== '' && $status === 422): ?><p class="mt8"><?= e($message) ?></p><?php endif; ?>
<p class="mut mt8"><?= e(t($text)) ?></p>
<?php if ($status === 500 || $status === 419): ?><div class="ref mono rid">Reference <?= e($request_id) ?></div><?php endif; ?>
<div class="acts">
<?php if ($status === 419): ?>
<a class="btn" href="/login"><?= e(t('Sign in again')) ?></a>
<?php elseif ($actor->isUser()): ?>
<a class="btn" href="<?= e($home) ?>"><?= e($status === 500 ? t('Try again') : t('Go to home page')) ?></a>
<a class="btn2" href="/catalog"><?= e(t('Search the catalogue')) ?></a>
<?php else: ?>
<a class="btn" href="/catalog"><?= e(t('Search the catalogue')) ?></a>
<a class="btn2" href="/login"><?= e(t('Sign in')) ?></a>
<?php endif; ?>
</div>
</section>
