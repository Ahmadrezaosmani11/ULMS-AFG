<?php

declare(strict_types=1);

namespace Ulms\Service;

use DateTimeImmutable;
use DateTimeZone;
use Ulms\Core\App;
use Ulms\Repository\MemberRepository;

/**
 * The four reports (FR-R01..R07). Each report is one function that reads the filters from the query string,
 * checks them against an allow-list and returns plain arrays. The screen, the print view and the CSV all use the same result,
 * so the three outputs always agree. No money column exists anywhere (BR-05).
 */
final class ReportService
{
    public const NAMES = [
        'overdue' => 'Overdue loans',
        'loans-by-month' => 'Loans by month',
        'popular-books' => 'Popular books',
        'lost-books' => 'Lost books',
    ];

    public function __construct(private App $app)
    {
    }

    // --- filter helpers ----------------------------------------------------------------------------

    private function validDate(string $s): bool
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $s, $m) === 1 && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }

    private function dateOr(string $given, string $default): string
    {
        return $this->validDate($given) ? $given : $default;
    }

    /** @return array{0:string,1:string} the UTC instants that bound the Kabul days $from..$to (both included) */
    private function bounds(string $from, string $to): array
    {
        return [$this->app->clock->dayBounds($from)[0], $this->app->clock->dayBounds($to)[1]];
    }

    /** @return list<string> */
    public function departments(): array
    {
        return array_values((array) require ULMS_ROOT . '/config/departments.php');
    }

    // --- index figures -----------------------------------------------------------------------------

    /** One short figure for each card on /reports (FR-R01). @return array<string,string> */
    public function figures(): array
    {
        $today = $this->app->clock->today();
        $db = $this->app->db;
        $overdue = (int) $db->scalar("SELECT count(*) FROM loans WHERE status = 'OPEN' AND due_date < :t", ['t' => $today]);
        [$ms, $me] = $this->bounds(substr($today, 0, 8) . '01', $today);
        $month = (int) $db->scalar('SELECT count(*) FROM loans WHERE checked_out_at >= :s AND checked_out_at < :e', ['s' => $ms, 'e' => $me]);
        $top = $this->popular(['from' => $this->app->clock->addDays($today, -89), 'to' => $today, 'limit' => '1']);
        $waiting = (int) $db->scalar("SELECT count(*) FROM lost_cases WHERE status = 'WAITING'");
        $monthName = (new DateTimeImmutable($today))->format('F');
        return [
            'overdue-loans' => $overdue === 1 ? t('1 loan overdue today') : t('{n} loans overdue today', ['n' => $overdue]),
            'loans-by-month' => t('{month} so far: {n} check-outs', ['month' => t($monthName), 'n' => $month]),
            'popular-books' => $top['rows'] === [] ? t('No check-outs in the last 90 days') : t('Top title in the last 90 days: {title}', ['title' => (string) $top['rows'][0]['title']]),
            'lost-books' => t('{n} waiting for replacement', ['n' => $waiting]),
        ];
    }

    // --- report 1: overdue loans -------------------------------------------------------------------

    /**
     * @param array<string,string> $in
     * @return array{name:string,filters:array<string,string>,error:?string,rows:list<array<string,mixed>>,count:int,longest:int,as_of:string,filter_text:string}
     */
    public function overdue(array $in): array
    {
        $today = $this->app->clock->today();
        $type = array_key_exists($in['member_type'] ?? '', MemberRepository::TYPES) ? (string) $in['member_type'] : '';
        $dept = in_array($in['department'] ?? '', $this->departments(), true) ? (string) $in['department'] : '';
        $sql = "SELECT l.id, l.due_date, m.id AS member_id, m.full_name, m.member_number, u.email, b.title, k.barcode,
                       (CAST(:t AS date) - l.due_date) AS days
                FROM loans l JOIN members m ON m.id = l.member_id LEFT JOIN users u ON u.id = m.user_id
                JOIN books b ON b.id = l.book_id JOIN book_copies k ON k.id = l.copy_id
                WHERE l.status = 'OPEN' AND l.due_date < :t";
        $p = ['t' => $today];
        if ($type !== '') {
            $sql .= ' AND m.member_type = :mt';
            $p['mt'] = $type;
        }
        if ($dept !== '') {
            $sql .= ' AND m.department = :dp';
            $p['dp'] = $dept;
        }
        $rows = $this->app->db->all($sql . ' ORDER BY l.due_date, l.id', $p);
        $longest = 0;
        foreach ($rows as $r) {
            $longest = max($longest, (int) $r['days']);
        }
        $text = t('Filters: {type}, {dept}. As of {date}.', [
            'type' => $type === '' ? t('all member types') : t(MemberRepository::TYPES[$type]),
            'dept' => $dept === '' ? t('all departments') : $dept,
            'date' => $today,
        ]);
        return ['name' => 'overdue', 'filters' => ['member_type' => $type, 'department' => $dept], 'error' => null, 'rows' => $rows, 'count' => count($rows), 'longest' => $longest, 'as_of' => $today, 'filter_text' => $text];
    }

    // --- report 2: loans by month ------------------------------------------------------------------

    /** @return list<int> years the year filter offers: from the first check-out to this year */
    public function years(): array
    {
        $now = (int) substr($this->app->clock->today(), 0, 4);
        $first = $this->app->db->scalar("SELECT min(to_char(checked_out_at AT TIME ZONE 'Asia/Kabul', 'YYYY')) FROM loans");
        $from = $first === null ? $now : min((int) $first, $now);
        return range($now, $from);
    }

    /**
     * @param array<string,string> $in
     * @return array{name:string,filters:array<string,string>,error:?string,rows:list<array<string,mixed>>,total:array{checkouts:int,returns:int,renewals:int},filter_text:string,year:int}
     */
    public function loansByMonth(array $in): array
    {
        $today = $this->app->clock->today();
        $now = (int) substr($today, 0, 4);
        $year = ctype_digit($in['year'] ?? '') && in_array((int) $in['year'], $this->years(), true) ? (int) $in['year'] : $now;
        [$s, $e] = $this->bounds($year . '-01-01', $year . '-12-31');
        $per = static fn (string $table, string $col): string =>
            "SELECT to_char($col AT TIME ZONE 'Asia/Kabul', 'YYYY-MM') AS m, count(*) AS n FROM $table WHERE $col >= :s AND $col < :e GROUP BY 1";
        $by = [];
        foreach (['checkouts' => ['loans', 'checked_out_at'], 'returns' => ['loans', 'returned_at'], 'renewals' => ['renewals', 'renewed_at']] as $key => [$table, $col]) {
            foreach ($this->app->db->all($per($table, $col), ['s' => $s, 'e' => $e]) as $r) {
                $by[(string) $r['m']][$key] = (int) $r['n'];
            }
        }
        $last = $year === $now ? (int) substr($today, 5, 2) : 12;
        $rows = [];
        $total = ['checkouts' => 0, 'returns' => 0, 'renewals' => 0];
        for ($m = $last; $m >= 1; $m--) {
            $key = sprintf('%04d-%02d', $year, $m);
            $row = ['month' => $key, 'to_date' => $year === $now && $m === $last, 'checkouts' => $by[$key]['checkouts'] ?? 0, 'returns' => $by[$key]['returns'] ?? 0, 'renewals' => $by[$key]['renewals'] ?? 0];
            foreach ($total as $k => $_) {
                $total[$k] += $row[$k];
            }
            $rows[] = $row;
        }
        return ['name' => 'loans-by-month', 'filters' => ['year' => (string) $year], 'error' => null, 'rows' => $rows, 'total' => $total, 'filter_text' => t('Filters: year {year}.', ['year' => $year]), 'year' => $year];
    }

    // --- report 3: popular books -------------------------------------------------------------------

    /**
     * @param array<string,string> $in
     * @return array{name:string,filters:array<string,string>,error:?string,rows:list<array<string,mixed>>,filter_text:string}
     */
    public function popular(array $in): array
    {
        $today = $this->app->clock->today();
        $to = $this->dateOr($in['to'] ?? '', $today);
        $from = $this->dateOr($in['from'] ?? '', $this->app->clock->addDays($to, -89));
        $limit = in_array((int) ($in['limit'] ?? 5), [1, 5, 10, 20], true) ? (int) $in['limit'] : 5;
        $f = ['from' => $from, 'to' => $to, 'limit' => (string) $limit];
        $text = t('Filters: {from} to {to}, top {n}.', ['from' => $from, 'to' => $to, 'n' => $limit]);
        if ($from > $to) {
            return ['name' => 'popular-books', 'filters' => $f, 'error' => t('The From date must be on or before the To date.'), 'rows' => [], 'filter_text' => $text];
        }
        [$s, $e] = $this->bounds($from, $to);
        $rows = $this->app->db->all(
            "SELECT b.id, b.title, count(*) AS n,
                    (SELECT count(*) FROM book_copies c WHERE c.book_id = b.id) AS copies,
                    (SELECT string_agg(a.full_name, '|' ORDER BY ba.position) FROM book_authors ba JOIN authors a ON a.id = ba.author_id WHERE ba.book_id = b.id) AS authors
             FROM loans l JOIN books b ON b.id = l.book_id
             WHERE l.checked_out_at >= :s AND l.checked_out_at < :e
             GROUP BY b.id, b.title ORDER BY n DESC, lower(b.title), b.id LIMIT :lim",
            ['s' => $s, 'e' => $e, 'lim' => $limit]
        );
        foreach ($rows as $i => $r) {
            $rows[$i]['rank'] = $i + 1;
            $rows[$i]['authors_list'] = $r['authors'] === null ? [] : explode('|', (string) $r['authors']);
        }
        return ['name' => 'popular-books', 'filters' => $f, 'error' => null, 'rows' => $rows, 'filter_text' => $text];
    }

    // --- report 4: lost books ----------------------------------------------------------------------

    /**
     * @param array<string,string> $in
     * @return array{name:string,filters:array<string,string>,error:?string,rows:list<array<string,mixed>>,waiting:int,replaced:int,count:int,filter_text:string}
     */
    public function lostBooks(array $in): array
    {
        $today = $this->app->clock->today();
        $to = $this->dateOr($in['to'] ?? '', $today);
        $from = $this->dateOr($in['from'] ?? '', substr($today, 0, 4) . '-01-01');
        $status = in_array($in['status'] ?? '', ['WAITING', 'REPLACED'], true) ? (string) $in['status'] : '';
        $f = ['status' => $status, 'from' => $from, 'to' => $to];
        $text = t('Filters: {status}, {from} to {to}.', ['status' => $status === '' ? t('all statuses') : t($status === 'WAITING' ? 'waiting' : 'replaced'), 'from' => $from, 'to' => $to]);
        $empty = ['name' => 'lost-books', 'filters' => $f, 'error' => null, 'rows' => [], 'waiting' => 0, 'replaced' => 0, 'count' => 0, 'filter_text' => $text];
        if ($from > $to) {
            return ['error' => t('The From date must be on or before the To date.')] + $empty;
        }
        [$s, $e] = $this->bounds($from, $to);
        $sql = 'SELECT lc.id, lc.case_number, lc.status, lc.declared_at, lc.replaced_at, m.id AS member_id, m.full_name, m.member_number, b.title, k.barcode
                FROM lost_cases lc JOIN members m ON m.id = lc.member_id JOIN books b ON b.id = lc.book_id JOIN book_copies k ON k.id = lc.lost_copy_id
                WHERE lc.declared_at >= :s AND lc.declared_at < :e';
        $p = ['s' => $s, 'e' => $e];
        if ($status !== '') {
            $sql .= ' AND lc.status = :st';
            $p['st'] = $status;
        }
        $rows = $this->app->db->all($sql . ' ORDER BY lc.declared_at DESC, lc.id DESC', $p);
        $w = 0;
        foreach ($rows as $r) {
            $w += $r['status'] === 'WAITING' ? 1 : 0;
        }
        return ['rows' => $rows, 'waiting' => $w, 'replaced' => count($rows) - $w, 'count' => count($rows)] + $empty;
    }

    // --- dispatch and CSV --------------------------------------------------------------------------

    /** @param array<string,string> $in @return array<string,mixed> */
    public function run(string $name, array $in): array
    {
        return match ($name) {
            'overdue' => $this->overdue($in),
            'loans-by-month' => $this->loansByMonth($in),
            'popular-books' => $this->popular($in),
            'lost-books' => $this->lostBooks($in),
            default => throw new \InvalidArgumentException('Unknown report ' . $name),
        };
    }

    /**
     * The same columns as the screen, one line per row (FR-R07). The cells that hold two facts on screen (name and number, title and barcode) are two columns here.
     * @param array<string,mixed> $r result of run()
     * @return array{0:list<string>,1:list<list<string|int>>}
     */
    public function csv(array $r): array
    {
        $k = fn (?string $ts): string => $ts === null ? '' : $this->app->clock->kabulDate($ts);
        switch ($r['name']) {
            case 'overdue':
                $rows = [];
                foreach ($r['rows'] as $x) {
                    $rows[] = [(string) $x['full_name'], (string) $x['member_number'], (string) $x['title'], (string) $x['barcode'], (string) $x['due_date'], (int) $x['days'], (string) ($x['email'] ?? '')];
                }
                return [['Member', 'Member number', 'Book', 'Copy barcode', 'Due', 'Days overdue', 'Email'], $rows];
            case 'loans-by-month':
                $rows = [];
                foreach ($r['rows'] as $x) {
                    $rows[] = [$x['month'] . ($x['to_date'] ? ' (to date)' : ''), $x['checkouts'], $x['returns'], $x['renewals']];
                }
                $rows[] = ['Total', $r['total']['checkouts'], $r['total']['returns'], $r['total']['renewals']];
                return [['Month', 'Check-outs', 'Returns', 'Renewals'], $rows];
            case 'popular-books':
                $rows = [];
                foreach ($r['rows'] as $x) {
                    $rows[] = [(int) $x['rank'], (string) $x['title'], implode('; ', $x['authors_list']), (int) $x['n'], (int) $x['copies']];
                }
                return [['Rank', 'Title', 'Author', 'Check-outs', 'Copies'], $rows];
            default:
                $rows = [];
                foreach ($r['rows'] as $x) {
                    $rows[] = [(string) $x['case_number'], (string) $x['full_name'], (string) $x['member_number'], (string) $x['title'], (string) $x['barcode'], $k((string) $x['declared_at']), $x['status'] === 'WAITING' ? 'Waiting' : 'Replaced', $k($x['replaced_at'])];
                }
                return [['Case no.', 'Member', 'Member number', 'Book', 'Lost copy', 'Declared lost', 'Status', 'Done on'], $rows];
        }
    }

    public function stampForFile(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone('Asia/Kabul')))->format('Ymd-His');
    }
}
