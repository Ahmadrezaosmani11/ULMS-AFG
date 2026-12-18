<?php

declare(strict_types=1);

namespace Ulms\Controller;

use Ulms\Core\Controller;
use Ulms\Core\Csv;
use Ulms\Core\NotFoundException;
use Ulms\Core\Request;
use Ulms\Core\Response;
use Ulms\Repository\MemberRepository;
use Ulms\Service\AuditService;
use Ulms\Service\ReportService;

/** Reports: the list of four, each one on screen and in print, and the CSV download (Reports, ReportOverdue boards). */
final class ReportController extends Controller
{
    private const STYLES = ['m-reports.css'];

    private function service(): ReportService
    {
        return $this->app->make(ReportService::class);
    }

    public function index(Request $r): Response
    {
        return $this->view('reports/index', ['title' => 'Reports', 'page' => 'reports', 'styles' => self::STYLES, 'figures' => $this->service()->figures()]);
    }

    /** @return array<string,string> the filters of the query string, as text only */
    private function input(Request $r): array
    {
        $in = [];
        foreach (['member_type', 'department', 'year', 'from', 'to', 'limit', 'status'] as $k) {
            $in[$k] = mb_substr(trim($r->q($k)), 0, 100);
        }
        return $in;
    }

    private function name(Request $r): string
    {
        $name = (string) ($r->params['name'] ?? '');
        if (!isset(ReportService::NAMES[$name])) {
            throw new NotFoundException();
        }
        return $name;
    }

    public function show(Request $r): Response
    {
        $name = $this->name($r);
        $svc = $this->service();
        $result = $svc->run($name, $this->input($r));
        $csvQuery = array_filter($result['filters'], static fn (string $v): bool => $v !== '');
        return $this->view('reports/show', [
            'title' => ReportService::NAMES[$name], 'page' => 'reports', 'styles' => self::STYLES, 'name' => $name, 'report' => $result,
            'names' => ReportService::NAMES, 'departments' => $svc->departments(), 'types' => MemberRepository::TYPES, 'years' => $svc->years(),
            'csv_url' => url('/reports/' . $name . '.csv', $csvQuery),
            'generated' => $this->app->clock->kabul($this->app->clock->now()) , 'by' => $this->actor->fullName,
        ], $result['error'] !== null ? 422 : 200);
    }

    public function csv(Request $r): Response
    {
        $name = $this->name($r);
        $svc = $this->service();
        $result = $svc->run($name, $this->input($r));
        if ($result['error'] !== null) {
            return $this->failed('/reports/' . $name, $result['error']);
        }
        [$head, $rows] = $svc->csv($result);
        $this->app->make(AuditService::class)->record($this->actor, 'REPORT_EXPORT', 'Exported the ' . strtolower(ReportService::NAMES[$name]) . ' report as CSV', [
            'entity' => 'report', 'details' => ['report' => $name, 'filters' => $result['filters'], 'rows' => count($rows)],
        ]);
        $file = 'report-' . $name . '-' . $svc->stampForFile() . '.csv';
        $res = Response::stream(static function () use ($head, $rows): void {
            echo Csv::BOM, Csv::line($head);
            foreach ($rows as $row) {
                echo Csv::line($row);
            }
        }, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="' . $file . '"']);
        return $res->noStore();
    }
}
