<?php

declare(strict_types=1);

namespace Ulms\Repository;

use Ulms\Core\App;
use Ulms\Infrastructure\Db;

/** Read side of the Users pages (list, detail, recent activity). */
final class UserQuery
{
    public function __construct(private App $app)
    {
    }

    /**
     * @param array{q:string,role:string,status:string} $f
     * @return array{0:string,1:array<string,mixed>} WHERE clause and parameters
     */
    private function where(array $f): array
    {
        $w = ['TRUE'];
        $p = [];
        if ($f['q'] !== '') {
            $w[] = "(u.email ILIKE :q OR u.full_name ILIKE :q)";
            $p['q'] = Db::like($f['q']);
        }
        if ($f['role'] !== '') {
            $w[] = 'EXISTS (SELECT 1 FROM user_roles x JOIN roles xr ON xr.id = x.role_id WHERE x.user_id = u.id AND xr.code = :role)';
            $p['role'] = $f['role'];
        }
        if ($f['status'] === 'active') {
            $w[] = 'u.is_active';
        } elseif ($f['status'] === 'inactive') {
            $w[] = 'NOT u.is_active';
        }
        return [implode(' AND ', $w), $p];
    }

    /** @param array{q:string,role:string,status:string} $f */
    public function count(array $f): int
    {
        [$w, $p] = $this->where($f);
        return (int) $this->app->db->scalar("SELECT count(*) FROM users u WHERE $w", $p);
    }

    /**
     * @param array{q:string,role:string,status:string} $f
     * @return list<array<string,mixed>>
     */
    public function page(array $f, int $limit, int $offset): array
    {
        [$w, $p] = $this->where($f);
        $p['lim'] = $limit;
        $p['off'] = $offset;
        return $this->app->db->all(
            "SELECT u.id, u.email, u.full_name, u.is_active, u.must_change_password, u.last_login_at,
                    (SELECT string_agg(r.code, ',' ORDER BY r.id) FROM user_roles ur JOIN roles r ON r.id = ur.role_id WHERE ur.user_id = u.id) AS role_codes
             FROM users u WHERE $w ORDER BY lower(u.full_name), u.id LIMIT :lim OFFSET :off",
            $p
        );
    }

    /** @return array<string,mixed>|null */
    public function detail(int $id): ?array
    {
        $u = $this->app->db->one(
            'SELECT u.id, u.email, u.full_name, u.is_active, u.must_change_password, u.last_login_at, u.created_at,
                    (SELECT string_agg(r.code, \',\' ORDER BY r.id) FROM user_roles ur JOIN roles r ON r.id = ur.role_id WHERE ur.user_id = u.id) AS role_codes,
                    (SELECT m.id FROM members m WHERE m.user_id = u.id) AS member_id
             FROM users u WHERE u.id = :id',
            ['id' => $id]
        );
        if ($u === null) {
            return null;
        }
        $u['created_by_name'] = $this->app->db->scalar(
            "SELECT c.full_name FROM audit_log a JOIN users c ON c.id = a.actor_user_id WHERE a.action = 'USER_CREATE' AND a.entity_type = 'user' AND a.entity_id = :id ORDER BY a.id LIMIT 1",
            ['id' => $id]
        );
        $u['password_changed_at'] = $this->app->db->scalar(
            "SELECT max(occurred_at) FROM audit_log WHERE action = 'PASSWORD_CHANGE' AND actor_user_id = :id AND success",
            ['id' => $id]
        );
        return $u;
    }

    /** @return list<array<string,mixed>> the last things this person did (audit rows with this actor) */
    public function recentActivity(int $userId, int $limit = 6): array
    {
        return $this->app->db->all(
            'SELECT occurred_at, summary, action FROM audit_log WHERE actor_user_id = :id AND success ORDER BY id DESC LIMIT :n',
            ['id' => $userId, 'n' => $limit]
        );
    }

    /** @return list<array<string,mixed>> the last policy changes for the "Recent changes" box */
    public function recentPolicyChanges(int $limit = 5): array
    {
        return $this->app->db->all(
            "SELECT a.occurred_at, a.details, u.full_name FROM audit_log a LEFT JOIN users u ON u.id = a.actor_user_id
             WHERE a.action = 'POLICY_UPDATE' ORDER BY a.id DESC LIMIT :n",
            ['n' => $limit]
        );
    }
}
