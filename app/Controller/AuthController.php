<?php

declare(strict_types=1);

namespace Ulms\Controller;

use Ulms\Core\Controller;
use Ulms\Core\Form;
use Ulms\Core\NotFoundException;
use Ulms\Core\Request;
use Ulms\Core\Response;
use Ulms\Core\ValidationException;
use Ulms\Core\View;
use Ulms\Service\AuthService;
use Ulms\Service\TempPasswordStore;

/** Sign in, sign out, own password change, and the one-time temporary-password page. */
final class AuthController extends Controller
{
    public function loginForm(Request $r): Response
    {
        if ($this->actor->isUser()) {
            return Response::redirect($this->actor->homePath(), 302);
        }
        return $this->loginView($r->q('next'), 200);
    }

    public function login(Request $r): Response
    {
        if ($this->actor->isUser()) {
            return Response::redirect($this->actor->homePath(), 302);
        }
        $form = Form::from($r);
        $email = $form->email('email');
        $password = $form->password('password');
        if ($password === '') {
            $form->error('password', t('This field is required.'));
        }
        $next = $r->p('next');
        if (!$form->ok()) {
            View::share('errors', $form->errors());
            View::share('old', ['email' => $email]);
            return $this->loginView($next, 422);
        }
        $res = $this->app->make(AuthService::class)->login($email, $password, $r->ip());
        if ($res['result'] !== AuthService::RESULT_OK) {
            View::share('errors', ['_' => t($res['result'] === AuthService::RESULT_LOCKED ? 'LOGIN_LOCKED' : 'LOGIN_FAILED')]);
            View::share('old', ['email' => $email]);
            return $this->loginView($next, 422);
        }
        return Response::redirect(self::safeNext($next) ?? '/', 303);
    }

    public function logout(Request $r): Response
    {
        $this->app->make(AuthService::class)->logout($this->actor);
        return Response::redirect('/login');
    }

    public function passwordForm(Request $r): Response
    {
        return $this->view('auth/change_password', $this->passwordPageData());
    }

    public function passwordChange(Request $r): Response
    {
        $form = Form::from($r);
        $current = $form->password('current_password');
        $new = $form->password('new_password');
        $confirm = $form->password('confirm_password');
        if ($current === '') {
            $form->error('current_password', t('This field is required.'));
        }
        if ($new === '') {
            $form->error('new_password', t('This field is required.'));
        }
        if (!$form->ok()) {
            return $this->invalid('auth/change_password', $this->passwordPageData(), $form);
        }
        try {
            $this->app->make(AuthService::class)->changeOwnPassword($this->actor, $current, $new, $confirm);
        } catch (ValidationException $e) {
            return $this->invalid('auth/change_password', $this->passwordPageData(), $e);
        }
        return $this->done($this->actor->homePath(), t('Your password was changed.'), t('Password changed.'));
    }

    /** Shows a temporary password once, then it is gone (SEC-20). */
    public function tempPassword(Request $r): Response
    {
        $entry = $this->app->make(TempPasswordStore::class)->take($r->params['token'] ?? '');
        if ($entry === null) {
            throw new NotFoundException();
        }
        $info = $entry['info'];
        return $this->view('auth/temp_password', [
            'title' => 'Temporary password',
            'page' => (string) ($info['nav'] ?? ''),
            'pw' => $entry['pw'],
            'info' => $info,
        ]);
    }

    /** @return array<string,mixed> */
    private function passwordPageData(): array
    {
        return [
            'title' => 'Change password',
            'page' => 'password',
            'forced' => $this->actor->mustChangePassword,
            'scripts' => ['password.js'],
        ];
    }

    private function loginView(string $next, int $status): Response
    {
        return $this->view('auth/login', [
            'title' => 'Sign in',
            'layout' => 'layouts/auth',
            'next' => self::safeNext($next) ?? '',
        ], $status);
    }

    /** Only a local path is accepted as a return address (HT-06, SEC-13). */
    public static function safeNext(string $next): ?string
    {
        if ($next === '' || $next[0] !== '/' || str_starts_with($next, '//') || str_contains($next, '\\')
            || preg_match('/[\x00-\x1F\x7F]/', $next) === 1 || preg_match('#^/(login|logout)\b#', $next) === 1) {
            return null;
        }
        return $next;
    }
}
