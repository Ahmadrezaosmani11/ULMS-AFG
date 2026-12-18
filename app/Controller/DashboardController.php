<?php

declare(strict_types=1);

namespace Ulms\Controller;

use Ulms\Core\Controller;
use Ulms\Core\Request;
use Ulms\Core\Response;
use Ulms\Service\DashboardService;

/** Staff dashboard (Dashboard board): today's numbers, overdue loans, hold shelf, recent activity. */
final class DashboardController extends Controller
{
    public function index(Request $r): Response
    {
        $svc = $this->app->make(DashboardService::class);
        $today = $this->app->clock->today();
        return $this->view('dashboard/index', [
            'title' => 'Dashboard', 'page' => 'dashboard', 'styles' => ['m-reservations.css'], 'today' => $today,
            'weekday' => (new \DateTimeImmutable($today))->format('l'), 'tomorrow' => $this->app->clock->addDays($today, 1),
            'tiles' => $svc->tiles(), 'overdue' => $svc->overdue(), 'hold' => $svc->holdShelf(), 'recent' => $svc->recent(),
        ]);
    }
}
