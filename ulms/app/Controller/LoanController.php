<?php

declare(strict_types=1);

namespace Ulms\Controller;

use Ulms\Core\Controller;
use Ulms\Core\NotFoundException;
use Ulms\Core\Paginator;
use Ulms\Core\Request;
use Ulms\Core\Response;
use Ulms\Core\RuleException;
use Ulms\Repository\LoanRepository;
use Ulms\Service\CirculationService;
use Ulms\Service\LostBookService;
use Ulms\Service\SensitiveAction;

/** Loans list, renew and declare lost (Loans board, ConfirmModal). */
final class LoanController extends Controller
{
    private const STYLES = ['m-circulation.css'];

    private function repo(): LoanRepository
    {
        return $this->app->make(LoanRepository::class);
    }

    public function index(Request $r): Response
    {
        $tab = in_array($r->q('tab'), ['open', 'overdue', 'returned', 'lost'], true) ? $r->q('tab') : 'open';
        $due = trim($r->q('due_to'));
        $dueErr = '';
        if ($due !== '' && !$this->validDate($due)) {
            $dueErr = t('Enter a date as YYYY-MM-DD.');
            $due = '';
        }
        $f = ['tab' => $tab, 'q' => mb_substr(trim($r->q('q')), 0, 100), 'member' => mb_substr(trim($r->q('member')), 0, 30), 'due_to' => $due];
        $pg = Paginator::fromRequest($r, $this->repo()->count($f));
        return $this->view('loans/index', [
            'title' => 'Loans', 'page' => 'circulation', 'styles' => self::STYLES, 'f' => $f, 'pg' => $pg, 'due_err' => $dueErr,
            'rows' => $this->repo()->page($f, $pg->perPage, $pg->offset()), 'tabs' => $this->repo()->tabCounts(), 'today' => $this->app->clock->today(),
        ]);
    }

    private function validDate(string $v): bool
    {
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $v);
        return $d !== false && $d->format('Y-m-d') === $v;
    }

    /** Where to go back to after a row action: only the loans list or a member page of this site. */
    private function back(Request $r): string
    {
        $ref = (string) $r->header('referer');
        $path = (string) (parse_url($ref, PHP_URL_PATH) ?? '');
        $query = (string) (parse_url($ref, PHP_URL_QUERY) ?? '');
        if ($path === '/loans' || preg_match('#^/members/\d+$#', $path) === 1) {
            return $path . ($query !== '' ? '?' . $query : '');
        }
        return '/loans';
    }

    public function renew(Request $r): Response
    {
        $id = $r->id();
        $back = $this->back($r);
        try {
            $res = $this->app->make(CirculationService::class)->renew($this->actor, $id);
        } catch (RuleException $e) {
            return $this->failed($back, $e->getMessage());
        }
        return $this->done($back, t('Renewed. The new due date is {date}.', ['date' => $res['new']]));
    }

    public function declareLost(Request $r): Response
    {
        $id = $r->id();
        $this->actor->require('loan.declare_lost');
        return $this->app->make(SensitiveAction::class)->run($r, 'loan.lost:' . $id, '/loans',
            function (?array $stored) use ($id): array {
                $l = $this->repo()->detail($id) ?? throw new NotFoundException();
                if ($l['status'] !== 'OPEN') {
                    throw new RuleException('LOAN_NOT_OPEN');
                }
                return [
                    'title' => 'Declare this book lost?',
                    'lead' => 'The loan is closed as lost and the copy leaves circulation for good.',
                    'rows' => [['Member', (string) $l['full_name'] . ' · ' . $l['member_number']], ['Book', (string) $l['title']], ['Copy', (string) $l['barcode']], ['Due', (string) $l['due_date']]],
                    'effects' => [
                        'A replacement case is opened. The member buys the same book and hands it in. The library takes no money.',
                        'Until the case is closed the member cannot borrow or renew.',
                        'The reason is written to the audit log.',
                    ],
                    'payload' => ['id' => $id], 'confirm_label' => 'Declare lost', 'danger' => true, 'page' => 'circulation',
                ];
            },
            function (array $p, string $reason) use ($id): Response {
                $res = $this->app->make(LostBookService::class)->declareLost($this->actor, $id, $reason);
                return $this->done($this->actor->can('lost.view') ? '/lost-books/' . $res['case_id'] : '/loans', t('Declared lost. Case {no} is open.', ['no' => $res['case_number']]));
            });
    }
}
