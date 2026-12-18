-- Integrity triggers (DB-16, DB-17) and immutable identifiers. Run as ulms_migrator.

-- Generic state-machine guard. TG_ARGV[0] is a comma list of allowed "FROM>TO" pairs.
CREATE FUNCTION enforce_transitions() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE
    allowed text[] := string_to_array(TG_ARGV[0], ',');
BEGIN
    IF NEW.status IS DISTINCT FROM OLD.status THEN
        IF NOT ((OLD.status || '>' || NEW.status) = ANY (allowed)) THEN
            RAISE EXCEPTION 'illegal status change % -> % on %', OLD.status, NEW.status, TG_TABLE_NAME
                USING ERRCODE = 'check_violation';
        END IF;
    END IF;
    RETURN NEW;
END $$;

CREATE TRIGGER tg_copies_transitions BEFORE UPDATE ON book_copies FOR EACH ROW
EXECUTE FUNCTION enforce_transitions(
 'AVAILABLE>CHECKED_OUT,AVAILABLE>RESERVED,RESERVED>CHECKED_OUT,RESERVED>AVAILABLE,CHECKED_OUT>AVAILABLE,CHECKED_OUT>RESERVED,CHECKED_OUT>LOST,AVAILABLE>DISCARDED,RESERVED>DISCARDED');

CREATE TRIGGER tg_loans_transitions BEFORE UPDATE ON loans FOR EACH ROW
EXECUTE FUNCTION enforce_transitions('OPEN>RETURNED,OPEN>LOST');

CREATE TRIGGER tg_reservations_transitions BEFORE UPDATE ON reservations FOR EACH ROW
EXECUTE FUNCTION enforce_transitions('QUEUED>READY,READY>FULFILLED,QUEUED>CANCELLED,READY>CANCELLED,READY>EXPIRED,READY>QUEUED');

CREATE TRIGGER tg_lost_transitions BEFORE UPDATE ON lost_cases FOR EACH ROW
EXECUTE FUNCTION enforce_transitions('WAITING>REPLACED');

CREATE TRIGGER tg_members_transitions BEFORE UPDATE ON members FOR EACH ROW
EXECUTE FUNCTION enforce_transitions('ACTIVE>SUSPENDED,SUSPENDED>ACTIVE');

CREATE TRIGGER tg_cards_transitions BEFORE UPDATE ON library_cards FOR EACH ROW
EXECUTE FUNCTION enforce_transitions('ACTIVE>INACTIVE');

-- Final-state rows may not change at all except non-status housekeeping columns that stay equal.
CREATE FUNCTION forbid_final_row_change() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF OLD.status = ANY (string_to_array(TG_ARGV[0], ',')) AND NEW IS DISTINCT FROM OLD THEN
        RAISE EXCEPTION 'row in final status % of % cannot change', OLD.status, TG_TABLE_NAME
            USING ERRCODE = 'check_violation';
    END IF;
    RETURN NEW;
END $$;

CREATE TRIGGER tg_loans_final BEFORE UPDATE ON loans FOR EACH ROW
EXECUTE FUNCTION forbid_final_row_change('RETURNED,LOST');
CREATE TRIGGER tg_reservations_final BEFORE UPDATE ON reservations FOR EACH ROW
EXECUTE FUNCTION forbid_final_row_change('FULFILLED,EXPIRED,CANCELLED');
CREATE TRIGGER tg_lost_final BEFORE UPDATE ON lost_cases FOR EACH ROW
EXECUTE FUNCTION forbid_final_row_change('REPLACED');
CREATE TRIGGER tg_copies_final BEFORE UPDATE ON book_copies FOR EACH ROW
EXECUTE FUNCTION forbid_final_row_change('LOST,DISCARDED');

-- Append-only tables (DB-17, BR-07, BR-20).
CREATE FUNCTION forbid_mutation() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    RAISE EXCEPTION 'table % is append-only', TG_TABLE_NAME USING ERRCODE = 'check_violation';
END $$;

CREATE TRIGGER tg_audit_ro  BEFORE UPDATE OR DELETE ON audit_log FOR EACH ROW EXECUTE FUNCTION forbid_mutation();
CREATE TRIGGER tg_audit_tr  BEFORE TRUNCATE ON audit_log FOR EACH STATEMENT EXECUTE FUNCTION forbid_mutation();
CREATE TRIGGER tg_renew_ro  BEFORE UPDATE OR DELETE ON renewals FOR EACH ROW EXECUTE FUNCTION forbid_mutation();
CREATE TRIGGER tg_renew_tr  BEFORE TRUNCATE ON renewals FOR EACH STATEMENT EXECUTE FUNCTION forbid_mutation();

-- Identifiers that never change (FR-C06, FR-M07, FR-M12).
CREATE FUNCTION forbid_column_change() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE
    col text;
    o jsonb := to_jsonb(OLD);
    n jsonb := to_jsonb(NEW);
BEGIN
    FOREACH col IN ARRAY TG_ARGV LOOP
        IF o -> col IS DISTINCT FROM n -> col THEN
            RAISE EXCEPTION 'column % of % cannot be changed', col, TG_TABLE_NAME
                USING ERRCODE = 'check_violation';
        END IF;
    END LOOP;
    RETURN NEW;
END $$;

CREATE TRIGGER tg_members_fixed BEFORE UPDATE ON members FOR EACH ROW
EXECUTE FUNCTION forbid_column_change('member_number', 'user_id');
CREATE TRIGGER tg_cards_fixed BEFORE UPDATE ON library_cards FOR EACH ROW
EXECUTE FUNCTION forbid_column_change('card_number', 'member_id');
CREATE TRIGGER tg_copies_fixed BEFORE UPDATE ON book_copies FOR EACH ROW
EXECUTE FUNCTION forbid_column_change('barcode', 'accession_number', 'book_id');
CREATE TRIGGER tg_loans_fixed BEFORE UPDATE ON loans FOR EACH ROW
EXECUTE FUNCTION forbid_column_change('copy_id', 'book_id', 'member_id', 'checked_out_at');
CREATE TRIGGER tg_reservations_fixed BEFORE UPDATE ON reservations FOR EACH ROW
EXECUTE FUNCTION forbid_column_change('book_id', 'member_id', 'created_at');
CREATE TRIGGER tg_lost_fixed BEFORE UPDATE ON lost_cases FOR EACH ROW
EXECUTE FUNCTION forbid_column_change('case_number', 'loan_id', 'member_id', 'book_id', 'lost_copy_id');
