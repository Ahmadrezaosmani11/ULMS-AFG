<?php

declare(strict_types=1);

namespace Ulms\Service;

use Ulms\Core\App;
use Ulms\Core\NotFoundException;
use Ulms\Core\RuleException;
use Ulms\Core\ValidationException;
use Ulms\Domain\Actor;
use Ulms\Repository\BookRepository;
use Ulms\Repository\LoanRepository;
use Ulms\Repository\MemberRepository;

/**
 * Check out, return, renew and record damage (FR-L01..L12).
 *
 * Locking order, always: member row, then title rows in id order, then copy rows in id order, then loans and reservations.
 * Return starts at the title (it has no member to lock). Every write of one request is one transaction.
 */
final class CirculationService
{
    public function __construct(private App $app)
    {
    }

    private function loans(): LoanRepository
    {
        return $this->app->make(LoanRepository::class);
    }

    private function books(): BookRepository
    {
        return $this->app->make(BookRepository::class);
    }

    private function reservations(): ReservationService
    {
        return $this->app->make(ReservationService::class);
    }

    private function audit(): AuditService
    {
        return $this->app->make(AuditService::class);
    }

    // --- the member --------------------------------------------------------------------------------

    /**
     * Member and the card that is ACTIVE now (FR-L03 rule 1).
     * @return array{member:array<string,mixed>,card:array<string,mixed>}
     * @throws RuleException NOT_FOUND, CARD_INACTIVE
     */
    public function memberAndCard(int $memberId): array
    {
        $member = $this->app->make(MemberLookupService::class)->byId($memberId) ?? throw new RuleException('NOT_FOUND');
        $card = $this->app->db->one("SELECT * FROM library_cards WHERE member_id = :m AND status = 'ACTIVE'", ['m' => $memberId]);
        if ($card === null) {
            throw new RuleException('CARD_INACTIVE');
        }
        return ['member' => $member, 'card' => $card];
    }

    /**
     * The three status marks of the member sheet plus the loan counter.
     * @param array<string,mixed> $member
     * @return array{active:bool,overdue:int,lost:int,open:int,max:int}
     */
    public function checks(array $member): array
    {
        $id = (int) $member['id'];
        return [
            'active' => $this->reservations()->memberEligible($member),
            'overdue' => $this->loans()->overdueCount($id, $this->app->clock->today()),
            'lost' => $this->loans()->waitingLostCount($id),
            'open' => $this->loans()->openCount($id),
            'max' => $this->app->make(SettingsService::class)->policy()['max_active_loans'],
        ];
    }

    /**
     * FR-L03 rules 2 to 4, in that order.
     * @param array<string,mixed> $member
     * @throws RuleException MEMBER_INACTIVE, OVERDUE_LOAN_BLOCK, LOST_CASE_BLOCK
     */
    public function assertMayBorrow(array $member): void
    {
        $c = $this->checks($member);
        if (!$c['active']) {
            throw new RuleException('MEMBER_INACTIVE');
        }
        if ($c['overdue'] > 0) {
            throw new RuleException('OVERDUE_LOAN_BLOCK');
        }
        if ($c['lost'] > 0) {
            throw new RuleException('LOST_CASE_BLOCK');
        }
    }

    public function dueDate(): string
    {
        return $this->app->clock->addDays($this->app->clock->today(), $this->app->make(SettingsService::class)->policy()['loan_period_days']);
    }

    // --- the basket --------------------------------------------------------------------------------

    /** Expire late holds and give back holds of members who are no longer eligible, for one title (FR-V09). */
    private function refreshTitle(int $bookId): void
    {
        $this->reservations()->lockBook($bookId);
        $this->reservations()->refreshTitle($bookId, Actor::system());
    }

    /**
     * FR-L03 rules 5 to 7 for a whole basket. Throws the first rule that fails.
     * With $lock the copy rows are locked; the caller must already hold the title locks.
     * @param array<string,mixed> $member
     * @param list<int> $ids copy ids in scan order
     * @return list<array<string,mixed>> the copies in scan order
     */
    private function validateBasket(array $member, array $ids, bool $lock): array
    {
        $byId = [];
        foreach ($this->loans()->copiesByIds($ids, $lock) as $c) {
            $byId[(int) $c['id']] = $c;
        }
        $today = $this->app->clock->today();
        $copies = [];
        foreach ($ids as $id) {
            $c = $byId[$id] ?? throw new RuleException('COPY_UNAVAILABLE');
            if (!$c['book_active']) {
                throw new RuleException('COPY_UNAVAILABLE');
            }
            if ($c['status'] === 'RESERVED') {
                $hold = $this->loans()->holdOf($id);
                if ($hold === null) {
                    throw new RuleException('COPY_UNAVAILABLE');
                }
                if ((int) $hold['member_id'] !== (int) $member['id']) {
                    throw new RuleException('COPY_RESERVED_FOR_OTHER');
                }
                if ((string) $hold['hold_until'] < $today) {
                    throw new RuleException('COPY_UNAVAILABLE');
                }
            } elseif ($c['status'] !== 'AVAILABLE') {
                throw new RuleException('COPY_UNAVAILABLE');
            }
            $copies[] = $c;
        }
        $max = $this->app->make(SettingsService::class)->policy()['max_active_loans'];
        if ($this->loans()->openCount((int) $member['id']) + count($copies) > $max) {
            throw new RuleException('LOAN_LIMIT', '', ['max' => $max]);
        }
        $have = $this->loans()->openBookIds((int) $member['id']);
        foreach ($copies as $c) {
            if (in_array((int) $c['book_id'], $have, true)) {
                throw new RuleException('DUPLICATE_TITLE_LOAN');
            }
            $have[] = (int) $c['book_id'];
        }
        return $copies;
    }

    /**
     * A scanned barcode for the basket: runs the copy rules on the basket plus this copy (no write besides lazy hold expiry).
     * @param array<string,mixed> $member
     * @param list<int> $basket copy ids already in the list
     * @return array{id:int,barcode:string,book_id:int,title:string,authors:string}
     * @throws RuleException COPY_NOT_FOUND, COPY_IN_BASKET, COPY_UNAVAILABLE, COPY_RESERVED_FOR_OTHER, LOAN_LIMIT, DUPLICATE_TITLE_LOAN
     */
    public function scan(array $member, string $code, array $basket): array
    {
        $copy = $this->loans()->copyByCode($code) ?? throw new RuleException('COPY_NOT_FOUND');
        $id = (int) $copy['id'];
        if (in_array($id, $basket, true)) {
            throw new RuleException('COPY_IN_BASKET');
        }
        $this->app->db->tx(function () use ($copy): void {
            $this->refreshTitle((int) $copy['book_id']);
        });
        $this->validateBasket($member, [...$basket, $id], false);
        return $this->basketRow($id);
    }

    /** @return array{id:int,barcode:string,book_id:int,title:string,authors:string} */
    public function basketRow(int $copyId): array
    {
        $c = $this->loans()->copiesByIds([$copyId])[0] ?? throw new NotFoundException();
        $info = $this->loans()->titleInfo((int) $c['book_id']);
        return ['id' => $copyId, 'barcode' => (string) $c['barcode'], 'book_id' => (int) $c['book_id'], 'title' => $info['title'], 'authors' => $info['authors']];
    }

    // --- check out ---------------------------------------------------------------------------------

    /**
     * Check out every copy in the basket, or none (FR-L04).
     * @param list<int> $copyIds
     * @return array{count:int,due:string,member_id:int,member_number:string,member_name:string,loan_ids:list<int>}
     */
    public function checkout(Actor $actor, int $memberId, array $copyIds): array
    {
        $actor->require('circulation.checkout');
        $copyIds = array_values(array_unique(array_map('intval', $copyIds)));
        if ($copyIds === []) {
            throw new ValidationException(['scan' => t('Scan at least one book first.')]);
        }
        return $this->app->db->tx(function () use ($actor, $memberId, $copyIds): array {
            $member = $this->app->make(MemberRepository::class)->lock($memberId) ?? throw new RuleException('NOT_FOUND');
            if ($this->app->db->one("SELECT 1 AS x FROM library_cards WHERE member_id = :m AND status = 'ACTIVE'", ['m' => $memberId]) === null) {
                throw new RuleException('CARD_INACTIVE');
            }
            $this->assertMayBorrow($member);
            $bookIds = [];
            foreach ($this->loans()->copiesByIds($copyIds) as $c) {
                $bookIds[(int) $c['book_id']] = true;
            }
            $bookIds = array_keys($bookIds);
            sort($bookIds);
            foreach ($bookIds as $b) {
                $this->refreshTitle($b);
            }
            $copies = $this->validateBasket($member, $copyIds, true);
            $today = $this->app->clock->today();
            $due = $this->dueDate();
            $loanIds = [];
            foreach ($copies as $c) {
                $copyId = (int) $c['id'];
                $bookId = (int) $c['book_id'];
                $loanId = $this->loans()->insert($copyId, $memberId, $bookId, $due, (int) $actor->userId);
                $this->books()->setCopyStatus($copyId, 'CHECKED_OUT');
                $this->reservations()->fulfillForCheckout($bookId, $memberId, $loanId, $copyId, $actor);
                $this->audit()->record($actor, 'CHECKOUT', 'Checked out ' . $c['barcode'] . ' to ' . $member['member_number'], [
                    'entity' => 'loan', 'id' => $loanId,
                    'details' => ['loan_id' => $loanId, 'copy_id' => $copyId, 'book_id' => $bookId, 'member_id' => $memberId, 'barcode' => $c['barcode'], 'due_date' => $due, 'checked_out_on' => $today],
                ]);
                $loanIds[] = $loanId;
            }
            return ['count' => count($loanIds), 'due' => $due, 'member_id' => $memberId, 'member_number' => (string) $member['member_number'], 'member_name' => (string) $member['full_name'], 'loan_ids' => $loanIds];
        });
    }

    // --- return ------------------------------------------------------------------------------------

    /**
     * Return a copy by barcode or accession number (FR-L06, FR-L07). Works for any member state.
     * @return array<string,mixed> what the Return page shows
     * @throws RuleException COPY_NOT_FOUND, NO_OPEN_LOAN
     */
    public function returnCopy(Actor $actor, string $code): array
    {
        $actor->require('circulation.return');
        $copy = $this->loans()->copyByCode($code) ?? throw new RuleException('COPY_NOT_FOUND');
        $copyId = (int) $copy['id'];
        $bookId = (int) $copy['book_id'];
        $loanId = $this->app->db->tx(function () use ($actor, $copyId, $bookId, $copy): int {
            $this->refreshTitle($bookId);
            $this->loans()->copiesByIds([$copyId], true);
            $loan = $this->loans()->openLoanOfCopy($copyId) ?? throw new RuleException('NO_OPEN_LOAN');
            $this->loans()->markReturned((int) $loan['id'], (int) $actor->userId);
            $this->books()->setCopyStatus($copyId, 'AVAILABLE');
            $member = $this->app->db->one('SELECT member_number FROM members WHERE id = :m', ['m' => $loan['member_id']]);
            $late = max(0, $this->app->clock->daysBetween((string) $loan['due_date'], $this->app->clock->today()));
            $this->audit()->record($actor, 'RETURN', 'Returned ' . $copy['barcode'] . ' from ' . $member['member_number'], [
                'entity' => 'loan', 'id' => (int) $loan['id'],
                'details' => ['loan_id' => (int) $loan['id'], 'copy_id' => $copyId, 'book_id' => $bookId, 'member_id' => (int) $loan['member_id'], 'barcode' => $copy['barcode'], 'days_late' => $late],
            ]);
            $this->reservations()->allocateForBook($bookId, $actor);
            return (int) $loan['id'];
        });
        return $this->returnResult($loanId, $copyId);
    }

    /** @return array<string,mixed> */
    private function returnResult(int $loanId, int $copyId): array
    {
        $l = $this->loans()->detail($loanId) ?? throw new NotFoundException();
        $c = $this->loans()->copiesByIds([$copyId])[0];
        $hold = $c['status'] === 'RESERVED' ? $this->loans()->holdOf($copyId) : null;
        $clock = $this->app->clock;
        $returnedDay = $clock->kabulDate((string) $l['returned_at']);
        $member = $this->app->make(MemberLookupService::class)->byId((int) $l['member_id']);
        $checks = $member === null ? null : $this->checks($member);
        return [
            'loan_id' => $loanId, 'copy_id' => $copyId, 'title' => (string) $l['title'], 'barcode' => (string) $l['barcode'],
            'member_id' => (int) $l['member_id'], 'member_name' => (string) $l['full_name'], 'member_number' => (string) $l['member_number'],
            'checked_out' => $clock->kabulDate((string) $l['checked_out_at']), 'due' => (string) $l['due_date'],
            'returned' => $clock->kabul((string) $l['returned_at']), 'late' => max(0, $clock->daysBetween((string) $l['due_date'], $returnedDay)),
            'hold' => $hold === null ? null : ['name' => (string) $hold['full_name'], 'number' => (string) $hold['member_number'], 'until' => (string) $hold['hold_until']],
            'borrower' => $checks === null ? 'ok' : (!$checks['active'] ? 'inactive' : ($checks['overdue'] > 0 ? 'overdue' : ($checks['lost'] > 0 ? 'lost' : 'ok'))),
        ];
    }

    /**
     * Mark a copy as damaged when it comes back (FR-C07). Only a worse condition than the current one is accepted.
     * @throws ValidationException
     */
    public function recordDamage(Actor $actor, int $copyId, string $condition, string $note): void
    {
        $actor->require('circulation.return');
        $errors = [];
        if (!in_array($condition, ['FAIR', 'POOR'], true)) {
            $errors['condition'] = t('Choose one of the listed values.');
        }
        $len = mb_strlen($note);
        if ($len < 3 || $len > 500) {
            $errors['note'] = t('Describe the damage in 3 to 500 characters.');
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        $this->app->db->tx(function () use ($actor, $copyId, $condition, $note): void {
            $bookId = $this->app->db->scalar('SELECT book_id FROM book_copies WHERE id = :id', ['id' => $copyId]);
            if ($bookId === null) {
                throw new NotFoundException();
            }
            $this->reservations()->lockBook((int) $bookId);
            $copy = $this->books()->lockCopy($copyId) ?? throw new NotFoundException();
            if (in_array($copy['status'], ['LOST', 'DISCARDED'], true)) {
                throw new RuleException('COPY_FINAL');
            }
            if ($copy['condition'] === $condition) {
                throw new ValidationException(['condition' => t('The copy already has this condition.')]);
            }
            $this->books()->updateCopy($copyId, (int) $copy['shelf_id'], $condition);
            $this->audit()->record($actor, 'COPY_DAMAGE', 'Damage recorded on ' . $copy['barcode'] . ': ' . $note, [
                'entity' => 'copy', 'id' => $copyId,
                'details' => ['copy_id' => $copyId, 'book_id' => (int) $bookId, 'old_condition' => $copy['condition'], 'new_condition' => $condition, 'note' => $note],
            ]);
        });
    }

    // --- renew -------------------------------------------------------------------------------------

    /**
     * Renew one loan (FR-L09, FR-L10). Rule order: member active, no overdue loan, no lost case, then RENEWAL_NOT_ALLOWED details.
     * @return array{old:string,new:string,barcode:string}
     * @throws RuleException
     */
    public function renew(Actor $actor, int $loanId): array
    {
        $actor->require('circulation.renew');
        return $this->app->db->tx(function () use ($actor, $loanId): array {
            $first = $this->loans()->find($loanId) ?? throw new NotFoundException();
            $member = $this->app->make(MemberRepository::class)->lock((int) $first['member_id']) ?? throw new NotFoundException();
            $loan = $this->loans()->find($loanId, true) ?? throw new NotFoundException();
            $this->assertMayBorrow($member);
            $policy = $this->app->make(SettingsService::class)->policy();
            $today = $this->app->clock->today();
            if ($loan['status'] !== 'OPEN') {
                throw new RuleException('RENEWAL_NOT_ALLOWED', 'LOAN_NOT_OPEN');
            }
            if ((string) $loan['due_date'] < $today) {
                throw new RuleException('RENEWAL_NOT_ALLOWED', 'OVERDUE');
            }
            if ((int) $loan['renewal_count'] >= $policy['max_renewals']) {
                throw new RuleException('RENEWAL_NOT_ALLOWED', 'MAX_RENEWALS');
            }
            if ($this->loans()->pendingReservations((int) $loan['book_id']) > 0) {
                throw new RuleException('RENEWAL_NOT_ALLOWED', 'RESERVATION_PENDING');
            }
            $new = $this->app->clock->addDays($today, $policy['loan_period_days']);
            if ($new <= (string) $loan['due_date']) {
                throw new RuleException('RENEWAL_NOT_ALLOWED', 'NO_EXTENSION');
            }
            $this->loans()->renew($loanId, (string) $loan['due_date'], $new, (int) $actor->userId);
            $barcode = (string) $this->app->db->scalar('SELECT barcode FROM book_copies WHERE id = :c', ['c' => $loan['copy_id']]);
            $this->audit()->record($actor, 'LOAN_RENEW', 'Renewed ' . $barcode . ' for ' . $member['member_number'] . ' until ' . $new, [
                'entity' => 'loan', 'id' => $loanId,
                'details' => ['loan_id' => $loanId, 'copy_id' => (int) $loan['copy_id'], 'book_id' => (int) $loan['book_id'], 'member_id' => (int) $loan['member_id'], 'old_due_date' => (string) $loan['due_date'], 'new_due_date' => $new, 'renewal_count' => (int) $loan['renewal_count'] + 1],
            ]);
            return ['old' => (string) $loan['due_date'], 'new' => $new, 'barcode' => $barcode];
        });
    }
}
