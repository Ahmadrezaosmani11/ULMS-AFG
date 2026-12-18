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
use Ulms\Infrastructure\Isbn;
use Ulms\Repository\BookRepository;
use Ulms\Service\BookService;
use Ulms\Service\SensitiveAction;

/** Staff view of titles: list, add, edit, detail, deactivate (Books, BookForm, BookDetail boards). */
final class BookController extends Controller
{
    private const STYLES = ['m-books.css'];
    private const SCRIPTS = ['m-books.js'];
    private const MAX_AUTHORS = 10;

    private function repo(): BookRepository
    {
        return $this->app->make(BookRepository::class);
    }

    private function service(): BookService
    {
        return $this->app->make(BookService::class);
    }

    public function index(Request $r): Response
    {
        $status = $r->q('status');
        $q = trim($r->q('q'));
        $qerr = '';
        if ($q !== '' && mb_strlen($q) < 2) {
            $qerr = t('Type at least 2 characters to search.');
            $q = '';
        }
        $f = [
            'q' => mb_substr($q, 0, 100),
            'category' => ctype_digit($r->q('category')) ? (int) $r->q('category') : 0,
            'status' => in_array($status, ['inactive', 'all'], true) ? $status : 'active',
        ];
        $pg = Paginator::fromRequest($r, $this->repo()->staffCount($f));
        return $this->view('books/index', [
            'title' => 'Books', 'page' => 'books', 'styles' => self::STYLES, 'f' => $f, 'qerr' => $qerr, 'pg' => $pg,
            'rows' => $this->repo()->staffPage($f, $pg->perPage, $pg->offset()), 'categories' => $this->repo()->allCategories(),
        ]);
    }

    /** @return array<string,mixed> template data shared by the add and edit pages */
    private function formData(?array $book, array $selAuthors, array $selCats, string $title): array
    {
        return [
            'title' => $title, 'page' => 'books', 'styles' => self::STYLES, 'scripts' => self::SCRIPTS, 'book' => $book,
            'authors' => $this->repo()->allAuthors(), 'publishers' => $this->repo()->allPublishers(), 'categories' => $this->repo()->allCategories(),
            'sel_authors' => $selAuthors, 'sel_cats' => $selCats, 'max_year' => (int) substr($this->app->clock->today(), 0, 4) + 1, 'max_authors' => self::MAX_AUTHORS,
        ];
    }

    public function createForm(Request $r): Response
    {
        return $this->view('books/form', $this->formData(null, [], [], 'Add book'));
    }

    /** @return list<int> */
    private function ids(Form $f, string $name): array
    {
        $out = [];
        foreach ($f->list($name) as $v) {
            if (ctype_digit($v) && strlen($v) < 18) {
                $out[] = (int) $v;
            }
        }
        return $out;
    }

    /**
     * Reads and checks the title form (shape only; the service checks the database).
     * @return array<string,mixed>
     */
    private function read(Form $f): array
    {
        $title = $f->text('title', 'Title', 1, 300);
        $pub = $f->enum('publisher_id', array_map(static fn ($p) => (string) $p['id'], $this->repo()->allPublishers()), false);
        $edition = trim((string) $f->optional('edition', 'Edition', 50));
        $lang = mb_strtolower($f->text('language', 'Language code', 2, 10));
        if ($lang !== '' && preg_match('/^[a-z]{2,10}$/', $lang) !== 1) {
            $f->error('language', t('Use 2 to 10 lower-case letters, for example en, fa or ps.'));
        }
        $year = $f->int('publication_year', 'Publication year', 1000, (int) substr($this->app->clock->today(), 0, 4) + 1);
        $isbn = trim((string) $f->optional('isbn', 'ISBN', 40));
        $parsed = ['isbn_10' => null, 'isbn_13' => null];
        if ($isbn !== '') {
            $p = Isbn::parse($isbn);
            if ($p === null) {
                $f->error('isbn', t('Enter a valid ISBN-10 or ISBN-13. Check the digits.'));
            } else {
                $parsed = $p;
            }
        }
        $raw = $f->list('author_ids');
        $authors = $this->ids($f, 'author_ids');
        if (count($authors) !== count($raw) || count($authors) === 0) {
            $f->error('author_ids', count($raw) === 0 ? t('Choose at least one author.') : t('Choose authors from the list.'));
        } elseif (count($authors) > self::MAX_AUTHORS) {
            $f->error('author_ids', t('Choose at most 10 authors.'));
        } elseif (count(array_unique($authors)) !== count($authors)) {
            $f->error('author_ids', t('Choose each author only once.'));
        }
        $cats = array_values(array_unique($this->ids($f, 'category_ids')));
        if (count($cats) > 10) {
            $f->error('category_ids', t('Choose at most 10 categories.'));
        }
        return [
            'title' => $title, 'publisher_id' => $pub === null ? null : (int) $pub, 'edition' => $edition === '' ? null : $edition, 'language' => $lang,
            'publication_year' => (int) $year, 'isbn_10' => $parsed['isbn_10'], 'isbn_13' => $parsed['isbn_13'], 'author_ids' => $authors, 'category_ids' => $cats,
        ];
    }

    public function store(Request $r): Response
    {
        $f = Form::from($r);
        $d = $this->read($f);
        $data = $this->formData(null, $d['author_ids'], $d['category_ids'], 'Add book');
        if (!$f->ok()) {
            return $this->invalid('books/form', $data, $f);
        }
        try {
            $id = $this->service()->create($this->actor, $d);
        } catch (ValidationException $e) {
            return $this->invalid('books/form', $data, $e);
        }
        return $this->done('/books/' . $id, t('Book saved. Add its copies next.'));
    }

    public function show(Request $r): Response
    {
        $id = $r->id();
        $book = $this->repo()->find($id) ?? throw new NotFoundException();
        $copies = $this->repo()->copiesOf($id);
        $new = [];
        foreach (explode(',', $r->q('new')) as $x) {
            if (ctype_digit($x) && strlen($x) < 18) {
                $new[] = (int) $x;
            }
        }
        $mine = array_column($copies, 'id');
        $new = array_values(array_filter(array_slice($new, 0, 50), static fn (int $x) => in_array($x, array_map('intval', $mine), true)));
        $print = array_values(array_map(static fn ($c) => (int) $c['id'], array_filter($copies, static fn ($c) => !in_array($c['status'], ['LOST', 'DISCARDED'], true))));
        return $this->view('books/show', [
            'title' => (string) $book['title'], 'page' => 'books', 'styles' => self::STYLES, 'book' => $book,
            'authors' => $this->repo()->authorsOf($id), 'cats' => $this->repo()->categoriesOf($id), 'copies' => $copies,
            'counts' => $this->repo()->counts($id), 'new' => $new, 'print_ids' => $print,
        ]);
    }

    public function editForm(Request $r): Response
    {
        $id = $r->id();
        $book = $this->repo()->find($id) ?? throw new NotFoundException();
        return $this->view('books/form', $this->formData(
            $book,
            array_map(static fn ($a) => (int) $a['id'], $this->repo()->authorsOf($id)),
            array_map(static fn ($c) => (int) $c['id'], $this->repo()->categoriesOf($id)),
            'Edit book'
        ));
    }

    public function update(Request $r): Response
    {
        $id = $r->id();
        $book = $this->repo()->find($id) ?? throw new NotFoundException();
        $f = Form::from($r);
        $d = $this->read($f);
        $data = $this->formData($book, $d['author_ids'], $d['category_ids'], 'Edit book');
        if (!$f->ok()) {
            return $this->invalid('books/form', $data, $f);
        }
        try {
            $this->service()->update($this->actor, $id, $d);
        } catch (ValidationException $e) {
            return $this->invalid('books/form', $data, $e);
        }
        return $this->done('/books/' . $id, t('Book saved.'));
    }

    public function deactivate(Request $r): Response
    {
        return $this->toggle($r, false);
    }

    public function reactivate(Request $r): Response
    {
        return $this->toggle($r, true);
    }

    private function toggle(Request $r, bool $active): Response
    {
        $id = $r->id();
        $this->actor->require('book.manage');
        return $this->app->make(SensitiveAction::class)->run($r, 'book.active:' . $id . ($active ? ':a' : ':d'), '/books/' . $id,
            function (?array $stored) use ($id, $active): array {
                $b = $this->repo()->find($id) ?? throw new NotFoundException();
                return [
                    'title' => $active ? 'Reactivate this book?' : 'Deactivate this book?',
                    'lead' => $active ? 'The book appears in the public catalogue again and can get new copies and reservations.' : 'The book disappears from the public catalogue and cannot get new copies or reservations. Nothing is deleted.',
                    'rows' => [['Book', (string) $b['title']], ['Copies in circulation', (string) $this->repo()->counts($id)['circulating']]],
                    'effects' => $active ? ['You can deactivate it again later.'] : ['This works only when no copy is checked out or on the hold shelf and nobody is waiting for it.', 'You can reactivate it at any time.'],
                    'payload' => ['id' => $id], 'confirm_label' => $active ? 'Reactivate book' : 'Deactivate book', 'danger' => !$active, 'page' => 'books',
                ];
            },
            function (array $p, string $reason) use ($id, $active): Response {
                $this->service()->setActive($this->actor, $id, $active, $reason);
                return $this->done('/books/' . $id, t($active ? 'Book reactivated.' : 'Book deactivated.'));
            });
    }
}
