"""Reservations and dashboard tests: Dashboard, Reservations, ReservationCreate, the member's Reserve button, queue and hold shelf.
Env: /home/claude/env_res.sh (rebuild the DB first: mkdb.sh ulms_res). Needs a server on ULMS_BASE and psql access as postgres."""
import os, re, subprocess, sys
from datetime import datetime, timedelta, timezone
sys.path.insert(0, os.path.dirname(__file__))
from ulmstest import Client, check, summary

DB = os.environ.get('DB_NAME', 'ulms_res')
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
    return int(sql("select id from members where member_number='%s'" % number))


def audit_n(code):
    return int(sql("select count(*) from audit_log where action='%s'" % code))


def cstatus(n):
    return sql("select status from book_copies where id=%d" % n)


def rstatus(i):
    return sql("select status from reservations where id=%d" % i)


def rid(number, book):
    return int(sql("select id from reservations where member_id=(select id from members where member_number='%s') and book_id=%d order by id desc limit 1" % (number, book)))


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


def tile(html, label):
    m = re.search(r'<b[^>]*>(\d+)</b><span>%s</span>' % re.escape(label), html)
    return int(m.group(1)) if m else None


def ret(c, code):
    r = c.post('/circulation/return', {'code': code}, token_from='/reservations')
    return r, follow(c, r)


def reserve_own(c, book):
    r = c.post('/catalog/%d/reserve' % book, {}, token_from='/me')
    return r, follow(c, r)


def reserve_for(c, code, book, q=''):
    return c.post('/reservations/create', {'member_code': code, 'book_id': str(book) if book else '', 'q': q}, token_from='/reservations')


print('== route x role matrix (expectations from SRS table 3.1)')
routes = [('GET', '/dashboard', 'dashboard.view'), ('GET', '/reservations', 'reservation.view'), ('GET', '/reservations?tab=expired', 'reservation.view'),
          ('GET', '/reservations/create', 'reservation.create_any'), ('POST', '/reservations/create', 'reservation.create_any'),
          ('POST', '/reservations/99999/cancel', 'reservation.cancel'), ('POST', '/catalog/99999/reserve', 'reservation.create_own')]
for m, p, perm in routes:
    r = anon.get(p) if m == 'GET' else anon.post(p, {}, csrf=False)
    check('anonymous %s %s -> login/419' % (m, p), (m == 'GET' and r.status_code == 302 and r.headers['Location'].startswith('/login')) or (m == 'POST' and r.status_code in (302, 419)), r.status_code)
    for code, c in clients.items():
        r = c.get(p) if m == 'GET' else c.post(p, {}, token_from='/me' if code == 'MEM' else '/loans')
        if code in PERMS[perm]:
            check('%s %s %s allowed' % (code, m, p), r.status_code in (200, 303, 404, 422), r.status_code)
        else:
            check('%s %s %s forbidden' % (code, m, p), r.status_code == 403, r.status_code)

print('== pages: layout and no inline style/script')
for who, c in (('MGR', mg), ('LIB', lib), ('AST', ast), ('ADM', adm)):
    r = c.get('/dashboard')
    check('%s /dashboard is clean markup' % who, r.status_code == 200 and not bad_markup(r.text))
for who, c in (('MGR', mg), ('LIB', lib), ('AST', ast), ('ADM', adm)):
    for p in ('/reservations', '/reservations?tab=fulfilled', '/reservations?tab=expired', '/reservations?tab=cancelled', '/reservations?tab=nonsense'):
        r = c.get(p)
        check('%s %s is clean markup' % (who, p), r.status_code == 200 and not bad_markup(r.text))
for p in ('/reservations/create', '/reservations/create?member_code=ULMS-000001', '/reservations/create?member_code=ULMS-000001&q=clean'):
    r = lib.get(p)
    check('LIB %s is clean markup' % p, r.status_code == 200 and not bad_markup(r.text))
check('the new-reservation page loads its own script and style', 'm-reservations.js' in lib.get('/reservations/create?member_code=ULMS-000001').text and 'm-reservations.css' in lib.get('/reservations').text)

print('== dashboard: counters equal the database, links follow permissions')
r = mg.get('/dashboard')
db_ready = int(sql("select count(*) from reservations where status='READY'"))
db_over = int(sql("select count(*) from loans where status='OPEN' and due_date < current_date + 0 and due_date < '%s'" % today()))
db_lost = int(sql("select count(*) from lost_cases where status='WAITING'"))
db_due = int(sql("select count(*) from loans where status='OPEN' and due_date = '%s'" % today()))
check('tile Ready for pickup = %d' % db_ready, tile(r.text, 'Ready for pickup') == db_ready, tile(r.text, 'Ready for pickup'))
check('tile Overdue loans = %d' % db_over, tile(r.text, 'Overdue loans') == db_over, tile(r.text, 'Overdue loans'))
check('tile Lost books waiting = %d' % db_lost, tile(r.text, 'Lost books waiting for replacement') == db_lost)
check('tile Due today = %d' % db_due, tile(r.text, 'Due today') == db_due)
check('tile Checked out / Returned today are numbers', tile(r.text, 'Checked out today') is not None and tile(r.text, 'Returned today') is not None)
check('overdue table names the overdue member', 'Khalid Safi' in r.text and 'ULMS-COPY-00000011' in r.text)
check('hold shelf lists the held reservation', 'Nasrin Wardak' in r.text and 'Operating System Concepts' in r.text)
check('manager sees quick actions, lost-books tile link and audit link', all(x in r.text for x in ('href="/circulation/checkout"', 'href="/lost-books"', 'href="/audit"', 'href="/reservations/create"')))
r = ast.get('/dashboard')
check('assistant dashboard: check out and reservations, but no lost-books link', 'href="/circulation/checkout"' in r.text and 'href="/reservations"' in r.text and 'href="/lost-books"' not in r.text)
r = lib.get('/dashboard')
check('librarian dashboard links to lost books', 'href="/lost-books"' in r.text)
r = adm.get('/dashboard')
check('administrator dashboard has no check-out quick action', 'href="/circulation/checkout"' not in r.text and 'href="/reservations/create"' not in r.text)

print('== reservations list')
r = mg.get('/reservations')
check('list shows both demo reservations', 'Nasrin Wardak' in r.text and 'Maryam Rahimi' in r.text)
check('ready row: badge, hold-until date and Check out link to the member', 'Ready for pickup' in r.text and 'Hold until ' in r.text and 'href="/circulation/checkout?member=ULMS-000007"' in r.text)
check('queued row: Queued no. 1 and made by the member', 'Queued · no. 1' in r.text and 'The member' in r.text and 'Desk · Sana Karimi' in r.text)
check('manager can cancel (sensitive form)', r.text.count('data-sensitive') >= 2)
r = ast.get('/reservations')
check('assistant sees the list but no Cancel', 'Nasrin Wardak' in r.text and '>Cancel<' not in r.text and 'data-sensitive' not in r.text)
check('assistant keeps the Check out link', 'href="/circulation/checkout?member=ULMS-000007"' in r.text)
r = adm.get('/reservations')
check('administrator sees the list without New reservation, Check out or Cancel', 'Nasrin Wardak' in r.text and 'href="/reservations/create"' not in r.text and 'Check out' not in r.text and 'data-sensitive' not in r.text)
check('empty tabs say so', 'No reservations here' in mg.get('/reservations?tab=expired').text)

print('== member reserves for self (AT: reserve when every copy is out)')
n0 = audit_n('RESERVATION_CREATE')
r, page = reserve_own(mem, 2)
check('Zahra reserves Clean Code -> redirect back to the book', r.status_code == 303 and r.headers['Location'] == '/catalog/2', r.status_code)
check('flash says she is number 1 in the queue', 'You are number 1 in the queue.' in page, re.findall(r'class="al[^"]*".*?</div>', page, re.S)[:1])
z_res = rid('ULMS-000001', 2)
check('row is QUEUED, made by the member (not on behalf)', rstatus(z_res) == 'QUEUED' and sql("select on_behalf from reservations where id=%d" % z_res) == 'f')
check('audit RESERVATION_CREATE written', audit_n('RESERVATION_CREATE') == n0 + 1)
check('the book page now shows her place in the queue', 'Your place in the queue: 1.' in mem.get('/catalog/2').text)
check('/me lists the reservation', 'Clean Code' in mem.get('/me').text)
r, page = reserve_own(mem, 2)
check('second reservation of the same book is refused (one active reservation per member and book)', 'There is already an active reservation for this book.' in page and int(sql("select count(*) from reservations where book_id=2")) == 1)
r, page = reserve_own(mem, 1)
check('book 1 has copies on the shelf -> COPY_AVAILABLE', 'A copy is available now. Check it out instead.' in page and int(sql("select count(*) from reservations where book_id=1")) == 0)
sql("update books set is_active=false where id=12")
r, page = reserve_own(mem, 12)
check('inactive title -> TITLE_INACTIVE', 'This title is inactive.' in page)
sql("update books set is_active=true where id=12")
sql("insert into books (title, language, publication_year) values ('Reservation Test Book Without Copies','en',2020)")
nb = int(sql("select id from books where title='Reservation Test Book Without Copies'"))
r, page = reserve_own(mem, nb)
check('title without circulating copy -> NO_CIRCULATING_COPY', 'No copy of this book is in circulation.' in page)
r = mem.post('/catalog/99999/reserve', {}, token_from='/me')
check('unknown title -> 404', r.status_code == 404, r.status_code)
for who in ('LIB', 'AST', 'MGR', 'ADM'):
    r = clients[who].post('/catalog/2/reserve', {}, token_from='/loans')
    check('%s cannot use the member button' % who, r.status_code == 403, r.status_code)
bil = Client()
if bil.login('bilal.sadat@university.edu', PW).status_code == 303:
    r = bil.post('/catalog/3/reserve', {}, token_from='/me')
    page = follow(bil, r)
    check('suspended member cannot reserve', 'This membership is not active.' in page and rstatus(rid('ULMS-000005', 3)) == 'QUEUED' and int(sql("select count(*) from reservations where member_id=%d" % mid('ULMS-000008'))) == 0, page[:200])
else:
    check('suspended member cannot reserve (sign-in refused, so nothing to reserve with)', True)

print('== staff reserve for a member (card scan)')
r = lib.get('/reservations/create?member_code=ULMS-000004')
check('step 2 shows the member, the titles and the summary', all(x in r.text for x in ('Hamid Noori', 'Card active', 'Membership active', 'Clean Code', 'id="resform"', 'name="book_id"')))
r = lib.get('/reservations/create?member_code=ULMS-000004&q=algorithms')
check('searching a title with copies on the shelf shows why it cannot be reserved', 'A copy is available now. Check it out instead.' in r.text and 'disabled' in r.text)
r = lib.get('/reservations/create?member_code=NOPE-123')
check('unknown card or member number -> 422 with a message', r.status_code == 422 and 'role="alert"' in r.text)
r = reserve_for(lib, 'ULMS-000004', None)
check('no title chosen -> 422', r.status_code == 422 and 'Choose a title to reserve.' in r.text)
n1 = audit_n('RESERVATION_CREATE')
r = reserve_for(lib, 'ULMS-000004', 2)
page = follow(lib, r)
check('librarian reserves Clean Code for Hamid -> back to the list', r.status_code == 303 and r.headers['Location'] == '/reservations')
check('flash: Reserved for Hamid Noori. Queue number 2.', 'Reserved for Hamid Noori. Queue number 2.' in page)
h_res = rid('ULMS-000004', 2)
check('row is QUEUED and on behalf, made by the librarian', rstatus(h_res) == 'QUEUED' and sql("select on_behalf from reservations where id=%d" % h_res) == 't' and sql("select u.email from reservations r join users u on u.id=r.requested_by where r.id=%d" % h_res) == 'sana.karimi@ulms.test')
check('audit RESERVATION_CREATE written', audit_n('RESERVATION_CREATE') == n1 + 1)
check('the list shows "Desk · Sana Karimi" and queue number 2', 'Desk · Sana Karimi' in lib.get('/reservations').text and 'Queued · no. 2' in lib.get('/reservations').text)
r = reserve_for(lib, 'ULMS-000004', 2)
check('same member and title again -> refused', r.status_code == 422 and 'There is already an active reservation for this book.' in r.text)
r = reserve_for(lib, 'ULMS-000003', 2)
check('member who holds a copy of the title -> DUPLICATE_TITLE_LOAN', r.status_code == 422 and 'This member already has a copy of this book.' in r.text)
r = reserve_for(lib, 'ULMS-000001', 1)
check('title with a copy on the shelf -> COPY_AVAILABLE', r.status_code == 422 and 'A copy is available now. Check it out instead.' in r.text)
r = reserve_for(lib, 'ULMS-000008', 2)
check('suspended member -> MEMBER_INACTIVE', r.status_code == 422 and 'This membership is not active.' in r.text)
r = reserve_for(lib, 'ULMS-000009', 2)
check('member whose membership has ended -> MEMBER_INACTIVE', r.status_code == 422 and 'This membership is not active.' in r.text)
r = lib.get('/reservations/create?member_code=ULMS-000009')
check('step 2 for an ended membership says so and disables Reserve', 'Membership not active' in r.text and re.search(r'<button class="btn" type="submit" form="resform" disabled', r.text) is not None)
check('a failed attempt creates nothing', int(sql("select count(*) from reservations where book_id=2")) == 2)
r = reserve_for(lib, 'ULMS-000004', 99999)
check('unknown title id from a forged form -> refused, nothing created', r.status_code in (404, 422) and int(sql("select count(*) from reservations where book_id=99999")) == 0, r.status_code)
r = ast.post('/reservations/create', {'member_code': 'ULMS-000010', 'book_id': '3'}, token_from='/reservations')
check('assistant can reserve for a member as well', r.status_code == 303 and sql("select on_behalf from reservations where book_id=3 and member_id=%d" % mid('ULMS-000010')) == 't')
check('Hamid sees it in his own account', 'Clean Code' in (lambda c: (c.login('hamid.noori@university.edu', PW), c.get('/me'))[1])(Client()).text)

print('== queue and hold shelf: allocation on return')
t_res = None
r = lib.post('/reservations/create', {'member_code': 'ULMS-000006', 'book_id': '3'}, token_from='/reservations')
check('member with a loan on the title cannot join its queue', r.status_code == 422 and 'This member already has a copy of this book.' in r.text)
# Clean Code: queue is Zahra (1), Hamid (2). Copy 4 comes back from Tahmina -> Zahra is served.
n2 = audit_n('RESERVATION_READY')
r, page = ret(lib, 'ULMS-COPY-00000004')
check('return of copy 4 succeeds', r.status_code == 303)
check('first in the queue (Zahra) is READY with copy 4 held', rstatus(z_res) == 'READY' and sql("select held_copy_id from reservations where id=%d" % z_res) == '4' and cstatus(4) == 'RESERVED')
check('hold ends in the policy period (3 days)', sql("select hold_until from reservations where id=%d" % z_res) == plus(3), sql("select hold_until from reservations where id=%d" % z_res))
check('the second in the queue is still QUEUED', rstatus(h_res) == 'QUEUED')
check('audit RESERVATION_READY written', audit_n('RESERVATION_READY') == n2 + 1)
check('return page tells the staff the copy goes to the hold shelf', 'hold shelf' in page.lower() or 'Zahra Ahmadi' in page, page[:200])
check('the member sees "A copy is waiting for you"', 'A copy is waiting for you.' in mem.get('/catalog/2').text)
r = mg.get('/reservations')
check('list: Zahra ready, with the due date and a Check out link', 'Zahra Ahmadi' in r.text and 'href="/circulation/checkout?member=ULMS-000001"' in r.text)
check('dashboard hold shelf and tile follow', tile(mg.get('/dashboard').text, 'Ready for pickup') == int(sql("select count(*) from reservations where status='READY'")) and 'Zahra Ahmadi' in mg.get('/dashboard').text)

print('== queue order skips a member who is no longer eligible')
r = lib.post('/reservations/create', {'member_code': 'ULMS-000003', 'book_id': '2'}, token_from='/reservations')
tah_res = rid('ULMS-000003', 2)
check('Tahmina (returned her copy) joins the queue behind Hamid (no. 2 among those waiting; Zahra already holds a copy)', r.status_code == 303 and rstatus(tah_res) == 'QUEUED' and 'Queued · no. 2' in mg.get('/reservations').text)
sql("update members set status='SUSPENDED' where member_number='ULMS-000004'")
r, page = ret(lib, 'ULMS-COPY-00000005')
check('return of copy 5 succeeds', r.status_code == 303)
check('suspended Hamid is skipped, Tahmina gets copy 5', rstatus(tah_res) == 'READY' and sql("select held_copy_id from reservations where id=%d" % tah_res) == '5' and cstatus(5) == 'RESERVED')
check('Hamid keeps his place (still QUEUED or reverted, never READY)', rstatus(h_res) in ('QUEUED',))
sql("update members set status='ACTIVE' where member_number='ULMS-000004'")

print('== cancel (librarian or manager, with a reason)')
check('assistant cannot cancel', ast.post('/reservations/%d/cancel' % z_res, {}, token_from='/reservations').status_code == 403)
check('member cannot cancel', mem.post('/reservations/%d/cancel' % z_res, {}, token_from='/me').status_code == 403)
r = lib.post('/reservations/%d/cancel' % z_res, {}, token_from='/reservations')
check('step 1 shows the confirmation with the member, book and status', r.status_code == 200 and 'Cancel this reservation?' in r.text and 'Zahra Ahmadi' in r.text and 'Clean Code' in r.text and 'Ready for pickup' in r.text and 'data-confirm-panel' in r.text)
check('step 1 changed nothing', rstatus(z_res) == 'READY')
r1, r2 = sensitive(lib, '/reservations/%d/cancel' % z_res, {}, 'short', '/reservations')
check('a reason shorter than 10 characters is refused and nothing changes', rstatus(z_res) == 'READY' and r2 is not None and r2.status_code in (200, 422), r2.status_code if r2 is not None else None)
n3 = audit_n('RESERVATION_CANCEL')
r1, r2 = sensitive(lib, '/reservations/%d/cancel' % z_res, {}, 'The member asked at the desk to cancel.', '/reservations')
check('with a good reason the reservation is cancelled', r2 is not None and r2.status_code == 303 and rstatus(z_res) == 'CANCELLED', r2.status_code if r2 is not None else None)
check('Reservation cancelled. is shown', 'Reservation cancelled.' in follow(lib, r2))
check('audit RESERVATION_CANCEL carries the reason', audit_n('RESERVATION_CANCEL') == n3 + 1 and 'The member asked at the desk to cancel.' in sql("select reason from audit_log where action='RESERVATION_CANCEL' order by id desc limit 1"))
check('the freed copy 4 goes to the next member in the queue (Hamid)', rstatus(h_res) == 'READY' and sql("select held_copy_id from reservations where id=%d" % h_res) == '4' and cstatus(4) == 'RESERVED')
r1, r2 = sensitive(mg, '/reservations/%d/cancel' % z_res, {}, 'Trying to cancel it a second time.', '/reservations')
check('cancelling a closed reservation is refused with a message', r2 is None and 'This reservation is no longer active.' in follow(mg, r1), r1.status_code)
check('and it is still CANCELLED', rstatus(z_res) == 'CANCELLED')
check('Cancelled tab lists it', 'Zahra Ahmadi' in mg.get('/reservations?tab=cancelled').text)
r1, r2 = sensitive(mg, '/reservations/%d/cancel' % int(sql("select id from reservations where member_id=%d and book_id=3" % mid('ULMS-000010'))), {}, 'Duplicate request from the desk, removing it.', '/reservations')
check('manager cancels a QUEUED reservation (no copy held)', r2 is not None and r2.status_code == 303 and rstatus(int(sql("select id from reservations where member_id=%d and book_id=3" % mid('ULMS-000010')))) == 'CANCELLED')

print('== check out fulfils the reservation')
def co(c, **data):
    return c.post('/circulation/checkout', data, token_from='/reservations')
r = co(lib, action='member', member='ULMS-000004')
m = re.search(r'name="member_id" value="(\d+)"', r.text)
mid4 = m.group(1) if m else None
r = co(lib, action='add', member_id=mid4, scan='ULMS-COPY-00000004')
check('Hamid\'s held copy goes into the basket', 'ULMS-COPY-00000004' in r.text and r.status_code == 200)
r = co(lib, action='confirm', member_id=mid4, **{'copy_ids[]': ['4']})
check('checkout confirmed', r.status_code == 303)
check('reservation is FULFILLED and the copy is CHECKED_OUT', rstatus(h_res) == 'FULFILLED' and cstatus(4) == 'CHECKED_OUT')
check('Fulfilled tab lists it', 'Hamid Noori' in mg.get('/reservations?tab=fulfilled').text)

print('== nightly expiry (bin/ulms expire-reservations)')
def job():
    return subprocess.run(['php', os.path.join(ROOT, 'bin', 'ulms'), 'expire-reservations'], capture_output=True, text=True, cwd=ROOT)
sql("update reservations set hold_until='%s' where id=2" % plus(-1))
check('nothing expired yet while another hold is current', rstatus(tah_res) == 'READY')
n4 = audit_n('RESERVATION_EXPIRE')
j = job()
check('job exits 0 and reports one expiry', j.returncode == 0 and 'expired=1' in j.stdout, j.stdout + j.stderr)
check('Nasrin\'s hold is EXPIRED and copy 12 is free again', rstatus(2) == 'EXPIRED' and cstatus(12) == 'AVAILABLE')
check('audit RESERVATION_EXPIRE written by SYSTEM', audit_n('RESERVATION_EXPIRE') == n4 + 1 and sql("select actor_type from audit_log where action='RESERVATION_EXPIRE' order by id desc limit 1") == 'SYSTEM', sql("select actor_type from audit_log where action='RESERVATION_EXPIRE' order by id desc limit 1"))
j = job()
check('running it again does nothing (idempotent)', j.returncode == 0 and 'expired=0' in j.stdout and audit_n('RESERVATION_EXPIRE') == n4 + 1, j.stdout)
check('Expired tab lists it; Tahmina\'s current hold is untouched', 'Nasrin Wardak' in mg.get('/reservations?tab=expired').text and rstatus(tah_res) == 'READY')
# an expiring hold passes the copy to the next member in the queue
sql("update reservations set hold_until='%s' where id=%d" % (plus(-1), tah_res))
r = lib.post('/reservations/create', {'member_code': 'ULMS-000010', 'book_id': '2'}, token_from='/reservations')
f_res = rid('ULMS-000010', 2)
check('Farid... (Ahmad Zia) queues behind the hold', r.status_code == 303 and rstatus(f_res) == 'QUEUED')
j = job()
check('expiry passes copy 5 to the next member in the queue', rstatus(tah_res) == 'EXPIRED' and rstatus(f_res) == 'READY' and sql("select held_copy_id from reservations where id=%d" % f_res) == '5' and cstatus(5) == 'RESERVED', j.stdout)

print('== member-facing wording and safety')
r = mem.get('/me')
check('member account shows no staff controls for reservations', 'data-sensitive' not in r.text and 'href="/reservations/create"' not in r.text)
for p in ('/reservations', '/reservations/create', '/dashboard'):
    check('member gets 403 on %s' % p, mem.get(p).status_code == 403)
check('long member_code is cut, not an error page', lib.get('/reservations/create?member_code=' + 'A' * 500).status_code == 422)
check('XSS in the title search is escaped', '<script>alert(1)</script>' not in lib.get('/reservations/create?member_code=ULMS-000004&q=%3Cscript%3Ealert(1)%3C%2Fscript%3E').text)

print('== integrity')
chk = subprocess.run(['php', os.path.join(ROOT, 'bin', 'ulms'), 'check-integrity'], capture_output=True, text=True, cwd=ROOT)
check('bin/ulms check-integrity is clean', chk.returncode == 0, chk.stdout[-400:] + chk.stderr[-200:])
r = mg.get('/dashboard')
check('after all changes the dashboard still equals the database', tile(r.text, 'Ready for pickup') == int(sql("select count(*) from reservations where status='READY'")))
summary()
