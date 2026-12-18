<?php

declare(strict_types=1);

namespace Ulms\Repository;

use Ulms\Core\App;
use Ulms\Infrastructure\Db;
use Ulms\Infrastructure\Isbn;

/** SQL access to titles, their authors and categories, and physical copies (no rules here). */
final class BookRepository
{
    public const LANGUAGES = ['en' => 'English', 'fa' => 'Dari', 'ps' => 'Pashto', 'ar' => 'Arabic', 'ur' => 'Urdu', 'tr' => 'Turkish', 'ru' => 'Russian'];
    public const CONDITIONS = ['NEW' => 'New', 'GOOD' => 'Good', 'FAIR' => 'Fair', 'POOR' => 'Poor'];
    public const STATUSES = ['AVAILABLE' => 'Available', 'CHECKED_OUT' => 'Checked out', 'RESERVED' => 'Reserved', 'LOST' => 'Lost', 'DISCARDED' => 'Discarded'];

    public function __construct(private App $app)
    {
    }

    public static function languageName(string $code): string
    {
        return self::LANGUAGES[$code] ?? strtoupper($code);
    }

    /** "Thomas H. Cormen and 3 more" (FR-C13). @param list<string> $names */
    public static function authorLine(array $names): string
    {
        if ($names === []) {
            return '';
        }
        return count($names) === 1 ? $names[0] : $names[0] . ' ' . t('and {n} more', ['n' => count($names) - 1]);
    }

    private function db(): Db
    {
        return $this->app->db;
    }

    // --- lists -------------------------------------------------------------------------------------

    private const COLS = "b.id, b.title, b.isbn_10, b.isbn_13, b.publication_year, b.language, b.is_active,
        (SELECT json_agg(a.full_name ORDER BY ba.position) FROM book_authors ba JOIN authors a ON a.id = ba.author_id WHERE ba.book_id = b.id) AS authors,
        (SELECT json_agg(c.name ORDER BY lower(c.name)) FROM book_categories bc JOIN categories c ON c.id = bc.category_id WHERE bc.book_id = b.id) AS categories,
        (SELECT count(*) FROM book_copies k WHERE k.book_id = b.id AND k.status NOT IN ('LOST','DISCARDED')) AS circulating,
        (SELECT count(*) FROM book_copies k WHERE k.book_id = b.id AND k.status = 'AVAILABLE') AS available,
        (SELECT json_agg(DISTINCT s.code) FROM book_copies k JOIN shelves s ON s.id = k.shelf_id WHERE k.book_id = b.id AND k.status NOT IN ('LOST','DISCARDED')) AS shelves,
        (SELECT count(*) FROM reservations r WHERE r.book_id = b.id AND r.status = 'QUEUED') AS waiting";

    /** @param array{q:string,category:int,status:string} $f @return array{0:string,1:array<string,mixed>} */
    private function staffWhere(array $f): array
    {
        $w = ['TRUE'];
        $p = [];
        if ($f['q'] !== '') {
            $parts = [
                'b.title ILIKE :q',
                'EXISTS (SELECT 1 FROM book_authors ba JOIN authors a ON a.id = ba.author_id WHERE ba.book_id = b.id AND a.full_name ILIKE :q)',
                'EXISTS (SELECT 1 FROM publishers pu WHERE pu.id = b.publisher_id AND pu.name ILIKE :q)',
                'EXISTS (SELECT 1 FROM book_categories bc JOIN categories c ON c.id = bc.category_id WHERE bc.book_id = b.id AND c.name ILIKE :q)',
                'EXISTS (SELECT 1 FROM book_copies k WHERE k.book_id = b.id AND (upper(k.barcode) = upper(:exact) OR upper(k.accession_number) = upper(:exact)))',
            ];
            $p['q'] = Db::like($f['q']);
            $p['exact'] = $f['q'];
            $digits = strtoupper((string) preg_replace('/[\s-]+/', '', $f['q']));
            if (preg_match('/^[0-9X]{4,13}$/', $digits) === 1) {
                $parts[] = '(b.isbn_13 LIKE :isbn OR b.isbn_10 LIKE :isbn)';
                $p['isbn'] = '%' . $digits . '%';
            }
            $isbn = Isbn::parse($f['q']);
            if ($isbn !== null) {
                $parts[] = '(b.isbn_13 = :p13 OR b.isbn_10 = :p10)';
                $p['p13'] = $isbn['isbn_13'];
                $p['p10'] = $isbn['isbn_10'] ?? '';
            }
            $w[] = '(' . implode(' OR ', $parts) . ')';
        }
        if ($f['category'] > 0) {
            $w[] = 'EXISTS (SELECT 1 FROM book_categories bc WHERE bc.book_id = b.id AND bc.category_id = :cat)';
            $p['cat'] = $f['category'];
        }
        if ($f['status'] === 'active') {
            $w[] = 'b.is_active';
        } elseif ($f['status'] === 'inactive') {
            $w[] = 'NOT b.is_active';
        }
        return [implode(' AND ', $w), $p];
    }

    /** @param array{q:string,category:int,status:string} $f */
    public function staffCount(array $f): int
    {
        [$w, $p] = $this->staffWhere($f);
        return (int) $this->db()->scalar("SELECT count(*) FROM books b WHERE $w", $p);
    }

    /** @param array{q:string,category:int,status:string} $f @return list<array<string,mixed>> */
    public function staffPage(array $f, int $limit, int $offset): array
    {
        [$w, $p] = $this->staffWhere($f);
        $p['lim'] = $limit;
        $p['off'] = $offset;
        return $this->decode($this->db()->all('SELECT ' . self::COLS . " FROM books b WHERE $w ORDER BY lower(b.title), b.id LIMIT :lim OFFSET :off", $p));
    }

    /** @param array{q:string,category:int,avail:bool} $f @return array{0:string,1:array<string,mixed>} */
    private function catalogWhere(array $f): array
    {
        $w = ['b.is_active'];
        $p = [];
        if ($f['q'] !== '') {
            $w[] = '(b.title ILIKE :q
                OR EXISTS (SELECT 1 FROM book_authors ba JOIN authors a ON a.id = ba.author_id WHERE ba.book_id = b.id AND a.full_name ILIKE :q)
                OR EXISTS (SELECT 1 FROM book_categories bc JOIN categories c ON c.id = bc.category_id WHERE bc.book_id = b.id AND c.name ILIKE :q))';
            $p['q'] = Db::like($f['q']);
        }
        if ($f['category'] > 0) {
            $w[] = 'EXISTS (SELECT 1 FROM book_categories bc WHERE bc.book_id = b.id AND bc.category_id = :cat)';
            $p['cat'] = $f['category'];
        }
        if ($f['avail']) {
            $w[] = "EXISTS (SELECT 1 FROM book_copies k WHERE k.book_id = b.id AND k.status = 'AVAILABLE')";
        }
        return [implode(' AND ', $w), $p];
    }

    /** @param array{q:string,category:int,avail:bool} $f */
    public function catalogCount(array $f): int
    {
        [$w, $p] = $this->catalogWhere($f);
        return (int) $this->db()->scalar("SELECT count(*) FROM books b WHERE $w", $p);
    }

    /** @param array{q:string,category:int,avail:bool} $f @return list<array<string,mixed>> */
    public function catalogPage(array $f, int $limit, int $offset): array
    {
        [$w, $p] = $this->catalogWhere($f);
        $p['lim'] = $limit;
        $p['off'] = $offset;
        return $this->decode($this->db()->all('SELECT ' . self::COLS . " FROM books b WHERE $w ORDER BY lower(b.title), b.id LIMIT :lim OFFSET :off", $p));
    }

    /** @param list<array<string,mixed>> $rows @return list<array<string,mixed>> */
    private function decode(array $rows): array
    {
        foreach ($rows as &$r) {
            foreach (['authors', 'categories', 'shelves'] as $k) {
                $r[$k] = $r[$k] === null ? [] : (array) json_decode((string) $r[$k], true);
            }
        }
        return $rows;
    }

    // --- one title ---------------------------------------------------------------------------------

    /** @return array<string,mixed>|null */
    public function find(int $id): ?array
    {
        $r = $this->db()->one(
            'SELECT b.*, p.name AS publisher_name FROM books b LEFT JOIN publishers p ON p.id = b.publisher_id WHERE b.id = :id',
            ['id' => $id]
        );
        return $r;
    }

    /** @return list<array{id:int,full_name:string}> in display order */
    public function authorsOf(int $bookId): array
    {
        return $this->db()->all('SELECT a.id, a.full_name FROM book_authors ba JOIN authors a ON a.id = ba.author_id WHERE ba.book_id = :b ORDER BY ba.position', ['b' => $bookId]);
    }

    /** @return list<array{id:int,name:string}> */
    public function categoriesOf(int $bookId): array
    {
        return $this->db()->all('SELECT c.id, c.name FROM book_categories bc JOIN categories c ON c.id = bc.category_id WHERE bc.book_id = :b ORDER BY lower(c.name)', ['b' => $bookId]);
    }

    /** @return array{circulating:int,available:int,queued:int,ready:int} */
    public function counts(int $bookId): array
    {
        $r = $this->db()->one(
            "SELECT (SELECT count(*) FROM book_copies WHERE book_id = :b AND status NOT IN ('LOST','DISCARDED')) AS circulating,
                    (SELECT count(*) FROM book_copies WHERE book_id = :b AND status = 'AVAILABLE') AS available,
                    (SELECT count(*) FROM reservations WHERE book_id = :b AND status = 'QUEUED') AS queued,
                    (SELECT count(*) FROM reservations WHERE book_id = :b AND status = 'READY') AS ready",
            ['b' => $bookId]
        );
        return ['circulating' => (int) $r['circulating'], 'available' => (int) $r['available'], 'queued' => (int) $r['queued'], 'ready' => (int) $r['ready']];
    }

    /** @return list<array<string,mixed>> every copy of the title, oldest first, with its shelf */
    public function copiesOf(int $bookId): array
    {
        return $this->db()->all(
            'SELECT k.*, s.code AS shelf_code, s.description AS shelf_desc FROM book_copies k JOIN shelves s ON s.id = k.shelf_id WHERE k.book_id = :b ORDER BY k.id',
            ['b' => $bookId]
        );
    }

    public function isbnOwner(string $column, string $value, ?int $exceptId): ?int
    {
        $col = $column === 'isbn_10' ? 'isbn_10' : 'isbn_13';
        $id = $this->db()->scalar("SELECT id FROM books WHERE $col = :v AND id <> :x", ['v' => $value, 'x' => $exceptId ?? 0]);
        return $id === null ? null : (int) $id;
    }

    /** @return list<int> ids that exist */
    public function existingIds(string $table, array $ids): array
    {
        $table = ['authors' => 'authors', 'categories' => 'categories', 'publishers' => 'publishers', 'shelves' => 'shelves'][$table];
        if ($ids === []) {
            return [];
        }
        $rows = $this->db()->all("SELECT id FROM $table WHERE id IN (" . Db::placeholders($ids) . ')', array_values($ids));
        return array_map(static fn ($r) => (int) $r['id'], $rows);
    }

    /** @param array<string,mixed> $d */
    public function insert(array $d): int
    {
        return (int) $this->db()->scalar(
            'INSERT INTO books (title, publisher_id, edition, language, publication_year, isbn_10, isbn_13, created_at, updated_at)
             VALUES (:title, :pub, :ed, :lang, :yr, :i10, :i13, :now, :now) RETURNING id',
            ['title' => $d['title'], 'pub' => $d['publisher_id'], 'ed' => $d['edition'], 'lang' => $d['language'], 'yr' => $d['publication_year'],
             'i10' => $d['isbn_10'], 'i13' => $d['isbn_13'], 'now' => $this->app->clock->stamp()]
        );
    }

    /** @param array<string,mixed> $d */
    public function update(int $id, array $d): void
    {
        $this->db()->exec(
            'UPDATE books SET title = :title, publisher_id = :pub, edition = :ed, language = :lang, publication_year = :yr,
                    isbn_10 = :i10, isbn_13 = :i13, updated_at = :now WHERE id = :id',
            ['title' => $d['title'], 'pub' => $d['publisher_id'], 'ed' => $d['edition'], 'lang' => $d['language'], 'yr' => $d['publication_year'],
             'i10' => $d['isbn_10'], 'i13' => $d['isbn_13'], 'now' => $this->app->clock->stamp(), 'id' => $id]
        );
    }

    /** @param list<int> $authorIds in display order */
    public function replaceAuthors(int $bookId, array $authorIds): void
    {
        $this->db()->exec('DELETE FROM book_authors WHERE book_id = :b', ['b' => $bookId]);
        foreach (array_values($authorIds) as $i => $aid) {
            $this->db()->exec('INSERT INTO book_authors (book_id, author_id, position) VALUES (:b, :a, :p)', ['b' => $bookId, 'a' => $aid, 'p' => $i + 1]);
        }
    }

    /** @param list<int> $ids */
    public function replaceCategories(int $bookId, array $ids): void
    {
        $this->db()->exec('DELETE FROM book_categories WHERE book_id = :b', ['b' => $bookId]);
        foreach ($ids as $cid) {
            $this->db()->exec('INSERT INTO book_categories (book_id, category_id) VALUES (:b, :c)', ['b' => $bookId, 'c' => $cid]);
        }
    }

    public function setActive(int $id, bool $active): void
    {
        $this->db()->exec('UPDATE books SET is_active = :a, updated_at = :now WHERE id = :id', ['a' => $active ? 'true' : 'false', 'now' => $this->app->clock->stamp(), 'id' => $id]);
    }

    /** Things that stop a title from being deactivated (FR-C09). @return array{out:int,reserved:int,waiting:int} */
    public function blockers(int $bookId): array
    {
        $r = $this->db()->one(
            "SELECT (SELECT count(*) FROM book_copies WHERE book_id = :b AND status = 'CHECKED_OUT') AS out,
                    (SELECT count(*) FROM book_copies WHERE book_id = :b AND status = 'RESERVED') AS reserved,
                    (SELECT count(*) FROM reservations WHERE book_id = :b AND status IN ('QUEUED','READY')) AS waiting",
            ['b' => $bookId]
        );
        return ['out' => (int) $r['out'], 'reserved' => (int) $r['reserved'], 'waiting' => (int) $r['waiting']];
    }

    // --- lookups for selects -----------------------------------------------------------------------

    /** @return list<array{id:int,full_name:string}> */
    public function allAuthors(): array
    {
        return $this->db()->all('SELECT id, full_name FROM authors ORDER BY lower(full_name), id');
    }

    /** @return list<array{id:int,name:string}> */
    public function allPublishers(): array
    {
        return $this->db()->all('SELECT id, name FROM publishers ORDER BY lower(name), id');
    }

    /** @return list<array{id:int,name:string}> */
    public function allCategories(): array
    {
        return $this->db()->all('SELECT id, name FROM categories ORDER BY lower(name), id');
    }

    /** @return list<array{id:int,code:string,description:string}> */
    public function allShelves(): array
    {
        return $this->db()->all('SELECT id, code, description FROM shelves ORDER BY lower(code), id');
    }

    // --- copies ------------------------------------------------------------------------------------

    /** @return array<string,mixed>|null */
    public function findCopy(int $id): ?array
    {
        return $this->db()->one(
            'SELECT k.*, b.title, b.is_active AS book_active, s.code AS shelf_code, s.description AS shelf_desc, u.full_name AS added_by
             FROM book_copies k JOIN books b ON b.id = k.book_id JOIN shelves s ON s.id = k.shelf_id LEFT JOIN users u ON u.id = k.created_by
             WHERE k.id = :id',
            ['id' => $id]
        );
    }

    /** @param list<int> $ids @return list<array<string,mixed>> in the order of $ids */
    public function copiesByIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $rows = $this->db()->all(
            'SELECT k.*, b.title, s.code AS shelf_code, s.description AS shelf_desc FROM book_copies k JOIN books b ON b.id = k.book_id JOIN shelves s ON s.id = k.shelf_id
             WHERE k.id IN (' . Db::placeholders($ids) . ')',
            array_values($ids)
        );
        $by = [];
        foreach ($rows as $r) {
            $by[(int) $r['id']] = $r;
        }
        $out = [];
        foreach ($ids as $id) {
            if (isset($by[$id])) {
                $out[] = $by[$id];
            }
        }
        return $out;
    }

    /** @return array<string,mixed>|null the copy row, locked FOR UPDATE */
    public function lockCopy(int $id): ?array
    {
        return $this->db()->one('SELECT * FROM book_copies WHERE id = :id FOR UPDATE', ['id' => $id]);
    }

    /** @param array<string,mixed> $d */
    public function insertCopy(int $bookId, int $shelfId, string $barcode, string $accession, string $condition, string $acquiredOn, int $userId): int
    {
        return (int) $this->db()->scalar(
            "INSERT INTO book_copies (book_id, shelf_id, barcode, accession_number, condition, acquired_on, status, created_by, created_at, updated_at)
             VALUES (:b, :s, :bc, :ac, :cn, :on, 'AVAILABLE', :u, :now, :now) RETURNING id",
            ['b' => $bookId, 's' => $shelfId, 'bc' => $barcode, 'ac' => $accession, 'cn' => $condition, 'on' => $acquiredOn, 'u' => $userId, 'now' => $this->app->clock->stamp()]
        );
    }

    public function updateCopy(int $id, int $shelfId, string $condition): void
    {
        $this->db()->exec('UPDATE book_copies SET shelf_id = :s, condition = :c, updated_at = :now WHERE id = :id', ['s' => $shelfId, 'c' => $condition, 'now' => $this->app->clock->stamp(), 'id' => $id]);
    }

    public function setCopyStatus(int $id, string $status): void
    {
        $this->db()->exec('UPDATE book_copies SET status = :s, updated_at = :now WHERE id = :id', ['s' => $status, 'now' => $this->app->clock->stamp(), 'id' => $id]);
    }

    /** @return list<array<string,mixed>> */
    public function copyLoans(int $copyId): array
    {
        return $this->db()->all(
            'SELECT l.id, l.status, l.checked_out_at, l.due_date, l.returned_at, m.id AS member_id, m.full_name, m.member_number
             FROM loans l JOIN members m ON m.id = l.member_id WHERE l.copy_id = :c ORDER BY l.checked_out_at DESC, l.id DESC',
            ['c' => $copyId]
        );
    }

    /** @return array<string,mixed>|null the READY reservation that holds this copy */
    public function copyHold(int $copyId): ?array
    {
        return $this->db()->one(
            "SELECT r.id, r.hold_until, m.id AS member_id, m.full_name, m.member_number FROM reservations r JOIN members m ON m.id = r.member_id
             WHERE r.held_copy_id = :c AND r.status = 'READY'",
            ['c' => $copyId]
        );
    }

    /** Audit rows that mention the copy (created, edited, damaged, loaned, returned, withdrawn). @return list<array<string,mixed>> */
    public function copyHistory(int $copyId): array
    {
        return $this->db()->all(
            "SELECT a.occurred_at, a.action, a.summary, u.full_name AS actor_name
             FROM audit_log a LEFT JOIN users u ON u.id = a.actor_user_id
             WHERE (a.entity_type = 'copy' AND a.entity_id = :c) OR a.details->>'copy_id' = :cs
             ORDER BY a.id DESC LIMIT 40",
            ['c' => $copyId, 'cs' => (string) $copyId]
        );
    }
}
