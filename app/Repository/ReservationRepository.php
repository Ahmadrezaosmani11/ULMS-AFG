<?php

declare(strict_types=1);

namespace Ulms\Repository;

use Ulms\Core\App;
use Ulms\Infrastructure\Db;

/** SQL access for the reservation pages (no rules here; ReservationService owns the rules). */
final class ReservationRepository
{
    public const TABS = ['active', 'fulfilled', 'expired', 'cancelled'];

    public function __construct(private App $app)
    {
    }

    private function db(): Db
    {
        return $this->app->db;
    }

    private function statusSql(string $tab): string
    {
        return match ($tab) {
            'fulfilled' => "r.status = 'FULFILLED'",
            'expired' => "r.status = 'EXPIRED'",
            'cancelled' => "r.status = 'CANCELLED'",
            default => "r.status IN ('QUEUED','READY')",
        };
    }

    private const FROM = 'FROM reservations r JOIN books b ON b.id = r.book_id JOIN members m ON m.id = r.member_id JOIN users u ON u.id = r.requested_by';

    public function count(string $tab): int
    {
        return (int) $this->db()->scalar('SELECT count(*) ' . self::FROM . ' WHERE ' . $this->statusSql($tab));
    }

    /** @return list<array<string,mixed>> */
    public function page(string $tab, int $limit, int $offset): array
    {
        $order = $tab === 'active' ? "(r.status = 'READY') DESC, r.hold_until NULLS LAST, r.created_at, r.id" : 'r.closed_at DESC NULLS LAST, r.id DESC';
        return $this->db()->all(
            "SELECT r.id, r.status, r.created_at, r.on_behalf, r.hold_until, r.closed_at, b.id AS book_id, b.title, m.id AS member_id, m.full_name, m.member_number, u.full_name AS made_by,
                    CASE WHEN r.status = 'QUEUED' THEN 1 + (SELECT count(*) FROM reservations r2 WHERE r2.book_id = r.book_id AND r2.status = 'QUEUED' AND (r2.created_at, r2.id) < (r.created_at, r.id)) END AS position
             " . self::FROM . ' WHERE ' . $this->statusSql($tab) . " ORDER BY $order LIMIT :lim OFFSET :off",
            ['lim' => $limit, 'off' => $offset]
        );
    }

    /** @return array<string,mixed>|null */
    public function detail(int $id): ?array
    {
        return $this->db()->one(
            'SELECT r.id, r.status, r.book_id, r.hold_until, b.title, m.id AS member_id, m.full_name, m.member_number ' . self::FROM . ' WHERE r.id = :id',
            ['id' => $id]
        );
    }

    /**
     * Titles for the "New reservation" picker. Reservable titles (active, a circulating copy, none available) come first.
     * @return list<array<string,mixed>>
     */
    public function pickable(string $q, int $memberId, int $limit = 20): array
    {
        $where = ['TRUE'];
        $p = ['m' => $memberId, 'lim' => $limit];
        if ($q !== '') {
            $where[] = '(b.title ILIKE :q OR EXISTS (SELECT 1 FROM book_authors ba JOIN authors a ON a.id = ba.author_id WHERE ba.book_id = b.id AND a.full_name ILIKE :q)
                         OR b.isbn_13 = :digits OR b.isbn_10 = :digits)';
            $p['q'] = Db::like($q);
            $p['digits'] = preg_replace('/[^0-9Xx]/', '', $q) ?? '';
        } else {
            $where[] = 'b.is_active AND c.circulating > 0 AND c.available = 0';
        }
        return $this->db()->all(
            "SELECT b.id, b.title, b.is_active, b.publication_year, c.circulating, c.available,
                    (SELECT count(*) FROM reservations r WHERE r.book_id = b.id AND r.status IN ('QUEUED','READY')) AS waiting,
                    (SELECT count(*) FROM reservations r WHERE r.book_id = b.id AND r.status = 'QUEUED') AS queued,
                    EXISTS (SELECT 1 FROM loans l WHERE l.book_id = b.id AND l.member_id = :m AND l.status = 'OPEN') AS has_loan,
                    EXISTS (SELECT 1 FROM reservations r WHERE r.book_id = b.id AND r.member_id = :m AND r.status IN ('QUEUED','READY')) AS has_res,
                    (SELECT string_agg(a.full_name, '|' ORDER BY ba.position) FROM book_authors ba JOIN authors a ON a.id = ba.author_id WHERE ba.book_id = b.id) AS authors
             FROM books b
             CROSS JOIN LATERAL (SELECT count(*) FILTER (WHERE k.status IN ('AVAILABLE','CHECKED_OUT','RESERVED')) AS circulating, count(*) FILTER (WHERE k.status = 'AVAILABLE') AS available FROM book_copies k WHERE k.book_id = b.id) c
             WHERE " . implode(' AND ', $where) . "
             ORDER BY (b.is_active AND c.circulating > 0 AND c.available = 0) DESC, b.title, b.id LIMIT :lim",
            $p
        );
    }
}
