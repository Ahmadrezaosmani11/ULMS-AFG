<?php

declare(strict_types=1);

namespace Ulms\Cli;

use Ulms\Core\App;
use Ulms\Domain\Actor;
use Ulms\Infrastructure\Db;
use Ulms\Infrastructure\Password;
use Ulms\Service\AuditService;
use Ulms\Service\NumberService;

/**
 * `bin/ulms seed-demo`: sample staff, members, books, loans, reservations and a lost-book case for a trial server
 * and for tests. Refuses to run in production. Run it once on an empty database (after migrate, seed, create-admin);
 * it stops when demo data already exists. Every account gets the password printed at the end.
 */
final class Demo
{
    public const PASSWORD = 'Demo-Pass-2026';

    private Db $db;
    private NumberService $numbers;
    private AuditService $audit;
    private Actor $system;
    /** @var array<string,int> */
    private array $roleIds = [];

    public function __construct(private App $app)
    {
        $this->db = $app->db;
        $this->numbers = $app->make(NumberService::class);
        $this->audit = $app->make(AuditService::class);
        $this->system = Actor::system();
    }

    public function run(): int
    {
        if ((int) $this->db->scalar('SELECT count(*) FROM books') > 0 || (int) $this->db->scalar('SELECT count(*) FROM members') > 0) {
            fwrite(STDERR, "Demo data needs an empty library (no books or members yet).\n");
            return 2;
        }
        foreach ($this->db->all('SELECT id, code FROM roles') as $r) {
            $this->roleIds[(string) $r['code']] = (int) $r['id'];
        }
        if ($this->roleIds === []) {
            fwrite(STDERR, "Run `bin/ulms seed` first.\n");
            return 2;
        }
        $this->db->tx(function (): void {
            $staff = $this->staff();
            $members = $this->members();
            $this->catalogue();
            $this->circulation($staff, $members);
        });
        fwrite(STDOUT, "Demo data created. Password for every demo account: " . self::PASSWORD . "\n");
        fwrite(STDOUT, "  manager     najib.rasouli@ulms.test\n  librarian   sana.karimi@ulms.test\n  assistant   omid.naseri@ulms.test\n");
        fwrite(STDOUT, "  member      zahra.ahmadi@university.edu (ULMS-000001)\n");
        return 0;
    }

    private function user(string $email, string $name, string $role): int
    {
        $id = (int) $this->db->scalar(
            'INSERT INTO users (email, full_name, password_hash, must_change_password) VALUES (:e, :n, :h, false) RETURNING id',
            ['e' => $email, 'n' => $name, 'h' => $this->hash()]
        );
        $this->db->exec('INSERT INTO user_roles (user_id, role_id) VALUES (:u, :r)', ['u' => $id, 'r' => $this->roleIds[$role]]);
        $this->audit->record($this->system, 'USER_CREATE', 'Demo account ' . $email, ['entity' => 'user', 'id' => $id, 'details' => ['email' => $email, 'roles' => [$role]]]);
        return $id;
    }

    private ?string $hashCache = null;

    private function hash(): string
    {
        return $this->hashCache ??= Password::hash(self::PASSWORD);
    }

    /** @return array<string,int> user ids by key */
    private function staff(): array
    {
        $out = [
            'mgr' => $this->user('najib.rasouli@ulms.test', 'Najib Rasouli', 'MGR'),
            'lib' => $this->user('sana.karimi@ulms.test', 'Sana Karimi', 'LIB'),
            'ast' => $this->user('omid.naseri@ulms.test', 'Omid Naseri', 'AST'),
        ];
        return $out;
    }

    /** @return list<array<string,mixed>> member rows with id, user_id, number */
    private function members(): array
    {
        $today = $this->app->clock->today();
        $people = [
            ['Zahra Ahmadi', 'zahra.ahmadi@university.edu', 'CS2023-001', 'STUDENT', 'Computer Science', '+93 700 111 001', 'ACTIVE', 300],
            ['Khalid Safi', 'khalid.safi@university.edu', 'CS2022-014', 'STUDENT', 'Software Engineering', '+93 700 111 002', 'ACTIVE', 300],
            ['Tahmina Yusufi', 'tahmina.yusufi@university.edu', 'IS2024-007', 'STUDENT', 'Information Systems', null, 'ACTIVE', 700],
            ['Hamid Noori', 'hamid.noori@university.edu', 'FAC-0031', 'FACULTY', 'Mathematics', '+93 700 111 004', 'ACTIVE', 500],
            ['Maryam Rahimi', 'maryam.rahimi@university.edu', 'CS2021-022', 'STUDENT', 'Networks and Security', '+93 700 111 005', 'ACTIVE', 200],
            ['Farid Karimi', 'farid.karimi@university.edu', 'CS2023-040', 'STUDENT', 'Artificial Intelligence', null, 'ACTIVE', 300],
            ['Nasrin Wardak', 'nasrin.wardak@university.edu', 'STF-0007', 'STAFF', 'Administration', '+93 700 111 007', 'ACTIVE', 400],
            ['Bilal Sadat', 'bilal.sadat@university.edu', 'SE2022-031', 'STUDENT', 'Software Engineering', null, 'SUSPENDED', 250],
            ['Parwana Stanikzai', 'parwana.stanikzai@university.edu', 'CS2019-003', 'STUDENT', 'Computer Science', null, 'ACTIVE', -30],
            ['Ahmad Zia Mohammadi', 'ahmadzia.mohammadi@university.edu', 'CS2024-018', 'STUDENT', 'Computer Science', '+93 700 111 010', 'ACTIVE', 365],
        ];
        $rows = [];
        foreach ($people as [$name, $email, $uni, $type, $dept, $phone, $status, $validDays]) {
            $uid = $this->user($email, $name, 'MEM');
            $number = $this->numbers->memberNumber();
            $valid = $this->app->clock->addDays($today, $validDays);
            $mid = (int) $this->db->scalar(
                'INSERT INTO members (member_number, user_id, university_id, full_name, member_type, department, phone, valid_until, status)
                 VALUES (:n, :u, :uni, :name, :t, :d, :p, :v, :s) RETURNING id',
                ['n' => $number, 'u' => $uid, 'uni' => $uni, 'name' => $name, 't' => $type, 'd' => $dept, 'p' => $phone, 'v' => $valid, 's' => $status]
            );
            $this->db->exec('INSERT INTO library_cards (member_id, card_number) VALUES (:m, :c)', ['m' => $mid, 'c' => $this->numbers->cardNumber()]);
            $this->audit->record($this->system, 'MEMBER_CREATE', 'Demo member ' . $number, ['entity' => 'member', 'id' => $mid]);
            $rows[] = ['id' => $mid, 'user_id' => $uid, 'number' => $number, 'name' => $name];
        }
        return $rows;
    }

    /** @var list<int> */
    private array $bookIds = [];
    /** @var array<int,list<int>> copy ids by book id */
    private array $copyIds = [];

    private function catalogue(): void
    {
        $shelves = [];
        foreach ([['A-01', 'Main hall', 'Algorithms'], ['A-02', 'Main hall', 'Programming'], ['B-01', 'Main hall', 'Systems'], ['B-02', 'Main hall', 'Networks'], ['C-01', 'Reading room', 'Mathematics']] as [$code, $room, $section]) {
            $shelves[$code] = (int) $this->db->scalar('INSERT INTO shelves (code, room, section) VALUES (:c, :r, :s) RETURNING id', ['c' => $code, 'r' => $room, 's' => $section]);
        }
        $publishers = [];
        foreach (['MIT Press', 'Pearson', "O'Reilly Media", 'McGraw-Hill', 'Addison-Wesley', 'Wiley'] as $n) {
            $publishers[$n] = (int) $this->db->scalar('INSERT INTO publishers (name) VALUES (:n) RETURNING id', ['n' => $n]);
        }
        $categories = [];
        foreach (['Algorithms', 'Programming', 'Databases', 'Operating Systems', 'Networks', 'Artificial Intelligence', 'Mathematics'] as $n) {
            $categories[$n] = (int) $this->db->scalar('INSERT INTO categories (name) VALUES (:n) RETURNING id', ['n' => $n]);
        }
        $authors = [];
        $mkAuthor = function (string $n) use (&$authors): int {
            return $authors[$n] ??= (int) $this->db->scalar('INSERT INTO authors (full_name) VALUES (:n) RETURNING id', ['n' => $n]);
        };
        $books = [
            ['Introduction to Algorithms', ['Thomas H. Cormen', 'Charles E. Leiserson', 'Ronald L. Rivest'], 'MIT Press', 2022, 'en', 'Algorithms', 'A-01', 3, '4th'],
            ['Clean Code', ['Robert C. Martin'], 'Pearson', 2008, 'en', 'Programming', 'A-02', 2, null],
            ['The Pragmatic Programmer', ['Andrew Hunt', 'David Thomas'], 'Addison-Wesley', 2019, 'en', 'Programming', 'A-02', 1, '20th anniversary'],
            ['Database System Concepts', ['Abraham Silberschatz', 'Henry F. Korth', 'S. Sudarshan'], 'McGraw-Hill', 2019, 'en', 'Databases', 'B-01', 2, '7th'],
            ['Computer Networks', ['Andrew S. Tanenbaum', 'David J. Wetherall'], 'Pearson', 2010, 'en', 'Networks', 'B-02', 2, '5th'],
            ['Operating System Concepts', ['Abraham Silberschatz', 'Peter B. Galvin'], 'Wiley', 2018, 'en', 'Operating Systems', 'B-01', 2, '10th'],
            ['Artificial Intelligence: A Modern Approach', ['Stuart Russell', 'Peter Norvig'], 'Pearson', 2020, 'en', 'Artificial Intelligence', 'A-01', 1, '4th'],
            ['Design Patterns', ['Erich Gamma', 'Richard Helm'], 'Addison-Wesley', 1994, 'en', 'Programming', 'A-02', 1, null],
            ['Discrete Mathematics and Its Applications', ['Kenneth H. Rosen'], 'McGraw-Hill', 2018, 'en', 'Mathematics', 'C-01', 2, '8th'],
            ['Learning PHP, MySQL & JavaScript', ['Robin Nixon'], "O'Reilly Media", 2021, 'en', 'Programming', 'A-02', 1, '6th'],
            ['Computer Organization and Design', ['David A. Patterson', 'John L. Hennessy'], 'MIT Press', 2020, 'en', 'Systems', 'B-01', 1, '6th'],
            ['Introduction to Database Systems (Dari)', ['Hamid Noori'], 'Wiley', 2016, 'fa', 'Databases', 'B-01', 1, null],
        ];
        $year = (int) substr($this->app->clock->today(), 0, 4);
        $i = 0;
        foreach ($books as [$title, $auths, $pub, $pubYear, $lang, $cat, $shelf, $nCopies, $edition]) {
            $i++;
            $isbn13 = $this->isbn13(978100000000 + $i * 137);
            $bid = (int) $this->db->scalar(
                'INSERT INTO books (title, publisher_id, edition, language, publication_year, isbn_13) VALUES (:t, :p, :e, :l, :y, :i) RETURNING id',
                ['t' => $title, 'p' => $publishers[$pub], 'e' => $edition, 'l' => $lang, 'y' => $pubYear, 'i' => $isbn13]
            );
            foreach ($auths as $pos => $a) {
                $this->db->exec('INSERT INTO book_authors (book_id, author_id, position) VALUES (:b, :a, :p)', ['b' => $bid, 'a' => $mkAuthor($a), 'p' => $pos + 1]);
            }
            $catId = $categories[$cat] ?? (int) $this->db->scalar('INSERT INTO categories (name) VALUES (:n) ON CONFLICT DO NOTHING RETURNING id', ['n' => $cat]);
            if ($catId > 0) {
                $this->db->exec('INSERT INTO book_categories (book_id, category_id) VALUES (:b, :c)', ['b' => $bid, 'c' => $catId]);
            }
            $this->audit->record($this->system, 'BOOK_CREATE', 'Demo title ' . $title, ['entity' => 'book', 'id' => $bid]);
            $this->bookIds[] = $bid;
            for ($c = 0; $c < $nCopies; $c++) {
                $cid = (int) $this->db->scalar(
                    "INSERT INTO book_copies (book_id, shelf_id, barcode, accession_number, condition, acquired_on) VALUES (:b, :s, :bc, :acc, 'GOOD', :d) RETURNING id",
                    ['b' => $bid, 's' => $shelves[$shelf], 'bc' => $this->numbers->copyBarcode(), 'acc' => $this->numbers->accession(), 'd' => $this->app->clock->addDays($this->app->clock->today(), -200 + $i)]
                );
                $this->copyIds[$bid][] = $cid;
                $this->audit->record($this->system, 'COPY_CREATE', 'Demo copy for ' . $title, ['entity' => 'copy', 'id' => $cid]);
            }
        }
    }

    /** @param int $base 12 digits */
    private function isbn13(int $base): string
    {
        $s = (string) $base;
        $sum = 0;
        foreach (str_split($s) as $i => $d) {
            $sum += (int) $d * ($i % 2 === 0 ? 1 : 3);
        }
        return $s . ((10 - $sum % 10) % 10);
    }

    /**
     * @param array<string,int> $staff
     * @param list<array<string,mixed>> $members
     */
    private function circulation(array $staff, array $members): void
    {
        $today = $this->app->clock->today();
        $clock = $this->app->clock;
        $actor = new Actor(Actor::USER, $staff['lib'], 'sana.karimi@ulms.test', 'Sana Karimi', ['LIB']);
        $loan = function (int $memberIdx, int $bookIdx, int $copyIdx, int $daysAgo, int $dueInDays, int $renewals = 0) use ($members, $staff, $clock, $today, $actor): int {
            $bid = $this->bookIds[$bookIdx];
            $cid = $this->copyIds[$bid][$copyIdx];
            $m = $members[$memberIdx];
            $out = $this->app->clock->now()->modify("-$daysAgo days")->format('Y-m-d H:i:sP');
            $lid = (int) $this->db->scalar(
                "INSERT INTO loans (copy_id, member_id, book_id, status, checked_out_at, checked_out_by, due_date, renewal_count)
                 VALUES (:c, :m, :b, 'OPEN', :t, :u, :d, :r) RETURNING id",
                ['c' => $cid, 'm' => $m['id'], 'b' => $bid, 't' => $out, 'u' => $staff['lib'], 'd' => $clock->addDays($today, $dueInDays), 'r' => $renewals]
            );
            for ($k = 0; $k < $renewals; $k++) {
                $this->db->exec(
                    'INSERT INTO renewals (loan_id, old_due_date, new_due_date, renewed_by, renewed_at) VALUES (:l, :o, :n, :u, :t)',
                    ['l' => $lid, 'o' => $clock->addDays($today, $dueInDays - 14 * ($renewals - $k)), 'n' => $clock->addDays($today, $dueInDays - 14 * ($renewals - $k - 1)), 'u' => $staff['lib'], 't' => $out]
                );
            }
            $this->db->exec("UPDATE book_copies SET status = 'CHECKED_OUT', updated_at = now() WHERE id = :c", ['c' => $cid]);
            $this->audit->record($actor, 'CHECKOUT', 'Checked out copy ' . $cid . ' to ' . $m['number'], ['entity' => 'loan', 'id' => $lid, 'details' => ['member_id' => $m['id'], 'copy_id' => $cid]]);
            return $lid;
        };

        // healthy open loans
        $loan(0, 0, 0, 3, 11);                    // Zahra: Algorithms, due in 11 days
        $loan(0, 3, 0, 9, 5, 0);                  // Zahra: Databases, due in 5 days
        $loan(2, 1, 0, 6, 8);                     // Tahmina: Clean Code
        $loan(3, 8, 0, 20, 8, 1);                 // Hamid: Discrete Math, renewed once
        // overdue loan (Khalid, 6 days late)
        $loan(1, 5, 0, 20, -6);
        // Clean Code second copy + Pragmatic: full out so reservations make sense
        $loan(4, 1, 1, 2, 12);
        $loan(5, 2, 0, 4, 10);                    // Pragmatic Programmer: only copy out

        // QUEUED reservation: Maryam waits for the Pragmatic Programmer (all copies out)
        $this->db->exec(
            "INSERT INTO reservations (book_id, member_id, requested_by, on_behalf, created_at) VALUES (:b, :m, :u, false, :t)",
            ['b' => $this->bookIds[2], 'm' => $members[4]['id'], 'u' => $members[4]['user_id'], 't' => $this->app->clock->now()->modify('-1 day')->format('Y-m-d H:i:sP')]
        );
        $this->audit->record($actor, 'RESERVATION_CREATE', 'Demo reservation for ' . $members[4]['number'], ['entity' => 'book', 'id' => $this->bookIds[2], 'details' => ['on_behalf' => false]]);

        // READY reservation on the hold shelf: Nasrin for "Operating System Concepts" copy 2
        $bid = $this->bookIds[5];
        $cid = $this->copyIds[$bid][1];
        $this->db->exec("UPDATE book_copies SET status = 'RESERVED', updated_at = now() WHERE id = :c", ['c' => $cid]);
        $rid = (int) $this->db->scalar(
            "INSERT INTO reservations (book_id, member_id, requested_by, on_behalf, created_at, status, held_copy_id, ready_at, hold_until)
             VALUES (:b, :m, :u, true, :t, 'READY', :c, :r, :h) RETURNING id",
            ['b' => $bid, 'm' => $members[6]['id'], 'u' => $staff['lib'], 't' => $this->app->clock->now()->modify('-3 days')->format('Y-m-d H:i:sP'), 'c' => $cid, 'r' => $this->app->clock->now()->modify('-1 day')->format('Y-m-d H:i:sP'), 'h' => $clock->addDays($today, 2)]
        );
        $this->audit->record($actor, 'RESERVATION_READY', 'Demo hold for ' . $members[6]['number'], ['entity' => 'reservation', 'id' => $rid]);

        // lost book: Ahmad Zia lost "Computer Networks" (1 loan, LOST, case WAITING)
        $bid = $this->bookIds[4];
        $cid = $this->copyIds[$bid][0];
        $lid = (int) $this->db->scalar(
            "INSERT INTO loans (copy_id, member_id, book_id, status, checked_out_at, checked_out_by, due_date, renewal_count) VALUES (:c, :m, :b, 'OPEN', :t, :u, :d, 0) RETURNING id",
            ['c' => $cid, 'm' => $members[9]['id'], 'b' => $bid, 't' => $this->app->clock->now()->modify('-40 days')->format('Y-m-d H:i:sP'), 'u' => $staff['lib'], 'd' => $clock->addDays($today, -26)]
        );
        $this->db->exec("UPDATE book_copies SET status = 'CHECKED_OUT' WHERE id = :c", ['c' => $cid]);
        $this->db->exec("UPDATE loans SET status = 'LOST' WHERE id = :l", ['l' => $lid]);
        $this->db->exec("UPDATE book_copies SET status = 'LOST', updated_at = now() WHERE id = :c", ['c' => $cid]);
        $case = $this->numbers->lostCase();
        $lcid = (int) $this->db->scalar(
            "INSERT INTO lost_cases (case_number, loan_id, member_id, book_id, lost_copy_id, status, declared_at, declared_by) VALUES (:n, :l, :m, :b, :c, 'WAITING', :t, :u) RETURNING id",
            ['n' => $case, 'l' => $lid, 'm' => $members[9]['id'], 'b' => $bid, 'c' => $cid, 't' => $this->app->clock->now()->modify('-5 days')->format('Y-m-d H:i:sP'), 'u' => $staff['mgr']]
        );
        $mgr = new Actor(Actor::USER, $staff['mgr'], 'najib.rasouli@ulms.test', 'Najib Rasouli', ['MGR']);
        $this->audit->record($mgr, 'LOAN_LOST', 'Demo lost book ' . $case, ['entity' => 'lost_case', 'id' => $lcid, 'reason' => 'Member reported the book is gone for good.']);
    }
}
