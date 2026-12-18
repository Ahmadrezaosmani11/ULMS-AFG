<?php

declare(strict_types=1);

namespace Ulms\Controller;

use Ulms\Core\Controller;
use Ulms\Core\NotFoundException;
use Ulms\Core\Paginator;
use Ulms\Core\Request;
use Ulms\Core\Response;
use Ulms\Core\RuleException;
use Ulms\Core\ValidationException;
use Ulms\Repository\BookRepository;
use Ulms\Repository\LoanRepository;
use Ulms\Service\LostBookService;

/** Lost-book cases: list, detail, register the replacement (LostBooks, LostBookDetail boards). */
final class LostBookController extends Controller
{
    private const STYLES = ['m-circulation.css'];

    private function repo(): LoanRepository
    {
        return $this->app->make(LoanRepository::class);
    }

    public function index(Request $r): Response
    {
        $status = in_array($r->q('status'), ['waiting', 'replaced', 'all'], true) ? $r->q('status') : 'waiting';
        $f = ['status' => $status, 'q' => mb_substr(trim($r->q('q')), 0, 100)];
        $pg = Paginator::fromRequest($r, $this->repo()->caseCount($f));
        return $this->view('lost/index', [
            'title' => 'Lost books', 'page' => 'lost', 'styles' => self::STYLES, 'f' => $f, 'pg' => $pg, 'stats' => $this->repo()->caseStats(),
            'rows' => $this->repo()->casePage($f, $pg->perPage, $pg->offset()), 'today' => $this->app->clock->today(),
        ]);
    }

    /** @return array<string,mixed> */
    private function showData(int $id): array
    {
        $c = $this->repo()->caseDetail($id) ?? throw new NotFoundException();
        $clock = $this->app->clock;
        $activity = [];
        foreach ($this->repo()->caseActivity($id, (int) $c['loan_id']) as $a) {
            $activity[] = ['at' => $clock->kabul((string) $a['occurred_at']), 'text' => (string) $a['summary']];
        }
        $days = $c['status'] === 'WAITING'
            ? max(0, $clock->daysBetween($clock->kabulDate((string) $c['declared_at']), $clock->today()))
            : max(0, $clock->daysBetween($clock->kabulDate((string) $c['declared_at']), $clock->kabulDate((string) $c['replaced_at'])));
        return [
            'title' => 'Lost book ' . $c['case_number'], 'page' => 'lost', 'styles' => self::STYLES, 'c' => $c, 'days' => $days, 'activity' => $activity,
            'shelves' => $this->app->make(BookRepository::class)->allShelves(),
        ];
    }

    public function show(Request $r): Response
    {
        return $this->view('lost/show', $this->showData($r->id()));
    }

    public function replacement(Request $r): Response
    {
        $id = $r->id();
        $data = $this->showData($id);
        $shelf = ctype_digit($r->p('shelf_id')) && strlen($r->p('shelf_id')) < 18 ? (int) $r->p('shelf_id') : 0;
        try {
            $res = $this->app->make(LostBookService::class)->registerReplacement($this->actor, $id, $shelf, trim($r->p('condition')), $r->p('same_book') !== '');
        } catch (ValidationException $e) {
            return $this->invalid('lost/show', $data, $e);
        } catch (RuleException $e) {
            return $this->failed('/lost-books/' . $id, $e->getMessage());
        }
        $msg = t('Replacement registered. Case {no} is closed and the member can borrow again.', ['no' => $res['case_number']]);
        return $this->actor->can('copy.print_label') ? $this->done('/copies/' . $res['copy_id'] . '/print', $msg) : $this->done('/lost-books/' . $id, $msg);
    }
}
