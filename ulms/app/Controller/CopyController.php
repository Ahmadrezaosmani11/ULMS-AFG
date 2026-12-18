<?php

declare(strict_types=1);

namespace Ulms\Controller;

use Ulms\Core\Controller;
use Ulms\Core\Form;
use Ulms\Core\NotFoundException;
use Ulms\Core\Request;
use Ulms\Core\Response;
use Ulms\Core\RuleException;
use Ulms\Core\ValidationException;
use Ulms\Infrastructure\Barcode;
use Ulms\Repository\BookRepository;
use Ulms\Service\CopyService;
use Ulms\Service\SensitiveAction;
use Ulms\Service\SettingsService;

/** Copies: add, detail, edit shelf and condition, withdraw, label print (CopyCreate, CopyDetail, LabelPrint boards). */
final class CopyController extends Controller
{
    private const STYLES = ['m-books.css'];

    private function repo(): BookRepository
    {
        return $this->app->make(BookRepository::class);
    }

    private function service(): CopyService
    {
        return $this->app->make(CopyService::class);
    }

    /** @return array<string,mixed> */
    private function createData(array $book): array
    {
        return ['title' => 'Add copies', 'page' => 'books', 'styles' => self::STYLES, 'book' => $book, 'shelves' => $this->repo()->allShelves(), 'today' => $this->app->clock->today()];
    }

    public function createForm(Request $r): Response
    {
        $book = $this->repo()->find($r->id()) ?? throw new NotFoundException();
        if (!$book['is_active']) {
            return $this->failed('/books/' . $book['id'], t('BOOK_INACTIVE'));
        }
        return $this->view('copies/create', $this->createData($book));
    }

    public function store(Request $r): Response
    {
        $id = $r->id();
        $book = $this->repo()->find($id) ?? throw new NotFoundException();
        $data = $this->createData($book);
        $f = Form::from($r);
        $shelf = $f->enum('shelf_id', array_map(static fn ($s) => (string) $s['id'], $this->repo()->allShelves()));
        $cond = $f->enum('condition', array_keys(BookRepository::CONDITIONS));
        $on = $f->date('acquired_on');
        $qty = $f->int('quantity', 'Number of copies', 1, 50);
        if (!$f->ok()) {
            return $this->invalid('copies/create', $data, $f);
        }
        try {
            $ids = $this->service()->create($this->actor, $id, ['shelf_id' => (int) $shelf, 'condition' => (string) $cond, 'acquired_on' => (string) $on, 'quantity' => (int) $qty]);
        } catch (ValidationException $e) {
            return $this->invalid('copies/create', $data, $e);
        } catch (RuleException $e) {
            return $this->failed('/books/' . $id, $e->getMessage());
        }
        return $this->done('/books/' . $id . '?new=' . implode(',', $ids), t(count($ids) === 1 ? '1 copy added. Its barcode and accession number were generated.' : '{n} copies added. Their barcodes and accession numbers were generated.', ['n' => count($ids)]));
    }

    /** @return array<string,mixed> */
    private function showData(int $id): array
    {
        $c = $this->repo()->findCopy($id) ?? throw new NotFoundException();
        $loans = $this->repo()->copyLoans($id);
        $open = null;
        foreach ($loans as $l) {
            if ($l['status'] === 'OPEN') {
                $open = $l;
            }
        }
        return [
            'title' => 'Copy ' . $c['barcode'], 'page' => 'books', 'styles' => self::STYLES, 'c' => $c, 'loans' => $loans, 'open' => $open,
            'hold' => $c['status'] === 'RESERVED' ? $this->repo()->copyHold($id) : null, 'history' => $this->repo()->copyHistory($id),
            'shelves' => $this->repo()->allShelves(), 'today' => $this->app->clock->today(), 'barcode' => Barcode::svg((string) $c['barcode'], 'bc'),
        ];
    }

    public function show(Request $r): Response
    {
        return $this->view('copies/show', $this->showData($r->id()));
    }

    public function update(Request $r): Response
    {
        $id = $r->id();
        $data = $this->showData($id);
        $f = Form::from($r);
        $shelf = $f->enum('shelf_id', array_map(static fn ($s) => (string) $s['id'], $this->repo()->allShelves()));
        $cond = $f->enum('condition', array_keys(BookRepository::CONDITIONS));
        if (!$f->ok()) {
            return $this->invalid('copies/show', $data, $f);
        }
        try {
            $this->service()->update($this->actor, $id, (int) $shelf, (string) $cond);
        } catch (ValidationException $e) {
            return $this->invalid('copies/show', $data, $e);
        } catch (RuleException $e) {
            return $this->failed('/copies/' . $id, $e->getMessage());
        }
        return $this->done('/copies/' . $id, t('Copy saved.'));
    }

    public function withdraw(Request $r): Response
    {
        $id = $r->id();
        $this->actor->require('copy.manage');
        return $this->app->make(SensitiveAction::class)->run($r, 'copy.withdraw:' . $id, '/copies/' . $id,
            function (?array $stored) use ($id): array {
                $c = $this->repo()->findCopy($id) ?? throw new NotFoundException();
                return [
                    'title' => 'Withdraw this copy?',
                    'lead' => 'The copy is taken out of circulation for good. Its history stays in the system.',
                    'rows' => [['Barcode', (string) $c['barcode']], ['Book', (string) $c['title']], ['Status', t(BookRepository::STATUSES[$c['status']] ?? (string) $c['status'])]],
                    'effects' => ['This cannot be undone. The copy never goes back on the shelf in the system.', 'If the copy is on the hold shelf, the reservation goes back to the queue.'],
                    'payload' => ['id' => $id], 'confirm_label' => 'Withdraw copy', 'danger' => true, 'page' => 'books',
                ];
            },
            function (array $p, string $reason) use ($id): Response {
                $this->service()->withdraw($this->actor, $id, $reason);
                return $this->done('/copies/' . $id, t('Copy withdrawn.'));
            });
    }

    /** One A5 landscape label per copy (FR-P03). The copy in the path is printed alone, or together with ?ids=1,2,3 (up to 50). */
    public function print(Request $r): Response
    {
        $id = $r->id();
        $ids = [];
        foreach (explode(',', $r->q('ids')) as $x) {
            if (ctype_digit($x) && strlen($x) < 18) {
                $ids[] = (int) $x;
            }
        }
        $ids = $ids === [] ? [$id] : array_values(array_unique(array_slice($ids, 0, 50)));
        $copies = $this->repo()->copiesByIds($ids);
        if ($copies === []) {
            throw new NotFoundException();
        }
        $labels = [];
        foreach ($copies as $c) {
            $labels[] = ['c' => $c, 'barcode' => Barcode::svg((string) $c['barcode'], 'bc')];
        }
        return $this->view('copies/print', [
            'layout' => 'layouts/bare', 'title' => 'Copy label', 'styles' => ['m-labels.css'], 'body_class' => 'label-page',
            'labels' => $labels, 'library' => (string) $this->app->make(SettingsService::class)->all()['library_name'], 'back' => '/books/' . $copies[0]['book_id'],
        ]);
    }
}
