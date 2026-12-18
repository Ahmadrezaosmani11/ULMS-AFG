<?php

declare(strict_types=1);

namespace Ulms\Core;

use Ulms\Domain\Actor;
use Ulms\Repository\UserRepository;
use Ulms\Service\SettingsService;

/**
 * Request pipeline: size/type checks → route → session and expiry → sign-in and permission gate
 * → CSRF → controller → security headers → send. All access control for routes lives here (SEC-10).
 */
final class Kernel
{
    private const CSP = "default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; font-src 'self'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'";

    public function __construct(private App $app, private Router $router)
    {
    }

    public function handle(Request $req): Response
    {
        $app = $this->app;
        $req->id = bin2hex(random_bytes(16));
        $app->request = $req;
        $app->log->requestId = $req->id;
        View::reset();
        try {
            $res = $this->process($req);
        } catch (HttpException $e) {
            $res = $this->errorResponse($e->status, $req, $e->headers);
        } catch (ValidationException $e) {
            $res = $this->errorResponse(422, $req, [], $e->getMessage());
        } catch (RuleException $e) {
            $res = $this->errorResponse(422, $req, [], $e->getMessage());
        } catch (\Throwable $e) {
            $app->log->error('Unhandled exception', [
                'exception' => get_class($e),
                'error' => $e->getMessage(),
                'where' => basename($e->getFile()) . ':' . $e->getLine(),
                'trace' => $e->getTraceAsString(),
            ]);
            $res = $this->errorResponse(500, $req);
        }
        $app->log->route = $req->route;
        $app->log->status = $res->status;
        $app->log->userId = $app->actor->userId;
        $app->log->info($req->method . ' ' . $req->path);
        return $this->secure($res, $req);
    }

    private function process(Request $req): Response
    {
        $app = $this->app;

        $len = (int) ($req->server['CONTENT_LENGTH'] ?? 0);
        if ($len > 65536) {
            throw new HttpException(413);
        }
        if ($req->isPost() && $len > 0) {
            $ct = strtolower((string) ($req->server['CONTENT_TYPE'] ?? ''));
            if (!str_starts_with($ct, 'application/x-www-form-urlencoded') && !str_starts_with($ct, 'multipart/form-data')) {
                throw new HttpException(415);
            }
        }
        if (!mb_check_encoding($req->path, 'UTF-8')) {
            throw new NotFoundException();
        }

        $m = $this->router->match($req->method, $req->path);
        $req->route = $m['pattern'];
        $req->params = $m['params'];
        $perm = $m['perm'];

        // /health: loopback only, no session, no database login state (FR-O03)
        if ($perm === 'loopback') {
            if (!$req->isLoopback()) {
                throw new NotFoundException();
            }
            return $this->dispatch($m['handler'], $req);
        }

        // Start the session only when there is a cookie or the page needs a CSRF token.
        if ($app->session->hasCookie() || $req->isPost() || $req->path === '/login') {
            $app->session->ensure();
        }

        $expiredNotice = false;
        if ($app->session->isStarted() && $app->session->userId() !== null) {
            $settings = $app->make(SettingsService::class);
            $now = $app->clock->now()->getTimestamp();
            if ($app->session->expired($now, $settings->sessionIdleMinutes())) {
                $app->session->destroy();
                $app->session->restart();
                $expiredNotice = true;
            } else {
                $actor = $app->make(UserRepository::class)->loadActor((int) $app->session->userId());
                if ($actor === null) {
                    $app->session->destroy();
                    $app->session->restart();
                } else {
                    $app->actor = $actor;
                    $app->session->touch($now);
                }
            }
        }
        if ($expiredNotice) {
            $app->session->flash('err', t('You were signed out after a period of inactivity. Please sign in again.'));
        }

        $actor = $app->actor;
        $isUser = $actor->isUser();

        // Forced password change blocks every other page (FR-A11).
        if ($isUser && $actor->mustChangePassword && !in_array($req->path, ['/password/change', '/logout'], true)) {
            return Response::redirect('/password/change', 302);
        }

        if ($perm !== 'guest') {
            if (!$isUser) {
                $next = $req->method === 'GET' ? $req->path . (($req->server['QUERY_STRING'] ?? '') !== '' ? '?' . $req->server['QUERY_STRING'] : '') : '';
                return Response::redirect(url('/login', ['next' => $next]), 302);
            }
            if ($perm !== 'auth' && !$actor->can($perm)) {
                throw new ForbiddenException();
            }
        }

        if ($req->isPost() && !$app->session->verifyCsrf($req->p('_csrf'))) {
            throw new HttpException(419);
        }

        return $this->dispatch($m['handler'], $req);
    }

    private function dispatch(string $handler, Request $req): Response
    {
        [$class, $method] = explode('@', $handler, 2);
        $fqcn = 'Ulms\\Controller\\' . $class;
        if (!class_exists($fqcn) || !method_exists($fqcn, $method)) {
            $this->app->log->error('Route handler missing', ['handler' => $handler]);
            throw new NotFoundException();
        }
        $controller = new $fqcn($this->app);
        $res = $controller->$method($req);
        if (!$res instanceof Response) {
            throw new \LogicException($handler . ' did not return a Response');
        }
        return $res;
    }

    /** Friendly error page with the request id and no technical detail (HT-05, NFR-14). @param array<string,string> $headers */
    public function errorResponse(int $status, Request $req, array $headers = [], string $message = ''): Response
    {
        $status = in_array($status, [403, 404, 405, 413, 415, 419, 422, 500], true) ? $status : 500;
        $data = [
            'status' => $status,
            'request_id' => $req->id,
            'message' => $message,
            'title' => 'Error',
            'layout' => $this->app->actor->isUser() ? 'layouts/main' : 'layouts/guest',
        ];
        try {
            $res = View::render('errors/error', $data, $status);
        } catch (\Throwable $e) {
            $this->app->log->error('Error page failed', ['error' => $e->getMessage()]);
            $res = new Response(
                '<!doctype html><html lang="en"><meta charset="utf-8"><title>Error</title><body><h1>'
                . e((string) $status) . '</h1><p>' . e(t($status === 500 ? '500' : 'Something went wrong.')) . '</p><p>'
                . e($req->id) . '</p></body></html>',
                $status
            );
        }
        $res->noStore();
        foreach ($headers as $k => $v) {
            $res->headers[$k] = $v;
        }
        return $res;
    }

    private function secure(Response $res, Request $req): Response
    {
        $h = &$res->headers;
        $h['Strict-Transport-Security'] = 'max-age=31536000; includeSubDomains';
        $h['Content-Security-Policy'] = self::CSP;
        $h['X-Content-Type-Options'] = 'nosniff';
        $h['Referrer-Policy'] = 'same-origin';
        $h['X-Frame-Options'] = 'DENY';
        $h['Permissions-Policy'] = 'camera=(), microphone=(), geolocation=(), payment=()';
        $h['X-Request-Id'] = $req->id;
        if (!isset($h['Cache-Control']) && ($this->app->actor->isUser() || $this->app->session->isStarted())) {
            $h['Cache-Control'] = 'no-store';
        }
        return $res;
    }
}
