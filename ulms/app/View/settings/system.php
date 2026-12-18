<?php
/**
 * @var array<string,string> $values
 * @var array<string,int> $policy
 */
$footer = old('card_footer', (string) $values['card_footer']);
?>
<div class="ph"><div><h1><?= e(t('Settings')) ?></h1><p><?= e(t('Names and texts printed on library cards, and how long a session stays open.')) ?></p></div></div>
<nav class="tabs" aria-label="<?= e(t('Settings')) ?>">
<a href="/settings/system" aria-current="page"><?= e(t('System settings')) ?></a>
<a href="/settings/policy"><?= e(t('Library policy (view only)')) ?></a>
</nav>
<div class="two">
<div class="cm">
<form class="card fs" method="post" action="/settings/system" novalidate data-system-form>
<?= csrf_field() ?>
<div class="row">
<div class="f"><label class="lb" for="ln"><?= e(t('Library name')) ?></label><input class="in" id="ln" name="library_name" type="text" maxlength="100" value="<?= e(old('library_name', (string) $values['library_name'])) ?>" required<?= aria_err('library_name', 'ln-h') ?>><?= field_error_html('library_name') ?><p class="hint" id="ln-h"><?= e(t('Shown in the page header and on library cards.')) ?></p></div>
<div class="f"><label class="lb" for="lc"><?= e(t('Contact email')) ?></label><input class="in" id="lc" name="contact_email" type="email" maxlength="254" value="<?= e(old('contact_email', (string) $values['contact_email'])) ?>"<?= aria_err('contact_email', 'lc-h') ?>><?= field_error_html('contact_email') ?><p class="hint" id="lc-h"><?= e(t('Shown on the public catalogue.')) ?></p></div>
<div class="f2"><label class="lb" for="cf"><?= e(t('Library card footer text')) ?></label><input class="in" id="cf" name="card_footer" type="text" maxlength="200" value="<?= e($footer) ?>" autocomplete="off" data-footer<?= aria_err('card_footer', 'cf-h') ?>><?= field_error_html('card_footer') ?><p class="hint" id="cf-h" aria-live="polite"><span data-footer-len><?= mb_strlen($footer) ?></span> <?= e(t('of 80 characters.')) ?></p></div>
<div class="f"><label class="lb" for="st"><?= e(t('Sign out after (minutes of inactivity)')) ?></label><input class="in" id="st" name="session_idle_minutes" type="text" inputmode="numeric" value="<?= e(old('session_idle_minutes', (string) $values['session_idle_minutes'])) ?>" autocomplete="off" required<?= aria_err('session_idle_minutes', 'st-h') ?>><?= field_error_html('session_idle_minutes') ?><p class="hint" id="st-h"><?= e(t('5 to 120. Shorter is safer on shared desk computers.')) ?></p></div>
</div>
<div class="acts mt24"><button class="btn" type="submit"><?= e(t('Save settings')) ?></button><a class="btn2" href="/settings/system"><?= e(t('Cancel')) ?></a></div>
</form>
</div>
<aside class="cs stack">
<section class="card cb">
<h2><?= e(t('Card footer preview')) ?></h2>
<div class="cf mt16" role="img" aria-label="<?= e(t('Preview of the back of the library card')) ?>"><b data-pv-name><?= e(old('library_name', (string) $values['library_name'])) ?></b><small data-pv-footer><?= e($footer) ?></small></div>
<p class="hint"><?= e(t('Updates as you type.')) ?></p>
</section>
<section class="card cb">
<h2><?= e(t('Fixed by the system')) ?></h2>
<p class="sm mut mt8"><?= e(t('These are part of the security design and are not editable here.')) ?></p>
<ul class="fixed mt8">
<li><span class="mut"><?= e(t('Minimum password length')) ?></span><b><?= e(t('8 characters')) ?></b></li>
<li><span class="mut"><?= e(t('Sign-in lockout')) ?></span><b><?= e(t('5 tries, 15 minutes')) ?></b></li>
<li><span class="mut"><?= e(t('Time zone')) ?></span><b>Asia/Kabul</b></li>
<li><span class="mut"><?= e(t('Interface language')) ?></span><b><?= e(t('English')) ?></b></li>
</ul>
</section>
</aside>
</div>
