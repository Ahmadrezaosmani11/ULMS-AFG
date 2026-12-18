# ULMS: Kabul Computer Science Library management system

A small, complete library system: catalogue, members and library cards, check-out, return, renewal, reservations, lost books (replaced by a copy, never by money), reports and an append-only audit log. Native PHP 8.3 + PostgreSQL, server-rendered HTML, no framework, no Composer.

The screens follow the Design prototype (English, left-to-right). Names, titles and notes typed by users may be Dari, Pashto or English and are displayed correctly (`dir="auto"`).

## What you need

* PHP 8.3 with the `pdo_pgsql` and `mbstring` extensions, and a PHP build where `password_hash` supports Argon2id
* PostgreSQL 16 (the version it was built and tested on) with the `pg_trgm` extension (it ships with PostgreSQL's contrib package)

## 1. Create the database and its two roles (once)

Run as the PostgreSQL superuser (`psql -U postgres`):

```sql
CREATE ROLE ulms_migrator LOGIN PASSWORD 'change-me';
CREATE ROLE ulms_app      LOGIN PASSWORD 'change-me-too';
CREATE DATABASE ulms OWNER ulms_migrator;
\c ulms
CREATE EXTENSION IF NOT EXISTS pg_trgm;
```

`ulms_migrator` builds the tables. `ulms_app` is what the website uses: it cannot change the schema and cannot delete business data (see `database/migrations/0003_privileges.sql`).

## 2. Configure

```bash
cp .env.example .env
```

Edit `.env`: database passwords, `APP_SECRET` (a long random text), `INITIAL_ADMIN_EMAIL` and `INITIAL_ADMIN_PASSWORD`. For a local test over plain `http://localhost` set `APP_ENV=development` and `SESSION_SECURE=0`.

## 3. Build the schema and the first administrator

```bash
php bin/ulms migrate        # tables, triggers, privileges
php bin/ulms seed           # roles, library policy, settings
php bin/ulms create-admin   # uses INITIAL_ADMIN_EMAIL / INITIAL_ADMIN_PASSWORD, you change the password at first sign-in
php bin/ulms seed-demo      # OPTIONAL: sample books, members and loans (never on a real library)
php bin/ulms health         # checks the database and the writable folders
```

`storage/` (sessions) and the log folder must be writable by the web server user.

## 4. Run

Quick local run:

```bash
php -S 127.0.0.1:8080 -t public public/index.php
```

Open <http://127.0.0.1:8080>. On a real server point nginx or Apache at the `public/` folder only, send every request that is not a real file to `public/index.php`, and use HTTPS.

Demo accounts (only after `seed-demo`, password `Demo-Pass-2026`):

| role | e-mail |
| --- | --- |
| Library Manager | najib.rasouli@ulms.test |
| Librarian | sana.karimi@ulms.test |
| Library Assistant | omid.naseri@ulms.test |
| Member (card ULMS-000001) | zahra.ahmadi@university.edu |

The System Administrator is the account you made with `create-admin`.

## 5. Scheduled jobs (cron)

```cron
10 0 * * *  cd /path/to/ulms && php bin/ulms expire-reservations      # hold-shelf copies that were not collected in 3 days
30 1 * * 0  cd /path/to/ulms && php bin/ulms purge-login-attempts     # weekly clean-up
```

(The server clock may be UTC; the job works on Kabul working dates by itself.) `php bin/ulms check-integrity` is a read-only health check of the data rules; run it whenever you like, it should print `Integrity OK`.

## What is in it

| area | pages |
| --- | --- |
| Sign-in, own password, temporary password | `/login`, `/password/change` |
| Catalogue (public search) | `/catalog`, `/catalog/{id}`, member's Reserve button |
| Books and copies | `/books`, copy labels with Code 128 barcode, lookups (authors, publishers, categories, shelves) |
| Members and cards | `/members`, card print/replace, member's own account `/me` |
| Circulation | `/circulation/checkout` (member, books, confirm), `/circulation/return`, `/loans` (renew, declare lost) |
| Lost books | `/lost-books`: replacement cases `LB-YYYY-NNNNNN`, register the replacement copy |
| Reservations | `/reservations`, `/reservations/create`: queue per title, hold shelf, nightly expiry |
| Dashboard | `/dashboard`: today's numbers, overdue loans, hold shelf, recent activity |
| Reports | `/reports`: overdue, loans by month, popular books, lost books; screen, print (A4) and CSV |
| Audit log | `/audit` (Manager and System Administrator), append-only |
| Users, policy, settings | `/users`, `/settings/policy`, `/settings/system` (System Administrator) |

Business rules in short: no fines and no prices anywhere; loan period, loan limit and renewal limit come from the policy (defaults 14 days, 5 loans, 2 renewals); a member cannot borrow while suspended, expired, overdue or waiting to replace a lost book; reservations are per title and only possible when every copy is out; a returned copy goes to the first eligible member in the queue and is held for 3 days.

## Tests

The tests are Python scripts that drive a running site and a scratch database; they need `python3` and `psql` (and the roles above). Each script rebuilds nothing by itself, so create a fresh database first. They are written for the build environment (database names and ports are set by small env files that are not part of this package), so read `docs/STATUS.md` for what each script covers and the counts they reached:

core 29, accounts 159, members 172, books 286, circulation 245 (+5 concurrency races), reservations/dashboard 171, reports/audit 189, route sweep 426 (every route as every role and as a guest).

## Not done / limits (honest list)

* Only the UI language English is built (the SRS asks for English UI). There is no Dari UI translation.
* Backups, e-mail sending and a mobile app are outside the SRS and are not included.
* The tests were run against PHP's built-in server and PostgreSQL 16 only. A real nginx/Apache + HTTPS setup was not exercised here.
* CSV exports are built in memory per request and written out in one pass (fine for the 20,000-row limit of the SRS, not for millions of rows).

See `docs/ARCHITECTURE.md` for how the code is organised.
