<?php

declare(strict_types=1);

namespace Ulms\Repository;

use Ulms\Core\App;
use Ulms\Domain\Actor;
use Ulms\Infrastructure\Db;

/** Accounts and their roles. SQL only: no permission checks here, services do those. */
final class UserRepository
{
    private Db $db;

    public function __construct(private App $app)
    {
        $this->db = $app->db;
    }

    /** @return array<string,mixed>|null */
    public function findByEmail(string $email): ?array
    {
        return $this->db->one('SELECT * FROM users WHERE lower(email) = lower(:e)', ['e' => $email]);
    }

    /** @return array<string,mixed>|null */
    public function findById(int $id): ?array
    {
        return $this->db->one('SELECT * FROM users WHERE id = :id', ['id' => $id]);
    }

    /** Row locked FOR UPDATE inside a transaction. @return array<string,mixed>|null */
    public function lockById(int $id): ?array
    {
        return $this->db->one('SELECT * FROM users WHERE id = :id FOR UPDATE', ['id' => $id]);
    }

    /** @return list<string> role codes */
    public function roleCodes(int $userId): array
    {
        $rows = $this->db->all(
            'SELECT r.code FROM user_roles ur JOIN roles r ON r.id = ur.role_id WHERE ur.user_id = :u ORDER BY r.id',
            ['u' => $userId]
        );
        return array_map(static fn (array $r): string => (string) $r['code'], $rows);
    }

    /** Build the Actor for a session user, or null when the account is missing or inactive. */
    public function loadActor(int $userId): ?Actor
    {
        $u = $this->findById($userId);
        if ($u === null || !$u['is_active']) {
            return null;
        }
        $roles = $this->roleCodes($userId);
        $memberId = null;
        if (in_array('MEM', $roles, true)) {
            $m = $this->db->scalar('SELECT id FROM members WHERE user_id = :u', ['u' => $userId]);
            $memberId = $m === null ? null : (int) $m;
        }
        return new Actor(Actor::USER, $userId, (string) $u['email'], (string) $u['full_name'], $roles, $memberId, (bool) $u['must_change_password']);
    }

    public function emailTaken(string $email, ?int $exceptUserId = null): bool
    {
        return (bool) $this->db->scalar(
            'SELECT 1 FROM users WHERE lower(email) = lower(:e) AND (:x::bigint IS NULL OR id <> :x2::bigint) LIMIT 1',
            ['e' => $email, 'x' => $exceptUserId, 'x2' => $exceptUserId]
        );
    }

    public function insert(string $email, string $fullName, string $passwordHash, bool $mustChange = true): int
    {
        return (int) $this->db->scalar(
            'INSERT INTO users (email, full_name, password_hash, must_change_password) VALUES (lower(:e), :n, :h, :m) RETURNING id',
            ['e' => $email, 'n' => $fullName, 'h' => $passwordHash, 'm' => $mustChange]
        );
    }

    public function setPassword(int $userId, string $hash, bool $mustChange): void
    {
        $this->db->exec(
            'UPDATE users SET password_hash = :h, must_change_password = :m, updated_at = now() WHERE id = :id',
            ['h' => $hash, 'm' => $mustChange, 'id' => $userId]
        );
    }

    public function rehash(int $userId, string $hash): void
    {
        $this->db->exec('UPDATE users SET password_hash = :h WHERE id = :id', ['h' => $hash, 'id' => $userId]);
    }

    public function touchLogin(int $userId, string $stamp): void
    {
        $this->db->exec('UPDATE users SET last_login_at = :t WHERE id = :id', ['t' => $stamp, 'id' => $userId]);
    }

    public function setActive(int $userId, bool $active): void
    {
        $this->db->exec('UPDATE users SET is_active = :a, updated_at = now() WHERE id = :id', ['a' => $active, 'id' => $userId]);
    }

    public function updateIdentity(int $userId, string $email, string $fullName): void
    {
        $this->db->exec(
            'UPDATE users SET email = lower(:e), full_name = :n, updated_at = now() WHERE id = :id',
            ['e' => $email, 'n' => $fullName, 'id' => $userId]
        );
    }

    /** Replace all roles of a user. @param list<string> $codes */
    public function replaceRoles(int $userId, array $codes): void
    {
        $this->db->exec('DELETE FROM user_roles WHERE user_id = :u', ['u' => $userId]);
        foreach ($codes as $code) {
            $this->db->exec(
                'INSERT INTO user_roles (user_id, role_id) SELECT :u, id FROM roles WHERE code = :c',
                ['u' => $userId, 'c' => $code]
            );
        }
    }

    public function countActiveAdmins(): int
    {
        return (int) $this->db->scalar(
            "SELECT count(*) FROM users u JOIN user_roles ur ON ur.user_id = u.id JOIN roles r ON r.id = ur.role_id
             WHERE r.code = 'ADM' AND u.is_active"
        );
    }

    /** Lock the ADM role rows so concurrent changes cannot remove the last administrator (INV-06). */
    public function lockActiveAdmins(): int
    {
        $rows = $this->db->all(
            "SELECT u.id FROM users u JOIN user_roles ur ON ur.user_id = u.id JOIN roles r ON r.id = ur.role_id
             WHERE r.code = 'ADM' AND u.is_active ORDER BY u.id FOR UPDATE OF u"
        );
        return count($rows);
    }

    public function hasAdmin(): bool
    {
        return (bool) $this->db->scalar("SELECT 1 FROM user_roles ur JOIN roles r ON r.id = ur.role_id WHERE r.code = 'ADM' LIMIT 1");
    }
}
