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
 * Lost books (FR-X01..X10). The library takes no money: a lost copy opens one replacement case,
 * and the case closes only when the member hands in another copy of the same book.
 * Locking order: member, title, copy, loan, case.
 */
final class LostBookService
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

    /**
     * Declare an open loan lost (FR-X01, FR-X02). Manager only; the caller has collected the reason (BR-19).
     * @return array{case_id:int,case_number:string}
     * @throws RuleException LOAN_NOT_OPEN
     */
    public function declareLost(Actor $actor, int $loanId, string $reason): array
    {
        $actor->require('loan.declare_lost');
        return $this->app->db->tx(function () use ($actor, $loanId, $reason): array {
            $first = $this->loans()->find($loanId) ?? throw new NotFoundException();
            $member = $this->app->make(MemberRepository::class)->lock((int) $first['member_id']) ?? throw new NotFoundException();
            $this->reservations()->lockBook((int) $first['book_id']);
            $this->loans()->copiesByIds([(int) $first['copy_id']], true);
            $loan = $this->loans()->find($loanId, true) ?? throw new NotFoundException();
            if ($loan['status'] !== 'OPEN') {
                throw new RuleException('LOAN_NOT_OPEN');
            }
            $copy = $this->loans()->copiesByIds([(int) $loan['copy_id']])[0];
            $this->loans()->markLost($loanId);
            $this->books()->setCopyStatus((int) $loan['copy_id'], 'LOST');
            $number = $this->app->make(NumberService::class)->lostCase();
            $caseId = $this->loans()->insertCase($number, $loanId, (int) $loan['member_id'], (int) $loan['book_id'], (int) $loan['copy_id'], (int) $actor->userId);
            $this->app->make(AuditService::class)->record($actor, 'LOAN_LOST', 'Loan of ' . $copy['barcode'] . ' declared lost (' . $number . ')', [
                'entity' => 'lost_case', 'id' => $caseId, 'reason' => $reason,
                'details' => ['case_id' => $caseId, 'case_number' => $number, 'loan_id' => $loanId, 'copy_id' => (int) $loan['copy_id'], 'book_id' => (int) $loan['book_id'], 'member_id' => (int) $loan['member_id'], 'member_number' => (string) $member['member_number'], 'barcode' => (string) $copy['barcode']],
            ]);
            return ['case_id' => $caseId, 'case_number' => $number];
        });
    }

    /**
     * Register the replacement copy and close the case (FR-X05, FR-X06).
     * @return array{copy_id:int,barcode:string,case_number:string}
     * @throws ValidationException shelf, condition or the "same book" tick is wrong
     * @throws RuleException CASE_CLOSED
     */
    public function registerReplacement(Actor $actor, int $caseId, int $shelfId, string $condition, bool $sameBook): array
    {
        $actor->require('lost.register_replacement');
        $errors = [];
        if ($this->books()->existingIds('shelves', [$shelfId]) === []) {
            $errors['shelf_id'] = t('Choose one of the listed values.');
        }
        if (!in_array($condition, ['NEW', 'GOOD', 'FAIR'], true)) {
            $errors['condition'] = t('Choose one of the listed values.');
        }
        if (!$sameBook) {
            $errors['same_book'] = t('Tick the box to confirm that it is the same book.');
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        return $this->app->db->tx(function () use ($actor, $caseId, $shelfId, $condition): array {
            $first = $this->app->db->one('SELECT member_id, book_id FROM lost_cases WHERE id = :id', ['id' => $caseId]) ?? throw new NotFoundException();
            $member = $this->app->make(MemberRepository::class)->lock((int) $first['member_id']) ?? throw new NotFoundException();
            $this->reservations()->lockBook((int) $first['book_id']);
            $case = $this->loans()->lockCase($caseId) ?? throw new NotFoundException();
            if ($case['status'] !== 'WAITING') {
                throw new RuleException('CASE_CLOSED');
            }
            $numbers = $this->app->make(NumberService::class);
            $barcode = $numbers->copyBarcode();
            $accession = $numbers->accession();
            $copyId = $this->books()->insertCopy((int) $case['book_id'], $shelfId, $barcode, $accession, $condition, $this->app->clock->today(), (int) $actor->userId);
            $this->loans()->closeCase($caseId, (int) $actor->userId, $copyId);
            $this->app->make(AuditService::class)->record($actor, 'REPLACEMENT_RECEIVED', 'Replacement ' . $barcode . ' received for ' . $case['case_number'], [
                'entity' => 'lost_case', 'id' => $caseId,
                'details' => ['case_id' => $caseId, 'case_number' => (string) $case['case_number'], 'copy_id' => $copyId, 'lost_copy_id' => (int) $case['lost_copy_id'], 'loan_id' => (int) $case['loan_id'], 'book_id' => (int) $case['book_id'], 'member_id' => (int) $case['member_id'], 'member_number' => (string) $member['member_number'], 'barcode' => $barcode, 'accession_number' => $accession, 'shelf_id' => $shelfId, 'condition' => $condition],
            ]);
            $this->reservations()->allocateForBook((int) $case['book_id'], $actor);
            return ['copy_id' => $copyId, 'barcode' => $barcode, 'case_number' => (string) $case['case_number']];
        });
    }
}
