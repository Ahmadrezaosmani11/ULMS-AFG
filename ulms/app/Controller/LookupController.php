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
use Ulms\Service\LookupService;

/** Catalogue lists: authors, publishers, categories, shelves (Lookups board). One page per list; add, rename and remove post here. */
final class LookupController extends Controller
{
    private function service(): LookupService
    {
        return $this->app->make(LookupService::class);
    }

    /** @return array<string,mixed> */
    private function data(string $type, array $extra = []): array
    {
        $c = LookupService::type($type);
        return $extra + [
            'title' => 'Catalogue lists', 'page' => 'books', 'styles' => ['m-books.css'], 'type' => $type, 'cfg' => $c,
            'tabs' => LookupService::TYPES, 'rows' => $this->service()->rows($type), 'edit' => 0, 'err_form' => '',
        ];
    }

    public function index(Request $r): Response
    {
        $type = (string) ($r->params['type'] ?? '');
        $edit = ctype_digit($r->q('edit')) ? (int) $r->q('edit') : 0;
        return $this->view('lookups/index', $this->data($type, ['edit' => $edit]));
    }

    /** @return array<string,string> */
    private function read(Form $f, string $type): array
    {
        $out = [];
        foreach (LookupService::type($type)['fields'] as $name => $max) {
            $min = $name === 'section' ? 0 : 1;
            $out[$name] = $min === 0 ? (string) $f->optional($name, ucfirst($name), $max) : $f->text($name, $name === 'full_name' ? 'Name' : ucfirst($name), 1, $max);
        }
        return $out;
    }

    public function store(Request $r): Response
    {
        $type = (string) ($r->params['type'] ?? '');
        LookupService::type($type);
        $back = '/lookups/' . $type;
        $action = $r->p('action');
        $id = ctype_digit($r->p('id')) ? (int) $r->p('id') : 0;
        $one = (string) LookupService::type($type)['one'];
        if ($action === 'remove') {
            try {
                $this->service()->remove($this->actor, $type, $id);
            } catch (RuleException $e) {
                return $this->failed($back, $e->getMessage());
            }
            return $this->done($back, t('The {one} was removed.', ['one' => t($one)]));
        }
        if (!in_array($action, ['add', 'rename'], true)) {
            throw new NotFoundException();
        }
        $form = $action === 'add' ? 'add' : 'rename:' . $id;
        $data = $this->data($type, ['edit' => $action === 'rename' ? $id : 0, 'err_form' => $form]);
        $f = Form::from($r);
        $values = $this->read($f, $type);
        if (!$f->ok()) {
            return $this->invalid('lookups/index', $data, $f);
        }
        try {
            $action === 'add' ? $this->service()->add($this->actor, $type, $values) : $this->service()->rename($this->actor, $type, $id, $values);
        } catch (ValidationException $e) {
            return $this->invalid('lookups/index', $data, $e);
        }
        return $this->done($back, $action === 'add' ? t('The {one} was added.', ['one' => t($one)]) : t('The name was changed everywhere it is used.'));
    }
}
