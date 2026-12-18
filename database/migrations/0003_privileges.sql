-- Privileges (SRS 6.6): the application role has no DDL rights and no DELETE except where listed.
-- The role ulms_app must exist before migrate runs (see README, "Database roles").

REVOKE ALL ON ALL TABLES IN SCHEMA public FROM ulms_app;

GRANT USAGE ON SCHEMA public TO ulms_app;

GRANT SELECT, INSERT, UPDATE ON
    users, roles, members, library_cards, books, book_copies, loans, reservations,
    lost_cases, library_policy, system_settings, number_counters
TO ulms_app;

GRANT SELECT, INSERT           ON audit_log, renewals TO ulms_app;
GRANT SELECT, INSERT, DELETE   ON login_attempts      TO ulms_app;
GRANT SELECT, INSERT, UPDATE, DELETE ON
    user_roles, book_authors, book_categories, authors, publishers, categories, shelves
TO ulms_app;

-- schema_migrations: no access for ulms_app.

-- Only the three business sequences are used by the application directly (nextval).
GRANT USAGE ON SEQUENCE member_number_seq, card_number_seq, copy_barcode_seq TO ulms_app;
