<?php

declare(strict_types=1);

namespace Ulms\Cli;

use Ulms\Core\App;

/**
 * `bin/ulms check-integrity` (FR-O04): read-only checks of the invariants INV-01 .. INV-11 (SRS 6.5).
 * Prints one line per violation with the row ids; exit code 0 when clean, 1 when something is wrong.
 */
final class Integrity
{
    public function __construct(private App $app)
    {
    }

    public function run(): int
    {
        $db = $this->app->db;
        $today = $this->app->clock->today();
        $violations = 0;
        $warnings = 0;

        $checks = [
            'INV-01 open loan without a CHECKED_OUT copy' => "SELECT l.id FROM loans l JOIN book_copies c ON c.id = l.copy_id WHERE l.status = 'OPEN' AND c.status <> 'CHECKED_OUT'",
            'INV-01 CHECKED_OUT copy without exactly one open loan' => "SELECT c.id FROM book_copies c WHERE c.status = 'CHECKED_OUT' AND (SELECT count(*) FROM loans l WHERE l.copy_id = c.id AND l.status = 'OPEN') <> 1",
            'INV-02 READY reservation without a RESERVED copy of the same title' => "SELECT r.id FROM reservations r LEFT JOIN book_copies c ON c.id = r.held_copy_id WHERE r.status = 'READY' AND (c.id IS NULL OR c.status <> 'RESERVED' OR c.book_id <> r.book_id)",
            'INV-02 RESERVED copy without exactly one READY reservation' => "SELECT c.id FROM book_copies c WHERE c.status = 'RESERVED' AND (SELECT count(*) FROM reservations r WHERE r.held_copy_id = c.id AND r.status = 'READY') <> 1",
            'INV-03 title with an AVAILABLE copy and a QUEUED reservation of an eligible member' => "SELECT DISTINCT b.id FROM books b JOIN book_copies c ON c.book_id = b.id AND c.status = 'AVAILABLE' JOIN reservations r ON r.book_id = b.id AND r.status = 'QUEUED' JOIN members m ON m.id = r.member_id AND m.status = 'ACTIVE' AND m.valid_until >= :today WHERE b.is_active",
            'INV-04 LOST loan without a lost case or a LOST copy' => "SELECT l.id FROM loans l LEFT JOIN lost_cases lc ON lc.loan_id = l.id LEFT JOIN book_copies c ON c.id = l.copy_id WHERE l.status = 'LOST' AND (lc.id IS NULL OR c.status <> 'LOST')",
            'INV-04 REPLACED case without a replacement copy of the same title' => "SELECT lc.id FROM lost_cases lc LEFT JOIN book_copies c ON c.id = lc.replacement_copy_id WHERE lc.status = 'REPLACED' AND (c.id IS NULL OR c.book_id <> lc.book_id)",
            'INV-05 member without exactly one account that has only the MEM role' => "SELECT m.id FROM members m WHERE (SELECT count(*) FROM user_roles ur JOIN roles r ON r.id = ur.role_id WHERE ur.user_id = m.user_id) <> 1 OR NOT EXISTS (SELECT 1 FROM user_roles ur JOIN roles r ON r.id = ur.role_id WHERE ur.user_id = m.user_id AND r.code = 'MEM')",
            'INV-05 MEM user not linked to exactly one member' => "SELECT u.id FROM users u JOIN user_roles ur ON ur.user_id = u.id JOIN roles r ON r.id = ur.role_id AND r.code = 'MEM' WHERE (SELECT count(*) FROM members m WHERE m.user_id = u.id) <> 1",
            'INV-07 member without exactly one ACTIVE card' => "SELECT m.id FROM members m WHERE (SELECT count(*) FROM library_cards c WHERE c.member_id = m.id AND c.status = 'ACTIVE') <> 1",
            'INV-08 loan whose book is not the title of its copy' => "SELECT l.id FROM loans l JOIN book_copies c ON c.id = l.copy_id WHERE l.book_id <> c.book_id",
            'INV-08 reservation whose held copy belongs to another title' => "SELECT r.id FROM reservations r JOIN book_copies c ON c.id = r.held_copy_id WHERE c.book_id <> r.book_id",
            'INV-09 renewal_count differs from the number of renewals' => "SELECT l.id FROM loans l WHERE l.renewal_count <> (SELECT count(*) FROM renewals w WHERE w.loan_id = l.id)",
            'INV-11 audit details contain a secret-looking key' => "SELECT a.id FROM audit_log a WHERE EXISTS (SELECT 1 FROM jsonb_object_keys(a.details) k WHERE k ~* '(password|token|csrf|secret)')",
        ];
        foreach ($checks as $label => $sql) {
            $params = str_contains($sql, ':today') ? ['today' => $today] : [];
            $ids = array_column($db->all($sql, $params), null);
            $ids = array_map(static fn (array $r): string => (string) reset($r), $ids);
            if ($ids !== []) {
                $violations += count($ids);
                fwrite(STDOUT, "VIOLATION $label: ids " . implode(', ', array_slice($ids, 0, 50)) . (count($ids) > 50 ? ' ...' : '') . "\n");
            }
        }

        // INV-06
        $admins = (int) $db->scalar("SELECT count(*) FROM users u JOIN user_roles ur ON ur.user_id = u.id JOIN roles r ON r.id = ur.role_id WHERE r.code = 'ADM' AND u.is_active");
        if ($admins < 1) {
            $violations++;
            fwrite(STDOUT, "VIOLATION INV-06 no active System Administrator\n");
        }

        // INV-10: yearly accession counters have no gaps
        foreach ($db->all("SELECT year, last_value FROM number_counters WHERE name = 'ACC' ORDER BY year") as $row) {
            $count = (int) $db->scalar("SELECT count(*) FROM book_copies WHERE accession_number LIKE :p", ['p' => 'ACC-' . $row['year'] . '-%']);
            if ($count !== (int) $row['last_value']) {
                $violations++;
                fwrite(STDOUT, 'VIOLATION INV-10 accession counter ' . $row['year'] . ' is ' . $row['last_value'] . " but there are $count copies\n");
            }
        }

        // warning only: READY hold of a member who is no longer active (until the nightly job)
        $stale = $db->all(
            "SELECT r.id FROM reservations r JOIN members m ON m.id = r.member_id WHERE r.status = 'READY' AND (m.status <> 'ACTIVE' OR m.valid_until < :t)",
            ['t' => $today]
        );
        if ($stale !== []) {
            $warnings += count($stale);
            fwrite(STDOUT, 'warning: READY hold of an inactive member (the nightly job will fix it): ids ' . implode(', ', array_column($stale, 'id')) . "\n");
        }

        fwrite(STDOUT, $violations === 0 ? "Integrity OK ($warnings warning(s)).\n" : "Integrity check found $violations violation(s).\n");
        return $violations === 0 ? 0 : 1;
    }
}
