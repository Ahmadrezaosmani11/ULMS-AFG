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
use Ulms\Repository\MemberRepository;
use Ulms\Repository\UserRepository;

/**
 * Members, their sign-in accounts and library cards (FR-M01..M15). Every method re-checks the permission, runs in one
 * transaction (member row locked first) and writes its audit row. A member is never deleted (FR-M15).
 */
final class MemberService
{
    public function __construct(private App $app)
    {
    }

    private function members(): MemberRepository
    {
        return $this->app->make(MemberRepository::class);
    }

    private function users(): UserRepository
    {
        return $this->app->make(UserRepository::class);
    }

    private function audit(): AuditService
    {
        return $this->app->make(AuditService::class);
    }

    /** Validation shared by registration and edit; throws ValidationException with field errors. */
    private function checkDetails(array $d, ?int $memberId, ?string $oldValidUntil): void
    {
        $errors = [];
        if ($this->members()->universityIdTaken((string) $d['university_id'], $memberId)) {
            $errors['university_id'] = t('This university ID is already used by another member.');
        }
        $today = $this->app->clock->today();
        if ((string) $d['valid_until'] < $today && (string) $d['valid_until'] !== $oldValidUntil) {
            $errors['valid_until'] = t('The date cannot be before today.');
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
    }

    /**
     * Register a member: user (role MEM), member and first ACTIVE card in one transaction (FR-M01..M03).
     * @param array<string,mixed> $d full_name, university_id, member_type, department, phone, valid_until, email, account_name
     * @return array{id:int,password:string,member_number:string,card_number:string}
     */
    public function register(Actor $actor, array $d): array
    {
        $actor->require('member.create');
        $d['email'] = mb_strtolower(trim((string) $d['email']));
        $errors = [];
        if ($this->users()->emailTaken($d['email'])) {
            $errors['email'] = t('This email address is already used by another account.');
        }
        try {
            $this->checkDetails($d, null, null);
        } catch (ValidationException $e) {
            $errors += $e->errors;
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        $plain = Password::temporary();
        $hash = Password::hash($plain);
        return $this->app->db->tx(function () use ($actor, $d, $plain, $hash): array {
            try {
                $userId = $this->users()->insert($d['email'], (string) $d['account_name'], $hash, true);
                $this->users()->replaceRoles($userId, ['MEM']);
                $numbers = $this->app->make(NumberService::class);
                $memberNumber = $numbers->memberNumber();
                $cardNumber = $numbers->cardNumber();
                $id = $this->members()->insert($userId, $memberNumber, $d);
            } catch (\Throwable $e) {
                if (Db::isUnique($e)) {
                    throw new ValidationException(['email' => t('This email address or university ID is already used.')]);
                }
                throw $e;
            }
            $this->members()->insertCard($id, $cardNumber);
            $this->audit()->record($actor, 'MEMBER_CREATE', 'Member registered: ' . $d['full_name'] . ' (' . $memberNumber . ')', [
                'entity' => 'member', 'id' => $id,
                'details' => ['member_id' => $id, 'member_number' => $memberNumber, 'card_number' => $cardNumber, 'university_id' => $d['university_id'], 'email' => $d['email'], 'member_type' => $d['member_type']],
            ]);
            return ['id' => $id, 'password' => $plain, 'member_number' => $memberNumber, 'card_number' => $cardNumber];
        });
    }

    /**
     * Edit university ID, type, department, phone and the valid-until date (FR-M07).
     * @param array<string,mixed> $d
     */
    public function update(Actor $actor, int $id, array $d): void
    {
        $actor->require('member.edit');
        $this->app->db->tx(function () use ($actor, $id, $d): void {
            $m = $this->members()->lock($id) ?? throw new NotFoundException();
            $this->checkDetails($d, $id, (string) $m['valid_until']);
            $new = ['university_id' => $d['university_id'], 'member_type' => $d['member_type'], 'department' => $d['department'], 'phone' => (string) $d['phone'], 'valid_until' => $d['valid_until']];
            $old = ['university_id' => $m['university_id'], 'member_type' => $m['member_type'], 'department' => $m['department'], 'phone' => (string) ($m['phone'] ?? ''), 'valid_until' => (string) $m['valid_until']];
            if ($old === $new) {
                throw new ValidationException(['university_id' => t('Nothing was changed.')]);
            }
            try {
                $this->members()->updateDetails($id, $d);
            } catch (\Throwable $e) {
                if (Db::isUnique($e)) {
                    throw new ValidationException(['university_id' => t('This university ID is already used by another member.')]);
                }
                throw $e;
            }
            $this->audit()->record($actor, 'MEMBER_UPDATE', 'Member details changed: ' . $m['full_name'] . ' (' . $m['member_number'] . ')', [
                'entity' => 'member', 'id' => $id,
                'details' => ['member_id' => $id, 'old' => $old, 'new' => $new],
            ]);
            if ($old['valid_until'] !== $new['valid_until'] && $m['status'] === 'ACTIVE') {
                $today = $this->app->clock->today();
                if ($new['valid_until'] >= $today && $old['valid_until'] < $today) {
                    $this->app->make(ReservationService::class)->allocateForMember($id, $actor);
                } elseif ($new['valid_until'] < $today) {
                    $this->app->make(ReservationService::class)->revertForMember($id, $actor);
                }
            }
        });
    }

    /** Email and full name of the member's sign-in account; the member's own name follows (FR-A17, BR-15). */
    public function changeIdentity(Actor $actor, int $id, string $email, string $fullName, string $reason): void
    {
        $actor->require('member.edit_identity');
        $email = mb_strtolower(trim($email));
        $this->app->db->tx(function () use ($actor, $id, $email, $fullName, $reason): void {
            $m = $this->members()->lock($id) ?? throw new NotFoundException();
            $this->users()->lockById((int) $m['user_id']);
            if ($this->users()->emailTaken($email, (int) $m['user_id'])) {
                throw new ValidationException(['email' => t('This email address is already used by another account.')]);
            }
            if ($m['email'] === $email && $m['full_name'] === $fullName) {
                throw new ValidationException(['email' => t('Nothing was changed. Change the email or the name first.')]);
            }
            try {
                $this->users()->updateIdentity((int) $m['user_id'], $email, $fullName);
            } catch (\Throwable $e) {
                if (Db::isUnique($e)) {
                    throw new ValidationException(['email' => t('This email address is already used by another account.')]);
                }
                throw $e;
            }
            $this->members()->updateName($id, $fullName);
            $this->audit()->record($actor, 'MEMBER_IDENTITY_EDIT', 'Email or name of member changed: ' . $fullName . ' (' . $m['member_number'] . ')', [
                'entity' => 'member', 'id' => $id, 'reason' => $reason,
                'details' => ['member_id' => $id, 'old' => ['email' => $m['email'], 'full_name' => $m['full_name']], 'new' => ['email' => $email, 'full_name' => $fullName]],
            ]);
        });
    }

    /** Suspend (FR-M08/M09): READY reservations go back to the queue. */
    public function suspend(Actor $actor, int $id, string $reason): void
    {
        $actor->require('member.suspend');
        $this->app->db->tx(function () use ($actor, $id, $reason): void {
            $m = $this->members()->lock($id) ?? throw new NotFoundException();
            if ($m['status'] === 'SUSPENDED') {
                throw new ValidationException(['reason' => t('This member is already suspended.')]);
            }
            $this->members()->setStatus($id, 'SUSPENDED');
            $this->audit()->record($actor, 'MEMBER_SUSPEND', 'Member suspended: ' . $m['full_name'] . ' (' . $m['member_number'] . ')', [
                'entity' => 'member', 'id' => $id, 'reason' => $reason, 'details' => ['member_id' => $id],
            ]);
            $this->app->make(ReservationService::class)->revertForMember($id, $actor);
        });
    }

    public function reactivate(Actor $actor, int $id, string $reason): void
    {
        $actor->require('member.suspend');
        $this->app->db->tx(function () use ($actor, $id, $reason): void {
            $m = $this->members()->lock($id) ?? throw new NotFoundException();
            if ($m['status'] === 'ACTIVE') {
                throw new ValidationException(['reason' => t('This member is already active.')]);
            }
            $this->members()->setStatus($id, 'ACTIVE');
            $this->audit()->record($actor, 'MEMBER_REACTIVATE', 'Member reactivated: ' . $m['full_name'] . ' (' . $m['member_number'] . ')', [
                'entity' => 'member', 'id' => $id, 'reason' => $reason, 'details' => ['member_id' => $id],
            ]);
            $this->app->make(ReservationService::class)->allocateForMember($id, $actor);
        });
    }

    /** New temporary password for the member's account (FR-A16). Returns the plain password, shown once. */
    public function resetPassword(Actor $actor, int $id, string $reason): string
    {
        $actor->require('member.reset_password');
        $plain = Password::temporary();
        $hash = Password::hash($plain);
        $this->app->db->tx(function () use ($actor, $id, $reason, $hash): void {
            $m = $this->members()->lock($id) ?? throw new NotFoundException();
            $this->users()->lockById((int) $m['user_id']);
            $this->users()->setPassword((int) $m['user_id'], $hash, true);
            $this->audit()->record($actor, 'PASSWORD_RESET', 'Temporary password created for member ' . $m['full_name'] . ' (' . $m['member_number'] . ')', [
                'entity' => 'member', 'id' => $id, 'reason' => $reason, 'details' => ['member_id' => $id],
            ]);
        });
        return $plain;
    }

    /** Replace the library card (FR-M12): old card INACTIVE, new ACTIVE, one transaction. @return string the new card number */
    public function replaceCard(Actor $actor, int $id, string $reason): string
    {
        $actor->require('card.replace');
        return $this->app->db->tx(function () use ($actor, $id, $reason): string {
            $m = $this->members()->lock($id) ?? throw new NotFoundException();
            $old = $this->members()->activeCard($id);
            if ($old !== null) {
                $this->members()->deactivateCard((int) $old['id']);
            }
            $new = $this->app->make(NumberService::class)->cardNumber();
            $this->members()->insertCard($id, $new);
            $this->audit()->record($actor, 'CARD_REPLACE', 'Library card replaced: ' . $m['full_name'] . ' (' . $m['member_number'] . ')', [
                'entity' => 'member', 'id' => $id, 'reason' => $reason,
                'details' => ['member_id' => $id, 'old_card' => $old['card_number'] ?? null, 'new_card' => $new],
            ]);
            return $new;
        });
    }
}
