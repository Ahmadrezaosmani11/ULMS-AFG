<?php

declare(strict_types=1);

namespace Ulms\Service;

use Ulms\Core\App;
use Ulms\Core\NotFoundException;
use Ulms\Core\RuleException;
use Ulms\Domain\Actor;
use Ulms\Infrastructure\Db;

/**
 * Reservations on a title and the hold shelf (SRS 4.5, BR-08..BR-13).
 *
 * Locking convention for every code path that changes availability of a title: lock the BOOK row first
 * (SELECT ... FOR UPDATE on books), then its copies, then its reservations. All methods here join the
 * caller's transaction (Db::tx is re-entrant) and are the only code that turns a reservation READY.
 */
final class ReservationService
{
    private Db $db;
    private AuditService $audit;

    public function __construct(private App $app)
    {
        $this->db = $app->db;
        $this->audit = $app->make(AuditService::class);
    }

    /** Active and inside the validity period: only such members can borrow or hold a book (BR-01, FR-V06). @param array<string,mixed> $member */
    public function memberEligible(array $member): bool
    {
        return $member['status'] === 'ACTIVE' && (string) $member['valid_until'] >= $this->app->clock->today();
    }

    /** Lock the title row. Returns false when the title does not exist. */
    public function lockBook(int $bookId): ?array
    {
        return $this->db->one('SELECT id, title, is_active FROM books WHERE id = :id FOR UPDATE', ['id' => $bookId]);
    }

    /**
     * Make a reservation (FR-V01..V04). $onBehalf is true when a staff member reserves for a scanned member.
     * @throws RuleException MEMBER_INACTIVE, RESERVATION_NOT_ALLOWED, DUPLICATE_TITLE_LOAN, DUPLICATE_ACTIVE_RESERVATION
     */
    public function create(Actor $actor, int $memberId, int $bookId, bool $onBehalf): int
    {
        if ($onBehalf) {
            $actor->require('reservation.create_any');
        } else {
            $actor->require('reservation.create_own');
            if ($actor->memberId !== $memberId) {
                throw new NotFoundException();
            }
        }
        return (int) $this->db->tx(function () use ($actor, $memberId, $bookId, $onBehalf): int {
            $book = $this->lockBook($bookId);
            if ($book === null) {
                throw new NotFoundException();
            }
            $member = $this->db->one('SELECT id, member_number, status, valid_until FROM members WHERE id = :id FOR SHARE', ['id' => $memberId]);
            if ($member === null) {
                throw new NotFoundException();
            }
            if (!$this->memberEligible($member)) {
                throw new RuleException('MEMBER_INACTIVE');
            }
            if (!$book['is_active']) {
                throw new RuleException('RESERVATION_NOT_ALLOWED', 'TITLE_INACTIVE');
            }
            $counts = $this->db->one(
                "SELECT count(*) FILTER (WHERE status IN ('AVAILABLE','CHECKED_OUT','RESERVED')) AS circulating,
                        count(*) FILTER (WHERE status = 'AVAILABLE') AS available
                 FROM book_copies WHERE book_id = :b",
                ['b' => $bookId]
            );
            if ((int) $counts['circulating'] === 0) {
                throw new RuleException('RESERVATION_NOT_ALLOWED', 'NO_CIRCULATING_COPY');
            }
            if ((int) $counts['available'] > 0) {
                throw new RuleException('RESERVATION_NOT_ALLOWED', 'COPY_AVAILABLE');
            }
            if ($this->db->scalar("SELECT 1 FROM loans WHERE member_id = :m AND book_id = :b AND status = 'OPEN'", ['m' => $memberId, 'b' => $bookId])) {
                throw new RuleException('DUPLICATE_TITLE_LOAN');
            }
            if ($this->db->scalar("SELECT 1 FROM reservations WHERE member_id = :m AND book_id = :b AND status IN ('QUEUED','READY')", ['m' => $memberId, 'b' => $bookId])) {
                throw new RuleException('DUPLICATE_ACTIVE_RESERVATION');
            }
            try {
                $id = (int) $this->db->scalar(
                    'INSERT INTO reservations (book_id, member_id, requested_by, on_behalf, created_at)
                     VALUES (:b, :m, :u, :ob, :t) RETURNING id',
                    ['b' => $bookId, 'm' => $memberId, 'u' => $actor->userId, 'ob' => $onBehalf, 't' => $this->app->clock->stamp()]
                );
            } catch (\PDOException $e) {
                if (Db::isUnique($e)) {
                    throw new RuleException('DUPLICATE_ACTIVE_RESERVATION');
                }
                throw $e;
            }
            $this->audit->record($actor, 'RESERVATION_CREATE', 'Reservation for ' . $member['member_number'] . ' on "' . $book['title'] . '"', [
                'entity' => 'reservation', 'id' => $id,
                'details' => ['on_behalf' => $onBehalf, 'book_id' => $bookId, 'member_id' => $memberId],
            ]);
            return $id;
        });
    }

    /**
     * Give free copies of a title to waiting members, in queue order (FR-V06). Returns how many became READY.
     * Run it after: a return, a cancel, an expiry, a new copy, a revert, a member being re-activated, and any new loan on the title.
     */
    public function allocateForBook(int $bookId, Actor $actor): int
    {
        return (int) $this->db->tx(function () use ($bookId, $actor): int {
            $book = $this->lockBook($bookId);
            if ($book === null || !$book['is_active']) {
                return 0;
            }
            $made = 0;
            $today = $this->app->clock->today();
            $holdDays = $this->app->make(SettingsService::class)->policy()['hold_shelf_days'];
            while (true) {
                $copy = $this->db->one(
                    "SELECT id, barcode FROM book_copies WHERE book_id = :b AND status = 'AVAILABLE' ORDER BY id LIMIT 1 FOR UPDATE",
                    ['b' => $bookId]
                );
                if ($copy === null) {
                    break;
                }
                $res = $this->db->one(
                    "SELECT r.id, m.member_number FROM reservations r JOIN members m ON m.id = r.member_id
                     WHERE r.book_id = :b AND r.status = 'QUEUED' AND m.status = 'ACTIVE' AND m.valid_until >= :today
                     ORDER BY r.created_at, r.id LIMIT 1 FOR UPDATE OF r",
                    ['b' => $bookId, 'today' => $today]
                );
                if ($res === null) {
                    break;
                }
                $holdUntil = $this->app->clock->addDays($today, $holdDays);
                $this->db->exec("UPDATE book_copies SET status = 'RESERVED', updated_at = now() WHERE id = :c", ['c' => $copy['id']]);
                $this->db->exec(
                    "UPDATE reservations SET status = 'READY', held_copy_id = :c, ready_at = :t, hold_until = :h WHERE id = :id",
                    ['c' => $copy['id'], 't' => $this->app->clock->stamp(), 'h' => $holdUntil, 'id' => $res['id']]
                );
                $this->audit->record($actor, 'RESERVATION_READY', $copy['barcode'] . ' is held for ' . $res['member_number'] . ' until ' . $holdUntil, [
                    'entity' => 'reservation', 'id' => (int) $res['id'],
                    'details' => ['book_id' => $bookId, 'copy_id' => (int) $copy['id'], 'hold_until' => $holdUntil],
                ]);
                $made++;
            }
            return $made;
        });
    }

    /** Allocate for every title where this member waits (used when a member is re-activated, FR-V06). */
    public function allocateForMember(int $memberId, Actor $actor): int
    {
        $made = 0;
        $books = $this->db->all("SELECT DISTINCT book_id FROM reservations WHERE member_id = :m AND status = 'QUEUED' ORDER BY book_id", ['m' => $memberId]);
        foreach ($books as $b) {
            $made += $this->allocateForBook((int) $b['book_id'], $actor);
        }
        return $made;
    }

    /**
     * READY → QUEUED: the member can no longer collect (FR-V08). The place in the queue is kept (created_at unchanged).
     * The held copy becomes AVAILABLE. With $allocate = false the caller promises to deal with the freed copy itself
     * (e.g. it is about to withdraw it) and to call allocateForBook() afterwards.
     */
    public function revert(int $reservationId, Actor $actor, bool $allocate = true): void
    {
        $this->db->tx(function () use ($reservationId, $actor, $allocate): void {
            $res = $this->db->one(
                "SELECT r.id, r.book_id, r.held_copy_id, m.member_number FROM reservations r JOIN members m ON m.id = r.member_id
                 WHERE r.id = :id AND r.status = 'READY' FOR UPDATE OF r",
                ['id' => $reservationId]
            );
            if ($res === null) {
                return;
            }
            $this->lockBook((int) $res['book_id']);
            $this->db->exec("UPDATE reservations SET status = 'QUEUED', held_copy_id = NULL, ready_at = NULL, hold_until = NULL WHERE id = :id", ['id' => $reservationId]);
            $this->db->exec("UPDATE book_copies SET status = 'AVAILABLE', updated_at = now() WHERE id = :c AND status = 'RESERVED'", ['c' => $res['held_copy_id']]);
            $this->audit->record($actor, 'RESERVATION_REVERT', 'Reservation of ' . $res['member_number'] . ' returned to the queue', [
                'entity' => 'reservation', 'id' => $reservationId,
                'details' => ['book_id' => (int) $res['book_id'], 'copy_id' => (int) $res['held_copy_id']],
            ]);
            if ($allocate) {
                $this->allocateForBook((int) $res['book_id'], $actor);
            }
        });
    }

    /** Revert every READY reservation of a member who was suspended or expired (FR-V08). */
    public function revertForMember(int $memberId, Actor $actor): int
    {
        $ids = $this->db->all("SELECT id FROM reservations WHERE member_id = :m AND status = 'READY' ORDER BY id", ['m' => $memberId]);
        foreach ($ids as $r) {
            $this->revert((int) $r['id'], $actor);
        }
        return count($ids);
    }

    /** Revert the READY reservation that holds this copy, without re-allocating it (the caller withdraws the copy). */
    public function revertForHeldCopy(int $copyId, Actor $actor): void
    {
        $id = $this->db->scalar("SELECT id FROM reservations WHERE held_copy_id = :c AND status = 'READY'", ['c' => $copyId]);
        if ($id !== null) {
            $this->revert((int) $id, $actor, false);
        }
    }

    /** READY → EXPIRED when the hold day has passed; the copy goes to the next person (FR-V09). */
    public function expire(int $reservationId, Actor $actor): bool
    {
        return (bool) $this->db->tx(function () use ($reservationId, $actor): bool {
            $res = $this->db->one(
                "SELECT r.id, r.book_id, r.held_copy_id, r.hold_until, m.member_number FROM reservations r JOIN members m ON m.id = r.member_id
                 WHERE r.id = :id AND r.status = 'READY' AND r.hold_until < :today FOR UPDATE OF r",
                ['id' => $reservationId, 'today' => $this->app->clock->today()]
            );
            if ($res === null) {
                return false;
            }
            $this->lockBook((int) $res['book_id']);
            $this->db->exec("UPDATE reservations SET status = 'EXPIRED', closed_at = :t, closed_by = :u WHERE id = :id", ['t' => $this->app->clock->stamp(), 'u' => $actor->userId, 'id' => $reservationId]);
            $this->db->exec("UPDATE book_copies SET status = 'AVAILABLE', updated_at = now() WHERE id = :c AND status = 'RESERVED'", ['c' => $res['held_copy_id']]);
            $this->audit->record($actor, 'RESERVATION_EXPIRE', 'Hold for ' . $res['member_number'] . ' expired on ' . $res['hold_until'], [
                'entity' => 'reservation', 'id' => $reservationId,
                'details' => ['book_id' => (int) $res['book_id'], 'copy_id' => (int) $res['held_copy_id']],
            ]);
            $this->allocateForBook((int) $res['book_id'], $actor);
            return true;
        });
    }

    /**
     * Lazy housekeeping for one title (FR-V09): expire late holds and revert holds of members who are no longer eligible.
     * Circulation calls this inside its transaction right after it locks the title, so a stopped scheduler never blocks a copy.
     */
    public function refreshTitle(int $bookId, Actor $actor): void
    {
        $this->db->tx(function () use ($bookId, $actor): void {
            $rows = $this->db->all(
                "SELECT r.id, r.hold_until, m.status, m.valid_until FROM reservations r JOIN members m ON m.id = r.member_id
                 WHERE r.book_id = :b AND r.status = 'READY' ORDER BY r.id",
                ['b' => $bookId]
            );
            foreach ($rows as $r) {
                if ((string) $r['hold_until'] < $this->app->clock->today()) {
                    $this->expire((int) $r['id'], $actor);
                } elseif (!$this->memberEligible($r)) {
                    $this->revert((int) $r['id'], $actor);
                }
            }
        });
    }

    /** Nightly job body (FR-O01). Each reservation is handled in its own transaction. @return array{expired:int,reverted:int} */
    public function runNightly(Actor $system): array
    {
        $expired = 0;
        $reverted = 0;
        $today = $this->app->clock->today();
        foreach ($this->db->all("SELECT id FROM reservations WHERE status = 'READY' AND hold_until < :t ORDER BY id", ['t' => $today]) as $r) {
            if ($this->expire((int) $r['id'], $system)) {
                $expired++;
            }
        }
        $rows = $this->db->all(
            "SELECT r.id FROM reservations r JOIN members m ON m.id = r.member_id
             WHERE r.status = 'READY' AND (m.status <> 'ACTIVE' OR m.valid_until < :t) ORDER BY r.id",
            ['t' => $today]
        );
        foreach ($rows as $r) {
            $this->revert((int) $r['id'], $system);
            $reverted++;
        }
        return ['expired' => $expired, 'reverted' => $reverted];
    }

    /**
     * Cancel an active reservation (FR-V10): librarian and manager only. A READY hold frees its copy and the queue moves on.
     * @throws RuleException RESERVATION_NOT_ACTIVE
     */
    public function cancel(Actor $actor, int $reservationId, ?string $reason = null): void
    {
        $actor->require('reservation.cancel');
        $this->db->tx(function () use ($actor, $reservationId, $reason): void {
            $res = $this->db->one(
                'SELECT r.id, r.book_id, r.status, r.held_copy_id, m.member_number FROM reservations r JOIN members m ON m.id = r.member_id WHERE r.id = :id FOR UPDATE OF r',
                ['id' => $reservationId]
            );
            if ($res === null) {
                throw new NotFoundException();
            }
            if (!in_array($res['status'], ['QUEUED', 'READY'], true)) {
                throw new RuleException('RESERVATION_NOT_ACTIVE');
            }
            $this->lockBook((int) $res['book_id']);
            $this->db->exec("UPDATE reservations SET status = 'CANCELLED', closed_at = :t, closed_by = :u WHERE id = :id", ['t' => $this->app->clock->stamp(), 'u' => $actor->userId, 'id' => $reservationId]);
            if ($res['status'] === 'READY') {
                $this->db->exec("UPDATE book_copies SET status = 'AVAILABLE', updated_at = now() WHERE id = :c AND status = 'RESERVED'", ['c' => $res['held_copy_id']]);
            }
            $this->audit->record($actor, 'RESERVATION_CANCEL', 'Reservation of ' . $res['member_number'] . ' cancelled', [
                'entity' => 'reservation', 'id' => $reservationId,
                'details' => ['book_id' => (int) $res['book_id'], 'was' => $res['status']],
            ] + ($reason !== null ? ['reason' => $reason] : []));
            $this->allocateForBook((int) $res['book_id'], $actor);
        });
    }

    /**
     * A loan was just created for $memberId on $bookId with copy $copyId (FR-V07). Call it inside the checkout
     * transaction, after the loan row exists and the borrowed copy is CHECKED_OUT. It completes the member's active
     * reservation on that title, frees a different held copy, and then runs allocation again.
     */
    public function fulfillForCheckout(int $bookId, int $memberId, int $loanId, int $copyId, Actor $actor): void
    {
        $this->db->tx(function () use ($bookId, $memberId, $loanId, $copyId, $actor): void {
            $res = $this->db->one(
                "SELECT r.id, r.status, r.held_copy_id, m.member_number FROM reservations r JOIN members m ON m.id = r.member_id
                 WHERE r.book_id = :b AND r.member_id = :m AND r.status IN ('QUEUED','READY') FOR UPDATE OF r",
                ['b' => $bookId, 'm' => $memberId]
            );
            if ($res !== null) {
                $this->db->exec(
                    "UPDATE reservations SET status = 'FULFILLED', fulfilled_loan_id = :l, closed_at = :t, closed_by = :u WHERE id = :id",
                    ['l' => $loanId, 't' => $this->app->clock->stamp(), 'u' => $actor->userId, 'id' => $res['id']]
                );
                if ($res['status'] === 'READY' && (int) $res['held_copy_id'] !== $copyId) {
                    $this->db->exec("UPDATE book_copies SET status = 'AVAILABLE', updated_at = now() WHERE id = :c AND status = 'RESERVED'", ['c' => $res['held_copy_id']]);
                }
                $this->audit->record($actor, 'RESERVATION_FULFILL', 'Reservation of ' . $res['member_number'] . ' fulfilled by a loan', [
                    'entity' => 'reservation', 'id' => (int) $res['id'],
                    'details' => ['loan_id' => $loanId, 'book_id' => $bookId],
                ]);
            }
            $this->allocateForBook($bookId, $actor);
        });
    }

    /** Queue number of a QUEUED reservation: 1 + the Queued ones before it on the same title (FR-V05). */
    public function queuePosition(int $reservationId): int
    {
        return (int) $this->db->scalar(
            "SELECT 1 + count(*) FROM reservations r2, reservations r
             WHERE r.id = :id AND r2.book_id = r.book_id AND r2.status = 'QUEUED'
               AND (r2.created_at, r2.id) < (r.created_at, r.id)",
            ['id' => $reservationId]
        );
    }
}
