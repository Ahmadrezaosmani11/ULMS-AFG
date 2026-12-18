<?php

declare(strict_types=1);

namespace Ulms\Repository;

use Ulms\Core\App;
use Ulms\Infrastructure\Db;

/** Read and write access to members and library cards (SQL only, no rules). */
final class MemberRepository
{
    public const TYPES = ['STUDENT' => 'Student', 'FACULTY' => 'Faculty', 'STAFF' => 'Staff'];

    public function __construct(private App $app)
    {
    }

    /**
     * @param array{q:string,status:string,type:string} $f
     * @return array{0:string,1:array<string,mixed>}
     */
    private function where(array $f): array
    {
        $w = ['TRUE'];
        $p = [];
        if ($f['q'] !== '') {
            $w[] = '(m.full_name ILIKE :q OR m.member_number ILIKE :q OR m.university_id ILIKE :q OR u.email ILIKE :q)';
            $p['q'] = Db::like($f['q']);
        }
        $today = $this->app->clock->today();
        if ($f['status'] === 'active') {
            $w[] = "m.status = 'ACTIVE' AND m.valid_until >= :today";
            $p['today'] = $today;
        } elseif ($f['status'] === 'suspended') {
            $w[] = "m.status = 'SUSPENDED'";
        } elseif ($f['status'] === 'expired') {
            $w[] = "m.status = 'ACTIVE' AND m.valid_until < :today";
            $p['today'] = $today;
        }
        if ($f['type'] !== '') {
            $w[] = 'm.member_type = :type';
            $p['type'] = $f['type'];
        }
        return [implode(' AND ', $w), $p];
    }

    /** @param array{q:string,status:string,type:string} $f */
    public function count(array $f): int
    {
        [$w, $p] = $this->where($f);
        return (int) $this->app->db->scalar("SELECT count(*) FROM members m JOIN users u ON u.id = m.user_id WHERE $w", $p);
    }

    /**
     * @param array{q:string,status:string,type:string} $f
     * @return list<array<string,mixed>>
     */
    public function page(array $f, int $limit, int $offset): array
    {
        [$w, $p] = $this->where($f);
        $p['lim'] = $limit;
        $p['off'] = $offset;
        $p['t2'] = $this->app->clock->today();
        return $this->app->db->all(
            "SELECT m.*, u.email,
                    (SELECT count(*) FROM loans l WHERE l.member_id = m.id AND l.status = 'OPEN') AS open_loans,
                    (SELECT count(*) FROM loans l WHERE l.member_id = m.id AND l.status = 'OPEN' AND l.due_date < :t2) AS overdue_loans
             FROM members m JOIN users u ON u.id = m.user_id WHERE $w ORDER BY lower(m.full_name), m.id LIMIT :lim OFFSET :off",
            $p
        );
    }

    /** @return array<string,mixed>|null */
    public function find(int $id): ?array
    {
        return $this->app->db->one(
            'SELECT m.*, u.email, u.full_name AS account_name, u.last_login_at, u.must_change_password, u.is_active AS account_active
             FROM members m JOIN users u ON u.id = m.user_id WHERE m.id = :id',
            ['id' => $id]
        );
    }

    /** @return array<string,mixed>|null */
    public function findByUser(int $userId): ?array
    {
        $id = $this->app->db->scalar('SELECT id FROM members WHERE user_id = :u', ['u' => $userId]);
        return $id === null ? null : $this->find((int) $id);
    }

    /** @return array<string,mixed>|null the row, locked FOR UPDATE */
    public function lock(int $id): ?array
    {
        return $this->app->db->one('SELECT m.*, u.email FROM members m JOIN users u ON u.id = m.user_id WHERE m.id = :id FOR UPDATE OF m', ['id' => $id]);
    }

    public function universityIdTaken(string $universityId, ?int $exceptId = null): bool
    {
        return (bool) $this->app->db->scalar(
            'SELECT 1 FROM members WHERE lower(university_id) = lower(:u) AND id <> :x',
            ['u' => $universityId, 'x' => $exceptId ?? 0]
        );
    }

    /** @param array<string,mixed> $d */
    public function insert(int $userId, string $number, array $d): int
    {
        return (int) $this->app->db->scalar(
            'INSERT INTO members (member_number, user_id, university_id, full_name, member_type, department, phone, valid_until)
             VALUES (:n, :u, :uid, :fn, :t, :d, :p, :v) RETURNING id',
            ['n' => $number, 'u' => $userId, 'uid' => $d['university_id'], 'fn' => $d['full_name'], 't' => $d['member_type'], 'd' => $d['department'], 'p' => $d['phone'] === '' ? null : $d['phone'], 'v' => $d['valid_until']]
        );
    }

    /** @param array<string,mixed> $d */
    public function updateDetails(int $id, array $d): void
    {
        $this->app->db->exec(
            'UPDATE members SET university_id = :uid, member_type = :t, department = :d, phone = :p, valid_until = :v, updated_at = now() WHERE id = :id',
            ['id' => $id, 'uid' => $d['university_id'], 't' => $d['member_type'], 'd' => $d['department'], 'p' => $d['phone'] === '' ? null : $d['phone'], 'v' => $d['valid_until']]
        );
    }

    public function updateName(int $id, string $name): void
    {
        $this->app->db->exec('UPDATE members SET full_name = :n, updated_at = now() WHERE id = :id', ['id' => $id, 'n' => $name]);
    }

    public function setStatus(int $id, string $status): void
    {
        $this->app->db->exec('UPDATE members SET status = :s, updated_at = now() WHERE id = :id', ['id' => $id, 's' => $status]);
    }

    /** @return array<string,mixed>|null */
    public function activeCard(int $memberId): ?array
    {
        return $this->app->db->one("SELECT * FROM library_cards WHERE member_id = :m AND status = 'ACTIVE'", ['m' => $memberId]);
    }

    public function insertCard(int $memberId, string $number): int
    {
        return (int) $this->app->db->scalar('INSERT INTO library_cards (member_id, card_number) VALUES (:m, :n) RETURNING id', ['m' => $memberId, 'n' => $number]);
    }

    public function deactivateCard(int $cardId): void
    {
        $this->app->db->exec("UPDATE library_cards SET status = 'INACTIVE', deactivated_at = now() WHERE id = :id", ['id' => $cardId]);
    }

    /** @return list<array<string,mixed>> open loans with title and copy barcode */
    public function openLoans(int $memberId): array
    {
        return $this->app->db->all(
            "SELECT l.id, l.checked_out_at, l.due_date, l.renewal_count, b.id AS book_id, b.title, c.barcode
             FROM loans l JOIN book_copies c ON c.id = l.copy_id JOIN books b ON b.id = l.book_id
             WHERE l.member_id = :m AND l.status = 'OPEN' ORDER BY l.due_date, l.id",
            ['m' => $memberId]
        );
    }

    /** @return list<array<string,mixed>> QUEUED and READY reservations with title and queue position */
    public function activeReservations(int $memberId): array
    {
        return $this->app->db->all(
            "SELECT r.id, r.status, r.created_at, r.hold_until, b.id AS book_id, b.title,
                    CASE WHEN r.status = 'QUEUED' THEN (SELECT count(*) FROM reservations q WHERE q.book_id = r.book_id AND q.status = 'QUEUED'
                         AND (q.created_at, q.id) <= (r.created_at, r.id)) END AS position
             FROM reservations r JOIN books b ON b.id = r.book_id
             WHERE r.member_id = :m AND r.status IN ('QUEUED','READY') ORDER BY r.created_at, r.id",
            ['m' => $memberId]
        );
    }

    /** @return list<array<string,mixed>> lost books still waiting for a replacement */
    public function waitingLostCases(int $memberId): array
    {
        return $this->app->db->all(
            "SELECT lc.id, lc.case_number, lc.declared_at, b.title FROM lost_cases lc JOIN books b ON b.id = lc.book_id
             WHERE lc.member_id = :m AND lc.status = 'WAITING' ORDER BY lc.id",
            ['m' => $memberId]
        );
    }

    /** @return list<array<string,mixed>> what happened to this member (audit rows that name the member) */
    public function history(int $memberId, int $limit = 8): array
    {
        return $this->app->db->all(
            "SELECT a.occurred_at, a.summary, a.action, u.full_name AS actor_name
             FROM audit_log a LEFT JOIN users u ON u.id = a.actor_user_id
             WHERE a.success AND ((a.entity_type = 'member' AND a.entity_id = :m) OR (a.details ->> 'member_id') = :ms)
             ORDER BY a.id DESC LIMIT :n",
            ['m' => $memberId, 'ms' => (string) $memberId, 'n' => $limit]
        );
    }
}
