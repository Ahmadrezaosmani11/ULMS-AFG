<?php

declare(strict_types=1);

namespace Ulms\Domain;

use Ulms\Core\ForbiddenException;

/**
 * Who is acting: a signed-in user, the SYSTEM (CLI jobs) or ANONYMOUS (before sign-in).
 * Services take an Actor and call require() so permission is checked again below the controller (SRS 3.2).
 */
final class Actor
{
    public const USER = 'USER';
    public const SYSTEM = 'SYSTEM';
    public const ANONYMOUS = 'ANONYMOUS';

    /** @var array<string,true> */
    private array $perms;

    /**
     * @param list<string> $roles role codes (ADM, MGR, LIB, AST, MEM)
     */
    public function __construct(
        public readonly string $type,
        public readonly ?int $userId = null,
        public readonly string $email = '',
        public readonly string $fullName = '',
        public readonly array $roles = [],
        public readonly ?int $memberId = null,
        public readonly bool $mustChangePassword = false,
    ) {
        $this->perms = [];
        if ($type === self::USER) {
            foreach (Permissions::forRoles($roles) as $p) {
                $this->perms[$p] = true;
            }
        } elseif ($type === self::ANONYMOUS) {
            $this->perms['catalog.search'] = true;
        }
    }

    public static function anonymous(): self
    {
        return new self(self::ANONYMOUS);
    }

    public static function system(): self
    {
        return new self(self::SYSTEM, null, '', 'System');
    }

    public function isUser(): bool
    {
        return $this->type === self::USER;
    }

    public function can(string $permission): bool
    {
        return isset($this->perms[$permission]);
    }

    /** @throws ForbiddenException */
    public function require(string $permission): void
    {
        if (!$this->can($permission)) {
            throw new ForbiddenException();
        }
    }

    public function hasRole(string $code): bool
    {
        return in_array($code, $this->roles, true);
    }

    public function isMemberOnly(): bool
    {
        return $this->roles === ['MEM'];
    }

    /** Roles joined for the audit log (e.g. "MGR,LIB"). */
    public function rolesText(): string
    {
        return implode(',', $this->roles);
    }

    /** Names of the roles for the header, e.g. "Library Manager". */
    public function roleNames(): string
    {
        $names = [];
        foreach (['ADM' => 'System Administrator', 'MGR' => 'Library Manager', 'LIB' => 'Librarian', 'AST' => 'Library Assistant', 'MEM' => 'Member'] as $code => $name) {
            if (in_array($code, $this->roles, true)) {
                $names[] = $name;
            }
        }
        return implode(', ', $names);
    }

    /** The page a user lands on after sign-in (SEC-13). */
    public function homePath(): string
    {
        return $this->can('dashboard.view') ? '/dashboard' : ($this->can('account.view_own') ? '/me' : '/catalog');
    }
}
