# Implementation status (updated as modules are finished)

| module | state | tests |
| --- | --- | --- |
| core (framework, auth, sensitive actions, ReservationService, CLI) | done | tests/t_core.py 29/29 |
| accounts (users, policy, system settings) | done | tests/t_accounts.py 159/159 |
| members (members, cards, /me) | done | tests/t_members.py 172/172 |
| books (catalogue, books, copies, lists, labels) | done | tests/t_books.py 286/286 |
| circulation (checkout, return, renew, loans, lost books) | done | `tests/t_circulation.py` 245/245, `tests/t_concurrency.py` 5/5 (needs `PHP_CLI_SERVER_WORKERS=4`) |
| reservations + dashboard | done | `tests/t_reservations.py` 171/171 (route x role, self and desk reserve, queue, hold shelf, cancel, nightly expiry) |
| reports + audit (4 reports, print, CSV; append-only audit log) | done | `tests/t_reports.py` 189/189 |
| route sweep (every route x every role and guest) | done | `tests/t_sweep.py` 426/426 |

Tests were run in the build environment: one scratch database and one server port per module, rebuilt before every run (the tests change data). See README, section Tests.
