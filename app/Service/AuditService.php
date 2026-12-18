<?php

declare(strict_types=1);

namespace Ulms\Service;

use Ulms\Core\App;
use Ulms\Domain\Actor;

/**
 * Append-only audit trail (SRS appendix B). Call it inside the same transaction as the change it
 * describes, so the log and the data always agree. Never pass passwords, temp passwords or tokens.
 */
final class AuditService
{
    private const FORBIDDEN = ['password', 'token', 'csrf', 'secret', 'session', 'cookie'];

    public function __construct(private App $app)
    {
    }

    /**
     * @param string $action  code from appendix B, e.g. CHECKOUT
     * @param string $summary the "About" column: one short human sentence, e.g. "Checked out ULMS-COPY-00000043 to ULMS-000012"
     * @param array{entity?:string,id?:int,reason?:string,success?:bool,details?:array<string,mixed>} $o
     */
    public function record(Actor $actor, string $action, string $summary, array $o = []): void
    {
        $details = $this->safe($o['details'] ?? []);
        $req = $this->app->request;
        $this->app->db->exec(
            'INSERT INTO audit_log (occurred_at, actor_type, actor_user_id, actor_roles, action, entity_type, entity_id, success, reason, request_id, ip_address, summary, details)
             VALUES (:at, :type, :uid, :roles, :action, :et, :eid, :ok, :reason, :rid, :ip, :summary, CAST(:details AS jsonb))',
            [
                'at' => $this->app->clock->stamp(),
                'type' => $actor->type,
                'uid' => $actor->userId,
                'roles' => $actor->type === Actor::USER ? $actor->rolesText() : null,
                'action' => $action,
                'et' => $o['entity'] ?? null,
                'eid' => $o['id'] ?? null,
                'ok' => $o['success'] ?? true,
                'reason' => $o['reason'] ?? null,
                'rid' => $req?->id !== '' ? $req?->id : null,
                'ip' => $req?->ip(),
                'summary' => mb_substr($summary, 0, 500),
                'details' => json_encode($details === [] ? new \stdClass() : $details, JSON_UNESCAPED_UNICODE),
            ]
        );
    }

    /** @param array<string,mixed> $d @return array<string,mixed> */
    private function safe(array $d): array
    {
        $out = [];
        foreach ($d as $k => $v) {
            $lk = strtolower((string) $k);
            foreach (self::FORBIDDEN as $bad) {
                if (str_contains($lk, $bad)) {
                    continue 2;
                }
            }
            $out[$k] = is_array($v) ? $this->safe($v) : $v;
        }
        return $out;
    }
}
