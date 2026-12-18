<?php

declare(strict_types=1);

namespace Ulms\Core;

use Ulms\Domain\Actor;

/** Header navigation per role, exactly as the design boards show it. Hiding a link never replaces the server check (SRS 3.2). */
final class Nav
{
    /** @return list<array{key:string,label:string,href:string}> */
    public static function items(Actor $a): array
    {
        if (!$a->isUser()) {
            return [];
        }
        $n = [];
        if ($a->can('dashboard.view')) {
            $n[] = ['dashboard', 'Dashboard', '/dashboard'];
            if ($a->can('member.view')) {
                $n[] = ['members', 'Members', '/members'];
            }
            if ($a->can('catalog.staff_view')) {
                $n[] = ['books', 'Books', '/books'];
            }
            if ($a->can('circulation.checkout')) {
                $n[] = ['circulation', 'Circulation', '/circulation/checkout'];
            } elseif ($a->can('circulation.return')) {
                $n[] = ['circulation', 'Circulation', '/circulation/return'];
            }
            if ($a->can('reservation.view')) {
                $n[] = ['reservations', 'Reservations', '/reservations'];
            }
            if ($a->can('lost.view')) {
                $n[] = ['lost', 'Lost books', '/lost-books'];
            }
            if ($a->can('report.view')) {
                $n[] = ['reports', 'Reports', '/reports'];
            }
            if ($a->can('user.manage')) {
                $n[] = ['users', 'Users', '/users'];
            }
            if ($a->can('audit.view')) {
                $n[] = ['audit', 'Audit', '/audit'];
            }
            if ($a->can('settings.system')) {
                $n[] = ['settings', 'Settings', '/settings/system'];
            } elseif ($a->can('policy.view')) {
                $n[] = ['settings', 'Settings', '/settings/policy'];
            }
        } else {
            $n[] = ['catalog', 'Catalogue', '/catalog'];
            if ($a->can('account.view_own')) {
                $n[] = ['account', 'My account', '/me'];
            }
            $n[] = ['password', 'Change password', '/password/change'];
        }
        return array_map(static fn (array $x): array => ['key' => $x[0], 'label' => $x[1], 'href' => $x[2]], $n);
    }
}
