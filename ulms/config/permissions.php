<?php

declare(strict_types=1);

/**
 * Role → permission codes. This file is the exact copy of the matrix in SRS section 3.1.
 * Guests (no role) only get catalog.search, which Actor::anonymous() grants.
 * A user with several roles gets the union of their roles' permissions.
 */
return [
    'ADM' => [
        'catalog.search', 'password.change_own', 'dashboard.view', 'circulation.return', 'loan.view',
        'reservation.view', 'member.view', 'member.create', 'member.edit', 'member.edit_identity',
        'member.reset_password', 'catalog.staff_view', 'report.view', 'audit.view', 'policy.view',
        'user.manage', 'role.assign', 'user.edit_identity', 'user.reset_password', 'settings.system',
    ],
    'MGR' => [
        'catalog.search', 'password.change_own', 'dashboard.view', 'circulation.checkout', 'circulation.return',
        'circulation.renew', 'loan.view', 'loan.declare_lost', 'reservation.view', 'reservation.create_any',
        'reservation.cancel', 'member.view', 'member.create', 'member.edit', 'member.edit_identity',
        'member.suspend', 'member.reset_password', 'card.print', 'card.replace', 'catalog.staff_view',
        'book.manage', 'copy.manage', 'copy.print_label', 'lookup.manage', 'lost.view',
        'lost.register_replacement', 'report.view', 'audit.view', 'policy.view', 'policy.update',
    ],
    'LIB' => [
        'catalog.search', 'password.change_own', 'dashboard.view', 'circulation.checkout', 'circulation.return',
        'circulation.renew', 'loan.view', 'reservation.view', 'reservation.create_any', 'reservation.cancel',
        'member.view', 'member.edit', 'card.print', 'card.replace', 'catalog.staff_view', 'book.manage',
        'copy.manage', 'copy.print_label', 'lookup.manage', 'lost.view', 'lost.register_replacement',
    ],
    'AST' => [
        'catalog.search', 'password.change_own', 'dashboard.view', 'circulation.checkout', 'circulation.return',
        'circulation.renew', 'loan.view', 'reservation.view', 'reservation.create_any', 'member.view',
        'catalog.staff_view',
    ],
    'MEM' => [
        'catalog.search', 'password.change_own', 'account.view_own', 'reservation.create_own',
    ],
];
