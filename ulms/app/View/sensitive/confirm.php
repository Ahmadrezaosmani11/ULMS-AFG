<?php
/**
 * Confirm page / dialog body for a sensitive action (FR-A15). Posted back to the same URL with _token and reason.
 * @var array<string,mixed> $cfg  title, lead, rows (list of [label, value]), effects (list of text), confirm_label, danger
 * @var string $token
 * @var string $action_url
 * @var string $back_url
 */
$rows = (array) ($cfg['rows'] ?? []);
$effects = (array) ($cfg['effects'] ?? []);
$danger = !empty($cfg['danger']);
?>
<section class="card cb confirm-panel" data-confirm-panel aria-labelledby="cdt">
<h1 id="cdt" class="h2"><?= e(t((string) ($cfg['title'] ?? 'Confirm'))) ?></h1>
<?php if (!empty($cfg['lead'])): ?><p class="mut mt8"><?= e(t((string) $cfg['lead'])) ?></p><?php endif; ?>
<?php if ($rows !== []): ?>
<ul class="sum mt16">
<?php foreach ($rows as [$k, $v]): ?><li><span class="mut"><?= e(t((string) $k)) ?></span><b dir="auto"><?= e($v) ?></b></li>
<?php endforeach; ?>
</ul>
<?php endif; ?>
<?php if ($effects !== []): ?>
<h2 class="mt16 h3"><?= e(t('What will happen')) ?></h2>
<ul class="fx2">
<?php foreach ($effects as $fx): ?><li><?= e(t((string) $fx)) ?></li>
<?php endforeach; ?>
</ul>
<?php endif; ?>
<form method="post" action="<?= e($action_url) ?>" class="mt16" data-confirm-form>
<?= csrf_field() ?>
<input type="hidden" name="_token" value="<?= e($token) ?>">
<div>
<label class="lb" for="rs"><?= e(t('Reason')) ?> <i><?= e(t('(10 to 1000 characters, saved in the audit log)')) ?></i></label>
<textarea class="in reason" id="rs" name="reason" minlength="10" maxlength="1000" required<?= aria_err('reason') ?>><?= e(old('reason')) ?></textarea>
<?= field_error_html('reason') ?>
</div>
<div class="acts je mt16">
<a class="btn2" href="<?= e($back_url) ?>" data-confirm-cancel><?= e(t('Cancel')) ?></a>
<button class="<?= $danger ? 'btn-d' : 'btn' ?>" type="submit"><?= e(t((string) ($cfg['confirm_label'] ?? 'Confirm'))) ?></button>
</div>
</form>
</section>
