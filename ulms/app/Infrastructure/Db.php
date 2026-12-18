<?php

declare(strict_types=1);

namespace Ulms\Infrastructure;

use PDO;
use PDOException;
use PDOStatement;
use Ulms\Core\Config;

/**
 * PDO wrapper. Prepared statements only (SEC-07). Services own transactions through tx();
 * repositories only call query helpers.
 */
final class Db
{
    private ?PDO $pdo = null;

    public function __construct(private string $user, private string $password)
    {
    }

    public static function forApp(): self
    {
        return new self((string) Config::get('DB_USER', 'ulms_app'), (string) Config::get('DB_PASSWORD', ''));
    }

    public static function forMigrator(): self
    {
        return new self((string) Config::get('DB_MIGRATOR_USER', 'ulms_migrator'), (string) Config::get('DB_MIGRATOR_PASSWORD', ''));
    }

    public function pdo(): PDO
    {
        if ($this->pdo === null) {
            $dsn = sprintf(
                'pgsql:host=%s;port=%s;dbname=%s;sslmode=%s;application_name=ulms',
                Config::get('DB_HOST', '127.0.0.1'),
                Config::get('DB_PORT', '5432'),
                Config::get('DB_NAME', 'ulms'),
                Config::get('DB_SSLMODE', 'prefer')
            );
            $pdo = new PDO($dsn, $this->user, $this->password, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_STRINGIFY_FETCHES => false,
            ]);
            $pdo->exec("SET TIME ZONE 'UTC'");
            $pdo->exec("SET lock_timeout = '5s'");
            $pdo->exec("SET statement_timeout = '60s'");
            $this->pdo = $pdo;
        }
        return $this->pdo;
    }

    /** @param array<int|string,mixed> $params */
    public function query(string $sql, array $params = []): PDOStatement
    {
        $st = $this->pdo()->prepare($sql);
        foreach ($params as $k => $v) {
            $name = is_int($k) ? $k + 1 : (str_starts_with((string) $k, ':') ? $k : ':' . $k);
            if ($v === null) {
                $st->bindValue($name, null, PDO::PARAM_NULL);
            } elseif (is_bool($v)) {
                $st->bindValue($name, $v, PDO::PARAM_BOOL);
            } elseif (is_int($v)) {
                $st->bindValue($name, $v, PDO::PARAM_INT);
            } else {
                $st->bindValue($name, (string) $v, PDO::PARAM_STR);
            }
        }
        $st->execute();
        return $st;
    }

    /** @param array<int|string,mixed> $params @return list<array<string,mixed>> */
    public function all(string $sql, array $params = []): array
    {
        return $this->query($sql, $params)->fetchAll();
    }

    /** @param array<int|string,mixed> $params @return array<string,mixed>|null */
    public function one(string $sql, array $params = []): ?array
    {
        $row = $this->query($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    /** @param array<int|string,mixed> $params */
    public function scalar(string $sql, array $params = []): mixed
    {
        $v = $this->query($sql, $params)->fetchColumn();
        return $v === false ? null : $v;
    }

    /** @param array<int|string,mixed> $params */
    public function exec(string $sql, array $params = []): int
    {
        return $this->query($sql, $params)->rowCount();
    }

    public function inTransaction(): bool
    {
        return $this->pdo !== null && $this->pdo->inTransaction();
    }

    /**
     * Runs $fn in a transaction (READ COMMITTED). A nested call joins the outer transaction.
     * On deadlock or lock timeout the whole transaction is retried once (NFR-07).
     */
    public function tx(callable $fn, int $attempts = 2): mixed
    {
        if ($this->inTransaction()) {
            return $fn($this);
        }
        for ($i = 1; ; $i++) {
            $this->pdo()->beginTransaction();
            try {
                $result = $fn($this);
                $this->pdo()->commit();
                return $result;
            } catch (\Throwable $e) {
                if ($this->pdo()->inTransaction()) {
                    $this->pdo()->rollBack();
                }
                $retryable = $e instanceof PDOException && in_array((string) $e->getCode(), ['40P01', '55P03', '40001'], true);
                if ($retryable && $i < $attempts) {
                    usleep(100000);
                    continue;
                }
                throw $e;
            }
        }
    }

    /** True when $e is a unique violation (optionally of a named index/constraint). */
    public static function isUnique(\Throwable $e, ?string $constraint = null): bool
    {
        if (!$e instanceof PDOException || (string) $e->getCode() !== '23505') {
            return false;
        }
        return $constraint === null || str_contains($e->getMessage(), $constraint);
    }

    /** Builds "?,?,?" for an IN list. @param list<int|string> $values */
    public static function placeholders(array $values): string
    {
        return implode(',', array_fill(0, count($values), '?'));
    }

    /** Escapes LIKE wildcards in user text (FR-C12). */
    public static function like(string $text): string
    {
        return '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $text) . '%';
    }
}
