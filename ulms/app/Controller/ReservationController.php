<?php

declare(strict_types=1);

namespace Ulms\Controller;

use Ulms\Core\Controller;
use Ulms\Core\NotFoundException;
use Ulms\Core\Paginator;
use Ulms\Core\Request;
use Ulms\Core\Response;
use Ulms\Core\RuleException;
use Ulms\Repository\MemberRepository;
use Ulms\Repository\ReservationRepository;
use Ulms\Service\MemberLookupService;
use Ulms\Service\ReservationService;
use Ulms\Service\SensitiveAction;
use Ulms\Service\SettingsService;

/** Reservations: list, staff reserve for a member, cancel, and the member's own Reserve button (Reservations, ReservationCreate boards). */
final class ReservationController extends Controller
{
    private const STYLES = ['m-reservations.css'];
    private const SCRIPTS = ['m-reservations.js'];

    private function repo(): ReservationRepository
    {
        return $this->app->make(ReservationRepository::class);
    }

    private function service(): ReservationService
    {
        return $this->app->make(ReservationService::class);
    }

    public function index(Request $r): Response
    {
        $tab = in_array($r->q('tab'), ReservationRepository::TABS, true) ? $r->q('tab') : 'active';
        $pg = Paginator::fromRequest($r, $this->repo()->count($tab));
        return $this->view('reservations/index', [
            'title' => 'Reservations', 'page' => 'reservations', 'styles' => self::STYLES, 'tab' => $tab, 'pg' => $pg,
            'rows' => $this->repo()->page($tab, $pg->perPage, $pg->offset()), 'active' => $this->repo()->count('active'),
            'today' => $this->app->clock->today(), 'tomorrow' => $this->app->clock->addDays($this->app->clock->today(), 1),
            'hold_days' => $this->app->make(SettingsService::class)->policy()['hold_shelf_days'],
        ]);
    }

    // --- staff: reserve for a member (three steps) -------------------------------------------------

    /** @return array<string,mixed> */
    private function createBase(): array
    {
        return ['title' => 'New reservation', 'page' => 'reservations', 'styles' => self::STYLES, 'scripts' => self::SCRIPTS, 'error' => null, 'member' => null, 'card' => null, 'books' => [], 'q' => '', 'code' => '', 'book_id' => 0, 'step' => 1];
    }

    /**
     * Step 2 data: the member and the titles that can be picked.
     * @param array<string,mixed> $found
     * @return array<string,mixed>
     */
    private function stepBook(array $found, string $code, string $q, int $bookId = 0, ?string $error = null): array
    {
        $member = $found['member'];
        $books = [];
        foreach ($this->repo()->pickable($q, (int) $member['id']) as $b) {
            $reason = null;
            if (!$b['is_active']) {
                $reason = 'RESERVATION_NOT_ALLOWED.TITLE_INACTIVE';
            } elseif ((int) $b['circulating'] === 0) {
                $reason = 'RESERVATION_NOT_ALLOWED.NO_CIRCULATING_COPY';
            } elseif ((int) $b['available'] > 0) {
                $reason = 'RESERVATION_NOT_ALLOWED.COPY_AVAILABLE';
            } elseif ($b['has_loan']) {
                $reason = 'DUPLICATE_TITLE_LOAN';
            } elseif ($b['has_res']) {
                $reason = 'DUPLICATE_ACTIVE_RESERVATION';
            }
            $b['authors_list'] = $b['authors'] === null ? [] : explode('|', (string) $b['authors']);
            $b['reason'] = $reason;
            $books[] = $b;
        }
        return array_merge($this->createBase(), [
            'step' => 2, 'member' => $member, 'card' => $found['card'], 'code' => $code, 'q' => $q, 'books' => $books, 'book_id' => $bookId, 'error' => $error,
            'eligible' => $this->service()->memberEligible($member),
        ]);
    }

    public function createForm(Request $r): Response
    {
        $code = mb_substr(trim($r->q('member_code')), 0, 100);
        if ($code === '') {
            return $this->view('reservations/create', $this->createBase());
        }
        try {
            $found = $this->app->make(MemberLookupService::class)->find($code);
        } catch (RuleException $e) {
            return $this->view('reservations/create', array_merge($this->createBase(), ['code' => $code, 'error' => $e->getMessage()]), 422);
        }
        return $this->view('reservations/create', $this->stepBook($found, $code, mb_substr(trim($r->q('q')), 0, 100)));
    }

    public function create(Request $r): Response
    {
        $code = mb_substr(trim($r->p('member_code')), 0, 100);
        try {
            $found = $this->app->make(MemberLookupService::class)->find($code);
        } catch (RuleException $e) {
            return $this->view('reservations/create', array_merge($this->createBase(), ['code' => $code, 'error' => $e->getMessage()]), 422);
        }
        $bookId = ctype_digit($r->p('book_id')) && strlen($r->p('book_id')) < 18 ? (int) $r->p('book_id') : 0;
        $q = mb_substr(trim($r->p('q')), 0, 100);
        if ($bookId === 0) {
            return $this->view('reservations/create', $this->stepBook($found, $code, $q, 0, t('Choose a title to reserve.')), 422);
        }
        try {
            $id = $this->service()->create($this->actor, (int) $found['member']['id'], $bookId, true);
        } catch (RuleException $e) {
            return $this->view('reservations/create', $this->stepBook($found, $code, $q, $bookId, $e->getMessage()), 422);
        }
        $n = $this->service()->queuePosition($id);
        return $this->done('/reservations', t('Reserved for {name}. Queue number {n}.', ['name' => (string) $found['member']['full_name'], 'n' => $n]));
    }

    // --- the member's own button -------------------------------------------------------------------

    public function reserveOwn(Request $r): Response
    {
        $bookId = $r->id();
        $back = '/catalog/' . $bookId;
        $member = $this->app->make(MemberRepository::class)->findByUser((int) $this->actor->userId);
        if ($member === null) {
            throw new NotFoundException();
        }
        try {
            $id = $this->service()->create($this->actor, (int) $member['id'], $bookId, false);
        } catch (RuleException $e) {
            return $this->failed($back, $e->getMessage());
        }
        return $this->done($back, t('Reserved. You are number {n} in the queue.', ['n' => $this->service()->queuePosition($id)]));
    }

    // --- cancel ------------------------------------------------------------------------------------

    public function cancel(Request $r): Response
    {
        $id = $r->id();
        $this->actor->require('reservation.cancel');
        return $this->app->make(SensitiveAction::class)->run($r, 'reservation.cancel:' . $id, '/reservations',
            function (?array $stored) use ($id): array {
                $res = $this->repo()->detail($id) ?? throw new NotFoundException();
                if (!in_array($res['status'], ['QUEUED', 'READY'], true)) {
                    throw new RuleException('RESERVATION_NOT_ACTIVE');
                }
                return [
                    'title' => 'Cancel this reservation?',
                    'lead' => 'The member loses their place in the queue for this book.',
                    'rows' => [['Member', (string) $res['full_name'] . ' · ' . $res['member_number']], ['Book', (string) $res['title']], ['Status', t($res['status'] === 'READY' ? 'Ready for pickup' : 'Queued')]],
                    'effects' => ['The member cannot undo this. They would have to reserve the book again and join the end of the queue.', 'If a copy is on the hold shelf for this reservation, it goes to the next member in the queue.', 'The reason is written to the audit log.'],
                    'payload' => ['id' => $id], 'confirm_label' => 'Cancel reservation', 'danger' => true, 'page' => 'reservations',
                ];
            },
            function (array $p, string $reason) use ($id): Response {
                $this->service()->cancel($this->actor, $id, $reason);
                return $this->done('/reservations', t('Reservation cancelled.'));
            });
    }
}
