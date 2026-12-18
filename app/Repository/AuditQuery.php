<?php

declare(strict_types=1);

namespace Ulms\Repository;

use Ulms\Core\App;
use Ulms\Infrastructure\Db;

/**
 * Read-only search of the audit log (FR-U01). The log is append-only: this class only has SELECT statements,
 * and the database refuses UPDATE, DELETE and TRUNCATE on the table anyway.
 */
final class AuditQuery
{
    /** Area filter: the action codes of appendix B that belong to each area. Codes that have no area show only under "All activity". */
    public const AREAS = [
        'all' => 'All activity',
        'signin' => 'Sign-in',
        'members' => 'Members and users',
        'circulation' => 'Circulation',
        'reservations' => 'Reservations',
        'lost' => 'Lost books',
        'settings' => 'Settings',
    ];

    private const CODES = [
        'signin' => ['LOGIN_SUCCESS', 'LOGIN_FAILURE', 'LOGOUT', 'PASSWORD_CHANGE'],
        'members' => ['PASSWORD_RESET', 'USER_CREATE', 'USER_ROLE_CHANGE', 'USER_DEACTIVATE', 'USER_REACTIVATE', 'USER_IDENTITY_EDIT', 'MEMBER_CREATE', 'MEMBER_UPDATE', 'MEMBER_SUSPEND', 'MEMBER_REACTIVATE', 'MEMBER_IDENTITY_EDIT', 'CARD_REPLACE'],
        'circulation' => ['CHECKOUT', 'RETURN', 'LOAN_RENEW'],
        'reservations' => ['RESERVATION_CREATE', 'RESERVATION_READY', 'RESERVATION_FULFILL', 'RESERVATION_CANCEL', 'RESERVATION_REVERT', 'RESERVATION_EXPIRE'],
        'lost' => ['LOAN_LOST', 'REPLACEMENT_RECEIVED'],
        'settings' => ['POLICY_UPDATE', 'SETTINGS_UPDATE'],
    ];

    public function __construct(private App $app)
    {
    }

    private function validDate(string $s): bool
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $s, $m) === 1 && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }

    /**
     * Filters from the query string, checked against an allow-list.
     * @param array<string,string> $in
     * @return array{q:string,area:string,from:string,to:string,error:?string}
     */
    public function filters(array $in): array
    {
        $area = array_key_exists($in['area'] ?? '', self::AREAS) ? (string) $in['area'] : 'all';
        $from = $this->validDate($in['from'] ?? '') ? (string) $in['from'] : '';
        $to = $this->validDate($in['to'] ?? '') ? (string) $in['to'] : '';
        $error = $from !== '' && $to !== '' && $from > $to ? t('The From date must be on or before the To date.') : null;
        return ['q' => mb_substr(trim($in['q'] ?? ''), 0, 100), 'area' => $area, 'from' => $from, 'to' => $to, 'error' => $error];
    }

    /** @param array<string,mixed> $f @return array{0:string,1:array<string,mixed>} */
    private function where(array $f): array
    {
        $w = [];
        $p = [];
        if ($f['q'] !== '') {
            $w[] = "(a.action ILIKE :q OR a.summary ILIKE :q OR u.full_name ILIKE :q OR a.reason ILIKE :q OR a.details->>'member_number' ILIKE :q OR a.details->>'case_number' ILIKE :q)";
            $p['q'] = Db::like((string) $f['q']);
        }
        if ($f['area'] !== 'all') {
            $codes = self::CODES[$f['area']];
            $ph = [];
            foreach ($codes as $i => $c) {
                $ph[] = ':c' . $i;
                $p['c' . $i] = $c;
            }
            $w[] = 'a.action IN (' . implode(',', $ph) . ')';
        }
        if ($f['from'] !== '') {
            $w[] = 'a.occurred_at >= :from';
            $p['from'] = $this->app->clock->dayBounds((string) $f['from'])[0];
        }
        if ($f['to'] !== '') {
            $w[] = 'a.occurred_at < :to';
            $p['to'] = $this->app->clock->dayBounds((string) $f['to'])[1];
        }
        return [$w === [] ? '' : ' WHERE ' . implode(' AND ', $w), $p];
    }

    private const FROM = ' FROM audit_log a LEFT JOIN users u ON u.id = a.actor_user_id';

    /** @param array<string,mixed> $f */
    public function count(array $f): int
    {
        [$where, $p] = $this->where($f);
        return (int) $this->app->db->scalar('SELECT count(*)' . self::FROM . $where, $p);
    }

    /** Newest first. @param array<string,mixed> $f @return list<array<string,mixed>> */
    public function page(array $f, int $limit, int $offset): array
    {
        [$where, $p] = $this->where($f);
        $rows = $this->app->db->all(
            'SELECT a.id, a.occurred_at, a.actor_type, a.action, a.summary, a.reason, a.success, a.details, u.full_name' . self::FROM . $where
            . ' ORDER BY a.occurred_at DESC, a.id DESC LIMIT :lim OFFSET :off',
            $p + ['lim' => $limit, 'off' => $offset]
        );
        foreach ($rows as $i => $r) {
            $d = json_decode((string) $r['details'], true);
            $rows[$i]['details'] = is_array($d) ? $d : [];
        }
        return $rows;
    }
}
