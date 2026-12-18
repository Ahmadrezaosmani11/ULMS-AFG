<?php
/**
 * One report on screen and in print (ReportOverdue board). The same page prints: the menu, buttons and filters carry d-print-none.
 * @var string $name
 * @var array<string,mixed> $report
 * @var array<string,string> $names
 * @var list<string> $departments
 * @var array<string,string> $types
 * @var list<int> $years
 * @var string $csv_url
 * @var string $generated
 * @var string $by
 */
$f = $report['filters'];
$sub = [
    'overdue' => 'Every open loan past its due date, longest first.',
    'loans-by-month' => 'Check-outs, returns and renewals for each month of the year.',
    'popular-books' => 'The most borrowed titles between two dates.',
    'lost-books' => 'Books declared lost and the replacement each case is waiting for.',
][$name];
$mk = static function (string $key, string $label, array $options, string $current): string {
    $h = '<div class="f"><label class="lb" for="rf-' . e($key) . '">' . e($label) . '</label><select class="in" id="rf-' . e($key) . '" name="' . e($key) . '">';
    foreach ($options as $value => $text) {
        $h .= '<option value="' . e((string) $value) . '"' . ((string) $value === $current ? ' selected' : '') . '>' . e((string) $text) . '</option>';
    }
    return $h . '</select></div>';
};
$date = static fn (string $key, string $label, string $value): string => '<div class="f"><label class="lb" for="rf-' . e($key) . '">' . e($label) . '</label><input class="in" id="rf-' . e($key) . '" name="' . e($key) . '" type="date" value="' . e($value) . '"></div>';
?>
<p class="crumbs d-print-none"><a href="/reports"><?= e(t('Reports')) ?></a> / <?= e(t($names[$name])) ?></p>
<div class="ph"><div><h1 class="rp-title"><?= e(t($names[$name])) ?></h1><p><?= e(t($sub)) ?></p></div>
<div class="acts d-print-none"><a class="btn2" href="<?= e($csv_url) ?>"><?= e(t('Download CSV')) ?></a><button class="btn hidden-nojs" id="print-btn" type="button" data-print><?= e(t('Print')) ?></button></div></div>
<div class="mb16 d-print-none"><div class="seg" role="group" aria-label="<?= e(t('Report')) ?>">
<?php foreach ($names as $slug => $label): ?><a href="/reports/<?= e($slug) ?>"<?= $slug === $name ? ' aria-current="true"' : '' ?>><?= e(t($label)) ?></a>
<?php endforeach; ?></div></div>
<section class="card">
<form class="bar d-print-none" method="get" action="/reports/<?= e($name) ?>">
<?php if ($name === 'overdue'): ?>
<?= $mk('member_type', t('Member type'), ['' => t('All types')] + array_map('t', $types), $f['member_type']) ?>
<?= $mk('department', t('Department'), ['' => t('All departments')] + array_combine($departments, $departments), $f['department']) ?>
<?php elseif ($name === 'loans-by-month'): ?>
<?= $mk('year', t('Year'), array_combine($years, $years), $f['year']) ?>
<?php elseif ($name === 'popular-books'): ?>
<?= $date('from', t('From'), $f['from']) ?><?= $date('to', t('To'), $f['to']) ?>
<?= $mk('limit', t('Show'), ['5' => t('Top 5'), '10' => t('Top 10'), '20' => t('Top 20')], $f['limit']) ?>
<?php else: ?>
<?= $mk('status', t('Status'), ['' => t('All'), 'WAITING' => t('Waiting'), 'REPLACED' => t('Replaced')], $f['status']) ?>
<?= $date('from', t('From'), $f['from']) ?><?= $date('to', t('To'), $f['to']) ?>
<?php endif; ?>
<button class="btn2" type="submit"><?= e(t('Apply')) ?></button>
</form>
<p class="po sm"><?= e($report['filter_text']) ?></p>
<?php if ($report['error'] !== null): ?><div class="al al-bad rp-err" role="alert"><span><?= e((string) $report['error']) ?></span></div><?php endif; ?>
<div class="tw">
<table class="t" role="table">
<?php if ($name === 'overdue'): ?>
<thead role="rowgroup"><tr role="row"><th scope="col" role="columnheader"><?= e(t('Member')) ?></th><th scope="col" role="columnheader"><?= e(t('Book')) ?></th><th scope="col" role="columnheader"><?= e(t('Due')) ?></th><th scope="col" class="tr" role="columnheader"><?= e(t('Days overdue')) ?></th><th scope="col" role="columnheader"><?= e(t('Email')) ?></th></tr></thead>
<tbody role="rowgroup">
<?php foreach ($report['rows'] as $x): ?>
<tr role="row"><td data-label="<?= e(t('Member')) ?>" role="cell"><b dir="auto"><?= e((string) $x['full_name']) ?></b><div class="sm mut"><?= e((string) $x['member_number']) ?></div></td><td data-label="<?= e(t('Book')) ?>" role="cell"><span dir="auto"><?= e((string) $x['title']) ?></span><div class="sm mut mono"><?= e((string) $x['barcode']) ?></div></td><td data-label="<?= e(t('Due')) ?>" role="cell"><?= e((string) $x['due_date']) ?></td><td class="tr b" data-label="<?= e(t('Days overdue')) ?>" role="cell"><?= (int) $x['days'] ?></td><td data-label="<?= e(t('Email')) ?>" role="cell"><?= e((string) ($x['email'] ?? '')) ?></td></tr>
<?php endforeach; ?>
<?php if ($report['rows'] === []): ?><tr role="row"><td colspan="5" role="cell"><div class="empty"><b><?= e(t('Nothing overdue')) ?></b><?= e(t('No open loan is past its due date for these filters.')) ?></div></td></tr><?php endif; ?>
</tbody>
<tfoot role="rowgroup"><tr role="row"><td colspan="3" role="cell"><?= e(plural((int) $report['count'], t('overdue loan'), t('overdue loans'))) ?></td><td class="tr" role="cell"><?= e(t('Longest: {n}', ['n' => plural((int) $report['longest'], t('day'), t('days'))])) ?></td><td role="cell"></td></tr></tfoot>
<?php elseif ($name === 'loans-by-month'): ?>
<thead role="rowgroup"><tr role="row"><th scope="col" role="columnheader"><?= e(t('Month')) ?></th><th scope="col" class="tr" role="columnheader"><?= e(t('Check-outs')) ?></th><th scope="col" class="tr" role="columnheader"><?= e(t('Returns')) ?></th><th scope="col" class="tr" role="columnheader"><?= e(t('Renewals')) ?></th></tr></thead>
<tbody role="rowgroup">
<?php foreach ($report['rows'] as $x): ?>
<tr role="row"><td data-label="<?= e(t('Month')) ?>" role="cell"><?= e((string) $x['month']) ?><?= $x['to_date'] ? ' <span class="sm mut">' . e(t('(to date)')) . '</span>' : '' ?></td><td class="tr" data-label="<?= e(t('Check-outs')) ?>" role="cell"><?= number_format((int) $x['checkouts']) ?></td><td class="tr" data-label="<?= e(t('Returns')) ?>" role="cell"><?= number_format((int) $x['returns']) ?></td><td class="tr" data-label="<?= e(t('Renewals')) ?>" role="cell"><?= number_format((int) $x['renewals']) ?></td></tr>
<?php endforeach; ?>
</tbody>
<tfoot role="rowgroup"><tr role="row"><td data-label="<?= e(t('Month')) ?>" role="cell"><?= e(t('Total')) ?></td><td class="tr" data-label="<?= e(t('Check-outs')) ?>" role="cell"><?= number_format((int) $report['total']['checkouts']) ?></td><td class="tr" data-label="<?= e(t('Returns')) ?>" role="cell"><?= number_format((int) $report['total']['returns']) ?></td><td class="tr" data-label="<?= e(t('Renewals')) ?>" role="cell"><?= number_format((int) $report['total']['renewals']) ?></td></tr></tfoot>
<?php elseif ($name === 'popular-books'): ?>
<thead role="rowgroup"><tr role="row"><th scope="col" role="columnheader"><?= e(t('Rank')) ?></th><th scope="col" role="columnheader"><?= e(t('Title')) ?></th><th scope="col" role="columnheader"><?= e(t('Author')) ?></th><th scope="col" class="tr" role="columnheader"><?= e(t('Check-outs')) ?></th><th scope="col" class="tr" role="columnheader"><?= e(t('Copies')) ?></th></tr></thead>
<tbody role="rowgroup">
<?php foreach ($report['rows'] as $x): $a = $x['authors_list']; ?>
<tr role="row"><td data-label="<?= e(t('Rank')) ?>" role="cell"><?= (int) $x['rank'] ?></td><td data-label="<?= e(t('Title')) ?>" role="cell"><b dir="auto"><?= e((string) $x['title']) ?></b></td><td data-label="<?= e(t('Author')) ?>" role="cell"><span dir="auto"><?= e($a === [] ? '' : (count($a) === 1 ? $a[0] : t('{first} and {n} more', ['first' => $a[0], 'n' => count($a) - 1]))) ?></span></td><td class="tr b" data-label="<?= e(t('Check-outs')) ?>" role="cell"><?= number_format((int) $x['n']) ?></td><td class="tr" data-label="<?= e(t('Copies')) ?>" role="cell"><?= (int) $x['copies'] ?></td></tr>
<?php endforeach; ?>
<?php if ($report['rows'] === [] && $report['error'] === null): ?><tr role="row"><td colspan="5" role="cell"><div class="empty"><b><?= e(t('No check-outs')) ?></b><?= e(t('No book was checked out between these dates.')) ?></div></td></tr><?php endif; ?>
</tbody>
<?php else: ?>
<thead role="rowgroup"><tr role="row"><th scope="col" role="columnheader"><?= e(t('Case no.')) ?></th><th scope="col" role="columnheader"><?= e(t('Member')) ?></th><th scope="col" role="columnheader"><?= e(t('Book')) ?></th><th scope="col" role="columnheader"><?= e(t('Lost copy')) ?></th><th scope="col" role="columnheader"><?= e(t('Declared lost')) ?></th><th scope="col" role="columnheader"><?= e(t('Status')) ?></th><th scope="col" role="columnheader"><?= e(t('Done on')) ?></th></tr></thead>
<tbody role="rowgroup">
<?php foreach ($report['rows'] as $x): ?>
<tr role="row"><td class="mono" data-label="<?= e(t('Case no.')) ?>" role="cell"><?= e((string) $x['case_number']) ?></td><td data-label="<?= e(t('Member')) ?>" role="cell"><b dir="auto"><?= e((string) $x['full_name']) ?></b><div class="sm mut"><?= e((string) $x['member_number']) ?></div></td><td data-label="<?= e(t('Book')) ?>" role="cell"><span dir="auto"><?= e((string) $x['title']) ?></span></td><td class="mono" data-label="<?= e(t('Lost copy')) ?>" role="cell"><?= e((string) $x['barcode']) ?></td><td data-label="<?= e(t('Declared lost')) ?>" role="cell"><?= e(fmt_date((string) $x['declared_at'])) ?></td><td data-label="<?= e(t('Status')) ?>" role="cell"><?= $x['status'] === 'WAITING' ? '<span class="bd warn">' . e(t('Waiting')) . '</span>' : '<span class="bd ok">' . e(t('Replaced')) . '</span>' ?></td><td data-label="<?= e(t('Done on')) ?>" role="cell"><?= $x['replaced_at'] === null ? '-' : e(fmt_date((string) $x['replaced_at'])) ?></td></tr>
<?php endforeach; ?>
<?php if ($report['rows'] === [] && $report['error'] === null): ?><tr role="row"><td colspan="7" role="cell"><div class="empty"><b><?= e(t('No cases')) ?></b><?= e(t('No book was declared lost for these filters.')) ?></div></td></tr><?php endif; ?>
</tbody>
<tfoot role="rowgroup"><tr role="row"><td colspan="7" role="cell"><?= e(t('{cases}: {w} waiting, {r} replaced', ['cases' => plural((int) $report['count'], t('case'), t('cases')), 'w' => (int) $report['waiting'], 'r' => (int) $report['replaced']])) ?></td></tr></tfoot>
<?php endif; ?>
</table>
</div>
</section>
<p class="sm mut rp-gen"><?= e(t('Generated {when} by {who}. Dates and times are Asia/Kabul.', ['when' => $generated, 'who' => $by])) ?></p>
