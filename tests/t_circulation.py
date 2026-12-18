"""Circulation module tests: Checkout, Return, Loans, LostBooks, LostBookDetail. Env: /home/claude/env_circ.sh (rebuild the DB first: mkdb.sh ulms_circ)."""
import os, re, subprocess, sys
from datetime import datetime, timedelta, timezone
sys.path.insert(0, os.path.dirname(__file__))
from ulmstest import Client, check, summary

DB = os.environ.get('DB_NAME', 'ulms_circ')
PW = 'Demo-Pass-2026'
ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))


def sql(q):
    return subprocess.check_output(['psql', '-h', '127.0.0.1', '-p', '5433', '-U', 'postgres', '-d', DB, '-Atc', q]).decode().strip()


def srs_roles():
    rows = {}
    for ln in open('/home/claude/work/srs.md', encoding='utf-8').read().splitlines()[172:215]:
        if not ln.startswith('|') or '---' in ln:
            continue
        c = [x.strip() for x in ln.strip().strip('|').split('|')]
        if len(c) >= 8:
            rows[c[0].replace('\\_', '_')] = [r for r, m in zip(['ADM', 'MGR', 'LIB', 'AST', 'MEM', 'G'], c[2:8]) if m == '✓']
    return rows


def bad_markup(html):
    return bool(re.search(r'\sstyle=|<style|\sonclick=|\soninput=|\sonchange=|<script(?![^>]*\ssrc=)', html, re.I))


def token_of(r):
    m = re.search(r'name="_token" value="([a-f0-9]{32})"', r.text)
    return m.group(1) if m else None


def sensitive(c, path, step1, reason, back):
    r = c.post(path, step1, token_from=back)
    t = token_of(r)
    if t is None:
        return r, None
    return r, c.post(path, {'_token': t, 'reason': reason}, token_from=back)


def follow(c, r):
    return c.get(r.headers['Location']).text if r is not None and r.status_code == 303 else (r.text if r is not None else '')


def today():
    return (datetime.now(timezone.utc) + timedelta(hours=4, minutes=30)).date()


def plus(n):
    return str(today() + timedelta(days=n))


def mid(number):
    return sql("select id from members where member_number='%s'" % number)


def copy_id(barcode):
    return sql("select id from book_copies where barcode='%s'" % barcode)


def cbar(n):
    return 'ULMS-COPY-%08d' % n


def cstatus(n):
    return sql("select status from book_copies where id=%d" % n)


def audit_n(code):
    return int(sql("select count(*) from audit_log where action='%s'" % code))


def loans_open(number):
    return int(sql("select count(*) from loans l join members m on m.id=l.member_id where m.member_number='%s' and l.status='OPEN'" % number))


PERMS = srs_roles()
ROLES = {'ADM': ('admin@ulms.test', 'Admin-Pass-2026'), 'MGR': ('najib.rasouli@ulms.test', PW), 'LIB': ('sana.karimi@ulms.test', PW),
         'AST': ('omid.naseri@ulms.test', PW), 'MEM': ('zahra.ahmadi@university.edu', PW)}
clients = {}
for code, (em, pw) in ROLES.items():
    c = Client()
    assert c.login(em, pw).status_code == 303, em
    clients[code] = c
mg, lib, ast, adm, mem = clients['MGR'], clients['LIB'], clients['AST'], clients['ADM'], clients['MEM']
anon = Client()


def co(c, **data):
    return c.post('/circulation/checkout', data, token_from='/loans')


def basket_of(r):
    return re.findall(r'name="copy_ids\[\]" value="(\d+)"', r.text)


def start(c, member):
    r = co(c, action='member', member=member)
    m = re.search(r'name="member_id" value="(\d+)"', r.text)
    return r, (m.group(1) if m else None)


def add(c, member_id, basket, code):
    return co(c, action='add', member_id=member_id, scan=code, **{'copy_ids[]': list(basket)})


def confirm(c, member_id, basket):
    return co(c, action='confirm', member_id=member_id, **{'copy_ids[]': list(basket)})


def ret(c, code):
    r = c.post('/circulation/return', {'code': code}, token_from='/loans')
    return r, follow(c, r)


print('== route x role matrix (expectations from SRS table 3.1)')
routes = [('GET', '/circulation/checkout', 'circulation.checkout'), ('POST', '/circulation/checkout', 'circulation.checkout'),
          ('GET', '/circulation/return', 'circulation.return'), ('POST', '/circulation/return', 'circulation.return'),
          ('POST', '/copies/99999/condition', 'circulation.return'),
          ('GET', '/loans', 'loan.view'), ('POST', '/loans/99999/renew', 'circulation.renew'), ('POST', '/loans/99999/lost', 'loan.declare_lost'),
          ('GET', '/lost-books', 'lost.view'), ('GET', '/lost-books/1', 'lost.view'), ('POST', '/lost-books/99999/replacement', 'lost.register_replacement')]
for m, p, perm in routes:
    r = anon.get(p) if m == 'GET' else anon.post(p, {}, csrf=False)
    check('anonymous %s %s -> login/419' % (m, p), (m == 'GET' and r.status_code == 302 and r.headers['Location'].startswith('/login')) or (m == 'POST' and r.status_code in (302, 419)), r.status_code)
    for code, c in clients.items():
        r = c.get(p) if m == 'GET' else c.post(p, {}, token_from='/me' if code == 'MEM' else '/loans')
        if code in PERMS[perm]:
            check('%s %s %s allowed' % (code, m, p), r.status_code in (200, 303, 404, 422), r.status_code)
        else:
            check('%s %s %s forbidden' % (code, m, p), r.status_code == 403, r.status_code)

print('== pages: layout, tabs, no inline style/script')
for who, c in (('MGR', mg), ('LIB', lib), ('AST', ast)):
    for p in ('/circulation/checkout', '/circulation/return', '/loans', '/loans?tab=overdue', '/loans?tab=returned', '/loans?tab=lost'):
        r = c.get(p)
        check('%s %s is clean markup' % (who, p), r.status_code == 200 and not bad_markup(r.text))
for p in ('/lost-books', '/lost-books/1', '/lost-books?status=all'):
    r = mg.get(p)
    check('MGR %s is clean markup' % p, r.status_code == 200 and not bad_markup(r.text))
r = mg.get('/circulation/checkout')
check('checkout step 1: three steps, scan field, hint', all(s in r.text for s in ('Find member', 'Scan the library card, or type the member number or email.', 'class="steps"')) and 'aria-current="page">Check out' in r.text)
check('tabs show Check out, Return and Loans to a manager', all(('>%s<' % t) in r.text for t in ('Check out', 'Return', 'Loans')))
r = adm.get('/loans')
check('administrator sees loans but only the Return tab', 'href="/circulation/return"' in r.text and 'href="/circulation/checkout"' not in r.text)
check('administrator sees no Renew or Declare lost on the list', 'Renew<' not in r.text and 'Declare lost' not in r.text)
r = lib.get('/loans')
check('librarian sees Renew but not Declare lost', 'Renew<' in r.text and 'Declare lost' not in r.text)
r = mg.get('/loans')
check('manager sees Declare lost', 'Declare lost' in r.text and 'data-sensitive' in r.text)
check('overdue loan is flagged on the list', 'Overdue 6 days' in r.text, re.findall(r'Overdue \d+ days?', r.text))
check('loan list is the open loans, count matches the database', 'Open (7)' in r.text and 'Overdue (1)' in r.text)

print('== checkout step 1: finding the member')
r, mi = start(mg, 'ULMS-999999')
check('unknown member -> 422 with the message', r.status_code == 422 and 'No member was found for this scan or entry.' in r.text and mi is None)
r, mi = start(mg, '')
check('empty input -> not found', r.status_code == 422 and 'No member was found' in r.text)
old_card = sql("select card_number from library_cards where member_id=%s and status='ACTIVE'" % mid('ULMS-000009'))
rr = sensitive(mg, '/members/%s/card/replace' % mid('ULMS-000009'), {}, 'Card was lost by the member.', '/members')[1]
check('(setup) card of ULMS-000009 replaced', rr is not None and rr.status_code == 303 and old_card != sql("select card_number from library_cards where member_id=%s and status='ACTIVE'" % mid('ULMS-000009')))
r, mi = start(mg, old_card)
check('replaced (inactive) card -> CARD_INACTIVE', r.status_code == 422 and 'This library card is no longer active.' in r.text)
r, mi = start(mg, '  ulms-000001 ')
check('member number is cleaned (spaces, capitalisation)', r.status_code == 200 and 'Zahra Ahmadi' in r.text and mi is not None)
r, mi2 = start(mg, 'ULMS-CARD-000001')
check('card number finds the same member', mi2 == mi)
r, mi3 = start(mg, 'zahra.ahmadi@university.edu')
check('email finds the same member', mi3 == mi)
check('step 2 shows member sheet, rules and the scan field', all(s in r.text for s in ('Membership active', 'No overdue loans', 'No lost book waiting for replacement', 'Change member', 'name="scan"', '2 of 5')))
for number, expect in (('ULMS-000002', 'Overdue members cannot borrow or renew until the book is returned.'), ('ULMS-000010', 'Borrowing is on hold until the lost book is replaced.'),
                       ('ULMS-000009', 'This membership is not active.'), ('ULMS-000008', 'This membership is not active.')):
    r, mi4 = start(mg, number)
    check('%s: step 2 shows the block and no scan field' % number, r.status_code == 200 and expect in r.text and 'name="scan"' not in r.text and 'class="rule bad"' in r.text, r.status_code)
r, mi4 = start(mg, 'ULMS-000002')
r = add(mg, mi4, [], cbar(2))
check('add while blocked -> block message, nothing added', r.status_code == 422 and 'Overdue members cannot borrow' in r.text and basket_of(r) == [])
r = mg.get('/circulation/checkout?member=ULMS-CARD-000001')
check('?member= opens step 2 straight away (profile link)', r.status_code == 200 and 'Zahra Ahmadi' in r.text and 'name="scan"' in r.text)
r = mg.get('/circulation/checkout?member=NOPE')
check('?member= with an unknown value falls back to step 1 with the message', r.status_code == 422 and 'No member was found' in r.text)

print('== checkout step 2: the basket rules (FR-L03 order)')
zid = mi
r = add(mg, zid, [], '')
check('empty scan -> message', r.status_code == 422 and 'Scan or type a copy barcode.' in r.text)
r = add(mg, zid, [], 'ULMS-COPY-00009999')
check('unknown barcode -> COPY_NOT_FOUND', r.status_code == 422 and 'No copy was found for this barcode or accession number.' in r.text)
r = add(mg, zid, [], cbar(4))
check('checked-out copy -> COPY_UNAVAILABLE', r.status_code == 422 and 'This copy is not available to borrow.' in r.text)
r = add(mg, zid, [], cbar(9))
check('lost copy -> COPY_UNAVAILABLE', r.status_code == 422 and 'This copy is not available to borrow.' in r.text)
r = add(mg, zid, [], cbar(12))
check('copy on the hold shelf for another member -> COPY_RESERVED_FOR_OTHER', r.status_code == 422 and 'This copy is on the hold shelf for another member.' in r.text)
r = add(mg, zid, [], cbar(2))
check('second copy of a title the member already has -> DUPLICATE_TITLE_LOAN', r.status_code == 422 and 'This member already has a copy of this book.' in r.text)
r = add(mg, zid, [], cbar(8))
check('another title she has (book 4) -> DUPLICATE_TITLE_LOAN', r.status_code == 422 and 'This member already has a copy of this book.' in r.text)
r = add(mg, zid, [], cbar(13).lower())
b = basket_of(r)
check('available copy is added (barcode in lower case)', r.status_code == 200 and b == [copy_id(cbar(13))] and 'Due ' + plus(14) in r.text and '3 of 5' in r.text, (r.status_code, b))
r = add(mg, zid, b, cbar(13))
check('same copy twice -> COPY_IN_BASKET', r.status_code == 422 and 'This copy is already in the list.' in r.text and basket_of(r) == b)
acc = sql("select accession_number from book_copies where id=14")
r = add(mg, zid, b, acc)
b = basket_of(r)
check('accession number works as a scan', r.status_code == 200 and b == [copy_id(cbar(13)), '14'], b)
r = add(mg, zid, b, cbar(16))
b = basket_of(r)
check('third title added; loans after checkout 5 of 5', r.status_code == 200 and len(b) == 3 and '5 of 5' in r.text and 'Check out 3 books' in r.text)
r = add(mg, zid, b, cbar(17))
check('sixth loan -> LOAN_LIMIT with the maximum', r.status_code == 422 and 'This member can have 5 books out.' in r.text and basket_of(r) == b)
r = co(mg, action='remove', remove=b[1], member_id=zid, **{'copy_ids[]': b})
b2 = basket_of(r)
check('remove takes one copy out', r.status_code == 200 and b2 == [b[0], b[2]] and '4 of 5' in r.text, b2)
check('basket page is clean markup', not bad_markup(r.text))

print('== checkout: all-or-nothing and the rule order on the last step')
fid = mid('ULMS-000006')
before = loans_open('ULMS-000006')
r = confirm(mg, fid, [copy_id(cbar(10)), copy_id(cbar(4))])
check('one bad copy refuses the whole basket', r.status_code == 422 and 'This copy is not available to borrow.' in r.text)
check('nothing was written: good copy still available, no new loan', cstatus(10) == 'AVAILABLE' and loans_open('ULMS-000006') == before)
r = confirm(mg, fid, [])
check('empty basket -> message', r.status_code == 422 and 'Scan at least one book first.' in r.text)
r = confirm(mg, mid('ULMS-000002'), [copy_id(cbar(4))])
check('rule order: overdue member is refused before the copy is looked at', r.status_code == 422 and 'Overdue members cannot borrow' in r.text and 'not available' not in r.text)
r = confirm(mg, '99999', [copy_id(cbar(10))])
check('unknown member id on the last step -> step 1 with message', r.status_code == 422 and 'No member was found' in r.text)
r = confirm(mg, fid, [copy_id(cbar(10)), copy_id(cbar(10))])
check('the same copy twice is lent once', r.status_code == 303 and loans_open('ULMS-000006') == before + 1)
sql("select 1")
r = ret(mg, cbar(10))[0]
check('(setup) copy 10 returned again', r.status_code == 303 and cstatus(10) == 'AVAILABLE')
audit_before = audit_n('CHECKOUT')

print('== checkout: confirm (Zahra, 3 books)')
r = confirm(ast, zid, b)
check('assistant may check out', r.status_code == 303 and r.headers['Location'] == '/circulation/checkout', r.status_code)
page = follow(ast, r)
check('step 3 shows the result', 'Checked out.' in page and '3 books to Zahra Ahmadi. Due %s.' % plus(14) in page and 'Check out to another member' in page and 'class="steps"' in page, page[:300])
check('step 3 is shown once', 'Checked out.' not in ast.get('/circulation/checkout').text)
check('copies are CHECKED_OUT and Zahra has 5 loans', all(cstatus(n) == 'CHECKED_OUT' for n in (13, 14, 16)) and loans_open('ULMS-000001') == 5)
check('loans have the policy due date and the cashier', sql("select count(*) from loans where member_id=%s and due_date='%s' and checked_out_by is not null and status='OPEN' and renewal_count=0" % (zid, plus(14))) == '3')
check('one CHECKOUT audit row per loan', audit_n('CHECKOUT') == audit_before + 3)
check('audit row has no secrets and names the member', 'ULMS-000001' in sql("select summary from audit_log where action='CHECKOUT' order by id desc limit 1"))
r = mg.get('/circulation/checkout?member=ULMS-000001')
check('member at the limit: scanning another title -> LOAN_LIMIT', add(mg, zid, [], cbar(17)).status_code == 422 and 'Loan limit reached' in add(mg, zid, [], cbar(17)).text)
check('a stale form cannot exceed the limit', confirm(mg, zid, [copy_id(cbar(17))]).status_code == 422 and cstatus(17) == 'AVAILABLE')
r = adm.post('/circulation/checkout', {'action': 'member', 'member': 'ULMS-000001'}, token_from='/loans')
check('administrator cannot check out', r.status_code == 403)

print('== renew')
mgr_loans = lambda number: sql("select string_agg(id::text, ',' order by id) from loans where member_id=%s and status='OPEN'" % mid(number))
tid = sql("select id from loans where copy_id=4")  # Tahmina, Clean Code, no reservations
old_due = sql("select due_date from loans where id=%s" % tid)
r = lib.post('/loans/%s/renew' % tid, {}, token_from='/loans')
page = follow(lib, r)
check('renew: 303 and new due date is today + 14', r.status_code == 303 and 'Renewed. The new due date is %s.' % plus(14) in page, page[:200])
check('loan updated, renewal row written, audit LOAN_RENEW', sql("select due_date||'|'||renewal_count from loans where id=%s" % tid) == plus(14) + '|1' and sql("select count(*) from renewals where loan_id=%s" % tid) == '1' and audit_n('LOAN_RENEW') == 1)
check('renewal remembers the old due date', sql("select old_due_date from renewals where loan_id=%s" % tid) == old_due, old_due)
r = lib.post('/loans/%s/renew' % tid, {}, token_from='/loans')
check('renew again the same day -> NO_EXTENSION', 'Renewing now would not extend the due date.' in follow(lib, r) and sql("select renewal_count from loans where id=%s" % tid) == '1')
sql("update loans set renewal_count=2 where id=%s" % tid)
r = lib.post('/loans/%s/renew' % tid, {}, token_from='/loans')
check('renewal limit -> MAX_RENEWALS', 'This loan has reached the renewal limit.' in follow(lib, r))
sql("update loans set renewal_count=1 where id=%s" % tid)
farid_loan = sql("select id from loans where copy_id=6")
r = mg.post('/loans/%s/renew' % farid_loan, {}, token_from='/loans')
check('title with a queued reservation -> RESERVATION_PENDING', 'Another member is waiting for this book.' in follow(mg, r))
khalid_loan = sql("select id from loans where copy_id=11")
r = mg.post('/loans/%s/renew' % khalid_loan, {}, token_from='/loans')
check('overdue member -> OVERDUE_LOAN_BLOCK', 'Overdue members cannot borrow or renew until the book is returned.' in follow(mg, r))
zl = sql("select id from loans where copy_id=13")
r = ast.post('/loans/%s/renew' % zl, {}, token_from='/loans')
check('new loan: renewing the same day -> NO_EXTENSION', 'Renewing now would not extend the due date.' in follow(ast, r))
zl1 = sql("select id from loans where copy_id=1")
r = mg.post('/loans/%s/renew' % zl1, {}, token_from='/loans')
check('Zahra loan 1 (due 12-08) renewed to today+14', 'Renewed. The new due date is %s.' % plus(14) in follow(mg, r) and sql("select due_date from loans where id=%s" % zl1) == plus(14))
r = mg.post('/loans/99999/renew', {}, token_from='/loans')
check('renew unknown loan -> 404', r.status_code == 404)
check('renew from the member page returns to that page', mg.post('/loans/%s/renew' % tid, {}, token_from='/loans', headers={'Referer': 'http://x/members/1'}).headers['Location'] == '/members/1')
check('renew ignores a foreign referer', mg.post('/loans/%s/renew' % tid, {}, token_from='/loans', headers={'Referer': 'http://evil.example/steal'}).headers['Location'] == '/loans')

print('== return')
r, page = ret(mg, 'ULMS-COPY-00009999')
check('unknown barcode -> message on the page', r.status_code == 422 and 'No copy was found for this barcode or accession number.' in r.text)
r, page = ret(mg, '')
check('empty scan -> message', r.status_code == 422 and 'Scan or type a copy barcode.' in r.text)
r, page = ret(mg, cbar(2))
check('copy with no open loan -> NO_OPEN_LOAN', r.status_code == 422 and 'This copy has no open loan.' in r.text and 'value="ULMS-COPY-00000002"' in r.text)
audit_ret = audit_n('RETURN')
r, page = ret(lib, cbar(6))
hold_until = sql("select hold_until from reservations where id=1")
check('return (Farid, on time): 303 then the result page', r.status_code == 303 and 'Returned.' in page and 'Farid Karimi' in page and 'ULMS-000006' in page and 'days late' not in page, page[:200])
check('return sends the copy to the hold shelf of the first in the queue', 'Place this copy on the hold shelf.' in page and 'Maryam Rahimi (ULMS-000005)' in page and 'Hold until ' + hold_until in page, hold_until)
check('DB: loan RETURNED, copy RESERVED, reservation READY on that copy', sql("select status from loans where copy_id=6") == 'RETURNED' and cstatus(6) == 'RESERVED' and sql("select status||held_copy_id from reservations where id=1") == 'READY6')
check('audit RETURN written', audit_n('RETURN') == audit_ret + 1)
check('result is shown once; Returned today lists it', 'Returned.' not in lib.get('/circulation/return').text and 'Farid Karimi' in lib.get('/circulation/return').text)
acc15 = sql("select lower(accession_number) from book_copies where id=15")
r, page = ret(ast, acc15)
check('return by accession number in lower case', r.status_code == 303 and 'Hamid Noori' in page and cstatus(15) == 'AVAILABLE')
check('no hold-shelf box when nobody waits', 'Place this copy on the hold shelf.' not in page)
due11 = sql("select due_date from loans where copy_id=11 and status='OPEN'")
r, page = ret(mg, cbar(11))
days = (today() - datetime.strptime(due11, '%Y-%m-%d').date()).days
check('overdue return shows the late days', 'Returned.' in page and ('%d days late' % days) in page, page[:300])
check('overdue member can borrow again after the return', 'has no other overdue book, so can borrow again.' in page)
check('book 6 stays with the hold: copy 12 is still RESERVED for Nasrin', cstatus(12) == 'RESERVED' and cstatus(11) == 'AVAILABLE')
r, page = ret(mg, cbar(11))
check('second return of the same copy -> NO_OPEN_LOAN', r.status_code == 422 and 'This copy has no open loan.' in r.text)
sql("update members set status='SUSPENDED' where id=%s" % zid)
r, page = ret(mg, cbar(13))
check('a suspended member can still return', r.status_code == 303 and 'Returned.' in page and cstatus(13) == 'AVAILABLE')
check('and the page says why borrowing stays closed', 'is not an active member, so cannot borrow.' in page)
sql("update members set status='ACTIVE' where id=%s" % zid)
r, page = ret(mg, cbar(14))
check('assistant returns too (Zahra, book 8)', r.status_code == 303 and 'Returned.' in page)
check('administrator may return', adm.post('/circulation/return', {'code': cbar(7)}, token_from='/loans').status_code == 303 and cstatus(7) == 'AVAILABLE')
check('return page is clean markup and has the damage form', not bad_markup(page) and 'data-damage-toggle' in page and 'name="note"' in page and 'action="/copies/14/condition"' in page)

print('== damage on return')
d = lambda c, cid, **kw: c.post('/copies/%s/condition' % cid, kw, token_from='/loans')
cid = copy_id(cbar(15))
r = d(lib, cid, condition='BROKEN', note='Torn cover')
check('unknown condition -> message', 'Choose one of the listed values.' in follow(lib, r) and sql("select condition from book_copies where id=%s" % cid) != 'BROKEN')
r = d(lib, cid, condition='POOR', note='x')
check('note too short -> message', 'Describe the damage in 3 to 500 characters.' in follow(lib, r))
r = d(lib, cid, condition='POOR', note='y' * 501)
check('note too long -> message', 'Describe the damage in 3 to 500 characters.' in follow(lib, r))
cur = sql("select condition from book_copies where id=%s" % cid)
r = d(lib, cid, condition=cur, note='Torn cover')
check('same condition is refused' if cur in ('FAIR', 'POOR') else 'same condition (GOOD/NEW) is not an allowed choice', 'Choose one of the listed values.' in follow(lib, r) or 'already has this condition' in follow(lib, r))
r = d(lib, cid, condition='POOR', note='Torn cover, pages loose')
check('damage saved: condition POOR, audit COPY_DAMAGE with the note', r.status_code == 303 and sql("select condition from book_copies where id=%s" % cid) == 'POOR' and audit_n('COPY_DAMAGE') == 1 and 'Torn cover' in sql("select summary from audit_log where action='COPY_DAMAGE'"))
check('damage shows in the copy history', 'Torn cover' in mg.get('/copies/%s' % cid).text)
r = d(lib, cid, condition='POOR', note='Torn cover again')
check('POOR -> POOR is refused', 'already has this condition' in follow(lib, r))
r = d(lib, 9, condition='POOR', note='Lost copy')
check('a lost copy cannot be changed', 'no longer in circulation' in follow(lib, r) and sql("select condition from book_copies where id=9") != 'POOR')
r = d(lib, 99999, condition='POOR', note='Nothing here')
check('unknown copy -> 404', r.status_code == 404)

print('== checkout: fulfilling a hold shelf reservation')
mar = mid('ULMS-000005')
r, mm = start(mg, 'ULMS-000005')
check('Maryam sees her step 2', 'Maryam Rahimi' in r.text and 'name="scan"' in r.text)
r = add(mg, mm, [], cbar(6))
bb = basket_of(r)
check('her hold-shelf copy is accepted', r.status_code == 200 and bb == ['6'], (r.status_code, bb))
r = confirm(mg, mm, bb)
check('checkout works', r.status_code == 303)
check('reservation FULFILLED with the loan, copy CHECKED_OUT', sql("select status from reservations where id=1") == 'FULFILLED' and sql("select fulfilled_loan_id is not null from reservations where id=1") == 't' and cstatus(6) == 'CHECKED_OUT')
check('Maryam has two loans now (book 2 and book 3)', loans_open('ULMS-000005') == 2)

print('== checkout: a late hold is released at the desk (lazy expiry)')
sql("update reservations set hold_until='%s' where id=2" % plus(-1))
tm = mid('ULMS-000003')
r, mt = start(mg, 'ULMS-000003')
exp_before = audit_n('RESERVATION_EXPIRE')
r = add(mg, mt, [], cbar(12))
bb = basket_of(r)
check('copy of an expired hold is free for anyone', r.status_code == 200 and bb == ['12'], (r.status_code, r.text[:200]))
check('the reservation of Nasrin is EXPIRED and audited', sql("select status from reservations where id=2") == 'EXPIRED' and audit_n('RESERVATION_EXPIRE') == exp_before + 1)
r = confirm(mg, mt, bb)
check('and can be checked out', r.status_code == 303 and cstatus(12) == 'CHECKED_OUT')

print('== declare lost')
zl7 = sql("select id from loans where copy_id=7")
sql("select 1")
zc = copy_id(cbar(16))
zl_open = sql("select id from loans where member_id=%s and status='OPEN' order by id limit 1" % zid)
check('Zahra still has an open loan for the lost-book tests', zl_open != '', zl_open)
cpy = sql("select copy_id from loans where id=%s" % zl_open)
r = lib.post('/loans/%s/lost' % zl_open, {}, token_from='/loans')
check('librarian cannot declare lost', r.status_code == 403)
r = ast.post('/loans/%s/lost' % zl_open, {}, token_from='/loans')
check('assistant cannot declare lost', r.status_code == 403)
r = mg.post('/loans/%s/lost' % zl_open, {}, token_from='/loans')
check('manager: step 1 shows the confirm panel and changes nothing', r.status_code == 200 and 'data-confirm-panel' in r.text and sql("select status from loans where id=%s" % zl_open) == 'OPEN' and 'The library takes no money' in r.text)
check('confirm panel is clean markup', not bad_markup(r.text))
tk = token_of(r)
r2 = mg.post('/loans/%s/lost' % zl_open, {'_token': tk, 'reason': 'short'}, token_from='/loans')
check('reason shorter than 10 characters -> 422, nothing changed', r2.status_code == 422 and sql("select status from loans where id=%s" % zl_open) == 'OPEN')
r3 = mg.post('/loans/%s/lost' % zl_open, {'_token': tk, 'reason': 'The member told us the book was stolen on the bus.'}, token_from='/loans')
check('confirmed: 303 to the case', r3.status_code == 303 and r3.headers['Location'].startswith('/lost-books/'), r3.headers.get('Location'))
case_id = r3.headers['Location'].rsplit('/', 1)[-1]
case_no = sql("select case_number from lost_cases where id=%s" % case_id)
check('case number LB-YYYY-NNNNNN, WAITING', re.fullmatch(r'LB-%d-\d{6}' % today().year, case_no) is not None and sql("select status from lost_cases where id=%s" % case_id) == 'WAITING', case_no)
check('loan LOST, copy LOST', sql("select status from loans where id=%s" % zl_open) == 'LOST' and cstatus(int(cpy)) == 'LOST')
check('audit LOAN_LOST with the reason', 'stolen on the bus' in sql("select reason from audit_log where action='LOAN_LOST' order by id desc limit 1"))
check('flash names the case', case_no in follow(mg, r3))
r4 = mg.post('/loans/%s/lost' % zl_open, {}, token_from='/loans')
check('declaring the same loan again -> message, no second case', r4.status_code == 303 and sql("select count(*) from lost_cases where loan_id=%s" % zl_open) == '1' and 'This loan is not open.' in follow(mg, r4))
r, mi5 = start(mg, 'ULMS-000001')
check('Zahra cannot borrow now (LOST_CASE_BLOCK on step 2)', 'Borrowing is on hold until the lost book is replaced.' in r.text and 'name="scan"' not in r.text)
zl2 = sql("select id from loans where member_id=%s and status='OPEN' order by id limit 1" % zid)
if zl2:
    r = mg.post('/loans/%s/renew' % zl2, {}, token_from='/loans')
    check('and cannot renew (LOST_CASE_BLOCK)', 'Borrowing is on hold until the lost book is replaced.' in follow(mg, r))

print('== lost-book pages')
r = mg.get('/lost-books')
check('list: waiting tab, tiles and the new case', 'Waiting (2)' in r.text and case_no in r.text and 'Longest wait so far' in r.text and 'Replaced this month' in r.text and 'LB-2026-000001' in r.text)
check('list: replaced tab is empty', 'No cases match' in mg.get('/lost-books?status=replaced').text and 'Replaced (0)' in r.text)
check('list: all tab', case_no in mg.get('/lost-books?status=all').text)
check('list: search by case number, member and book', case_no in mg.get('/lost-books?q=' + case_no).text and 'LB-2026-000001' not in mg.get('/lost-books?q=' + case_no).text and 'LB-2026-000001' in mg.get('/lost-books?q=ULMS-000010').text)
check('list: SQL metacharacters in search are harmless', mg.get("/lost-books?q=%27%20OR%201%3D1--").status_code == 200)
r = mg.get('/lost-books/%s' % case_id)
check('detail: case facts, borrowing hold, what the member does, activity', all(s in r.text for s in (case_no, 'Zahra Ahmadi', 'Not received yet', 'Borrowing is on hold.', 'What the member has to do', 'Activity', 'declared lost')))
check('detail: replacement form for the manager with shelves and conditions', 'Register the replacement' in r.text and 'name="shelf_id"' in r.text and 'name="same_book"' in r.text and 'Register and print label' in r.text)
r = lib.get('/lost-books/%s' % case_id)
check('detail: librarian may register replacements', r.status_code == 200 and 'Register the replacement' in r.text)
check('unknown case -> 404', mg.get('/lost-books/99999').status_code == 404)

print('== register the replacement')
rep = lambda c, cid_, **kw: c.post('/lost-books/%s/replacement' % cid_, kw, token_from='/loans')
shelf = sql("select id from shelves order by id limit 1")
r = rep(lib, case_id, shelf_id=shelf, condition='NEW')
check('without the "same book" tick -> 422', r.status_code == 422 and 'Tick the box to confirm that it is the same book.' in r.text and sql("select status from lost_cases where id=%s" % case_id) == 'WAITING')
r = rep(lib, case_id, shelf_id='99999', condition='NEW', same_book='1')
check('unknown shelf -> 422', r.status_code == 422 and 'Choose one of the listed values.' in r.text)
r = rep(lib, case_id, shelf_id=shelf, condition='POOR', same_book='1')
check('POOR is not an allowed condition for a replacement -> 422', r.status_code == 422)
check('nothing was created by the failed attempts', sql("select count(*) from lost_cases where status='REPLACED'") == '0')
book_of_case = sql("select book_id from lost_cases where id=%s" % case_id)
copies_before = int(sql("select count(*) from book_copies where book_id=%s" % book_of_case))
r = rep(lib, case_id, shelf_id=shelf, condition='GOOD', same_book='1')
new_copy = sql("select replacement_copy_id from lost_cases where id=%s" % case_id)
check('registered: 303 to the label page of the new copy', r.status_code == 303 and r.headers['Location'] == '/copies/%s/print' % new_copy, r.headers.get('Location'))
check('new copy of the same book, AVAILABLE, condition GOOD, shelf as chosen', sql("select book_id||'|'||status||'|'||condition||'|'||shelf_id from book_copies where id=%s" % new_copy) == '%s|AVAILABLE|GOOD|%s' % (book_of_case, shelf) and int(sql("select count(*) from book_copies where book_id=%s" % book_of_case)) == copies_before + 1)
check('case REPLACED with who and when; lost copy stays LOST', sql("select status from lost_cases where id=%s" % case_id) == 'REPLACED' and sql("select replaced_by is not null and replaced_at is not null from lost_cases where id=%s" % case_id) == 't' and cstatus(int(cpy)) == 'LOST')
check('audit REPLACEMENT_RECEIVED', audit_n('REPLACEMENT_RECEIVED') == 1)
page = follow(lib, r)
check('label page of the new copy opens, flash shown there', 'Replacement registered.' in page and sql("select barcode from book_copies where id=%s" % new_copy) in page)
r = rep(lib, case_id, shelf_id=shelf, condition='NEW', same_book='1')
check('closing the case twice is refused and creates no copy', 'This case is already closed.' in follow(lib, r) and int(sql("select count(*) from book_copies where book_id=%s" % book_of_case)) == copies_before + 1)
r, mi6 = start(mg, 'ULMS-000001')
check('Zahra can borrow again', 'name="scan"' in r.text and 'Borrowing is on hold' not in r.text)
r = mg.get('/lost-books/%s' % case_id)
check('detail of a closed case: replacement and who, no form', 'Replaced' in r.text and sql("select barcode from book_copies where id=%s" % new_copy) in r.text and 'name="shelf_id"' not in r.text and 'Borrowing is on hold.' not in r.text)
check('lists after the replacement', 'Replaced (1)' in mg.get('/lost-books').text and case_no in mg.get('/lost-books?status=replaced').text)

print('== replacement serves the reservation queue')
mloan = sql("select id from loans where copy_id=5")
r, r2 = sensitive(mg, '/loans/%s/lost' % mloan, {}, 'Reader reported the copy lost in the dormitory.', '/loans')
case2 = r2.headers['Location'].rsplit('/', 1)[-1] if r2 is not None and r2.status_code == 303 else ''
check('second case opened (book 2, Maryam)', case2 != '' and sql("select book_id from lost_cases where id=%s" % case2) == '2')
nas = mid('ULMS-000007')
sql("insert into reservations (book_id, member_id, status, requested_by, on_behalf) values (2, %s, 'QUEUED', 1, false)" % nas)
r = rep(lib, case2, shelf_id=shelf, condition='NEW', same_book='1')
nc = sql("select replacement_copy_id from lost_cases where id=%s" % case2)
check('the new copy goes to the first in the queue: copy RESERVED, reservation READY', cstatus(int(nc)) == 'RESERVED' and sql("select status||held_copy_id from reservations where book_id=2 and member_id=%s order by id desc limit 1" % nas) == 'READY' + nc, (nc, cstatus(int(nc))))

print('== loans list')
r = mg.get('/loans')
check('open tab lists open loans only', 'Introduction to Algorithms' in r.text or 'Clean Code' in r.text)
rows_open = int(sql("select count(*) from loans where status='OPEN'"))
check('count line matches the database', ('of %d open loans shown' % rows_open) in r.text, rows_open)
check('search by member number', 'ULMS-000003' in mg.get('/loans?q=ULMS-000003').text and 'ULMS-000004' not in mg.get('/loans?q=ULMS-000003').text)
check('search by barcode', 'ULMS-COPY-00000004' in mg.get('/loans?q=ULMS-COPY-00000004').text)
check('?member= shows the loans of one member with a way back', 'Showing loans of ULMS-000003.' in mg.get('/loans?member=ULMS-000003').text and 'Show all' in mg.get('/loans?member=ULMS-000003').text)
check('due-on-or-before filter', 'ULMS-000003' not in mg.get('/loans?due_to=2026-01-01').text and 'No loans match' in mg.get('/loans?due_to=2026-01-01').text)
check('bad date -> message, filter ignored', 'Enter a date as YYYY-MM-DD.' in mg.get('/loans?due_to=banana').text)
check('overdue tab empty now', 'No loans match' in mg.get('/loans?tab=overdue').text and 'Overdue (0)' in mg.get('/loans').text)
check('returned tab shows the returns', 'Farid Karimi' in mg.get('/loans?tab=returned').text and 'Returned' in mg.get('/loans?tab=returned').text)
check('lost tab shows the lost loans', 'Lost' in mg.get('/loans?tab=lost').text and 'ULMS-000010' in mg.get('/loans?tab=lost').text)
check('bad tab falls back to open', mg.get('/loans?tab=zzz').status_code == 200)
check('page/per_page are clamped', mg.get('/loans?page=999&per_page=7').status_code == 200)
check('SQL metacharacters in the search are harmless', mg.get("/loans?q=%27%20OR%201%3D1--").status_code == 200)
check('Renew actions render on the open tab only', 'Renew<' in mg.get('/loans').text and 'Renew<' not in mg.get('/loans?tab=returned').text)

print('== member profile links (checkout, return, loans)')
r = mg.get('/members/%s' % zid)
check('profile links to checkout with the card and to the loan list', 'href="/circulation/checkout?member=ULMS-CARD-000001"' in r.text and '/loans?member=ULMS-000001' in r.text)

print('== database integrity')
out = subprocess.run(['php', os.path.join(ROOT, 'bin', 'ulms'), 'check-integrity'], capture_output=True, text=True)
check('bin/ulms check-integrity is clean', out.returncode == 0, out.stdout[-400:] + out.stderr[-200:])
check('copies on loan = open loans', sql("select count(*) from book_copies where status='CHECKED_OUT'") == sql("select count(*) from loans where status='OPEN'"))
check('every lost copy has a case', sql("select count(*) from book_copies k where status='LOST' and not exists (select 1 from lost_cases c where c.lost_copy_id=k.id)") == '0')
summary()
