# ULMS: how the code is organised

Native PHP 8.3 (`declare(strict_types=1)`), PostgreSQL, server-rendered HTML. No framework and no Composer. The ideas are small and repeat everywhere, so you can read any file and recognise the pattern.

## Request flow

`public/index.php` -> `app/bootstrap.php` -> `Kernel` -> `Router` (`config/routes.php`) -> Controller -> Service -> Repository -> PostgreSQL

* **Router** knows every URL, its method and the permission it needs (`config/permissions.php` is the role/permission matrix of the SRS, section 3.1). A path that is not in the table is a 404. A guest is sent to `/login`; a signed-in user without the permission gets 403.
* **Controller** (`app/Controller`) only reads the request and chooses a view or a redirect.
* **Service** (`app/Service`) holds the business rules (BR-01 .. BR-25). It checks the permission again, opens one transaction, locks the rows in a fixed order and writes the audit row in the same transaction.
* **Repository** (`app/Repository`) holds SQL only. Every query uses named placeholders; user text is never joined into SQL.
* **View** (`app/View`) is plain PHP. Everything typed by a user goes through `e()`. All visible text goes through `t('English text')`.

## Rules that are easy to forget

1. The Content-Security-Policy is `default-src 'self'; script-src 'self'; style-src 'self'`: no inline `style=`, no `<style>`, no inline scripts, no `onclick=`. Styles live in `public/assets/css`, scripts in `public/assets/js`.
2. Every POST carries a CSRF token (`csrf_field()`). After a successful POST the controller redirects with a flash message (303); a failed validation re-renders the form with status 422.
3. Sensitive actions (cancel a reservation, declare a book lost, replace a card ...) use `SensitiveAction`: first POST shows what will happen, second POST sends the reason (10 to 1000 characters) and commits.
4. The library takes no money. A lost book is closed only by a replacement copy (case `LB-YYYY-NNNNNN`).
5. Dates are Kabul working dates (`Asia/Kabul`), timestamps are stored in UTC.
6. The audit log is append-only: the application role has only INSERT/SELECT on it and a trigger refuses UPDATE, DELETE and TRUNCATE for everybody.
7. Locking order inside a transaction: member, then title rows (by id), then copy rows, then loans and reservations. This is what keeps two desks from taking the same last copy.

## Folders

| folder | content |
| --- | --- |
| `app/Core` | router, request/response, session, CSRF, config, view, CSV, pagination, sensitive-action protocol |
| `app/Domain` | `Actor` (who is acting and what they may do) |
| `app/Infrastructure` | database (PDO, transactions), clock, password hashing, barcode SVG |
| `app/Service`, `app/Repository`, `app/Controller`, `app/View` | the layers above, one set per feature |
| `app/Cli` | demo data and the integrity checker |
| `bin/ulms` | command line: migrate, seed, create-admin, health, expire-reservations, purge-login-attempts, check-integrity, seed-demo |
| `config` | routes, permissions, departments, message catalogue (`config/messages/*.php`) |
| `database/migrations` | `0001_schema.sql`, `0002_integrity.sql` (triggers, unique indexes), `0003_privileges.sql` |
| `public` | the only folder the web server serves: `index.php`, `assets/` |
| `tests` | Python test scripts that drive the running site (see README) |
