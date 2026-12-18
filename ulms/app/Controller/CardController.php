<?php

declare(strict_types=1);

namespace Ulms\Controller;

use Ulms\Core\Controller;
use Ulms\Core\NotFoundException;
use Ulms\Core\Request;
use Ulms\Core\Response;
use Ulms\Infrastructure\Barcode;
use Ulms\Repository\MemberRepository;
use Ulms\Service\MemberService;
use Ulms\Service\SensitiveAction;
use Ulms\Service\SettingsService;

/** Library card: printable page (85.6 x 53.98 mm) and replacement (CardPrint board). */
final class CardController extends Controller
{
    public function show(Request $r): Response
    {
        $m = $this->app->make(MemberRepository::class)->find($r->id()) ?? throw new NotFoundException();
        $card = $this->app->make(MemberRepository::class)->activeCard($r->id()) ?? throw new NotFoundException();
        $settings = $this->app->make(SettingsService::class)->all();
        return $this->view('cards/print', [
            'layout' => 'layouts/bare', 'title' => 'Library card', 'styles' => ['m-members.css'], 'body_class' => 'card-page',
            'm' => $m, 'card' => $card, 'library' => (string) $settings['library_name'], 'footer' => (string) $settings['card_footer'],
            'barcode' => Barcode::svg((string) $card['card_number'], 'bc'),
        ])->noStore();
    }

    public function replace(Request $r): Response
    {
        $id = $r->id();
        $this->actor->require('card.replace');
        $repo = $this->app->make(MemberRepository::class);
        return $this->app->make(SensitiveAction::class)->run($r, 'card.replace:' . $id, '/members/' . $id,
            function (?array $stored) use ($id, $repo): array {
                $m = $repo->find($id) ?? throw new NotFoundException();
                $card = $repo->activeCard($id);
                return [
                    'title' => 'Replace the library card?',
                    'lead' => 'Use this when the card is lost, damaged or stolen.',
                    'rows' => [['Member', (string) $m['full_name'] . ' · ' . $m['member_number']], ['Current card', (string) ($card['card_number'] ?? '—')]],
                    'effects' => ['The current card stops working at once. Scanning it is refused.', 'A new card number is created. You can print the new card next.'],
                    'payload' => ['id' => $id], 'confirm_label' => 'Replace card', 'danger' => true, 'page' => 'members',
                ];
            },
            function (array $p, string $reason) use ($id): Response {
                $new = $this->app->make(MemberService::class)->replaceCard($this->actor, $id, $reason);
                return $this->done('/members/' . $id . '/card', t('New card {card} is active. The old card no longer works.', ['card' => $new]));
            });
    }
}
