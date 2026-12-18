<?php

declare(strict_types=1);

namespace Ulms\Service;

use Ulms\Core\App;
use Ulms\Core\RuleException;

/**
 * Finds the member a librarian means (FR-L01, FR-V03): by scanning the library card (ULMS-CARD-000012),
 * or by typing the member number (ULMS-000012) or the email address. The input is cleaned first (a barcode
 * scanner may add spaces). An old card that was replaced is refused with CARD_INACTIVE (BR-03); nothing is
 * found → NOT_FOUND. Read-only: it never changes data, and never checks whether the member may borrow.
 */
final class MemberLookupService
{
    public function __construct(private App $app)
    {
    }

    /**
     * @return array{member:array<string,mixed>,card:array<string,mixed>} member row (members.*, email) and its ACTIVE card row
     * @throws RuleException NOT_FOUND, CARD_INACTIVE
     */
    public function find(string $input): array
    {
        $in = trim(preg_replace('/\s+/u', '', $input) ?? '');
        if ($in === '' || mb_strlen($in) > 254) {
            throw new RuleException('NOT_FOUND');
        }
        $db = $this->app->db;
        $member = null;
        if (preg_match('/^ULMS-CARD-\d{6,}$/i', $in) === 1) {
            $card = $db->one('SELECT * FROM library_cards WHERE card_number = :c', ['c' => strtoupper($in)]);
            if ($card === null) {
                throw new RuleException('NOT_FOUND');
            }
            if ($card['status'] !== 'ACTIVE') {
                throw new RuleException('CARD_INACTIVE');
            }
            $member = $this->byId((int) $card['member_id']);
        } elseif (preg_match('/^ULMS-\d{6,}$/i', $in) === 1) {
            $member = $db->one('SELECT m.*, u.email FROM members m JOIN users u ON u.id = m.user_id WHERE m.member_number = :n', ['n' => strtoupper($in)]);
        } elseif (str_contains($in, '@')) {
            $member = $db->one('SELECT m.*, u.email FROM members m JOIN users u ON u.id = m.user_id WHERE lower(u.email) = lower(:e)', ['e' => $in]);
        }
        if ($member === null) {
            throw new RuleException('NOT_FOUND');
        }
        $card = $db->one("SELECT * FROM library_cards WHERE member_id = :m AND status = 'ACTIVE'", ['m' => $member['id']]);
        if ($card === null) {
            throw new RuleException('CARD_INACTIVE');
        }
        return ['member' => $member, 'card' => $card];
    }

    /** @return array<string,mixed>|null */
    public function byId(int $memberId): ?array
    {
        return $this->app->db->one('SELECT m.*, u.email FROM members m JOIN users u ON u.id = m.user_id WHERE m.id = :id', ['id' => $memberId]);
    }
}
