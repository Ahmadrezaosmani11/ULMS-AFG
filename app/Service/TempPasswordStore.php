<?php

declare(strict_types=1);

namespace Ulms\Service;

use Ulms\Core\App;

/**
 * Holds a temporary password for exactly one display (SEC-20, FR-A10).
 * put() keeps the plain text in the session under a random token for 10 minutes and returns the token;
 * the controller redirects (303) to /temp-password/{token}; take() returns it once and deletes it.
 * The password is never written to the log or to the audit trail.
 */
final class TempPasswordStore
{
    private const TTL = 600;

    public function __construct(private App $app)
    {
    }

    /**
     * @param array{kind:string,name:string,number?:?string,username:string,intro?:string,back_url:string,back_label:string} $info
     */
    public function put(string $plain, array $info): string
    {
        $token = bin2hex(random_bytes(16));
        $all = $this->app->session->get('_temp_pw', []);
        $all = is_array($all) ? $all : [];
        $now = $this->app->clock->now()->getTimestamp();
        foreach ($all as $k => $v) {
            if (!is_array($v) || ($v['exp'] ?? 0) < $now) {
                unset($all[$k]);
            }
        }
        $all[$token] = ['pw' => $plain, 'info' => $info, 'exp' => $now + self::TTL];
        $this->app->session->put('_temp_pw', $all);
        return $token;
    }

    /** @return array{pw:string,info:array<string,mixed>}|null null when unknown, used or expired */
    public function take(string $token): ?array
    {
        $all = $this->app->session->get('_temp_pw', []);
        if (!is_array($all) || !isset($all[$token]) || !is_array($all[$token])) {
            return null;
        }
        $entry = $all[$token];
        unset($all[$token]);
        $this->app->session->put('_temp_pw', $all);
        if (($entry['exp'] ?? 0) < $this->app->clock->now()->getTimestamp()) {
            return null;
        }
        return ['pw' => (string) $entry['pw'], 'info' => (array) $entry['info']];
    }
}
