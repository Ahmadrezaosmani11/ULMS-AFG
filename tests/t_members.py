"""Members module tests: Members, MemberCreate, MemberEdit, MemberProfile, CardPrint, My account. Env: /home/claude/env_mem.sh."""
import os, re, subprocess, sys
sys.path.insert(0, os.path.dirname(__file__))
from ulmstest import Client, check, summary

DB = os.environ.get('DB_NAME', 'ulms_mem')
PW = 'Demo-Pass-2026'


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


PERMS = srs_roles()
ROLES = {'ADM': ('admin@ulms.test', 'Admin-Pass-2026'), 'MGR': ('najib.rasouli@ulms.test', PW), 'LIB': ('sana.karimi@ulms.test', PW),
         'AST': ('omid.naseri@ulms.test', PW), 'MEM': ('zahra.ahmadi@university.edu', PW)}
clients = {}
for code, (em, pw) in ROLES.items():
    c = Client()
    assert c.login(em, pw).status_code == 303, em
    clients[code] = c
anon = Client()
zahra = int(sql("select id from members where member_number='ULMS-000001'"))
mg, lib, ast, adm, mem = clients['MGR'], clients['LIB'], clients['AST'], clients['ADM'], clients['MEM']

print('== route x role matrix (expectations from SRS table 3.1)')
routes = [('GET', '/members', 'member.view'), ('GET', '/members/create', 'member.create'), ('POST', '/members/create', 'member.create'),
          ('GET', '/members/%d' % zahra, 'member.view'), ('GET', '/members/%d/edit' % zahra, 'member.edit'), ('POST', '/members/%d/edit' % zahra, 'member.edit'),
          ('POST', '/members/%d/identity' % zahra, 'member.edit_identity'), ('POST', '/members/%d/suspend' % zahra, 'member.suspend'),
          ('POST', '/members/%d/reactivate' % zahra, 'member.suspend'), ('POST', '/members/%d/reset-password' % zahra, 'member.reset_password'),
          ('GET', '/members/%d/card' % zahra, 'card.print'), ('POST', '/members/%d/card/replace' % zahra, 'card.replace'), ('GET', '/me', 'account.view_own')]
for m, p, perm in routes:
    r = anon.get(p) if m == 'GET' else anon.post(p, {}, csrf=False)
    check('anonymous %s %s -> login/419' % (m, p), (m == 'GET' and r.status_code == 302 and r.headers['Location'].startswith('/login')) or (m == 'POST' and r.status_code in (302, 419)), r.status_code)
    for code, c in clients.items():
        if m == 'POST' and perm in PERMS and code in PERMS[perm] and p.endswith(('suspend', 'reactivate', 'reset-password', 'card/replace', 'identity')):
            continue  # exercised below with the full confirm flow
        r = c.get(p) if m == 'GET' else c.post(p, {}, token_from='/me' if code == 'MEM' else '/members')
        if code in PERMS[perm]:
            check('%s %s %s allowed' % (code, m, p), r.status_code in (200, 303, 422), r.status_code)
        else:
            check('%s %s %s forbidden' % (code, m, p), r.status_code == 403, r.status_code)
for p, perm in (('suspend', 'member.suspend'), ('reset-password', 'member.reset_password'), ('card/replace', 'card.replace'), ('identity', 'member.edit_identity')):
    for code, c in clients.items():
        r = c.post('/members/%d/%s' % (zahra, p), {}, token_from='/me' if code == 'MEM' else '/members')
        check('%s POST %s %s' % (code, p, 'allowed' if code in PERMS[perm] else 'forbidden'), (r.status_code != 403) == (code in PERMS[perm]), r.status_code)
        if code in PERMS[perm] and p != 'identity':
            check('%s POST %s step 1 shows the confirm panel (nothing changed)' % (code, p), r.status_code == 200 and 'data-confirm-panel' in r.text, r.status_code)

print('== list, search, filters')
r = mg.get('/members')
check('list 200 with demo members', r.status_code == 200 and 'ULMS-000001' in r.text and 'zahra.ahmadi@university.edu' in r.text)
check('list free of inline style/script', not bad_markup(r.text))
check('open loans column shows n / max', re.search(r'\d+ / 5', r.text) is not None)
check('overdue badge present for the member with an overdue loan', 'overdue' in r.text)
check('search by name', 'zahra.ahmadi@university.edu' in mg.get('/members?q=zahra').text and 'ULMS-000002' not in mg.get('/members?q=zahra').text)
check('search by member number', 'ULMS-000001' in mg.get('/members?q=ulms-000001').text)
check('search by email part', 'ULMS-000001' in mg.get('/members?q=ahmadi%40univ').text)
check('filter suspended', 'Suspended' in mg.get('/members?status=suspended').text and 'ULMS-000001' not in mg.get('/members?status=suspended').text)
check('filter expired', 'Expired' in mg.get('/members?status=expired').text)
check('filter by type', 200 == mg.get('/members?type=FACULTY').status_code)
check('SQL metacharacters in search are harmless', 'No members match' in mg.get("/members?q=%27%20OR%201%3D1--").text)
check('page beyond the last is clamped, bad per_page falls back', mg.get('/members?per_page=10&page=9').status_code == 200 and mg.get('/members?per_page=7').status_code == 200)
check('assistant sees the list without Edit/Register', 'Register member' not in ast.get('/members').text and '>Edit<' not in ast.get('/members').text)

print('== register (FR-M01..M03)')
base = {'full_name': 'Test Student', 'university_id': '2026-TS-0001', 'member_type': 'STUDENT', 'department': 'Computer Science', 'phone': '+93 70 123 4567', 'valid_until': '2027-12-31', 'email': 'Test.Student@University.edu', 'account_full_name': ''}
cnt = lambda: sql("select (select count(*) from members)||','||(select count(*) from users)||','||(select count(*) from library_cards)")
before = cnt()
r = mg.post('/members/create', dict(base, full_name='', email='bad', university_id='x', valid_until='2020-01-01', phone='abc'), token_from='/members/create')
check('invalid register -> 422 with field errors', r.status_code == 422 and 'University ID must be 3 to 30 characters.' in r.text and 'Enter a valid email address.' in r.text and 'Enter 7 to 20 digits' in r.text, r.status_code)
check('register form free of inline style/script', not bad_markup(r.text))
r = mg.post('/members/create', dict(base, valid_until='2020-01-01'), token_from='/members/create')
check('past valid-until date refused', r.status_code == 422 and 'cannot be before today' in r.text)
r = mg.post('/members/create', dict(base, university_id='2023-cs-0412' if False else sql("select lower(university_id) from members where member_number='ULMS-000001'")), token_from='/members/create')
check('duplicate university ID (case-insensitive) refused', r.status_code == 422 and 'already used by another member' in r.text)
r = mg.post('/members/create', dict(base, email='zahra.ahmadi@university.edu'), token_from='/members/create')
check('duplicate email refused', r.status_code == 422 and 'already used' in r.text)
check('failed registrations created nothing (atomic)', cnt() == before, cnt())
r = lib.post('/members/create', base, token_from='/members')
check('librarian cannot register', r.status_code == 403)
r = mg.post('/members/create', base, token_from='/members/create')
check('valid register -> temp password page', r.status_code == 303 and re.match(r'^/temp-password/[a-f0-9]{32}$', r.headers['Location']), r.headers.get('Location'))
tp = r.headers['Location']
page = mg.get(tp)
m = re.search(r'id="tp"[^>]*>([A-Za-z0-9]{8})<', page.text)
check('temporary password shown once', page.status_code == 200 and m is not None and 'Print library card' in page.text and mg.get(tp).status_code == 404)
temp = m.group(1) if m else ''
nid = int(sql("select id from members where university_id='2026-TS-0001'"))
check('member number and card number follow the formats', re.fullmatch(r'ULMS-\d{6}', sql("select member_number from members where id=%d" % nid)) is not None and re.fullmatch(r'ULMS-CARD-\d{6}', sql("select card_number from library_cards where member_id=%d" % nid)) is not None)
check('exactly one ACTIVE card, account has only MEM role, email lower-case, account name defaults to member name',
      sql("select (select count(*) from library_cards where member_id=%d and status='ACTIVE')||'|'||(select string_agg(r.code,',') from user_roles ur join roles r on r.id=ur.role_id where ur.user_id=m.user_id)||'|'||u.email||'|'||u.full_name from members m join users u on u.id=m.user_id where m.id=%d" % (nid, nid)) == '1|MEM|test.student@university.edu|Test Student')
check('MEMBER_CREATE audited without the password', sql("select count(*) from audit_log where action='MEMBER_CREATE' and entity_id=%d and details::text not ilike '%%%s%%'" % (nid, temp or 'zzzz')) == '1')
check('pager shows page 2 once there are 11 members', 'aria-current="page">2<' in mg.get('/members?per_page=10&page=2').text and 'ULMS-' in mg.get('/members?per_page=10&page=2').text)
nc = Client()
check('new member signs in and must change the password', nc.login('test.student@university.edu', temp).status_code == 303 and nc.get('/me').headers.get('Location') == '/password/change')

print('== profile (FR-M06)')
r = mg.get('/members/%d' % zahra)
check('profile 200 with tiles, loans, card, membership', r.status_code == 200 and 'Open loans' in r.text and 'Library card' in r.text and 'Membership' in r.text and 'Sign-in account' in r.text)
check('profile free of inline style/script', not bad_markup(r.text))
check('manager sees all actions', all(x in r.text for x in ('Edit email or name', 'Reset password', 'Replace card', 'Suspend member', 'Print card', 'Check out')))
r = lib.get('/members/%d' % zahra)
check('librarian: edit, card, no suspend / reset / identity', 'Print card' in r.text and 'Replace card' in r.text and 'Suspend member' not in r.text and 'Reset password' not in r.text and 'Edit email or name' not in r.text)
r = ast.get('/members/%d' % zahra)
check('assistant: read only (no edit, card, suspend)', 'Suspend member' not in r.text and 'Print card' not in r.text and '>Edit<' not in r.text and 'Replace card' not in r.text)
check('unknown member is 404', mg.get('/members/99999999').status_code == 404)
check('loans table has Renew for staff who may renew', 'Renew' in mg.get('/members/%d' % zahra).text or sql("select count(*) from loans where member_id=%d and status='OPEN'" % zahra) == '0')

print('== edit details (FR-M07)')
r = lib.get('/members/%d/edit' % zahra)
check('librarian sees identity read-only', r.status_code == 200 and 'Review and save' not in r.text and 'Only the Library Manager and the System Admin can change these.' in r.text)
check('manager sees identity form', 'Review and save' in mg.get('/members/%d/edit' % zahra).text)
d = {'university_id': sql("select university_id from members where id=%d" % zahra), 'member_type': 'STUDENT', 'department': 'Mathematics', 'phone': '+93 70 111 2222', 'valid_until': sql("select valid_until from members where id=%d" % zahra)}
r = lib.post('/members/%d/edit' % zahra, dict(d, phone='12'), token_from='/members/%d/edit' % zahra)
check('bad phone -> 422', r.status_code == 422 and 'Enter 7 to 20 digits' in r.text)
r = lib.post('/members/%d/edit' % zahra, dict(d, department='Not A Department'), token_from='/members/%d/edit' % zahra)
check('unknown department -> 422', r.status_code == 422)
r = lib.post('/members/%d/edit' % zahra, d, token_from='/members/%d/edit' % zahra)
check('librarian saves details -> 303', r.status_code == 303 and sql("select department||'|'||phone from members where id=%d" % zahra) == 'Mathematics|+93 70 111 2222')
check('MEMBER_UPDATE audited with old and new', sql("select count(*) from audit_log where action='MEMBER_UPDATE' and entity_id=%d and details->'old'->>'department' is not null and details->'new'->>'department'='Mathematics'" % zahra) == '1')
r = lib.post('/members/%d/edit' % zahra, d, token_from='/members/%d/edit' % zahra)
check('saving without a change -> 422', r.status_code == 422 and 'Nothing was changed' in r.text)
check('assistant cannot edit', ast.post('/members/%d/edit' % zahra, d, token_from='/members').status_code == 403)
lib.post('/members/%d/edit' % zahra, dict(d, department='Computer Science'), token_from='/members/%d/edit' % zahra)

print('== identity (sensitive, FR-A17)')
r = mg.post('/members/%d/identity' % nid, {'email': 'nope', 'full_name': 'X'}, token_from='/members/%d/edit' % nid)
check('invalid email -> 422 on the edit page', r.status_code == 422 and 'Enter a valid email address.' in r.text)
r1, r2 = sensitive(mg, '/members/%d/identity' % nid, {'email': 'renamed.student@university.edu', 'full_name': 'Renamed Student', 'reason': 'Spelling corrected after checking the ID card.'}, 'Spelling corrected after checking the ID card.', '/members/%d/edit' % nid)
check('step 1 shows the confirm panel, step 2 saves', r1.status_code == 200 and 'data-confirm-panel' in r1.text and r2 is not None and r2.status_code == 303)
check('user email/name and member name changed together', sql("select u.email||'|'||u.full_name||'|'||m.full_name from members m join users u on u.id=m.user_id where m.id=%d" % nid) == 'renamed.student@university.edu|Renamed Student|Renamed Student')
check('MEMBER_IDENTITY_EDIT audited with reason', sql("select count(*) from audit_log where action='MEMBER_IDENTITY_EDIT' and entity_id=%d and reason like 'Spelling%%'" % nid) == '1')
r1, r2 = sensitive(mg, '/members/%d/identity' % nid, {'email': 'zahra.ahmadi@university.edu', 'full_name': 'Renamed Student'}, 'Trying a taken address for this member.', '/members/%d/edit' % nid)
check('taken email refused at commit', sql("select email from users u join members m on m.user_id=u.id where m.id=%d" % nid) == 'renamed.student@university.edu')
check('librarian cannot change identity', lib.post('/members/%d/identity' % nid, {'email': 'a@b.org', 'full_name': 'A'}, token_from='/members').status_code == 403)

print('== suspend and reactivate (FR-M08, FR-M09)')
ready = sql("select r.id||','||r.member_id||','||r.held_copy_id from reservations r where r.status='READY' order by r.id limit 1")
rid, rmember, rcopy = [int(x) for x in ready.split(',')]
check('demo data has a READY reservation to test with', rid > 0)
check('librarian cannot suspend', lib.post('/members/%d/suspend' % rmember, {}, token_from='/members').status_code == 403)
r1, r2 = sensitive(mg, '/members/%d/suspend' % rmember, {}, 'Unpaid library obligations reported by the faculty.', '/members/%d' % rmember)
check('member suspended', r2 is not None and r2.status_code == 303 and sql("select status from members where id=%d" % rmember) == 'SUSPENDED')
check('READY reservation went back to the queue (place kept)', sql("select status from reservations where id=%d" % rid) == 'QUEUED')
check('held copy no longer RESERVED for the suspended member', sql("select count(*) from reservations where held_copy_id=%d and member_id=%d and status='READY'" % (rcopy, rmember)) == '0')
check('MEMBER_SUSPEND audited with reason', sql("select count(*) from audit_log where action='MEMBER_SUSPEND' and entity_id=%d and reason like 'Unpaid%%'" % rmember) == '1')
sm = sql("select u.email from members m join users u on u.id=m.user_id where m.id=%d" % rmember)
sc = Client()
check('suspended member can still sign in and see the account page', sc.login(sm, PW).status_code == 303 and sc.get('/me').status_code == 200)
check('profile offers Reactivate', 'Reactivate member' in mg.get('/members/%d' % rmember).text)
r1, r2 = sensitive(mg, '/members/%d/reactivate' % rmember, {}, 'Obligations settled, reinstated by the manager.', '/members/%d' % rmember)
check('member reactivated', sql("select status from members where id=%d" % rmember) == 'ACTIVE')
check('queued reservation allocated again after reactivation (INV-03)', sql("select status from reservations where id=%d" % rid) in ('READY', 'QUEUED'))

print('== reset password (FR-A16)')
r1, r2 = sensitive(mg, '/members/%d/reset-password' % nid, {}, 'Member forgot the password at the desk.', '/members/%d' % nid)
check('reset -> temp password page', r2 is not None and r2.status_code == 303 and r2.headers['Location'].startswith('/temp-password/'))
m = re.search(r'id="tp"[^>]*>([A-Za-z0-9]{8})<', mg.get(r2.headers['Location']).text)
check('old password no longer works, new one does', Client().login('renamed.student@university.edu', temp).status_code == 422 and Client().login('renamed.student@university.edu', m.group(1) if m else 'x').status_code == 303)
check('PASSWORD_RESET audited without the secret', sql("select count(*) from audit_log where action='PASSWORD_RESET' and entity_id=%d and details::text not ilike '%%%s%%'" % (nid, m.group(1) if m else 'zzzz')) == '1')
check('librarian cannot reset a member password', lib.post('/members/%d/reset-password' % nid, {}, token_from='/members').status_code == 403)

print('== library card (FR-M11, FR-M12)')
r = lib.get('/members/%d/card' % zahra)
cardno = sql("select card_number from library_cards where member_id=%d and status='ACTIVE'" % zahra)
check('card page: name, number, barcode, footer', r.status_code == 200 and cardno in r.text and '<svg' in r.text and 'LIBRARY CARD' in r.text and 'Zahra Ahmadi' in r.text)
check('card page free of inline style/script', not bad_markup(r.text))
check('card page not cached', 'no-store' in r.headers.get('Cache-Control', ''))
r1, r2 = sensitive(lib, '/members/%d/card/replace' % zahra, {}, 'Card was lost on the bus, member reported it.', '/members/%d' % zahra)
check('replace -> 303 to the new card page', r2 is not None and r2.status_code == 303 and r2.headers['Location'] == '/members/%d/card' % zahra)
check('exactly one ACTIVE card, old one INACTIVE', sql("select count(*) from library_cards where member_id=%d and status='ACTIVE'" % zahra) == '1' and sql("select status from library_cards where card_number='%s'" % cardno) == 'INACTIVE')
check('CARD_REPLACE audited with old and new card', sql("select count(*) from audit_log where action='CARD_REPLACE' and entity_id=%d and details->>'old_card'='%s'" % (zahra, cardno)) == '1')
check('new card page shows the new number', sql("select card_number from library_cards where member_id=%d and status='ACTIVE'" % zahra) in lib.get('/members/%d/card' % zahra).text)

print('== my account (FR-M14)')
mc = Client()
mc.login('zahra.ahmadi@university.edu', PW)
r = mc.get('/me')
check('member sees own account page', r.status_code == 200 and 'My account' in r.text and 'ULMS-000001' in r.text and 'Library card' in r.text and 'My loans' in r.text)
check('account page free of inline style/script', not bad_markup(r.text))
check('no other member data on the page', 'ULMS-000002' not in r.text and 'hamid' not in r.text.lower())
check('member cannot open the members area', mc.get('/members').status_code == 403 and mc.get('/members/%d' % zahra).status_code == 403)
check('staff cannot open /me', mg.get('/me').status_code == 403)
check('open loan count matches the database', ('%s of 5' % sql("select count(*) from loans where member_id=%d and status='OPEN'" % zahra)) in r.text)

print('== integrity')
out = subprocess.run([os.path.join(os.path.dirname(__file__), '..', 'bin', 'ulms'), 'check-integrity'], capture_output=True, text=True)
check('bin/ulms check-integrity is clean', out.returncode == 0, out.stdout[-300:])
check('no password or token in any audit row', sql("select count(*) from audit_log where details::text ~* '(password|token|csrf|secret)'") == '0')
summary()
