<?php

declare(strict_types=1);

namespace Ulms\Service;

use Ulms\Core\App;
use Ulms\Core\Form;
use Ulms\Core\Request;
use Ulms\Core\Response;
use Ulms\Core\RuleException;
use Ulms\Core\ValidationException;
use Ulms\Core\View;

/**
 * Two-step protocol for sensitive actions (FR-A15, HT-08): prepare → confirm → commit.
 *
 *  Step 1  POST without _token: $describe(null) validates the input and returns what to show;
 *          the payload is parked in the session under a random token (10 minutes, single use) and the
 *          confirm page is returned (it asks for the reason: 10 to 1000 characters).
 *  Step 2  POST with _token + reason: the token must belong to this user and this action; a bad reason
 *          shows the confirm page again (422); a good one consumes the token and runs $commit.
 *
 * With JavaScript, confirm.js posts step 1 in the background and shows the same panel in a <dialog>;
 * without it the browser simply shows the confirm page. Both submit the same step-2 form.
 *
 * $describe(?array $stored): array{title,lead?,rows:list<array{0:string,1:string}>,effects:list<string>,payload:array,confirm_label?,danger?}
 *     $stored is null in step 1 (read the request input) and the saved payload in step 2.
 * $commit(array $payload, string $reason): Response   (it must do its own permission re-check in the service)
 */
final class SensitiveAction
{
    private const TTL = 600;
    private const MAX_TOKENS = 20;

    public function __construct(private App $app)
    {
    }

    /**
     * @param callable(?array<string,mixed>):array<string,mixed> $describe
     * @param callable(array<string,mixed>,string):Response $commit
     */
    public function run(Request $r, string $key, string $backUrl, callable $describe, callable $commit): Response
    {
        $session = $this->app->session;
        $userId = (int) $this->app->actor->userId;
        $token = $r->p('_token');

        try {
            if ($token === '') {
                $cfg = $describe(null);
                $newToken = $this->park($key, $userId, (array) ($cfg['payload'] ?? []));
                return $this->page($r, $cfg, $newToken, $backUrl, 200);
            }

            $stored = $this->peek($token, $key, $userId);
            if ($stored === null) {
                return $this->failed($backUrl, t('This confirmation has expired. Please start again.'));
            }
            $cfg = $describe($stored);
            $form = Form::from($r);
            $reason = $form->reason('reason');
            if (!$form->ok()) {
                View::share('errors', $form->errors());
                View::share('old', $form->old());
                return $this->page($r, $cfg, $token, $backUrl, 422);
            }
            $this->forget($token);                 // single use: gone before the work starts
            return $commit($stored, $reason);
        } catch (ValidationException $e) {
            $first = $e->errors !== [] ? (string) array_values($e->errors)[0] : $e->getMessage();
            return $this->failed($backUrl, $first);
        } catch (RuleException $e) {
            return $this->failed($backUrl, $e->getMessage());
        }
    }

    private function failed(string $to, string $message): Response
    {
        $this->app->session->flash('err', $message);
        return Response::redirect($to);
    }

    /** @param array<string,mixed> $cfg */
    private function page(Request $r, array $cfg, string $token, string $backUrl, int $status): Response
    {
        return View::render('sensitive/confirm', [
            'title' => (string) ($cfg['title'] ?? 'Confirm'),
            'cfg' => $cfg,
            'token' => $token,
            'action_url' => $r->path,
            'back_url' => $backUrl,
            'page' => (string) ($cfg['page'] ?? ''),
        ], $status);
    }

    /** @param array<string,mixed> $payload */
    private function park(string $key, int $userId, array $payload): string
    {
        $token = bin2hex(random_bytes(16));
        $all = $this->app->session->get('_sensitive', []);
        $all = is_array($all) ? $all : [];
        $now = $this->app->clock->now()->getTimestamp();
        foreach ($all as $k => $v) {
            if (!is_array($v) || ($v['exp'] ?? 0) < $now) {
                unset($all[$k]);
            }
        }
        while (count($all) >= self::MAX_TOKENS) {
            array_shift($all);
        }
        $all[$token] = ['key' => $key, 'uid' => $userId, 'payload' => $payload, 'exp' => $now + self::TTL];
        $this->app->session->put('_sensitive', $all);
        return $token;
    }

    /** @return array<string,mixed>|null */
    private function peek(string $token, string $key, int $userId): ?array
    {
        $all = $this->app->session->get('_sensitive', []);
        $e = is_array($all) ? ($all[$token] ?? null) : null;
        if (!is_array($e) || ($e['key'] ?? '') !== $key || ($e['uid'] ?? 0) !== $userId
            || ($e['exp'] ?? 0) < $this->app->clock->now()->getTimestamp()) {
            return null;
        }
        return (array) $e['payload'];
    }

    private function forget(string $token): void
    {
        $all = $this->app->session->get('_sensitive', []);
        if (is_array($all)) {
            unset($all[$token]);
            $this->app->session->put('_sensitive', $all);
        }
    }
}
