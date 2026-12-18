<?php

declare(strict_types=1);

/**
 * The complete route table (SRS 7.4). One line per method group:
 *   [methods, path, 'Controller@method', permission]
 * permission = a code from config/permissions.php, or
 *   'guest'    open to everyone (sign-in, catalogue)
 *   'auth'     any signed-in user (the service or controller then limits the data)
 *   'loopback' only from 127.0.0.1 / ::1
 * A path that is not listed is a 404. {id} = [1-9][0-9]{0,18}.
 * Controllers live in app/Controller. Each module owner fills only its own controllers.
 */
return [
    // --- sign-in, home, health (core) ---------------------------------------------------------
    ['GET',  '/',                     'HomeController@index',            'guest'],
    ['GET',  '/login',                'AuthController@loginForm',        'guest'],
    ['POST', '/login',                'AuthController@login',            'guest'],
    ['POST', '/logout',               'AuthController@logout',           'auth'],
    ['GET',  '/password/change',      'AuthController@passwordForm',     'password.change_own'],
    ['POST', '/password/change',      'AuthController@passwordChange',   'password.change_own'],
    ['GET',  '/temp-password/{token}', 'AuthController@tempPassword',    'auth'],
    ['GET',  '/health',               'HealthController@show',           'loopback'],

    // --- catalogue and own account ------------------------------------------------------------
    ['GET',  '/catalog',              'CatalogController@index',         'guest'],
    ['GET',  '/catalog/{id}',         'CatalogController@show',          'guest'],
    ['POST', '/catalog/{id}/reserve', 'ReservationController@reserveOwn', 'reservation.create_own'],
    ['GET',  '/me',                   'MeController@show',               'account.view_own'],

    // --- circulation ---------------------------------------------------------------------------
    ['GET',  '/dashboard',            'DashboardController@index',       'dashboard.view'],
    ['GET',  '/circulation/checkout', 'CirculationController@checkoutForm', 'circulation.checkout'],
    ['POST', '/circulation/checkout', 'CirculationController@checkout',  'circulation.checkout'],
    ['GET',  '/circulation/return',   'CirculationController@returnForm', 'circulation.return'],
    ['POST', '/circulation/return',   'CirculationController@returnSubmit', 'circulation.return'],
    ['GET',  '/loans',                'LoanController@index',            'loan.view'],
    ['POST', '/copies/{id}/condition', 'CirculationController@condition', 'circulation.return'],
    ['POST', '/loans/{id}/renew',     'LoanController@renew',            'circulation.renew'],
    ['POST', '/loans/{id}/lost',      'LoanController@declareLost',      'loan.declare_lost'],
    ['GET',  '/reservations',         'ReservationController@index',     'reservation.view'],
    ['GET',  '/reservations/create',  'ReservationController@createForm', 'reservation.create_any'],
    ['POST', '/reservations/create',  'ReservationController@create',    'reservation.create_any'],
    ['POST', '/reservations/{id}/cancel', 'ReservationController@cancel', 'reservation.cancel'],
    ['GET',  '/lost-books',           'LostBookController@index',        'lost.view'],
    ['GET',  '/lost-books/{id}',      'LostBookController@show',         'lost.view'],
    ['POST', '/lost-books/{id}/replacement', 'LostBookController@replacement', 'lost.register_replacement'],
    ['GET',  '/reports',              'ReportController@index',          'report.view'],
    ['GET',  '/reports/{name}',       'ReportController@show',           'report.view'],
    ['GET',  '/reports/{name}.csv',   'ReportController@csv',            'report.view'],
    ['GET',  '/audit',                'AuditController@index',           'audit.view'],

    // --- members and cards ---------------------------------------------------------------------
    ['GET',  '/members',              'MemberController@index',          'member.view'],
    ['GET',  '/members/create',       'MemberController@createForm',     'member.create'],
    ['POST', '/members/create',       'MemberController@store',          'member.create'],
    ['GET',  '/members/{id}',         'MemberController@show',           'member.view'],
    ['GET',  '/members/{id}/edit',    'MemberController@editForm',       'member.edit'],
    ['POST', '/members/{id}/edit',    'MemberController@update',         'member.edit'],
    ['POST', '/members/{id}/identity', 'MemberController@identity',      'member.edit_identity'],
    ['POST', '/members/{id}/suspend', 'MemberController@suspend',        'member.suspend'],
    ['POST', '/members/{id}/reactivate', 'MemberController@reactivate',  'member.suspend'],
    ['POST', '/members/{id}/reset-password', 'MemberController@resetPassword', 'member.reset_password'],
    ['GET',  '/members/{id}/card',    'CardController@show',             'card.print'],
    ['POST', '/members/{id}/card/replace', 'CardController@replace',     'card.replace'],

    // --- books, copies, lookups ----------------------------------------------------------------
    ['GET',  '/books',                'BookController@index',            'catalog.staff_view'],
    ['GET',  '/books/create',         'BookController@createForm',       'book.manage'],
    ['POST', '/books/create',         'BookController@store',            'book.manage'],
    ['GET',  '/books/{id}',           'BookController@show',             'catalog.staff_view'],
    ['GET',  '/books/{id}/edit',      'BookController@editForm',         'book.manage'],
    ['POST', '/books/{id}/edit',      'BookController@update',           'book.manage'],
    ['POST', '/books/{id}/deactivate', 'BookController@deactivate',      'book.manage'],
    ['POST', '/books/{id}/reactivate', 'BookController@reactivate',      'book.manage'],
    ['GET',  '/books/{id}/copies/create', 'CopyController@createForm',   'copy.manage'],
    ['POST', '/books/{id}/copies/create', 'CopyController@store',        'copy.manage'],
    ['GET',  '/copies/{id}',          'CopyController@show',             'catalog.staff_view'],
    ['POST', '/copies/{id}/edit',     'CopyController@update',           'copy.manage'],
    ['POST', '/copies/{id}/withdraw', 'CopyController@withdraw',         'copy.manage'],
    ['GET',  '/copies/{id}/print',    'CopyController@print',            'copy.print_label'],
    ['GET',  '/lookups/{type}',       'LookupController@index',          'lookup.manage'],
    ['POST', '/lookups/{type}',       'LookupController@store',          'lookup.manage'],

    // --- users and settings --------------------------------------------------------------------
    ['GET',  '/users',                'UserController@index',            'user.manage'],
    ['GET',  '/users/create',         'UserController@createForm',       'user.manage'],
    ['POST', '/users/create',         'UserController@store',            'user.manage'],
    ['GET',  '/users/{id}',           'UserController@show',             'user.manage'],
    ['POST', '/users/{id}/identity',  'UserController@identity',         'user.edit_identity'],
    ['POST', '/users/{id}/roles',     'UserController@roles',            'role.assign'],
    ['POST', '/users/{id}/deactivate', 'UserController@deactivate',      'user.manage'],
    ['POST', '/users/{id}/reactivate', 'UserController@reactivate',      'user.manage'],
    ['POST', '/users/{id}/reset-password', 'UserController@resetPassword', 'user.reset_password'],
    ['GET',  '/settings/policy',      'SettingsController@policy',       'policy.view'],
    ['POST', '/settings/policy',      'SettingsController@policyUpdate', 'policy.update'],
    ['GET',  '/settings/system',      'SettingsController@system',       'settings.system'],
    ['POST', '/settings/system',      'SettingsController@systemUpdate', 'settings.system'],
];
