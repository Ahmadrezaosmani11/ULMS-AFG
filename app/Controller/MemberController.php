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
use Ulms\Repository\MemberRepository;
use Ulms\Service\MemberService;
use Ulms\Service\SensitiveAction;
use Ulms\Service\SettingsService;
use Ulms\Service\TempPasswordStore;

/** Members: list, register, edit, profile, suspend, reset password (Members, MemberCreate, MemberEdit, MemberProfile boards). */
final class MemberController extends Controller
{
    private const STYLES = ['m-members.css'];

    private function repo(): MemberRepository
    {
        return $this->app->make(MemberRepository::class);
    }

    private function service(): MemberService
    {
        return $this->app->make(MemberService::class);
    }

    /** @return list<string> */
    private function departments(): array
    {
        return array_values((array) require ULMS_ROOT . '/config/departments.php');
    }

    public function index(Request $r): Response
    {
        $status = $r->q('status');
        $type = $r->q('type');
        $f = [
            'q' => trim($r->q('q')),
            'status' => in_array($status, ['active', 'suspended', 'expired'], true) ? $status : '',
            'type' => array_key_exists($type, MemberRepository::TYPES) ? $type : '',
        ];
        $pg = Paginator::fromRequest($r, $this->repo()->count($f));
        return $this->view('members/index', [
            'title' => 'Members', 'page' => 'members', 'styles' => self::STYLES, 'f' => $f, 'pg' => $pg,
            'rows' => $this->repo()->page($f, $pg->perPage, $pg->offset()),
            'max_loans' => $this->app->make(SettingsService::class)->policy()['max_active_loans'],
            'today' => $this->app->clock->today(),
        ]);
    }

    public function createForm(Request $r): Response
    {
        return $this->view('members/create', ['title' => 'Register member', 'page' => 'members', 'styles' => self::STYLES, 'departments' => $this->departments()]);
    }

    /**
     * Reads the member detail fields shared by register and edit.
     * @return array<string,mixed>
     */
    private function readDetails(Form $f): array
    {
        $uid = $f->text('university_id', 'University ID', 3, 30);
        if ($uid !== '' && preg_match('/^[A-Za-z0-9_-]{3,30}$/', $uid) !== 1) {
            $f->error('university_id', t('Use 3 to 30 letters, digits, hyphens or underscores.'));
        }
        $phone = (string) $f->optional('phone', 'Phone', 20);
        if ($phone !== '' && preg_match('/^[+]?[0-9 ]{7,20}$/', $phone) !== 1) {
            $f->error('phone', t('Enter 7 to 20 digits. A leading + and spaces are allowed.'));
        }
        $dept = (string) $f->enum('department', $this->departments());
        $type = (string) $f->enum('member_type', array_keys(MemberRepository::TYPES));
        $valid = (string) $f->date('valid_until');
        return ['university_id' => $uid, 'member_type' => $type, 'department' => $dept, 'phone' => $phone, 'valid_until' => $valid];
    }

    public function store(Request $r): Response
    {
        $data = ['title' => 'Register member', 'page' => 'members', 'styles' => self::STYLES, 'departments' => $this->departments()];
        $f = Form::from($r);
        $d = $this->readDetails($f);
        $d['full_name'] = $f->text('full_name', 'Full name', 1, 100);
        $d['email'] = $f->email('email');
        $account = trim((string) $f->optional('account_full_name', 'Account full name', 100));
        $d['account_name'] = $account !== '' ? $account : $d['full_name'];
        if (!$f->ok()) {
            return $this->invalid('members/create', $data, $f);
        }
        try {
            $res = $this->service()->register($this->actor, $d);
        } catch (ValidationException $e) {
            return $this->invalid('members/create', $data, $e);
        }
        $token = $this->app->make(TempPasswordStore::class)->put($res['password'], [
            'kind' => 'member', 'name' => $d['full_name'], 'number' => $res['member_number'], 'username' => $d['email'],
            'intro' => t('Member registered.'),
            'intro_detail' => t('Library card {card} was created. Give the temporary password to the member in person. It is shown only once.', ['card' => $res['card_number']]),
            'crumb' => t('Members / Register'), 'nav' => 'members',
            'back_url' => '/members/' . $res['id'], 'back_label' => t('Open profile'),
            'next' => [[t('Print library card'), '/members/' . $res['id'] . '/card'], [t('Register another member'), '/members/create']],
        ]);
        return Response::redirect('/temp-password/' . $token);
    }

    public function show(Request $r): Response
    {
        $id = $r->id();
        $m = $this->repo()->find($id) ?? throw new NotFoundException();
        $loans = $this->repo()->openLoans($id);
        $today = $this->app->clock->today();
        $overdue = 0;
        foreach ($loans as $l) {
            if ((string) $l['due_date'] < $today) {
                $overdue++;
            }
        }
        $reservations = $this->repo()->activeReservations($id);
        $lost = $this->repo()->waitingLostCases($id);
        return $this->view('members/show', [
            'title' => (string) $m['full_name'], 'page' => 'members', 'styles' => self::STYLES, 'm' => $m,
            'card' => $this->repo()->activeCard($id), 'loans' => $loans, 'overdue' => $overdue, 'reservations' => $reservations, 'lost' => $lost,
            'history' => $this->repo()->history($id), 'today' => $today,
            'max_loans' => $this->app->make(SettingsService::class)->policy()['max_active_loans'],
        ]);
    }

    public function editForm(Request $r): Response
    {
        $m = $this->repo()->find($r->id()) ?? throw new NotFoundException();
        return $this->view('members/edit', ['title' => 'Edit member', 'page' => 'members', 'styles' => self::STYLES, 'm' => $m, 'departments' => $this->departments()]);
    }

    public function update(Request $r): Response
    {
        $id = $r->id();
        $m = $this->repo()->find($id) ?? throw new NotFoundException();
        $data = ['title' => 'Edit member', 'page' => 'members', 'styles' => self::STYLES, 'm' => $m, 'departments' => $this->departments()];
        $f = Form::from($r);
        $d = $this->readDetails($f);
        if (!$f->ok()) {
            return $this->invalid('members/edit', $data, $f);
        }
        try {
            $this->service()->update($this->actor, $id, $d);
        } catch (ValidationException $e) {
            return $this->invalid('members/edit', $data, $e);
        }
        return $this->done('/members/' . $id, t('Member details saved.'));
    }

    /** Email and name of the sign-in account: validated on the edit page, then confirmed with a reason. */
    public function identity(Request $r): Response
    {
        $id = $r->id();
        $this->actor->require('member.edit_identity');
        $m = $this->repo()->find($id) ?? throw new NotFoundException();
        $read = function () use ($r): array {
            $f = Form::from($r);
            $email = $f->email('email');
            $name = $f->text('full_name', 'Full name', 1, 100);
            $f->throwIfInvalid();
            return ['email' => $email, 'full_name' => $name];
        };
        if ($r->p('_token') === '') {
            try {
                $read();
            } catch (ValidationException $e) {
                return $this->invalid('members/edit', ['title' => 'Edit member', 'page' => 'members', 'styles' => self::STYLES, 'm' => $m, 'departments' => $this->departments()], $e);
            }
        }
        return $this->app->make(SensitiveAction::class)->run($r, 'member.identity:' . $id, '/members/' . $id . '/edit',
            function (?array $stored) use ($r, $m, $read): array {
                $p = $stored ?? $read();
                if ($stored === null && $r->p('reason') !== '') {
                    View::share('old', ['reason' => $r->p('reason')]);
                }
                return [
                    'title' => 'Change email and name?',
                    'lead' => 'Both are saved together. The email is also the username.',
                    'rows' => [['Member', (string) $m['full_name'] . ' · ' . $m['member_number']], ['Email', $m['email'] . ' → ' . $p['email']], ['Name', $m['full_name'] . ' → ' . $p['full_name']]],
                    'effects' => ['The member signs in with the new email from now on.', 'The old and new values are written to the audit log with your reason.'],
                    'payload' => $p, 'confirm_label' => 'Save changes', 'page' => 'members',
                ];
            },
            function (array $p, string $reason) use ($id): Response {
                $this->service()->changeIdentity($this->actor, $id, (string) $p['email'], (string) $p['full_name'], $reason);
                return $this->done('/members/' . $id, t('Email and name saved.'));
            });
    }

    public function suspend(Request $r): Response
    {
        return $this->toggle($r, true);
    }

    public function reactivate(Request $r): Response
    {
        return $this->toggle($r, false);
    }

    private function toggle(Request $r, bool $suspend): Response
    {
        $id = $r->id();
        $this->actor->require('member.suspend');
        return $this->app->make(SensitiveAction::class)->run($r, 'member.status:' . $id . ($suspend ? ':s' : ':a'), '/members/' . $id,
            function (?array $stored) use ($id, $suspend): array {
                $m = $this->repo()->find($id) ?? throw new NotFoundException();
                return [
                    'title' => $suspend ? 'Suspend this member?' : 'Reactivate this member?',
                    'lead' => $suspend ? 'The member cannot borrow, renew or reserve until reactivated. Returning books stays possible.' : 'The member can borrow, renew and reserve again.',
                    'rows' => [['Member', (string) $m['full_name']], ['Member no.', (string) $m['member_number']]],
                    'effects' => $suspend ? ['A book waiting for this member on the hold shelf goes to the next person in the queue.', 'Queued reservations are kept.'] : ['Queued reservations count again. A copy that is free is held for the first person in the queue.'],
                    'payload' => ['id' => $id], 'confirm_label' => $suspend ? 'Suspend member' : 'Reactivate member', 'danger' => $suspend, 'page' => 'members',
                ];
            },
            function (array $p, string $reason) use ($id, $suspend): Response {
                $suspend ? $this->service()->suspend($this->actor, $id, $reason) : $this->service()->reactivate($this->actor, $id, $reason);
                return $this->done('/members/' . $id, t($suspend ? 'Member suspended.' : 'Member reactivated.'));
            });
    }

    public function resetPassword(Request $r): Response
    {
        $id = $r->id();
        $this->actor->require('member.reset_password');
        return $this->app->make(SensitiveAction::class)->run($r, 'member.reset:' . $id, '/members/' . $id,
            function (?array $stored) use ($id): array {
                $m = $this->repo()->find($id) ?? throw new NotFoundException();
                return [
                    'title' => 'Create a new temporary password?',
                    'lead' => 'The old password stops working at once.',
                    'rows' => [['Member', (string) $m['full_name']], ['Username', (string) $m['email']]],
                    'effects' => ['An 8-character password is shown once on the next page.', 'The member must choose their own password at the next sign-in.'],
                    'payload' => ['id' => $id], 'confirm_label' => 'Create password', 'page' => 'members',
                ];
            },
            function (array $p, string $reason) use ($id): Response {
                $plain = $this->service()->resetPassword($this->actor, $id, $reason);
                $m = $this->repo()->find($id) ?? throw new NotFoundException();
                $token = $this->app->make(TempPasswordStore::class)->put($plain, [
                    'kind' => 'member', 'name' => (string) $m['full_name'], 'number' => (string) $m['member_number'], 'username' => (string) $m['email'],
                    'intro' => t('Temporary password created.'),
                    'intro_detail' => t('The old password no longer works. Give this slip to the member in person.'),
                    'crumb' => t('Members / Temporary password'), 'nav' => 'members',
                    'back_url' => '/members/' . $id, 'back_label' => t('Back to profile'),
                    'next' => [[t('All members'), '/members']],
                ]);
                return Response::redirect('/temp-password/' . $token);
            });
    }
}
