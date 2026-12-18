<?php

declare(strict_types=1);

namespace Ulms\Repository;

use Ulms\Core\App;
use Ulms\Infrastructure\Db;

/** SQL access to loans, renewals and lost-book cases (no rules here). */
final class LoanRepository
{
    public function __construct(private App $app)
    {
    }

    private function db(): Db
    {
        return $this->app->db;
    }

    // --- copies by scan code -----------------------------------------------------------------------

    /** @return array<string,mixed>|null a copy found by barcode or accession number (any capitalisation) */
    public function copyByCode(string $code): ?array
    {
        $code = trim($code);
        if ($code === '' || mb_strlen($code) > 40) {
            return null;
        }
        return $this->db()->one(
            'SELECT k.*, b.title, b.is_active AS book_active FROM book_copies k JOIN books b ON b.id = k.book_id
             WHERE upper(k.barcode) = upper(:c) OR upper(k.accession_number) = upper(:c) ORDER BY k.id LIMIT 1',
            ['c' => $code]
        );
    }

    /** @param list<int> $ids @return list<array<string,mixed>> */
    public function copiesByIds(array $ids, bool $lock = false): array
    {
        if ($ids === []) {
            return [];
        }
        sort($ids);
        return $this->db()->all(
            'SELECT k.*, b.title, b.is_active AS book_active FROM book_copies k JOIN books b ON b.id = k.book_id WHERE k.id IN (' . Db::placeholders($ids) . ') ORDER BY k.id' . ($lock ? ' FOR UPDATE OF k' : ''),
            array_values($ids)
        );
    }

    /** @return array<string,mixed>|null the READY reservation that holds this copy */
    public function holdOf(int $copyId): ?array
    {
        return $this->db()->one(
            "SELECT r.id, r.member_id, r.hold_until, m.full_name, m.member_number FROM reservations r JOIN members m ON m.id = r.member_id
             WHERE r.held_copy_id = :c AND r.status = 'READY'",
            ['c' => $copyId]
        );
    }

    /** @return array<string,string> title and author line of a copy for the basket */
    public function titleInfo(int $bookId): array
    {
        $r = $this->db()->one(
            "SELECT b.title, (SELECT string_agg(a.full_name, ', ' ORDER BY ba.position) FROM book_authors ba JOIN authors a ON a.id = ba.author_id WHERE ba.book_id = b.id) AS authors
             FROM books b WHERE b.id = :b",
            ['b' => $bookId]
        );
        return ['title' => (string) ($r['title'] ?? ''), 'authors' => (string) ($r['authors'] ?? '')];
    }

    // --- member state used by the rules ------------------------------------------------------------

    public function openCount(int $memberId): int
    {
        return (int) $this->db()->scalar("SELECT count(*) FROM loans WHERE member_id = :m AND status = 'OPEN'", ['m' => $memberId]);
    }

    public function overdueCount(int $memberId, string $today): int
    {
        return (int) $this->db()->scalar("SELECT count(*) FROM loans WHERE member_id = :m AND status = 'OPEN' AND due_date < :t", ['m' => $memberId, 't' => $today]);
    }

    public function waitingLostCount(int $memberId): int
    {
        return (int) $this->db()->scalar("SELECT count(*) FROM lost_cases WHERE member_id = :m AND status = 'WAITING'", ['m' => $memberId]);
    }

    /** @return list<int> book ids the member has on loan right now */
    public function openBookIds(int $memberId): array
    {
        return array_map(static fn ($r) => (int) $r['book_id'], $this->db()->all("SELECT book_id FROM loans WHERE member_id = :m AND status = 'OPEN'", ['m' => $memberId]));
    }

    /** @return array<string,mixed>|null the READY reservation of this member on the title */
    public function memberHold(int $memberId, int $copyId): ?array
    {
        return $this->db()->one("SELECT id, hold_until FROM reservations WHERE member_id = :m AND held_copy_id = :c AND status = 'READY'", ['m' => $memberId, 'c' => $copyId]);
    }

    public function pendingReservations(int $bookId): int
    {
        return (int) $this->db()->scalar("SELECT count(*) FROM reservations WHERE book_id = :b AND status IN ('QUEUED','READY')", ['b' => $bookId]);
    }

    // --- loans -------------------------------------------------------------------------------------

    /** @return array<string,mixed>|null */
    public function find(int $id, bool $lock = false): ?array
    {
        return $this->db()->one('SELECT * FROM loans WHERE id = :id' . ($lock ? ' FOR UPDATE' : ''), ['id' => $id]);
    }

    /** @return array<string,mixed>|null the OPEN loan of a copy, locked */
    public function openLoanOfCopy(int $copyId): ?array
    {
        return $this->db()->one("SELECT * FROM loans WHERE copy_id = :c AND status = 'OPEN' FOR UPDATE", ['c' => $copyId]);
    }

    public function insert(int $copyId, int $memberId, int $bookId, string $due, int $userId): int
    {
        return (int) $this->db()->scalar(
            "INSERT INTO loans (copy_id, member_id, book_id, status, checked_out_at, checked_out_by, due_date, renewal_count)
             VALUES (:c, :m, :b, 'OPEN', :now, :u, :due, 0) RETURNING id",
            ['c' => $copyId, 'm' => $memberId, 'b' => $bookId, 'now' => $this->app->clock->stamp(), 'u' => $userId, 'due' => $due]
        );
    }

    public function markReturned(int $id, int $userId): void
    {
        $this->db()->exec("UPDATE loans SET status = 'RETURNED', returned_at = :now, returned_by = :u WHERE id = :id", ['now' => $this->app->clock->stamp(), 'u' => $userId, 'id' => $id]);
    }

    public function markLost(int $id): void
    {
        $this->db()->exec("UPDATE loans SET status = 'LOST' WHERE id = :id", ['id' => $id]);
    }

    public function renew(int $id, string $oldDue, string $newDue, int $userId): void
    {
        $this->db()->exec('INSERT INTO renewals (loan_id, old_due_date, new_due_date, renewed_by, renewed_at) VALUES (:l, :o, :n, :u, :now)',
            ['l' => $id, 'o' => $oldDue, 'n' => $newDue, 'u' => $userId, 'now' => $this->app->clock->stamp()]);
        $this->db()->exec('UPDATE loans SET due_date = :n, renewal_count = renewal_count + 1 WHERE id = :id', ['n' => $newDue, 'id' => $id]);
    }

    /** @return array<string,mixed>|null a loan with its member, book and copy, for pages */
    public function detail(int $id): ?array
    {
        return $this->db()->one(
            'SELECT l.*, m.full_name, m.member_number, m.status AS member_status, m.valid_until, b.title, k.barcode
             FROM loans l JOIN members m ON m.id = l.member_id JOIN books b ON b.id = l.book_id JOIN book_copies k ON k.id = l.copy_id WHERE l.id = :id',
            ['id' => $id]
        );
    }

    /** @param array{tab:string,q:string,member:string,due_to:string} $f @return array{0:string,1:array<string,mixed>} */
    private function where(array $f, string $today): array
    {
        $w = [];
        $p = [];
        switch ($f['tab']) {
            case 'overdue':
                $w[] = "l.status = 'OPEN' AND l.due_date < :today";
                $p['today'] = $today;
                break;
            case 'returned':
                $w[] = "l.status = 'RETURNED'";
                break;
            case 'lost':
                $w[] = "l.status = 'LOST'";
                break;
            default:
                $w[] = "l.status = 'OPEN'";
        }
        if ($f['q'] !== '') {
            $w[] = '(m.full_name ILIKE :q OR m.member_number ILIKE :q OR b.title ILIKE :q OR k.barcode ILIKE :q OR k.accession_number ILIKE :q)';
            $p['q'] = Db::like($f['q']);
        }
        if ($f['member'] !== '') {
            $w[] = 'upper(m.member_number) = upper(:mn)';
            $p['mn'] = $f['member'];
        }
        if ($f['due_to'] !== '') {
            $w[] = 'l.due_date <= :due';
            $p['due'] = $f['due_to'];
        }
        return [implode(' AND ', $w), $p];
    }

    private const FROM = 'FROM loans l JOIN members m ON m.id = l.member_id JOIN books b ON b.id = l.book_id JOIN book_copies k ON k.id = l.copy_id';

    /** @param array{tab:string,q:string,member:string,due_to:string} $f */
    public function count(array $f): int
    {
        [$w, $p] = $this->where($f, $this->app->clock->today());
        return (int) $this->db()->scalar('SELECT count(*) ' . self::FROM . " WHERE $w", $p);
    }

    /** @param array{tab:string,q:string,member:string,due_to:string} $f @return list<array<string,mixed>> */
    public function page(array $f, int $limit, int $offset): array
    {
        [$w, $p] = $this->where($f, $this->app->clock->today());
        $order = match ($f['tab']) {
            'returned' => 'l.returned_at DESC, l.id DESC',
            'lost' => 'l.checked_out_at DESC, l.id DESC',
            default => 'l.due_date, l.id',
        };
        $p['lim'] = $limit;
        $p['off'] = $offset;
        return $this->db()->all(
            "SELECT l.id, l.status, l.checked_out_at, l.due_date, l.returned_at, l.renewal_count, m.id AS member_id, m.full_name, m.member_number, b.id AS book_id, b.title, k.barcode
             " . self::FROM . " WHERE $w ORDER BY $order LIMIT :lim OFFSET :off",
            $p
        );
    }

    /** @return array{open:int,overdue:int} numbers shown on the tabs */
    public function tabCounts(): array
    {
        $r = $this->db()->one("SELECT count(*) FILTER (WHERE status = 'OPEN') AS o, count(*) FILTER (WHERE status = 'OPEN' AND due_date < :t) AS d FROM loans", ['t' => $this->app->clock->today()]);
        return ['open' => (int) $r['o'], 'overdue' => (int) $r['d']];
    }

    /** Loans returned on the Kabul working day. @return list<array<string,mixed>> */
    public function returnedOn(string $date, int $limit = 12): array
    {
        [$s, $e] = $this->app->clock->dayBounds($date);
        return $this->db()->all(
            "SELECT l.id, l.returned_at, l.due_date, m.full_name, b.title FROM loans l JOIN members m ON m.id = l.member_id JOIN books b ON b.id = l.book_id
             WHERE l.status = 'RETURNED' AND l.returned_at >= :s AND l.returned_at < :e ORDER BY l.returned_at DESC, l.id DESC LIMIT :lim",
            ['s' => $s, 'e' => $e, 'lim' => $limit]
        );
    }

    public function returnedCountOn(string $date): int
    {
        [$s, $e] = $this->app->clock->dayBounds($date);
        return (int) $this->db()->scalar("SELECT count(*) FROM loans WHERE status = 'RETURNED' AND returned_at >= :s AND returned_at < :e", ['s' => $s, 'e' => $e]);
    }

    // --- lost-book cases ---------------------------------------------------------------------------

    public function insertCase(string $number, int $loanId, int $memberId, int $bookId, int $copyId, int $userId): int
    {
        return (int) $this->db()->scalar(
            "INSERT INTO lost_cases (case_number, loan_id, member_id, book_id, lost_copy_id, status, declared_at, declared_by)
             VALUES (:n, :l, :m, :b, :c, 'WAITING', :now, :u) RETURNING id",
            ['n' => $number, 'l' => $loanId, 'm' => $memberId, 'b' => $bookId, 'c' => $copyId, 'now' => $this->app->clock->stamp(), 'u' => $userId]
        );
    }

    /** @return array<string,mixed>|null */
    public function lockCase(int $id): ?array
    {
        return $this->db()->one('SELECT * FROM lost_cases WHERE id = :id FOR UPDATE', ['id' => $id]);
    }

    public function closeCase(int $id, int $userId, int $copyId): void
    {
        $this->db()->exec("UPDATE lost_cases SET status = 'REPLACED', replaced_at = :now, replaced_by = :u, replacement_copy_id = :c WHERE id = :id",
            ['now' => $this->app->clock->stamp(), 'u' => $userId, 'c' => $copyId, 'id' => $id]);
    }

    /** @param array{status:string,q:string} $f @return array{0:string,1:array<string,mixed>} */
    private function caseWhere(array $f): array
    {
        $w = ['TRUE'];
        $p = [];
        if ($f['status'] === 'waiting') {
            $w[] = "c.status = 'WAITING'";
        } elseif ($f['status'] === 'replaced') {
            $w[] = "c.status = 'REPLACED'";
        }
        if ($f['q'] !== '') {
            $w[] = '(c.case_number ILIKE :q OR m.full_name ILIKE :q OR m.member_number ILIKE :q OR b.title ILIKE :q OR k.barcode ILIKE :q)';
            $p['q'] = Db::like($f['q']);
        }
        return [implode(' AND ', $w), $p];
    }

    private const CASE_FROM = 'FROM lost_cases c JOIN members m ON m.id = c.member_id JOIN books b ON b.id = c.book_id JOIN book_copies k ON k.id = c.lost_copy_id';

    /** @param array{status:string,q:string} $f */
    public function caseCount(array $f): int
    {
        [$w, $p] = $this->caseWhere($f);
        return (int) $this->db()->scalar('SELECT count(*) ' . self::CASE_FROM . " WHERE $w", $p);
    }

    /** @param array{status:string,q:string} $f @return list<array<string,mixed>> */
    public function casePage(array $f, int $limit, int $offset): array
    {
        [$w, $p] = $this->caseWhere($f);
        $p['lim'] = $limit;
        $p['off'] = $offset;
        return $this->db()->all(
            "SELECT c.id, c.case_number, c.status, c.declared_at, c.replaced_at, m.id AS member_id, m.full_name, m.member_number, b.title, k.barcode
             " . self::CASE_FROM . " WHERE $w ORDER BY (c.status = 'WAITING') DESC, c.declared_at DESC, c.id DESC LIMIT :lim OFFSET :off",
            $p
        );
    }

    /** @return array{waiting:int,replaced:int,all:int,longest:int,replaced_month:int} */
    public function caseStats(): array
    {
        $today = $this->app->clock->today();
        $monthStart = substr($today, 0, 8) . '01';
        $next = $this->app->clock->addDays($monthStart, 32);
        $next = substr($next, 0, 8) . '01';
        [$ms] = $this->app->clock->dayBounds($monthStart);
        [$ns] = $this->app->clock->dayBounds($next);
        $r = $this->db()->one(
            "SELECT count(*) FILTER (WHERE status = 'WAITING') AS w, count(*) FILTER (WHERE status = 'REPLACED') AS r, count(*) AS a,
                    count(*) FILTER (WHERE status = 'REPLACED' AND replaced_at >= :ms AND replaced_at < :ns) AS rm,
                    min(declared_at) FILTER (WHERE status = 'WAITING') AS oldest
             FROM lost_cases",
            ['ms' => $ms, 'ns' => $ns]
        );
        $longest = $r['oldest'] === null ? 0 : max(0, $this->app->clock->daysBetween($this->app->clock->kabulDate((string) $r['oldest']), $today));
        return ['waiting' => (int) $r['w'], 'replaced' => (int) $r['r'], 'all' => (int) $r['a'], 'longest' => $longest, 'replaced_month' => (int) $r['rm']];
    }

    /** @return array<string,mixed>|null */
    public function caseDetail(int $id): ?array
    {
        return $this->db()->one(
            "SELECT c.*, m.full_name, m.member_number, b.title, k.barcode AS lost_barcode, k.id AS lost_copy,
                    du.full_name AS declared_by_name, ru.full_name AS replaced_by_name, rk.barcode AS replacement_barcode,
                    l.checked_out_at, l.due_date
             FROM lost_cases c JOIN members m ON m.id = c.member_id JOIN books b ON b.id = c.book_id JOIN book_copies k ON k.id = c.lost_copy_id
             JOIN loans l ON l.id = c.loan_id JOIN users du ON du.id = c.declared_by LEFT JOIN users ru ON ru.id = c.replaced_by LEFT JOIN book_copies rk ON rk.id = c.replacement_copy_id
             WHERE c.id = :id",
            ['id' => $id]
        );
    }

    /** @return list<array<string,mixed>> audit rows of this case and its loan, newest first */
    public function caseActivity(int $caseId, int $loanId): array
    {
        return $this->db()->all(
            "SELECT a.occurred_at, a.action, a.summary FROM audit_log a
             WHERE (a.entity_type = 'lost_case' AND a.entity_id = :c) OR (a.entity_type = 'loan' AND a.entity_id = :l) OR a.details->>'loan_id' = :ls
             ORDER BY a.id DESC LIMIT 30",
            ['c' => $caseId, 'l' => $loanId, 'ls' => (string) $loanId]
        );
    }
}
