<?php

declare(strict_types=1);

namespace Ulms\Service;

use Ulms\Core\App;
use Ulms\Core\NotFoundException;
use Ulms\Core\RuleException;
use Ulms\Core\ValidationException;
use Ulms\Domain\Actor;
use Ulms\Infrastructure\Db;
use Ulms\Repository\BookRepository;

/** Title records: create, edit, deactivate, reactivate (FR-C01, FR-C02, FR-C09). Titles are never deleted (BR-19). */
final class BookService
{
    public function __construct(private App $app)
    {
    }

    private function repo(): BookRepository
    {
        return $this->app->make(BookRepository::class);
    }

    private function audit(): AuditService
    {
        return $this->app->make(AuditService::class);
    }

    /**
     * Checks that apply to the database state (the controller already checked the shape of the input).
     * @param array<string,mixed> $d
     */
    private function check(array $d, ?int $bookId): void
    {
        $errors = [];
        if ($d['publisher_id'] !== null && $this->repo()->existingIds('publishers', [(int) $d['publisher_id']]) === []) {
            $errors['publisher_id'] = t('Choose one of the listed values.');
        }
        if (count($this->repo()->existingIds('authors', $d['author_ids'])) !== count($d['author_ids'])) {
            $errors['author_ids'] = t('Choose authors from the list.');
        }
        if (count($this->repo()->existingIds('categories', $d['category_ids'])) !== count($d['category_ids'])) {
            $errors['category_ids'] = t('Choose categories from the list.');
        }
        foreach (['isbn_13', 'isbn_10'] as $col) {
            if ($d[$col] !== null && $this->repo()->isbnOwner($col, (string) $d[$col], $bookId) !== null) {
                $errors['isbn'] = t('This ISBN is already used by another book.');
            }
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
    }

    /**
     * @param array<string,mixed> $d title, publisher_id, edition, language, publication_year, isbn_10, isbn_13, author_ids, category_ids
     * @return int the new book id
     */
    public function create(Actor $actor, array $d): int
    {
        $actor->require('book.manage');
        $this->check($d, null);
        return $this->app->db->tx(function () use ($actor, $d): int {
            try {
                $id = $this->repo()->insert($d);
            } catch (\Throwable $e) {
                if (Db::isUnique($e)) {
                    throw new ValidationException(['isbn' => t('This ISBN is already used by another book.')]);
                }
                throw $e;
            }
            $this->repo()->replaceAuthors($id, $d['author_ids']);
            $this->repo()->replaceCategories($id, $d['category_ids']);
            $this->audit()->record($actor, 'BOOK_CREATE', 'Book added: ' . $d['title'], [
                'entity' => 'book', 'id' => $id,
                'details' => ['book_id' => $id, 'title' => $d['title'], 'isbn_13' => $d['isbn_13'], 'isbn_10' => $d['isbn_10'], 'authors' => count($d['author_ids'])],
            ]);
            return $id;
        });
    }

    /** @return array<string,mixed> comparable snapshot of a title */
    private function snapshot(int $id): array
    {
        $b = $this->repo()->find($id) ?? throw new NotFoundException();
        $cats = array_map(static fn ($c) => (int) $c['id'], $this->repo()->categoriesOf($id));
        sort($cats);
        return [
            'title' => $b['title'], 'publisher_id' => $b['publisher_id'] === null ? null : (int) $b['publisher_id'], 'edition' => $b['edition'],
            'language' => $b['language'], 'publication_year' => (int) $b['publication_year'], 'isbn_10' => $b['isbn_10'], 'isbn_13' => $b['isbn_13'],
            'author_ids' => array_map(static fn ($a) => (int) $a['id'], $this->repo()->authorsOf($id)),
            'category_ids' => $cats,
        ];
    }

    /** @param array<string,mixed> $d same keys as create() */
    public function update(Actor $actor, int $id, array $d): void
    {
        $actor->require('book.manage');
        $this->check($d, $id);
        $this->app->db->tx(function () use ($actor, $id, $d): void {
            $this->app->make(ReservationService::class)->lockBook($id) ?? throw new NotFoundException();
            $old = $this->snapshot($id);
            sort($d['category_ids']);
            $new = array_intersect_key($d, $old);
            $changed = [];
            foreach ($old as $k => $v) {
                if ($v !== $new[$k]) {
                    $changed[$k] = ['old' => $v, 'new' => $new[$k]];
                }
            }
            if ($changed === []) {
                throw new ValidationException(['title' => t('Nothing was changed.')]);
            }
            try {
                $this->repo()->update($id, $d);
            } catch (\Throwable $e) {
                if (Db::isUnique($e)) {
                    throw new ValidationException(['isbn' => t('This ISBN is already used by another book.')]);
                }
                throw $e;
            }
            $this->repo()->replaceAuthors($id, $d['author_ids']);
            $this->repo()->replaceCategories($id, $d['category_ids']);
            $this->audit()->record($actor, 'BOOK_UPDATE', 'Book edited: ' . $d['title'], [
                'entity' => 'book', 'id' => $id, 'details' => ['book_id' => $id, 'changed' => $changed],
            ]);
        });
    }

    /**
     * Deactivate or reactivate a title (FR-C09). Deactivating is refused while a copy is checked out or reserved
     * or a reservation is waiting. Locks the title row first (locking convention).
     */
    public function setActive(Actor $actor, int $id, bool $active, string $reason): void
    {
        $actor->require('book.manage');
        $this->app->db->tx(function () use ($actor, $id, $active, $reason): void {
            $b = $this->app->make(ReservationService::class)->lockBook($id) ?? throw new NotFoundException();
            if ((bool) $b['is_active'] === $active) {
                return;
            }
            if (!$active) {
                $x = $this->repo()->blockers($id);
                if ($x['out'] + $x['reserved'] + $x['waiting'] > 0) {
                    throw new RuleException('BOOK_IN_USE');
                }
            }
            $this->repo()->setActive($id, $active);
            $this->audit()->record($actor, $active ? 'BOOK_REACTIVATE' : 'BOOK_DEACTIVATE', ($active ? 'Book reactivated: ' : 'Book deactivated: ') . $b['title'], [
                'entity' => 'book', 'id' => $id, 'reason' => $reason, 'details' => ['book_id' => $id, 'title' => $b['title']],
            ]);
        });
    }
}
