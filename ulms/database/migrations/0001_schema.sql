-- ULMS schema (SRS section 6). Run by bin/ulms migrate as role ulms_migrator.
-- Conventions: BIGINT identity keys, snake_case, VARCHAR + CHECK instead of ENUM,
-- TIMESTAMPTZ in UTC, DATE for working dates (Asia/Kabul), ON DELETE RESTRICT everywhere.
-- There is deliberately no table or column for fines, receipts, payments or prices (BR-05).

CREATE EXTENSION IF NOT EXISTS pg_trgm;

CREATE SEQUENCE member_number_seq START 1;
CREATE SEQUENCE card_number_seq START 1;
CREATE SEQUENCE copy_barcode_seq START 1;

CREATE TABLE roles (
    id   BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    code VARCHAR(3)  NOT NULL UNIQUE CHECK (code IN ('ADM','MGR','LIB','AST','MEM')),
    name VARCHAR(50) NOT NULL
);

CREATE TABLE users (
    id                   BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    email                VARCHAR(254) NOT NULL,
    full_name            VARCHAR(100) NOT NULL,
    password_hash        VARCHAR(255) NOT NULL,
    must_change_password BOOLEAN      NOT NULL DEFAULT TRUE,
    is_active            BOOLEAN      NOT NULL DEFAULT TRUE,
    last_login_at        TIMESTAMPTZ,
    created_at           TIMESTAMPTZ  NOT NULL DEFAULT now(),
    updated_at           TIMESTAMPTZ  NOT NULL DEFAULT now(),
    CONSTRAINT users_email_normalised CHECK (email = lower(email))
);
CREATE UNIQUE INDEX uq_users_email ON users (lower(email));                 -- DB-01

CREATE TABLE user_roles (
    user_id BIGINT NOT NULL REFERENCES users (id) ON DELETE RESTRICT,
    role_id BIGINT NOT NULL REFERENCES roles (id) ON DELETE RESTRICT,
    PRIMARY KEY (user_id, role_id)
);

CREATE TABLE login_attempts (
    id           BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    email        VARCHAR(254) NOT NULL,
    ip_address   VARCHAR(45)  NOT NULL,
    succeeded    BOOLEAN      NOT NULL,
    attempted_at TIMESTAMPTZ  NOT NULL DEFAULT now()
);

CREATE TABLE members (
    id            BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    member_number VARCHAR(20)  NOT NULL UNIQUE,
    user_id       BIGINT       NOT NULL UNIQUE REFERENCES users (id) ON DELETE RESTRICT,
    university_id VARCHAR(30)  NOT NULL,
    full_name     VARCHAR(100) NOT NULL,
    member_type   VARCHAR(10)  NOT NULL CHECK (member_type IN ('STUDENT','FACULTY','STAFF')),
    department    VARCHAR(100) NOT NULL,
    phone         VARCHAR(20),
    valid_until   DATE         NOT NULL,
    status        VARCHAR(10)  NOT NULL DEFAULT 'ACTIVE' CHECK (status IN ('ACTIVE','SUSPENDED')),
    created_at    TIMESTAMPTZ  NOT NULL DEFAULT now(),
    updated_at    TIMESTAMPTZ  NOT NULL DEFAULT now()
);
CREATE UNIQUE INDEX uq_members_university_id ON members (lower(university_id));   -- DB-02 / FR-M02
CREATE INDEX ix_members_status ON members (status);

CREATE TABLE library_cards (
    id             BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    member_id      BIGINT      NOT NULL REFERENCES members (id) ON DELETE RESTRICT,
    card_number    VARCHAR(20) NOT NULL UNIQUE,
    status         VARCHAR(10) NOT NULL DEFAULT 'ACTIVE' CHECK (status IN ('ACTIVE','INACTIVE')),
    issued_at      TIMESTAMPTZ NOT NULL DEFAULT now(),
    deactivated_at TIMESTAMPTZ
);
CREATE UNIQUE INDEX uq_card_active_member ON library_cards (member_id) WHERE status = 'ACTIVE';  -- DB-03

CREATE TABLE authors (
    id        BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    full_name VARCHAR(150) NOT NULL
);
CREATE UNIQUE INDEX uq_authors_name ON authors (lower(full_name));          -- DB-13

CREATE TABLE publishers (
    id   BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    name VARCHAR(150) NOT NULL
);
CREATE UNIQUE INDEX uq_publishers_name ON publishers (lower(name));

CREATE TABLE categories (
    id   BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    name VARCHAR(100) NOT NULL
);
CREATE UNIQUE INDEX uq_categories_name ON categories (lower(name));

CREATE TABLE shelves (
    id      BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    code    VARCHAR(30) NOT NULL,
    room    VARCHAR(60) NOT NULL,
    section VARCHAR(60) NOT NULL DEFAULT '',
    description VARCHAR(122) GENERATED ALWAYS AS (
        CASE WHEN section = '' THEN room ELSE room || ', ' || section END) STORED
);
CREATE UNIQUE INDEX uq_shelves_code ON shelves (lower(code));

CREATE TABLE books (
    id               BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    title            VARCHAR(300) NOT NULL,
    publisher_id     BIGINT REFERENCES publishers (id) ON DELETE RESTRICT,
    edition          VARCHAR(50),
    language         VARCHAR(10)  NOT NULL CHECK (language ~ '^[a-z]{2,10}$'),
    publication_year INTEGER      NOT NULL CHECK (publication_year BETWEEN 1000 AND 2100),
    isbn_10          VARCHAR(10),
    isbn_13          VARCHAR(13),
    is_active        BOOLEAN      NOT NULL DEFAULT TRUE,
    created_at       TIMESTAMPTZ  NOT NULL DEFAULT now(),
    updated_at       TIMESTAMPTZ  NOT NULL DEFAULT now()
);
CREATE UNIQUE INDEX uq_books_isbn10 ON books (isbn_10) WHERE isbn_10 IS NOT NULL;   -- DB-12
CREATE UNIQUE INDEX uq_books_isbn13 ON books (isbn_13) WHERE isbn_13 IS NOT NULL;
CREATE INDEX ix_books_title_trgm   ON books   USING GIN (lower(title) gin_trgm_ops);      -- DB-14
CREATE INDEX ix_authors_name_trgm  ON authors USING GIN (lower(full_name) gin_trgm_ops);
CREATE INDEX ix_books_title_sort   ON books (lower(title), id);

CREATE TABLE book_authors (
    book_id   BIGINT   NOT NULL REFERENCES books (id)   ON DELETE RESTRICT,
    author_id BIGINT   NOT NULL REFERENCES authors (id) ON DELETE RESTRICT,
    position  SMALLINT NOT NULL CHECK (position BETWEEN 1 AND 10),
    PRIMARY KEY (book_id, author_id),
    UNIQUE (book_id, position)
);
CREATE INDEX ix_book_authors_author ON book_authors (author_id);

CREATE TABLE book_categories (
    book_id     BIGINT NOT NULL REFERENCES books (id)      ON DELETE RESTRICT,
    category_id BIGINT NOT NULL REFERENCES categories (id) ON DELETE RESTRICT,
    PRIMARY KEY (book_id, category_id)
);
CREATE INDEX ix_book_categories_category ON book_categories (category_id);

CREATE TABLE book_copies (
    id               BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    book_id          BIGINT      NOT NULL REFERENCES books (id)   ON DELETE RESTRICT,
    shelf_id         BIGINT      NOT NULL REFERENCES shelves (id) ON DELETE RESTRICT,
    barcode          VARCHAR(30) NOT NULL UNIQUE,
    accession_number VARCHAR(30) NOT NULL UNIQUE,
    condition        VARCHAR(5)  NOT NULL CHECK (condition IN ('NEW','GOOD','FAIR','POOR')),
    acquired_on      DATE        NOT NULL,
    status           VARCHAR(12) NOT NULL DEFAULT 'AVAILABLE'
                     CHECK (status IN ('AVAILABLE','CHECKED_OUT','RESERVED','LOST','DISCARDED')),
    created_by       BIGINT      REFERENCES users (id) ON DELETE RESTRICT,
    created_at       TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at       TIMESTAMPTZ NOT NULL DEFAULT now()
);
CREATE INDEX ix_copies_book_status ON book_copies (book_id, status);          -- DB-15
CREATE INDEX ix_copies_shelf       ON book_copies (shelf_id);

CREATE TABLE loans (
    id             BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    copy_id        BIGINT      NOT NULL REFERENCES book_copies (id) ON DELETE RESTRICT,
    member_id      BIGINT      NOT NULL REFERENCES members (id)     ON DELETE RESTRICT,
    book_id        BIGINT      NOT NULL REFERENCES books (id)       ON DELETE RESTRICT,
    status         VARCHAR(10) NOT NULL DEFAULT 'OPEN' CHECK (status IN ('OPEN','RETURNED','LOST')),
    checked_out_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    checked_out_by BIGINT      NOT NULL REFERENCES users (id) ON DELETE RESTRICT,
    due_date       DATE        NOT NULL,
    returned_at    TIMESTAMPTZ,
    returned_by    BIGINT      REFERENCES users (id) ON DELETE RESTRICT,
    renewal_count  INTEGER     NOT NULL DEFAULT 0 CHECK (renewal_count >= 0),
    CONSTRAINT loans_returned_has_time CHECK (status <> 'RETURNED' OR returned_at IS NOT NULL)   -- DB-10
);
CREATE UNIQUE INDEX uq_loans_open_copy        ON loans (copy_id) WHERE status = 'OPEN';               -- DB-05
CREATE UNIQUE INDEX uq_loans_open_member_book ON loans (member_id, book_id) WHERE status = 'OPEN';   -- DB-06
CREATE INDEX ix_loans_member_status ON loans (member_id, status);                                    -- DB-15
CREATE INDEX ix_loans_open_due      ON loans (due_date) WHERE status = 'OPEN';
CREATE INDEX ix_loans_book          ON loans (book_id);
CREATE INDEX ix_loans_copy          ON loans (copy_id);
CREATE INDEX ix_loans_checked_out   ON loans (checked_out_at);
CREATE INDEX ix_loans_returned      ON loans (returned_at) WHERE returned_at IS NOT NULL;

CREATE TABLE renewals (
    id           BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    loan_id      BIGINT      NOT NULL REFERENCES loans (id) ON DELETE RESTRICT,
    old_due_date DATE        NOT NULL,
    new_due_date DATE        NOT NULL,
    renewed_by   BIGINT      NOT NULL REFERENCES users (id) ON DELETE RESTRICT,
    renewed_at   TIMESTAMPTZ NOT NULL DEFAULT now()
);
CREATE INDEX ix_renewals_loan ON renewals (loan_id);
CREATE INDEX ix_renewals_at   ON renewals (renewed_at);

CREATE TABLE reservations (
    id           BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    book_id      BIGINT      NOT NULL REFERENCES books (id)   ON DELETE RESTRICT,
    member_id    BIGINT      NOT NULL REFERENCES members (id) ON DELETE RESTRICT,
    status       VARCHAR(10) NOT NULL DEFAULT 'QUEUED'
                 CHECK (status IN ('QUEUED','READY','FULFILLED','EXPIRED','CANCELLED')),
    created_at   TIMESTAMPTZ NOT NULL DEFAULT now(),
    requested_by BIGINT      NOT NULL REFERENCES users (id) ON DELETE RESTRICT,
    on_behalf    BOOLEAN     NOT NULL DEFAULT FALSE,
    held_copy_id BIGINT      REFERENCES book_copies (id) ON DELETE RESTRICT,
    ready_at     TIMESTAMPTZ,
    hold_until   DATE,
    fulfilled_loan_id BIGINT REFERENCES loans (id) ON DELETE RESTRICT,
    closed_at    TIMESTAMPTZ,
    closed_by    BIGINT      REFERENCES users (id) ON DELETE RESTRICT,
    CONSTRAINT res_ready_columns CHECK (                                                           -- DB-08
        (status = 'READY'  AND held_copy_id IS NOT NULL AND ready_at IS NOT NULL AND hold_until IS NOT NULL)
     OR (status = 'QUEUED' AND held_copy_id IS NULL     AND ready_at IS NULL     AND hold_until IS NULL)
     OR (status IN ('FULFILLED','EXPIRED','CANCELLED'))
    )
);
CREATE UNIQUE INDEX uq_res_active_member_book ON reservations (member_id, book_id)
    WHERE status IN ('QUEUED','READY');                                                            -- DB-07
CREATE UNIQUE INDEX uq_res_held_copy ON reservations (held_copy_id) WHERE status = 'READY';       -- DB-08
CREATE INDEX ix_res_queue  ON reservations (book_id, status, created_at, id);                      -- DB-15
CREATE INDEX ix_res_member ON reservations (member_id, status);
CREATE INDEX ix_res_ready_hold ON reservations (hold_until) WHERE status = 'READY';

CREATE TABLE lost_cases (
    id                  BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    case_number         VARCHAR(20) NOT NULL UNIQUE,
    loan_id             BIGINT      NOT NULL UNIQUE REFERENCES loans (id) ON DELETE RESTRICT,
    member_id           BIGINT      NOT NULL REFERENCES members (id)     ON DELETE RESTRICT,
    book_id             BIGINT      NOT NULL REFERENCES books (id)       ON DELETE RESTRICT,
    lost_copy_id        BIGINT      NOT NULL REFERENCES book_copies (id) ON DELETE RESTRICT,
    status              VARCHAR(10) NOT NULL DEFAULT 'WAITING' CHECK (status IN ('WAITING','REPLACED')),
    declared_at         TIMESTAMPTZ NOT NULL DEFAULT now(),
    declared_by         BIGINT      NOT NULL REFERENCES users (id) ON DELETE RESTRICT,
    replaced_at         TIMESTAMPTZ,
    replaced_by         BIGINT      REFERENCES users (id) ON DELETE RESTRICT,
    replacement_copy_id BIGINT      REFERENCES book_copies (id) ON DELETE RESTRICT,
    CONSTRAINT lost_replaced_columns CHECK (                                                       -- DB-09
        (status = 'WAITING'  AND replaced_at IS NULL AND replaced_by IS NULL AND replacement_copy_id IS NULL)
     OR (status = 'REPLACED' AND replaced_at IS NOT NULL AND replaced_by IS NOT NULL
                              AND replacement_copy_id IS NOT NULL AND replacement_copy_id <> lost_copy_id)
    )
);
CREATE INDEX ix_lost_member_status ON lost_cases (member_id, status);
CREATE INDEX ix_lost_status        ON lost_cases (status, declared_at);

CREATE TABLE library_policy (
    id               SMALLINT PRIMARY KEY CHECK (id = 1),
    loan_period_days INTEGER  NOT NULL CHECK (loan_period_days BETWEEN 1 AND 90),
    max_active_loans INTEGER  NOT NULL CHECK (max_active_loans BETWEEN 1 AND 20),
    max_renewals     INTEGER  NOT NULL CHECK (max_renewals BETWEEN 0 AND 5),
    hold_shelf_days  INTEGER  NOT NULL CHECK (hold_shelf_days BETWEEN 1 AND 14),
    updated_at       TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_by       BIGINT REFERENCES users (id) ON DELETE RESTRICT
);

CREATE TABLE system_settings (
    key        VARCHAR(50) PRIMARY KEY,
    value      TEXT        NOT NULL DEFAULT '',
    updated_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_by BIGINT REFERENCES users (id) ON DELETE RESTRICT
);

CREATE TABLE audit_log (
    id            BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    occurred_at   TIMESTAMPTZ NOT NULL DEFAULT now(),
    actor_type    VARCHAR(10) NOT NULL CHECK (actor_type IN ('USER','SYSTEM','ANONYMOUS')),
    actor_user_id BIGINT      REFERENCES users (id) ON DELETE RESTRICT,
    actor_roles   VARCHAR(40),
    action        VARCHAR(40) NOT NULL,
    entity_type   VARCHAR(30),
    entity_id     BIGINT,
    success       BOOLEAN     NOT NULL DEFAULT TRUE,
    reason        TEXT,
    request_id    VARCHAR(36),
    ip_address    VARCHAR(45),
    summary       VARCHAR(500) NOT NULL DEFAULT '',   -- the "About" column of the audit page
    details       JSONB        NOT NULL DEFAULT '{}'::jsonb   -- {"text": "..."} plus safe metadata
);
CREATE INDEX ix_audit_time   ON audit_log (occurred_at DESC);                  -- DB-15
CREATE INDEX ix_audit_entity ON audit_log (entity_type, entity_id);
CREATE INDEX ix_audit_actor  ON audit_log (actor_user_id);
CREATE INDEX ix_audit_action ON audit_log (action);

CREATE TABLE number_counters (
    name       VARCHAR(10) NOT NULL,
    year       INTEGER     NOT NULL,
    last_value INTEGER     NOT NULL DEFAULT 0,
    PRIMARY KEY (name, year)
);

CREATE INDEX ix_login_attempts_email ON login_attempts (email, attempted_at);   -- DB-15
CREATE INDEX ix_login_attempts_ip    ON login_attempts (ip_address, attempted_at);
