"""Accounts module tests: Users, UserCreate, UserDetail, Policy, SystemSettings. Run with the env of /home/claude/env_acc.sh."""
import json, os, re, subprocess, sys
sys.path.insert(0, os.path.dirname(__file__))
from ulmstest import Client, check, summary

DB = os.environ.get('DB_NAME', 'ulms_acc')
PW = 'Demo-Pass-2026'
ADMIN = ('admin@ulms.test', 'Admin-Pass-2026')


def sql(q):
    return subprocess.check_output(['psql', '-h', '127.0.0.1', '-p', '5433', '-U', 'postgres', '-d', DB, '-Atc', q]).decode().strip()


def srs_roles():
    """permission code -> list of role codes, parsed from the SRS table 3.1 (not from the code)."""
    rows = {}
    for ln in open('/home/claude/work/srs.md', encoding='utf-8').read().splitlines()[172:215]:
        if not ln.startswith('|') or '---' in ln:
            continue
        c = [x.strip() for x in ln.strip().strip('|').split('|')]
        if len(c) < 8:
            continue
        rows[c[0].replace('\\_', '_')] = [r for r, m in zip(['ADM', 'MGR', 'LIB', 'AST', 'MEM', 'G'], c[2:8]) if m == '✓']
    return rows


def uid(email):
    return int(sql("select id from users where email='%s'" % email))


def login(email, pw=PW):
    c = Client()
    r = c.login(email, pw)
    assert r.status_code == 303, (email, r.status_code)
    return c


def bad_markup(html):
    return bool(re.search(r'\sstyle=|<style|\sonclick=|\soninput=|\sonchange=|<script(?![^>]*\ssrc=)', html, re.I))


PERMS = srs_roles()
ROLES = {'ADM': ADMIN, 'MGR': ('najib.rasouli@ulms.test', PW), 'LIB': ('sana.karimi@ulms.test', PW),
         'AST': ('omid.naseri@ulms.test', PW), 'MEM': ('zahra.ahmadi@university.edu', PW)}
clients = {}
for code, (em, pw) in ROLES.items():
    clients[code] = login(em, pw)
anon = Client()

print('== route x role matrix (expectations come from the SRS table 3.1)')
sana = uid('sana.karimi@ulms.test')
routes = [('GET', '/users', 'user.manage'), ('GET', '/users/create', 'user.manage'), ('GET', '/users/%d' % sana, 'user.manage'),
          ('GET', '/settings/policy', 'policy.view'), ('GET', '/settings/system', 'settings.system'),
          ('POST', '/users/create', 'user.manage'), ('POST', '/settings/policy', 'policy.update'), ('POST', '/settings/system', 'settings.system'),
          ('POST', '/users/%d/identity' % sana, 'user.edit_identity'), ('POST', '/users/%d/roles' % sana, 'role.assign'),
          ('POST', '/users/%d/deactivate' % sana, 'user.manage'), ('POST', '/users/%d/reactivate' % sana, 'user.manage'),
          ('POST', '/users/%d/reset-password' % sana, 'user.reset_password')]
for m, p, perm in routes:
    r = anon.get(p) if m == 'GET' else anon.post(p, {}, csrf=False)
    check('anonymous %s %s -> login (or 419 for POST)' % (m, p), (m == 'GET' and r.status_code == 302 and r.headers['Location'].startswith('/login')) or (m == 'POST' and r.status_code in (302, 419)), r.status_code)
    for code, c in clients.items():
        allowed = code in PERMS[perm]
        r = c.get(p) if m == 'GET' else c.post(p, {}, token_from='/dashboard' if code != 'MEM' else '/me')
        if not allowed:
            check('%s %s %s forbidden' % (code, m, p), r.status_code == 403, r.status_code)
        else:
            check('%s %s %s allowed' % (code, m, p), r.status_code in (200, 303, 422), r.status_code)

print('== CSRF')
r = clients['ADM'].post('/users/create', {'email': 'x@y.org'}, csrf=False)
check('POST without _csrf is 419', r.status_code == 419, r.status_code)

print('== users list')
c = clients['ADM']
r = c.get('/users')
check('list 200 with all demo users', r.status_code == 200 and 'sana.karimi@ulms.test' in r.text and 'zahra.ahmadi@university.edu' in r.text)
check('no inline style/script on list', not bad_markup(r.text))
r = c.get('/users?q=sana')
check('search by name', 'sana.karimi@ulms.test' in r.text and 'najib.rasouli@ulms.test' not in r.text)
r = c.get('/users?role=MGR')
check('role filter', 'najib.rasouli@ulms.test' in r.text and 'sana.karimi@ulms.test' not in r.text)
r = c.get('/users?status=inactive')
check('status filter (none inactive yet)', 'No accounts match' in r.text)
r = c.get('/users?per_page=10&page=2')
check('page 2 with 10 per page', r.status_code == 200 and 'aria-current="page">2<' in r.text and 'shown' in r.text, r.status_code)
r = c.get("/users?q=%27%20OR%201%3D1--")
check('SQL metacharacters are harmless', r.status_code == 200 and 'No accounts match' in r.text)

print('== create staff user')
r = c.post('/users/create', {'email': 'bad', 'full_name': '', 'roles[]': []}, token_from='/users/create')
check('invalid create -> 422 with errors', r.status_code == 422 and 'Enter a valid email address.' in r.text and 'Choose at least one role.' in r.text)
check('create form is free of inline style', not bad_markup(r.text))
r = c.post('/users/create', {'email': 'sana.karimi@ulms.test', 'full_name': 'Dup', 'roles[]': ['LIB']}, token_from='/users/create')
check('duplicate email -> 422', r.status_code == 422 and 'already used' in r.text)
r = c.post('/users/create', {'email': 'New.Staff@ULMS.test', 'full_name': 'New Staff', 'roles[]': ['LIB', 'AST', 'MEM']}, token_from='/users/create')
check('valid create -> 303 to the temp password page', r.status_code == 303 and re.match(r'^/temp-password/[a-f0-9]{32}$', r.headers['Location']), r.headers.get('Location'))
tp = r.headers['Location']
page = c.get(tp)
m = re.search(r'id="tp"[^>]*>([A-Za-z0-9]{8})<', page.text)
check('temporary password shown once (8 chars)', page.status_code == 200 and m is not None)
temp = m.group(1) if m else ''
check('second visit is 404', c.get(tp).status_code == 404)
nid = uid('new.staff@ulms.test')
check('email stored lower-case, MEM role ignored', sql("select string_agg(r.code,',' order by r.code) from user_roles ur join roles r on r.id=ur.role_id where ur.user_id=%d" % nid) == 'AST,LIB')
check('must_change_password set, password hashed', sql("select must_change_password and password_hash like '$argon2id$%%' from users where id=%d" % nid) == 't')
check('USER_CREATE audited without password', sql("select count(*) from audit_log where action='USER_CREATE' and entity_id=%d and details::text not ilike '%%password%%'" % nid) == '1')
nc = Client()
rr = nc.login('new.staff@ulms.test', temp)
check('new user signs in with the temporary password and must change it', rr.status_code == 303 and nc.get('/dashboard').headers.get('Location') == '/password/change')

print('== user detail')
r = c.get('/users/%d' % nid)
check('detail 200, roles form + reset + deactivate present', r.status_code == 200 and 'Review role changes' in r.text and 'Reset password' in r.text and 'Deactivate account' in r.text)
check('detail free of inline style/script', not bad_markup(r.text))
check('unknown id is 404', c.get('/users/99999999').status_code == 404)
mem = uid('zahra.ahmadi@university.edu')
r = c.get('/users/%d' % mem)
check('member account detail shows no role form', r.status_code == 200 and 'Member account' in r.text and 'Review role changes' not in r.text)

print('== identity change (sensitive)')
r = c.post('/users/%d/identity' % nid, {'email': 'not-an-email', 'full_name': 'X'}, token_from='/users/%d' % nid)
check('invalid email -> 422 on the page', r.status_code == 422 and 'Enter a valid email address.' in r.text)
r = c.post('/users/%d/identity' % nid, {'email': 'renamed.staff@ulms.test', 'full_name': 'Renamed Staff', 'reason': 'Name corrected after marriage.'}, token_from='/users/%d' % nid)
tok = re.search(r'name="_token" value="([a-f0-9]{32})"', r.text)
check('step 1 shows the confirm panel with a token', r.status_code == 200 and 'data-confirm-panel' in r.text and tok is not None)
check('nothing changed after step 1', sql("select email from users where id=%d" % nid) == 'new.staff@ulms.test')
r2 = c.post('/users/%d/identity' % nid, {'_token': tok.group(1), 'reason': 'short'}, token_from='/users/%d' % nid)
check('short reason -> 422 confirm page again', r2.status_code == 422 and 'data-confirm-panel' in r2.text)
r3 = c.post('/users/%d/identity' % nid, {'_token': tok.group(1), 'reason': 'Name corrected after marriage.'}, token_from='/users/%d' % nid)
check('commit -> 303 back to the user', r3.status_code == 303 and r3.headers['Location'] == '/users/%d' % nid)
check('identity changed', sql("select email||'|'||full_name from users where id=%d" % nid) == 'renamed.staff@ulms.test|Renamed Staff')
check('USER_IDENTITY_EDIT audited with reason', sql("select count(*) from audit_log where action='USER_IDENTITY_EDIT' and entity_id=%d and reason like 'Name corrected%%'" % nid) == '1')
r4 = c.post('/users/%d/identity' % nid, {'_token': tok.group(1), 'reason': 'Name corrected after marriage.'}, token_from='/users/%d' % nid)
check('token is single use', r4.status_code == 303 and sql("select count(*) from audit_log where action='USER_IDENTITY_EDIT' and entity_id=%d" % nid) == '1')
nid_email = 'renamed.staff@ulms.test'
mg = clients['MGR']
check('Library Manager cannot change a staff identity (AT-13)', mg.post('/users/%d/identity' % nid, {'email': 'q@ulms.test', 'full_name': 'Q'}, token_from='/dashboard').status_code == 403)
r = c.post('/users/%d/identity' % nid, {'email': 'sana.karimi@ulms.test', 'full_name': 'Renamed Staff', 'reason': 'Trying a taken address.'}, token_from='/users/%d' % nid)
tok = re.search(r'name="_token" value="([a-f0-9]{32})"', r.text).group(1)
r = c.post('/users/%d/identity' % nid, {'_token': tok, 'reason': 'Trying a taken address.'}, token_from='/users/%d' % nid)
check('taken email is refused at commit', sql("select email from users where id=%d" % nid) == nid_email)


def sensitive(client, path, step1, reason, back):
    r = client.post(path, step1, token_from=back)
    m = re.search(r'name="_token" value="([a-f0-9]{32})"', r.text)
    if m is None:
        return r, None
    r2 = client.post(path, {'_token': m.group(1), 'reason': reason}, token_from=back)
    return r, r2


print('== roles (sensitive) and the last administrator')
r1, r2 = sensitive(c, '/users/%d/roles' % nid, {'roles[]': ['MGR', 'AST']}, 'Promoted to manager for the new term.', '/users/%d' % nid)
check('roles changed', r2 is not None and r2.status_code == 303 and sql("select string_agg(r.code,',' order by r.code) from user_roles ur join roles r on r.id=ur.role_id where ur.user_id=%d" % nid) == 'AST,MGR')
check('USER_ROLE_CHANGE audited with old and new', sql("select count(*) from audit_log where action='USER_ROLE_CHANGE' and entity_id=%d and details->'old' is not null and details->'new' is not null" % nid) == '1')
r = c.post('/users/%d/roles' % nid, {'roles[]': []}, token_from='/users/%d' % nid)
check('no role chosen -> 422', r.status_code == 422 and 'Choose at least one role.' in r.text)
adm = uid('admin@ulms.test')
r1, r2 = sensitive(c, '/users/%d/roles' % adm, {'roles[]': ['MGR']}, 'Trying to remove my own admin role.', '/users/%d' % adm)
check('admin cannot remove own ADM role (USER_LOCKOUT_PROTECTED)', sql("select count(*) from user_roles ur join roles r on r.id=ur.role_id where ur.user_id=%d and r.code='ADM'" % adm) == '1')
flash = c.get('/users/%d' % adm).text
check('lockout message shown', 'last active system administrator' in flash)
r1, r2 = sensitive(c, '/users/%d/deactivate' % adm, {}, 'Trying to lock everybody out.', '/users/%d' % adm)
check('admin cannot deactivate self', sql("select is_active from users where id=%d" % adm) == 't')
check('admin detail hides the deactivate button for self', 'You cannot deactivate your own account.' in flash)
r1, r2 = sensitive(c, '/users/%d/roles' % mem, {'roles[]': ['LIB']}, 'Giving a member staff rights.', '/users/%d' % mem)
check('member account roles cannot be changed here', sql("select string_agg(r.code,',') from user_roles ur join roles r on r.id=ur.role_id where ur.user_id=%d" % mem) == 'MEM')

print('== second admin makes the first one demotable')
r = c.post('/users/create', {'email': 'second.admin@ulms.test', 'full_name': 'Second Admin', 'roles[]': ['ADM']}, token_from='/users/create')
check('second admin created', r.status_code == 303)
sa = uid('second.admin@ulms.test')
r1, r2 = sensitive(c, '/users/%d/roles' % sa, {'roles[]': ['ADM', 'LIB']}, 'Second admin also works the desk.', '/users/%d' % sa)
check('another admin can be given more roles', sql("select count(*) from user_roles where user_id=%d" % sa) == '2')

print('== reset password, deactivate, reactivate')
r1, r2 = sensitive(c, '/users/%d/reset-password' % nid, {}, 'Forgot the password at the desk.', '/users/%d' % nid)
check('reset -> temp password page', r2 is not None and r2.status_code == 303 and r2.headers['Location'].startswith('/temp-password/'))
page = c.get(r2.headers['Location'])
m = re.search(r'id="tp"[^>]*>([A-Za-z0-9]{8})<', page.text)
check('new temporary password shown', m is not None)
oc = Client()
check('old password no longer works', oc.login(nid_email, temp).status_code == 422)
oc2 = Client()
check('new temporary password works', oc2.login(nid_email, m.group(1)).status_code == 303 if m else False)
check('PASSWORD_RESET audited, no secret in details', sql("select count(*) from audit_log where action='PASSWORD_RESET' and entity_id=%d and details::text not ilike '%%%s%%'" % (nid, m.group(1) if m else 'zzzz')) == '1')
r1, r2 = sensitive(c, '/users/%d/deactivate' % nid, {}, 'Left the university this term.', '/users/%d' % nid)
check('deactivated', sql("select is_active from users where id=%d" % nid) == 'f')
check('deactivated user cannot sign in', Client().login(nid_email, m.group(1)).status_code == 422)
check('inactive shows in the status filter', nid_email in c.get('/users?status=inactive').text)
r = c.get('/users/%d' % nid)
check('reactivate button shown', 'Reactivate account' in r.text)
r1, r2 = sensitive(c, '/users/%d/reactivate' % nid, {}, 'Came back for the new term.', '/users/%d' % nid)
check('reactivated', sql("select is_active from users where id=%d" % nid) == 't')
check('USER_DEACTIVATE and USER_REACTIVATE audited', sql("select count(*) from audit_log where action in ('USER_DEACTIVATE','USER_REACTIVATE') and entity_id=%d" % nid) == '2')

print('== library policy (AT-46)')
r = mg.get('/settings/policy')
check('manager sees the editable policy', r.status_code == 200 and 'Save policy' in r.text and 'name="loan_period_days"' in r.text)
check('policy page free of inline style/script', not bad_markup(r.text))
for field, bad in (('loan_period_days', '0'), ('loan_period_days', '91'), ('max_active_loans', '21'), ('max_renewals', '6'), ('hold_shelf_days', '15'), ('hold_shelf_days', 'abc')):
    data = {'loan_period_days': '14', 'max_active_loans': '5', 'max_renewals': '2', 'hold_shelf_days': '3'}
    data[field] = bad
    r = mg.post('/settings/policy', data, token_from='/settings/policy')
    check('%s=%s -> 422' % (field, bad), r.status_code == 422 and 'must be a whole number from' in r.text)
check('policy unchanged after rejects', sql("select loan_period_days||','||max_active_loans||','||max_renewals||','||hold_shelf_days from library_policy") == '14,5,2,3')
r = mg.post('/settings/policy', {'loan_period_days': '21', 'max_active_loans': '3', 'max_renewals': '0', 'hold_shelf_days': '4'}, token_from='/settings/policy')
check('valid policy saved -> 303', r.status_code == 303 and sql("select loan_period_days||','||max_active_loans||','||max_renewals||','||hold_shelf_days from library_policy") == '21,3,0,4')
check('POLICY_UPDATE has old and new', sql("select count(*) from audit_log where action='POLICY_UPDATE' and details->'old'->>'loan_period_days'='14' and details->'new'->>'loan_period_days'='21'") == '1')
r = mg.get('/settings/policy')
check('preview and recent changes updated', 'up to 3 books for 21 days' in r.text and 'Renewals are turned off.' in r.text and 'changed the loan period from 14 to 21' in r.text)
r = c.get('/settings/policy')
check('admin sees policy view only', r.status_code == 200 and 'View only.' in r.text and 'Save policy' not in r.text and '>21 days<' in r.text.replace('\n', ''))
check('admin POST policy is 403', c.post('/settings/policy', {'loan_period_days': '14', 'max_active_loans': '5', 'max_renewals': '2', 'hold_shelf_days': '3'}, token_from='/settings/policy').status_code == 403)
mg.post('/settings/policy', {'loan_period_days': '14', 'max_active_loans': '5', 'max_renewals': '2', 'hold_shelf_days': '3'}, token_from='/settings/policy')

print('== system settings (AT-47)')
r = c.get('/settings/system')
check('admin sees system settings', r.status_code == 200 and 'name="library_name"' in r.text and 'Fixed by the system' in r.text)
check('system page free of inline style/script', not bad_markup(r.text))
base = {'library_name': 'Kabul Computer Science Library', 'contact_email': 'library@ulms.test', 'card_footer': 'If found, please return it.', 'session_idle_minutes': '30'}
for k, v, msg in (('card_footer', 'x' * 81, '1 to 80') if False else ('card_footer', 'x' * 81, 'at most 80'), ('card_footer', '', 'required'), ('session_idle_minutes', '4', 'from 5 to 120'), ('session_idle_minutes', '121', 'from 5 to 120'), ('contact_email', 'nope', 'valid email'), ('library_name', '', 'required')):
    d = dict(base)
    d[k] = v
    r = c.post('/settings/system', d, token_from='/settings/system')
    check('%s=%r rejected (422)' % (k, v[:12]), r.status_code == 422, r.status_code)
d = dict(base)
d['library_name'] = 'Test Library Name'
r = c.post('/settings/system', d, token_from='/settings/system')
check('valid settings saved', r.status_code == 303 and sql("select value from system_settings where key='library_name'") == 'Test Library Name')
check('new name appears in the header', 'Test Library Name' in c.get('/settings/system').text.split('</header>')[0])
check('SETTINGS_UPDATE audited', sql("select count(*) from audit_log where action='SETTINGS_UPDATE' and details->'changed'->'library_name'->>'new'='Test Library Name'") == '1')
check('manager gets 403 on system settings', mg.get('/settings/system').status_code == 403)
d['library_name'] = 'Kabul Computer Science Library'
c.post('/settings/system', d, token_from='/settings/system')

print('== integrity')
out = subprocess.run([os.path.join(os.path.dirname(__file__), '..', 'bin', 'ulms'), 'check-integrity'], capture_output=True, text=True)
check('bin/ulms check-integrity is clean', out.returncode == 0, out.stdout[-300:])
check('no password or token in any audit row', sql("select count(*) from audit_log where details::text ~* '(password|token|csrf|secret)'") == '0')
summary()
