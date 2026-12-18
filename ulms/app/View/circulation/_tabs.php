<?php
/** Circulation tabs: Check out, Return, Loans. @var string $current checkout|return|loans */
?>
<nav class="tabs" aria-label="<?= e(t('Circulation')) ?>">
<?php if (can('circulation.checkout')): ?><a href="/circulation/checkout"<?= $current === 'checkout' ? ' aria-current="page"' : '' ?>><?= e(t('Check out')) ?></a><?php endif; ?>
<?php if (can('circulation.return')): ?><a href="/circulation/return"<?= $current === 'return' ? ' aria-current="page"' : '' ?>><?= e(t('Return')) ?></a><?php endif; ?>
<?php if (can('loan.view')): ?><a href="/loans"<?= $current === 'loans' ? ' aria-current="page"' : '' ?>><?= e(t('Loans')) ?></a><?php endif; ?>
</nav>
