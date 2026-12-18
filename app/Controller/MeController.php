<?php

declare(strict_types=1);

namespace Ulms\Controller;

use Ulms\Core\Controller;
use Ulms\Core\NotFoundException;
use Ulms\Core\Request;
use Ulms\Core\Response;
use Ulms\Repository\MemberRepository;
use Ulms\Service\SettingsService;

/** "My account" for a member (MeMobile board). A member sees only their own data, so there is no id in the URL. */
final class MeController extends Controller
{
    public function show(Request $r): Response
    {
        $repo = $this->app->make(MemberRepository::class);
        $m = $repo->findByUser((int) $this->actor->userId) ?? throw new NotFoundException();
        $id = (int) $m['id'];
        return $this->view('me/show', [
            'title' => 'My account', 'page' => 'account', 'styles' => ['m-members.css'], 'm' => $m, 'card' => $repo->activeCard($id),
            'loans' => $repo->openLoans($id), 'reservations' => $repo->activeReservations($id), 'lost' => $repo->waitingLostCases($id),
            'today' => $this->app->clock->today(),
            'max_loans' => $this->app->make(SettingsService::class)->policy()['max_active_loans'],
        ])->noStore();
    }
}
