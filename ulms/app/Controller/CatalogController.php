<?php

declare(strict_types=1);

namespace Ulms\Controller;

use Ulms\Core\Controller;
use Ulms\Core\NotFoundException;
use Ulms\Core\Paginator;
use Ulms\Core\Request;
use Ulms\Core\Response;
use Ulms\Repository\BookRepository;
use Ulms\Repository\MemberRepository;
use Ulms\Service\ReservationService;

/**
 * Public catalogue (CatalogGuest, CatalogDetail boards). Open to everyone, so it shows titles, authors, year, language,
 * categories, availability counts and shelf codes only: never barcodes, accession numbers, loans or members (BR-18).
 */
final class CatalogController extends Controller
{
    private const STYLES = ['m-books.css'];

    private function repo(): BookRepository
    {
        return $this->app->make(BookRepository::class);
    }

    public function index(Request $r): Response
    {
        $f = [
            'q' => mb_substr(trim($r->q('q')), 0, 100),
            'category' => ctype_digit($r->q('category')) ? (int) $r->q('category') : 0,
            'avail' => $r->q('available') === '1',
        ];
        $pg = Paginator::fromRequest($r, $this->repo()->catalogCount($f));
        return $this->view('catalog/index', [
            'title' => 'Find a book', 'page' => 'catalog', 'styles' => self::STYLES, 'f' => $f, 'pg' => $pg,
            'actor_is_user' => $this->actor->isUser(), 'rows' => $this->repo()->catalogPage($f, $pg->perPage, $pg->offset()), 'categories' => $this->repo()->allCategories(),
        ]);
    }

    /**
     * What the Reserve box shows for this visitor (FR-C14): sign in, a button, or the reason there is no button.
     * @param array{circulating:int,available:int,queued:int,ready:int} $counts
     * @return array{state:string,info:array<string,mixed>}
     */
    private function reserveState(int $bookId, array $counts): array
    {
        if (!$this->actor->isUser()) {
            return ['state' => 'guest', 'info' => []];
        }
        if (!$this->actor->can('reservation.create_own')) {
            return ['state' => 'staff', 'info' => []];
        }
        $member = $this->app->make(MemberRepository::class)->findByUser((int) $this->actor->userId);
        if ($member === null) {
            return ['state' => 'staff', 'info' => []];
        }
        $db = $this->app->db;
        $res = $db->one("SELECT id, status, hold_until FROM reservations WHERE member_id = :m AND book_id = :b AND status IN ('QUEUED','READY')", ['m' => $member['id'], 'b' => $bookId]);
        if ($res !== null) {
            return ['state' => 'reserved', 'info' => ['ready' => $res['status'] === 'READY', 'hold_until' => $res['hold_until'], 'position' => $res['status'] === 'QUEUED' ? $this->app->make(ReservationService::class)->queuePosition((int) $res['id']) : 0]];
        }
        if ($db->scalar("SELECT 1 FROM loans WHERE member_id = :m AND book_id = :b AND status = 'OPEN'", ['m' => $member['id'], 'b' => $bookId]) !== null) {
            return ['state' => 'has_loan', 'info' => []];
        }
        if (!$this->app->make(ReservationService::class)->memberEligible($member)) {
            return ['state' => 'inactive', 'info' => []];
        }
        if ($counts['circulating'] === 0) {
            return ['state' => 'no_copy', 'info' => []];
        }
        return ['state' => $counts['available'] > 0 ? 'available' : 'can', 'info' => []];
    }

    public function show(Request $r): Response
    {
        $id = $r->id();
        $book = $this->repo()->find($id);
        if ($book === null || !$book['is_active']) {
            throw new NotFoundException();
        }
        $counts = $this->repo()->counts($id);
        $copies = array_values(array_filter($this->repo()->copiesOf($id), static fn ($c) => !in_array($c['status'], ['LOST', 'DISCARDED'], true)));
        return $this->view('catalog/show', [
            'title' => (string) $book['title'], 'page' => 'catalog', 'styles' => self::STYLES, 'book' => $book,
            'authors' => $this->repo()->authorsOf($id), 'cats' => $this->repo()->categoriesOf($id), 'counts' => $counts, 'copies' => $copies,
            'reserve' => $this->reserveState($id, $counts),
        ]);
    }
}
