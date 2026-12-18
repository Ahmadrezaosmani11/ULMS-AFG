<?php

declare(strict_types=1);

namespace Ulms\Controller;

use Ulms\Core\Controller;
use Ulms\Core\NotFoundException;
use Ulms\Core\Request;
use Ulms\Core\Response;
use Ulms\Core\RuleException;
use Ulms\Core\ValidationException;
use Ulms\Repository\LoanRepository;
use Ulms\Service\CirculationService;
use Ulms\Service\MemberLookupService;

/**
 * Check out (three steps: member, books, confirm) and return (Checkout, Return boards).
 * The checkout basket is carried in the form (member_id and copy_ids[]); every step checks the rules again,
 * and the last step checks them once more inside one transaction (FR-L03, FR-L04).
 */
final class CirculationController extends Controller
{
    private const STYLES = ['m-circulation.css'];
    private const SCRIPTS = ['m-circulation.js'];

    private function service(): CirculationService
    {
        return $this->app->make(CirculationService::class);
    }

    private function loans(): LoanRepository
    {
        return $this->app->make(LoanRepository::class);
    }

    // --- check out ---------------------------------------------------------------------------------

    /** @return array<string,mixed> */
    private function base(): array
    {
        return ['title' => 'Check out', 'page' => 'circulation', 'styles' => self::STYLES, 'scripts' => self::SCRIPTS];
    }

    /** Step 1: ask for the member. @return array<string,mixed> */
    private function stepMember(string $input = '', ?string $error = null): array
    {
        return $this->base() + ['step' => 1, 'member_input' => $input, 'error' => $error];
    }

    /**
     * Step 2: the member sheet and the basket.
     * @param array<string,mixed> $member
     * @param array<string,mixed> $card
     * @param list<int> $basket
     * @return array<string,mixed>
     */
    private function stepBooks(array $member, array $card, array $basket, ?string $error = null): array
    {
        $svc = $this->service();
        $checks = $svc->checks($member);
        $blocked = null;
        try {
            $svc->assertMayBorrow($member);
        } catch (RuleException $e) {
            $blocked = $e->getMessage();
        }
        $rows = [];
        foreach ($basket as $id) {
            try {
                $rows[] = $svc->basketRow($id);
            } catch (NotFoundException) {
                // a copy that vanished is simply not shown; the final check refuses it
            }
        }
        $policy = $this->app->make(\Ulms\Service\SettingsService::class)->policy();
        return $this->base() + [
            'step' => 2, 'member' => $member, 'card' => $card, 'checks' => $checks, 'blocked' => $blocked, 'basket' => $rows,
            'due' => $svc->dueDate(), 'loan_days' => $policy['loan_period_days'], 'error' => $error,
        ];
    }

    /** @return list<int> the basket from the form, without repeats */
    private function basketFrom(Request $r): array
    {
        $ids = [];
        foreach ($r->pList('copy_ids') as $x) {
            if (ctype_digit($x) && strlen($x) < 18 && !in_array((int) $x, $ids, true)) {
                $ids[] = (int) $x;
            }
        }
        return array_slice($ids, 0, 50);
    }

    public function checkoutForm(Request $r): Response
    {
        $done = $this->app->session->pull('checkout_result');
        if (is_array($done)) {
            return $this->view('circulation/checkout', $this->base() + ['step' => 3, 'result' => $done]);
        }
        $input = trim($r->q('member'));
        if ($input === '') {
            return $this->view('circulation/checkout', $this->stepMember());
        }
        try {
            $found = $this->app->make(MemberLookupService::class)->find($input);
        } catch (RuleException $e) {
            return $this->view('circulation/checkout', $this->stepMember(mb_substr($input, 0, 100), $e->getMessage()), 422);
        }
        return $this->view('circulation/checkout', $this->stepBooks($found['member'], $found['card'], []));
    }

    public function checkout(Request $r): Response
    {
        $action = $r->p('remove') !== '' ? 'remove' : $r->p('action', 'member');
        if ($action === 'member') {
            $input = mb_substr(trim($r->p('member')), 0, 100);
            try {
                $found = $this->app->make(MemberLookupService::class)->find($input);
            } catch (RuleException $e) {
                return $this->view('circulation/checkout', $this->stepMember($input, $e->getMessage()), 422);
            }
            return $this->view('circulation/checkout', $this->stepBooks($found['member'], $found['card'], []));
        }

        $memberId = ctype_digit($r->p('member_id')) && strlen($r->p('member_id')) < 18 ? (int) $r->p('member_id') : 0;
        $basket = $this->basketFrom($r);
        try {
            $mc = $this->service()->memberAndCard($memberId);
        } catch (RuleException $e) {
            return $this->view('circulation/checkout', $this->stepMember('', $e->getMessage()), 422);
        }
        $member = $mc['member'];
        $card = $mc['card'];

        if ($action === 'remove') {
            $basket = array_values(array_filter($basket, static fn (int $id) => (string) $id !== $r->p('remove')));
            return $this->view('circulation/checkout', $this->stepBooks($member, $card, $basket));
        }

        if ($action === 'add') {
            $code = trim($r->p('scan'));
            if ($code === '') {
                return $this->view('circulation/checkout', $this->stepBooks($member, $card, $basket, t('Scan or type a copy barcode.')), 422);
            }
            try {
                $this->service()->assertMayBorrow($member);
                $row = $this->service()->scan($member, $code, $basket);
            } catch (RuleException $e) {
                return $this->view('circulation/checkout', $this->stepBooks($member, $card, $basket, $e->getMessage()), 422);
            }
            $basket[] = $row['id'];
            return $this->view('circulation/checkout', $this->stepBooks($member, $card, $basket));
        }

        if ($action === 'confirm') {
            try {
                $res = $this->service()->checkout($this->actor, $memberId, $basket);
            } catch (RuleException $e) {
                return $this->view('circulation/checkout', $this->stepBooks($member, $card, $basket, $e->getMessage()), 422);
            } catch (ValidationException $e) {
                return $this->view('circulation/checkout', $this->stepBooks($member, $card, $basket, (string) array_values($e->errors)[0]), 422);
            }
            $rows = [];
            foreach ($basket as $id) {
                $rows[] = $this->service()->basketRow($id);
            }
            $this->app->session->put('checkout_result', ['member_name' => $res['member_name'], 'member_number' => $res['member_number'], 'due' => $res['due'], 'count' => $res['count'], 'books' => $rows]);
            return Response::redirect('/circulation/checkout');
        }

        return $this->view('circulation/checkout', $this->stepMember(), 422);
    }

    // --- return ------------------------------------------------------------------------------------

    /** @param array<string,mixed> $extra @return array<string,mixed> */
    private function returnData(array $extra = []): array
    {
        $today = $this->app->clock->today();
        return $extra + [
            'title' => 'Return', 'page' => 'circulation', 'styles' => self::STYLES, 'scripts' => self::SCRIPTS,
            'result' => null, 'code' => '', 'error' => null, 'today' => $today,
            'returned_today' => $this->loans()->returnedOn($today), 'returned_count' => $this->loans()->returnedCountOn($today),
        ];
    }

    public function returnForm(Request $r): Response
    {
        $result = $this->app->session->pull('return_result');
        return $this->view('circulation/return', $this->returnData([
            'result' => is_array($result) ? $result : null,
            'code' => is_array($result) ? '' : mb_substr(trim($r->q('code')), 0, 40),
        ]));
    }

    public function returnSubmit(Request $r): Response
    {
        $code = mb_substr(trim($r->p('code')), 0, 40);
        if ($code === '') {
            return $this->view('circulation/return', $this->returnData(['error' => t('Scan or type a copy barcode.')]), 422);
        }
        try {
            $result = $this->service()->returnCopy($this->actor, $code);
        } catch (RuleException $e) {
            return $this->view('circulation/return', $this->returnData(['code' => $code, 'error' => $e->getMessage()]), 422);
        }
        $this->app->session->put('return_result', $result);
        return Response::redirect('/circulation/return');
    }

    /** "This copy came back damaged": a worse condition and a note (FR-C07). */
    public function condition(Request $r): Response
    {
        $id = $r->id();
        try {
            $this->service()->recordDamage($this->actor, $id, trim($r->p('condition')), trim($r->p('note')));
        } catch (ValidationException $e) {
            return $this->failed('/circulation/return', (string) array_values($e->errors)[0]);
        } catch (RuleException $e) {
            return $this->failed('/circulation/return', $e->getMessage());
        }
        return $this->done('/circulation/return', t('Condition saved. It is in the copy history and the audit log.'));
    }
}
