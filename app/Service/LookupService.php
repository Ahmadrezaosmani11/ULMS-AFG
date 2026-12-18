<?php

declare(strict_types=1);

namespace Ulms\Service;

use Ulms\Core\App;
use Ulms\Core\NotFoundException;
use Ulms\Core\RuleException;
use Ulms\Core\ValidationException;
use Ulms\Domain\Actor;
use Ulms\Infrastructure\Db;

/**
 * The four catalogue lists: authors, publishers, categories, shelves (FR-C11, BR-23). Names are unique without regard to
 * capital letters; a value used by a book or copy cannot be removed; renaming changes the name everywhere.
 */
final class LookupService
{
    /** Each list: table, label column(s), plural title, singular noun, usage query. */
    public const TYPES = [
        'authors' => ['table' => 'authors', 'fields' => ['full_name' => 150], 'title' => 'Authors', 'one' => 'author', 'ph' => 'For example: Robert C. Martin',
            'use' => 'SELECT count(*) FROM book_authors WHERE author_id = :id', 'unit' => 'book'],
        'publishers' => ['table' => 'publishers', 'fields' => ['name' => 150], 'title' => 'Publishers', 'one' => 'publisher', 'ph' => 'For example: Prentice Hall',
            'use' => 'SELECT count(*) FROM books WHERE publisher_id = :id', 'unit' => 'book'],
        'categories' => ['table' => 'categories', 'fields' => ['name' => 100], 'title' => 'Categories', 'one' => 'category', 'ph' => 'For example: Computer Science',
            'use' => 'SELECT count(*) FROM book_categories WHERE category_id = :id', 'unit' => 'book'],
        'shelves' => ['table' => 'shelves', 'fields' => ['code' => 30, 'room' => 60, 'section' => 60], 'title' => 'Shelves', 'one' => 'shelf', 'ph' => 'For example: CS-03',
            'use' => 'SELECT count(*) FROM book_copies WHERE shelf_id = :id', 'unit' => 'copy'],
    ];

    public function __construct(private App $app)
    {
    }

    /** @return array<string,mixed> */
    public static function type(string $type): array
    {
        return self::TYPES[$type] ?? throw new NotFoundException();
    }

    private function audit(): AuditService
    {
        return $this->app->make(AuditService::class);
    }

    /** @return list<array<string,mixed>> every entry with its display name and the number of uses */
    public function rows(string $type): array
    {
        $c = self::type($type);
        $order = $type === 'shelves' ? 'lower(code), id' : 'lower(' . array_key_first($c['fields']) . '), id';
        $rows = $this->app->db->all('SELECT *, (' . str_replace(':id', 't.id', $c['use']) . ') AS used FROM ' . $c['table'] . " t ORDER BY $order");
        foreach ($rows as &$r) {
            $r['label'] = $type === 'shelves' ? $r['code'] . ' · ' . $r['description'] : (string) $r[array_key_first($c['fields'])];
            $r['used'] = (int) $r['used'];
        }
        return $rows;
    }

    /** @param array<string,string> $values */
    private function duplicate(string $type, array $values, ?int $exceptId): bool
    {
        $c = self::type($type);
        $col = $type === 'shelves' ? 'code' : array_key_first($c['fields']);
        return $this->app->db->scalar(
            'SELECT 1 FROM ' . $c['table'] . " WHERE lower($col) = lower(:v) AND id <> :x",
            ['v' => $values[$col], 'x' => $exceptId ?? 0]
        ) !== null;
    }

    private function errorField(string $type): string
    {
        return $type === 'shelves' ? 'code' : array_key_first(self::type($type)['fields']);
    }

    /** @param array<string,string> $values */
    public function add(Actor $actor, string $type, array $values): int
    {
        $actor->require('lookup.manage');
        $c = self::type($type);
        return $this->app->db->tx(function () use ($actor, $type, $c, $values): int {
            if ($this->duplicate($type, $values, null)) {
                throw new ValidationException([$this->errorField($type) => t('This name is already in the list.')]);
            }
            $cols = array_keys($c['fields']);
            try {
                $id = (int) $this->app->db->scalar(
                    'INSERT INTO ' . $c['table'] . ' (' . implode(', ', $cols) . ') VALUES (:' . implode(', :', $cols) . ') RETURNING id',
                    array_intersect_key($values, $c['fields'])
                );
            } catch (\Throwable $e) {
                if (Db::isUnique($e)) {
                    throw new ValidationException([$this->errorField($type) => t('This name is already in the list.')]);
                }
                throw $e;
            }
            $this->audit()->record($actor, 'LOOKUP_CREATE', 'Added to ' . $c['title'] . ': ' . $this->shortLabel($type, $values), [
                'entity' => 'lookup', 'id' => $id, 'details' => ['type' => $type, 'lookup_id' => $id, 'new' => $values],
            ]);
            return $id;
        });
    }

    /** @param array<string,string> $values */
    public function rename(Actor $actor, string $type, int $id, array $values): void
    {
        $actor->require('lookup.manage');
        $c = self::type($type);
        $this->app->db->tx(function () use ($actor, $type, $c, $id, $values): void {
            $old = $this->app->db->one('SELECT * FROM ' . $c['table'] . ' WHERE id = :id FOR UPDATE', ['id' => $id]) ?? throw new NotFoundException();
            $oldValues = array_intersect_key($old, $c['fields']);
            if ($oldValues === array_intersect_key($values, $c['fields'])) {
                throw new ValidationException([$this->errorField($type) => t('Nothing was changed.')]);
            }
            if ($this->duplicate($type, $values, $id)) {
                throw new ValidationException([$this->errorField($type) => t('This name is already in the list.')]);
            }
            $sets = [];
            foreach (array_keys($c['fields']) as $col) {
                $sets[] = "$col = :$col";
            }
            try {
                $this->app->db->exec('UPDATE ' . $c['table'] . ' SET ' . implode(', ', $sets) . ' WHERE id = :id', array_intersect_key($values, $c['fields']) + ['id' => $id]);
            } catch (\Throwable $e) {
                if (Db::isUnique($e)) {
                    throw new ValidationException([$this->errorField($type) => t('This name is already in the list.')]);
                }
                throw $e;
            }
            $this->audit()->record($actor, 'LOOKUP_RENAME', 'Renamed in ' . $c['title'] . ': ' . $this->shortLabel($type, $oldValues) . ' → ' . $this->shortLabel($type, $values), [
                'entity' => 'lookup', 'id' => $id, 'details' => ['type' => $type, 'lookup_id' => $id, 'old' => $oldValues, 'new' => $values],
            ]);
        });
    }

    public function remove(Actor $actor, string $type, int $id): void
    {
        $actor->require('lookup.manage');
        $c = self::type($type);
        $this->app->db->tx(function () use ($actor, $type, $c, $id): void {
            $old = $this->app->db->one('SELECT * FROM ' . $c['table'] . ' WHERE id = :id FOR UPDATE', ['id' => $id]) ?? throw new NotFoundException();
            if ((int) $this->app->db->scalar($c['use'], ['id' => $id]) > 0) {
                throw new RuleException('LOOKUP_IN_USE');
            }
            try {
                $this->app->db->exec('DELETE FROM ' . $c['table'] . ' WHERE id = :id', ['id' => $id]);
            } catch (\Throwable $e) {
                if ($e instanceof \PDOException && ($e->getCode() === '23503')) {
                    throw new RuleException('LOOKUP_IN_USE');
                }
                throw $e;
            }
            $oldValues = array_intersect_key($old, $c['fields']);
            $this->audit()->record($actor, 'LOOKUP_REMOVE', 'Removed from ' . $c['title'] . ': ' . $this->shortLabel($type, $oldValues), [
                'entity' => 'lookup', 'id' => $id, 'details' => ['type' => $type, 'lookup_id' => $id, 'old' => $oldValues],
            ]);
        });
    }

    /** @param array<string,mixed> $values */
    private function shortLabel(string $type, array $values): string
    {
        return $type === 'shelves' ? (string) $values['code'] : (string) reset($values);
    }
}
