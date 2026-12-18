<?php
/**
 * Password input with the show/hide eye button (UI-10). app.js toggles the type; without JS it stays a password field.
 * @var string $id
 * @var string $name
 * @var string $label
 * @var string $autocomplete  username | current-password | new-password
 * @var string $eye_label     accessible name of the eye button
 */
$autocomplete = $autocomplete ?? 'current-password';
$hint = $hint ?? '';
?>
<div>
<label class="lb" for="<?= e($id) ?>"><?= e(t($label)) ?></label>
<div class="pwrow"><input class="in" id="<?= e($id) ?>" name="<?= e($name) ?>" type="password" autocomplete="<?= e($autocomplete) ?>" required<?= aria_err($name, $hint !== '' ? $id . '-hint' : '') ?>><button class="eye hidden-nojs" type="button" aria-label="<?= e(t($eye_label ?? 'Show password')) ?>" aria-pressed="false" data-eye="<?= e($id) ?>"><svg class="ic-on" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg><svg class="ic-off" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg></button></div>
<?php if ($hint !== ''): ?><p class="hint" id="<?= e($id) ?>-hint"><?= e(t($hint)) ?></p><?php endif; ?>
<?= field_error_html($name) ?>
</div>
