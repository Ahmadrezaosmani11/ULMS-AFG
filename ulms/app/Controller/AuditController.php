<?php

declare(strict_types=1);

namespace Ulms\Controller;

use Ulms\Core\Controller;
use Ulms\Core\Paginator;
use Ulms\Core\Request;
use Ulms\Core\Response;
use Ulms\Repository\AuditQuery;

/** The audit log (Audit board): search, area, dates; newest first. Nothing on this page can change an entry. */
final class AuditController extends Controller
{
    public function index(Request $r): Response
    {
        $q = $this->app->make(AuditQuery::class);
        $in = [];
        foreach (['q', 'area', 'from', 'to'] as $k) {
            $in[$k] = $r->q($k);
        }
        $f = $q->filters($in);
        $total = $f['error'] === null ? $q->count($f) : 0;
        $pg = Paginator::fromRequest($r, $total);
        return $this->view('audit/index', [
            'title' => 'Audit log', 'page' => 'audit', 'styles' => ['m-reports.css'], 'f' => $f, 'areas' => AuditQuery::AREAS,
            'pg' => $pg, 'rows' => $f['error'] === null ? $q->page($f, $pg->perPage, $pg->offset()) : [],
        ], $f['error'] !== null ? 422 : 200);
    }
}
