<?php
/**
 * Reports list (ReportsIndex board).
 * @var array<string,string> $figures
 */
$cards = [
    ['overdue', 'Overdue loans', 'Every open loan past its due date, longest first.', $figures['overdue-loans']],
    ['loans-by-month', 'Loans by month', 'Check-outs and returns for each month of the year.', $figures['loans-by-month']],
    ['popular-books', 'Popular books', 'The most borrowed titles in a period you choose.', $figures['popular-books']],
    ['lost-books', 'Lost books', 'Books declared lost, who has to replace them, and what was received.', $figures['lost-books']],
];
?>
<div class="ph"><div><h1><?= e(t('Reports')) ?></h1><p><?= e(t('Pick a report, choose the dates, then read it on screen, print it or download it as a CSV file.')) ?></p></div></div>
<div class="grid mb24">
<?php foreach ($cards as [$slug, $name, $about, $fig]): ?>
<a class="card rp" href="/reports/<?= e($slug) ?>"><b><?= e(t($name)) ?></b><span><?= e(t($about)) ?></span><span class="fig" dir="auto"><?= e($fig) ?></span><em><?= e(t('Open report')) ?></em></a>
<?php endforeach; ?>
</div>
<section class="card cb">
<h2><?= e(t('Good to know')) ?></h2>
<ul class="sm mut rp-notes">
<li><?= e(t('CSV files are saved as UTF-8, so Dari and Pashto titles show correctly in Excel.')) ?></li>
<li><?= e(t('Printing hides the menu and keeps the dates and filters used, so the page stands on its own.')) ?></li>
<li><?= e(t('Reports show the library as it is now. Dates and times are Asia/Kabul.')) ?></li>
</ul>
</section>
