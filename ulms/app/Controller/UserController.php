<?php

declare(strict_types=1);

namespace Ulms\Controller;

use Ulms\Core\Controller;
use Ulms\Core\Form;
use Ulms\Core\NotFoundException;
use Ulms\Core\Paginator;
use Ulms\Core\Request;
use Ulms\Core\Response;
use Ulms\Core\ValidationException;
use Ulms\Core\View;
use Ulms\Repository\UserQuery;
use Ulms\Service\SensitiveAction;
use Ulms\Service\TempPasswordStore;
use Ulms\Service\UserService;

/** Staff accounts (Users, UserCreate, UserDetail boards). Member accounts are listed here but managed in Members. */
final class UserController extends Controller
{
    private const STYLES = ['m-accounts.css'];

    private function query(): UserQuery
    {
        return $this->app->make(UserQuery::class);
    }

    private function service(): UserService
    {
        return $this->app->make(UserService::class);
    }

    public function index(Request $r): Response
    {
        $role = $r->q('role');
        $status = $r->q('status');
        $f = [
            'q' => trim($r->q('q')),
            'role' => array_key_exists($role, UserService::ROLE_NAMES) ? $role : '',
            'status' => in_array($status, ['active', 'inactive'], true) ? $status : '',
        ];
        $pg = Paginator::fromRequest($r, $this->query()->count($f));
        return $this->view('users/index', [
            'title' => 'Users', 'page' => 'users', 'styles' => self::STYLES,
            'f' => $f, 'pg' => $pg, 'rows' => $this->query()->page($f, $pg->perPage, $pg->offset()),
        ]);
    }

    public function createForm(Request $r): Response
    {
        return $this->view('users/create', ['title' => 'New staff user', 'page' => 'users', 'styles' => self::STYLES, 'selected_roles' => []]);
    }

    public function store(Request $r): Response
    {
        $roles = $r->pList('roles');
        $data = ['title' => 'New staff user', 'page' => 'users', 'styles' => self::STYLES, 'selected_roles' => $roles];
        $f = Form::from($r);
        $email = $f->email('email');
        $name = $f->text('full_name', 'Full name', 1, 100);
        if (array_intersect($roles, UserService::STAFF_ROLES) === []) {
            $f->error('roles', t('Choose at least one role.'));
        }
        if (!$f->ok()) {
            return $this->invalid('users/create', $data, $f);
        }
        try {
            $res = $this->service()->create($this->actor, $email, $name, $roles);
        } catch (ValidationException $e) {
            return $this->invalid('users/create', $data, $e);
        }
        $token = $this->app->make(TempPasswordStore::class)->put($res['password'], [
            'kind' => 'staff', 'name' => $name, 'number' => '', 'username' => $email,
            'intro' => t('Staff user created.'),
            'intro_detail' => t('Give the temporary password to the user in person. It is shown only once.'),
            'crumb' => t('Users / New staff user'), 'nav' => 'users',
            'back_url' => '/users/' . $res['id'], 'back_label' => t('Open user'),
            'next' => [[t('Create another user'), '/users/create'], [t('All users'), '/users']],
        ]);
        return Response::redirect('/temp-password/' . $token);
    }

    public function show(Request $r): Response
    {
        return $this->renderShow($r->id());
    }

    /** @param array<string,mixed> $extra */
    private function renderShow(int $id, ?ValidationException $e = null, array $extra = []): Response
    {
        $u = $this->query()->detail($id);
        if ($u === null) {
            throw new NotFoundException();
        }
        $roles = $u['role_codes'] === null ? [] : explode(',', (string) $u['role_codes']);
        $data = [
            'title' => (string) $u['full_name'], 'page' => 'users', 'styles' => self::STYLES,
            'u' => $u, 'roles' => $roles, 'is_member' => in_array('MEM', $roles, true), 'is_self' => $id === $this->actor->userId,
            'activity' => $this->query()->recentActivity($id),
            'selected_roles' => $extra['selected_roles'] ?? $roles,
        ];
        if ($e !== null) {
            View::share('errors', $e->errors);
            $old = array_filter($this->app->request?->post ?? [], static fn ($v) => is_string($v));
            View::share('old', $old);
            return $this->view('users/show', $data, 422);
        }
        return $this->view('users/show', $data);
    }

    /** Email and name: validate on the page (field errors), then confirm with a reason. */
    public function identity(Request $r): Response
    {
        $id = $r->id();
        $this->actor->require('user.edit_identity');
        $read = function () use ($r): array {
            $f = Form::from($r);
            $email = $f->email('email');
            $name = $f->text('full_name', 'Full name', 1, 100);
            $f->throwIfInvalid();
            return ['id' => 0, 'email' => $email, 'full_name' => $name];
        };
        if ($r->p('_token') === '') {
            try {
                $read();
            } catch (ValidationException $e) {
                return $this->renderShow($id, $e);
            }
        }
        return $this->app->make(SensitiveAction::class)->run($r, 'user.identity:' . $id, '/users/' . $id,
            function (?array $stored) use ($r, $id, $read): array {
                $p = $stored ?? $read();
                $u = $this->query()->detail($id) ?? throw new NotFoundException();
                if ($stored === null && $r->p('reason') !== '') {
                    View::share('old', ['reason' => $r->p('reason')]);
                }
                return [
                    'title' => 'Change email and name?',
                    'lead' => 'Both are saved together. Changing the email also changes the username.',
                    'rows' => [['User', (string) $u['full_name']], ['Email', $u['email'] . ' → ' . $p['email']], ['Name', $u['full_name'] . ' → ' . $p['full_name']]],
                    'effects' => ['The person signs in with the new email from now on.', 'The old and new values are written to the audit log with your reason.'],
                    'payload' => ['email' => $p['email'], 'full_name' => $p['full_name']],
                    'confirm_label' => 'Save changes', 'page' => 'users',
                ];
            },
            function (array $p, string $reason) use ($id): Response {
                $this->service()->changeIdentity($this->actor, $id, (string) $p['email'], (string) $p['full_name'], $reason);
                return $this->done('/users/' . $id, t('Email and name saved.'));
            });
    }

    public function roles(Request $r): Response
    {
        $id = $r->id();
        $this->actor->require('role.assign');
        $roles = array_values(array_intersect(UserService::STAFF_ROLES, $r->pList('roles')));
        if ($r->p('_token') === '' && $roles === []) {
            return $this->renderShow($id, new ValidationException(['roles' => t('Choose at least one role.')]));
        }
        return $this->app->make(SensitiveAction::class)->run($r, 'user.roles:' . $id, '/users/' . $id,
            function (?array $stored) use ($id, $roles): array {
                $new = $stored['roles'] ?? $roles;
                $u = $this->query()->detail($id) ?? throw new NotFoundException();
                $names = static fn (array $codes): string => implode(', ', array_map(static fn (string $c): string => t(UserService::ROLE_NAMES[$c] ?? $c), $codes)) ?: '—';
                $old = $u['role_codes'] === null ? [] : explode(',', (string) $u['role_codes']);
                return [
                    'title' => 'Change roles?',
                    'lead' => 'The roles decide what the person can see and do.',
                    'rows' => [['User', (string) $u['full_name']], ['Current roles', $names($old)], ['New roles', $names($new)]],
                    'effects' => ['The new roles apply the next time the person opens a page.', 'The last active System Admin cannot lose the System Admin role.'],
                    'payload' => ['roles' => $new],
                    'confirm_label' => 'Change roles', 'page' => 'users',
                ];
            },
            function (array $p, string $reason) use ($id): Response {
                $this->service()->changeRoles($this->actor, $id, (array) $p['roles'], $reason);
                return $this->done('/users/' . $id, t('Roles changed.'));
            });
    }

    public function deactivate(Request $r): Response
    {
        return $this->toggle($r, false);
    }

    public function reactivate(Request $r): Response
    {
        return $this->toggle($r, true);
    }

    private function toggle(Request $r, bool $active): Response
    {
        $id = $r->id();
        $this->actor->require('user.manage');
        return $this->app->make(SensitiveAction::class)->run($r, 'user.active:' . $id . ':' . ($active ? '1' : '0'), '/users/' . $id,
            function (?array $stored) use ($id, $active): array {
                $u = $this->query()->detail($id) ?? throw new NotFoundException();
                return [
                    'title' => $active ? 'Reactivate this account?' : 'Deactivate this account?',
                    'lead' => $active ? 'The person will be able to sign in again.' : 'The person will not be able to sign in. Their history stays.',
                    'rows' => [['User', (string) $u['full_name']], ['Email', (string) $u['email']]],
                    'effects' => $active ? ['The account becomes active at once.'] : ['The person cannot sign in until the account is reactivated.', 'Nothing is deleted.'],
                    'payload' => ['id' => $id],
                    'confirm_label' => $active ? 'Reactivate account' : 'Deactivate account', 'danger' => !$active, 'page' => 'users',
                ];
            },
            function (array $p, string $reason) use ($id, $active): Response {
                $this->service()->setActive($this->actor, $id, $active, $reason);
                return $this->done('/users/' . $id, t($active ? 'Account reactivated.' : 'Account deactivated.'));
            });
    }

    public function resetPassword(Request $r): Response
    {
        $id = $r->id();
        $this->actor->require('user.reset_password');
        return $this->app->make(SensitiveAction::class)->run($r, 'user.reset:' . $id, '/users/' . $id,
            function (?array $stored) use ($id): array {
                $u = $this->query()->detail($id) ?? throw new NotFoundException();
                return [
                    'title' => 'Create a new temporary password?',
                    'lead' => 'The old password stops working at once.',
                    'rows' => [['User', (string) $u['full_name']], ['Email', (string) $u['email']]],
                    'effects' => ['An 8-character password is shown once on the next page.', 'The person must choose their own password at the next sign-in.'],
                    'payload' => ['id' => $id],
                    'confirm_label' => 'Create password', 'page' => 'users',
                ];
            },
            function (array $p, string $reason) use ($id): Response {
                $plain = $this->service()->resetPassword($this->actor, $id, $reason);
                $u = $this->query()->detail($id) ?? throw new NotFoundException();
                $token = $this->app->make(TempPasswordStore::class)->put($plain, [
                    'kind' => 'staff', 'name' => (string) $u['full_name'], 'number' => '', 'username' => (string) $u['email'],
                    'intro' => t('Temporary password created.'),
                    'intro_detail' => t('The old password no longer works. Give this slip to the user in person.'),
                    'crumb' => t('Users / Temporary password'), 'nav' => 'users',
                    'back_url' => '/users/' . $id, 'back_label' => t('Back to user'),
                    'next' => [[t('All users'), '/users']],
                ]);
                return Response::redirect('/temp-password/' . $token);
            });
    }
}
