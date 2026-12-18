<?php
/**
 * Due-date badge of an open loan.
 * @var string $due   due date (Kabul day)
 * @var string $today
 */
$left = app()->clock->daysBetween($today, $due);
if ($left < 0) {
    echo '<span class="bd bad">', e(t('Overdue {n}', ['n' => plural(-$left, 'day')])), '</span>';
} elseif ($left === 0) {
    echo '<span class="bd warn">', e(t('Due today')), '</span>';
} elseif ($left <= 2) {
    echo '<span class="bd warn">', e(t('{n} left', ['n' => plural($left, 'day')])), '</span>';
} else {
    echo '<span class="bd ok">', e(t('{n} left', ['n' => plural($left, 'day')])), '</span>';
}
