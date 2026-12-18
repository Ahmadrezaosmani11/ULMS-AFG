<?php

declare(strict_types=1);

namespace Ulms\Service;

use Ulms\Core\App;
use Ulms\Core\NotFoundException;
use Ulms\Core\RuleException;
use Ulms\Core\ValidationException;
use Ulms\Domain\Actor;
use Ulms\Infrastructure\Db;
use Ulms\Infrastructure\Password;
use Ulms\Repository\UserRepository;

/**
 * Staff accounts (FR-A12, FR-A14..A18). Every method re-checks the permission, runs in one transaction and writes
 * its audit row. Member accounts (role MEM) are created and changed only together with the member (Members module).
 */
final class UserService
{
    public const STAFF_ROLES = ['ADM', 'MGR', 'LIB', 'AST'];

    /** Names shown in the pages. */
    public const ROLE_NAMES = ['ADM' => 'System Admin', 'MGR' => 'Library Manager', 'LIB' => 'Librarian', 'AST' => 'Library Assistant', 'MEM' => 'Member'];

    /** One line per staff role (UserCreate and UserDetail boards). */
    public const ROLE_HINTS = [
        'ADM' => 'Users, roles, settings and audit. Cannot check books out.',
        'MGR' => 'Policy, lost books, reports, registers members.',
        'LIB' => 'Catalogue, circulation, reservations. Edits member details except email and name.',
        'AST' => 'Checks books out and in, and reserves for members.',
    ];

    public function __construct(private App $app)
    {
    }

    private function users(): UserRepository
    {
        return $this->app->make(UserRepository::class);
    }

    private function audit(): AuditService
    {
        return $this->app->make(AuditService::class);
    }

    /**
     * Create a staff account with a temporary password.
     * @param list<string> $roles
     * @return array{id:int,password:string} the plain password is shown once and never stored or logged
     * @throws ValidationException
     */
    public function create(Actor $actor, string $email, string $fullName, array $roles): array
    {
        $actor->require('user.manage');
        $email = mb_strtolower(trim($email));
        $roles = $this->cleanRoles($roles);
        $errors = [];
        if ($roles === []) {
            $errors['roles'] = t('Choose at least one role.');
        }
        if ($this->users()->emailTaken($email)) {
            $errors['email'] = t('This email address is already used by another account.');
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        $plain = Password::temporary();
        $hash = Password::hash($plain);
        $id = $this->app->db->tx(function () use ($actor, $email, $fullName, $roles, $hash): int {
            try {
                $id = $this->users()->insert($email, $fullName, $hash, true);
            } catch (\Throwable $e) {
                if (Db::isUnique($e)) {
                    throw new ValidationException(['email' => t('This email address is already used by another account.')]);
                }
                throw $e;
            }
            $this->users()->replaceRoles($id, $roles);
            $this->audit()->record($actor, 'USER_CREATE', 'Staff user created: ' . $fullName, [
                'entity' => 'user', 'id' => $id,
                'details' => ['email' => $email, 'roles' => $roles],
            ]);
            return $id;
        });
        return ['id' => $id, 'password' => $plain];
    }

    /** Email and full name of a staff account, together, with a reason (FR-A17, BR-15). */
    public function changeIdentity(Actor $actor, int $id, string $email, string $fullName, string $reason): void
    {
        $actor->require('user.edit_identity');
        $email = mb_strtolower(trim($email));
        $this->app->db->tx(function () use ($actor, $id, $email, $fullName, $reason): void {
            $u = $this->staffForUpdate($id);
            if ($this->users()->emailTaken($email, $id)) {
                throw new ValidationException(['email' => t('This email address is already used by another account.')]);
            }
            if ($u['email'] === $email && $u['full_name'] === $fullName) {
                throw new ValidationException(['email' => t('Nothing was changed. Change the email or the name first.')]);
            }
            try {
                $this->users()->updateIdentity($id, $email, $fullName);
            } catch (\Throwable $e) {
                if (Db::isUnique($e)) {
                    throw new ValidationException(['email' => t('This email address is already used by another account.')]);
                }
                throw $e;
            }
            $this->audit()->record($actor, 'USER_IDENTITY_EDIT', 'Email or name of staff user changed: ' . $fullName, [
                'entity' => 'user', 'id' => $id, 'reason' => $reason,
                'details' => ['old' => ['email' => $u['email'], 'full_name' => $u['full_name']], 'new' => ['email' => $email, 'full_name' => $fullName]],
            ]);
        });
    }

    /**
     * Replace the roles of a staff account (sensitive). The last active System Admin never loses the role (INV-06).
     * @param list<string> $roles
     */
    public function changeRoles(Actor $actor, int $id, array $roles, string $reason): void
    {
        $actor->require('role.assign');
        $roles = $this->cleanRoles($roles);
        if ($roles === []) {
            throw new ValidationException(['roles' => t('Choose at least one role.')]);
        }
        $this->app->db->tx(function () use ($actor, $id, $roles, $reason): void {
            $adminCount = $this->users()->lockActiveAdmins();
            $u = $this->staffForUpdate($id);
            $old = $this->users()->roleCodes($id);
            sort($old);
            $new = $roles;
            sort($new);
            if ($old === $new) {
                throw new ValidationException(['roles' => t('Nothing was changed. Change the roles first.')]);
            }
            $losesAdmin = in_array('ADM', $old, true) && !in_array('ADM', $new, true);
            if ($losesAdmin && $u['is_active'] && ($id === $actor->userId || $adminCount <= 1)) {
                throw new RuleException('USER_LOCKOUT_PROTECTED');
            }
            $this->users()->replaceRoles($id, $roles);
            $this->audit()->record($actor, 'USER_ROLE_CHANGE', 'Roles changed: ' . $u['full_name'], [
                'entity' => 'user', 'id' => $id, 'reason' => $reason,
                'details' => ['old' => $old, 'new' => $new],
            ]);
        });
    }

    /** Deactivate or reactivate a staff account (FR-A18). Nothing is ever deleted. */
    public function setActive(Actor $actor, int $id, bool $active, string $reason): void
    {
        $actor->require('user.manage');
        $this->app->db->tx(function () use ($actor, $id, $active, $reason): void {
            $adminCount = $this->users()->lockActiveAdmins();
            $u = $this->staffForUpdate($id);
            if ((bool) $u['is_active'] === $active) {
                throw new ValidationException(['reason' => t($active ? 'This account is already active.' : 'This account is already inactive.')]);
            }
            if (!$active && in_array('ADM', $this->users()->roleCodes($id), true) && ($id === $actor->userId || $adminCount <= 1)) {
                throw new RuleException('USER_LOCKOUT_PROTECTED');
            }
            if (!$active && $id === $actor->userId) {
                throw new RuleException('USER_LOCKOUT_PROTECTED');
            }
            $this->users()->setActive($id, $active);
            $this->audit()->record($actor, $active ? 'USER_REACTIVATE' : 'USER_DEACTIVATE', ($active ? 'Account reactivated: ' : 'Account deactivated: ') . $u['full_name'], [
                'entity' => 'user', 'id' => $id, 'reason' => $reason,
            ]);
        });
    }

    /** New temporary password for a staff account (FR-A16). Returns the plain password, to be shown once. */
    public function resetPassword(Actor $actor, int $id, string $reason): string
    {
        $actor->require('user.reset_password');
        $plain = Password::temporary();
        $hash = Password::hash($plain);
        $this->app->db->tx(function () use ($actor, $id, $reason, $hash): void {
            $u = $this->staffForUpdate($id);
            $this->users()->setPassword($id, $hash, true);
            $this->audit()->record($actor, 'PASSWORD_RESET', 'Temporary password created for staff user ' . $u['full_name'], [
                'entity' => 'user', 'id' => $id, 'reason' => $reason,
            ]);
        });
        return $plain;
    }

    /**
     * Lock the user row and make sure it is a staff account (not a member account).
     * @return array<string,mixed>
     */
    private function staffForUpdate(int $id): array
    {
        $u = $this->users()->lockById($id);
        if ($u === null) {
            throw new NotFoundException();
        }
        if (in_array('MEM', $this->users()->roleCodes($id), true)) {
            throw new RuleException('MEMBER_ACCOUNT');
        }
        return $u;
    }

    /**
     * Keep only the four staff roles, once each.
     * @param list<string> $roles
     * @return list<string>
     */
    private function cleanRoles(array $roles): array
    {
        $out = [];
        foreach (self::STAFF_ROLES as $code) {
            if (in_array($code, $roles, true)) {
                $out[] = $code;
            }
        }
        return $out;
    }
}
