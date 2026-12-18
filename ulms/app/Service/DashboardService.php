<?php

declare(strict_types=1);

namespace Ulms\Service;

use Ulms\Core\App;

/** The numbers and lists of the staff dashboard (FR-D01). Every number is a direct count, no cache. */
final class DashboardService
{
    public function __construct(private App $app)
    {
    }

    /** @return array{checked_out:int,returned:int,due_today:int,overdue:int,ready:int,lost_waiting:int} */
    public function tiles(): array
    {
        $today = $this->app->clock->today();
        [$s, $e] = $this->app->clock->dayBounds($today);
        $r = $this->app->db->one(
            "SELECT
               (SELECT count(*) FROM loans WHERE checked_out_at >= :s AND checked_out_at < :e) AS co,
               (SELECT count(*) FROM loans WHERE status = 'RETURNED' AND returned_at >= :s AND returned_at < :e) AS ret,
               (SELECT count(*) FROM loans WHERE status = 'OPEN' AND due_date = :t) AS due,
               (SELECT count(*) FROM loans WHERE status = 'OPEN' AND due_date < :t) AS od,
               (SELECT count(*) FROM reservations WHERE status = 'READY') AS rd,
               (SELECT count(*) FROM lost_cases WHERE status = 'WAITING') AS lw",
            ['s' => $s, 'e' => $e, 't' => $today]
        );
        return ['checked_out' => (int) $r['co'], 'returned' => (int) $r['ret'], 'due_today' => (int) $r['due'], 'overdue' => (int) $r['od'], 'ready' => (int) $r['rd'], 'lost_waiting' => (int) $r['lw']];
    }

    /** The five most overdue loans. @return list<array<string,mixed>> */
    public function overdue(int $limit = 5): array
    {
        return $this->app->db->all(
            "SELECT l.id, l.due_date, m.id AS member_id, m.full_name, m.member_number, b.title, k.barcode
             FROM loans l JOIN members m ON m.id = l.member_id JOIN books b ON b.id = l.book_id JOIN book_copies k ON k.id = l.copy_id
             WHERE l.status = 'OPEN' AND l.due_date < :t ORDER BY l.due_date, l.id LIMIT :lim",
            ['t' => $this->app->clock->today(), 'lim' => $limit]
        );
    }

    /** Copies waiting on the hold shelf, soonest deadline first. @return list<array<string,mixed>> */
    public function holdShelf(int $limit = 6): array
    {
        return $this->app->db->all(
            "SELECT r.id, r.hold_until, m.full_name, m.member_number, b.title, k.barcode
             FROM reservations r JOIN members m ON m.id = r.member_id JOIN books b ON b.id = r.book_id JOIN book_copies k ON k.id = r.held_copy_id
             WHERE r.status = 'READY' ORDER BY r.hold_until, r.id LIMIT :lim",
            ['lim' => $limit]
        );
    }

    /** The latest audit rows for the "Recent activity" panel. @return list<array{time:string,who:string,text:string}> */
    public function recent(int $limit = 8): array
    {
        $rows = $this->app->db->all(
            "SELECT a.occurred_at, a.actor_type, a.summary, u.full_name FROM audit_log a LEFT JOIN users u ON u.id = a.actor_user_id
             WHERE a.success ORDER BY a.id DESC LIMIT :lim",
            ['lim' => $limit]
        );
        $out = [];
        foreach ($rows as $a) {
            $who = $a['actor_type'] === 'SYSTEM' ? 'System' : ($a['actor_type'] === 'USER' ? (string) $a['full_name'] : 'Visitor');
            $out[] = ['time' => substr($this->app->clock->kabul((string) $a['occurred_at']), 11, 5), 'who' => $who, 'text' => (string) $a['summary']];
        }
        return $out;
    }
}
