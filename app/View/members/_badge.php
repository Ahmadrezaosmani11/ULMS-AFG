<?php
/**
 * Membership status badge (FR-M04): Suspended wins, then Expired (computed from the date), else Active.
 * @var array<string,mixed> $m
 * @var string $today
 */
if ($m['status'] === 'SUSPENDED') {
    echo '<span class="bd bad">', e(t('Suspended')), '</span>';
} elseif ((string) $m['valid_until'] < $today) {
    echo '<span class="bd warn">', e(t('Expired')), '</span>';
} else {
    echo '<span class="bd ok">', e(t('Active')), '</span>';
}
