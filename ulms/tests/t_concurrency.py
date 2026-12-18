"""Race tests for circulation: the server must run with several workers (PHP_CLI_SERVER_WORKERS=4). Env: env_circ.sh, DB freshly built."""
import os, re, subprocess, sys, threading
sys.path.insert(0, os.path.dirname(__file__))
from ulmstest import Client, check, summary

DB = os.environ.get('DB_NAME', 'ulms_circ')


def sql(q):
    return subprocess.check_output(['psql', '-h', '127.0.0.1', '-p', '5433', '-U', 'postgres', '-d', DB, '-Atc', q]).decode().strip()


def login(email, pw):
    c = Client()
    assert c.login(email, pw).status_code == 303
    return c


staff = [login('najib.rasouli@ulms.test', 'Demo-Pass-2026'), login('sana.karimi@ulms.test', 'Demo-Pass-2026'), login('omid.naseri@ulms.test', 'Demo-Pass-2026')]
for c in staff:
    c.tok = c.token('/loans')


def race(fns):
    out = [None] * len(fns)
    gate = threading.Barrier(len(fns))

    def run(i):
        gate.wait()
        out[i] = fns[i]()
    ts = [threading.Thread(target=run, args=(i,)) for i in range(len(fns))]
    [t.start() for t in ts]
    [t.join() for t in ts]
    return out


def post(c, path, data):
    d = dict(data)
    d['_csrf'] = c.tok
    return c.s.post(c.base + path, data=d, allow_redirects=False)


def mid(n):
    return sql("select id from members where member_number='%s'" % n)


print('== two desks check out the same copy at once')
wins = 0
ok = True
for rnd in range(6):
    copy = sql("select id from book_copies where status='AVAILABLE' and book_id in (7,8,10,11,12) order by id limit 1")
    if not copy:
        break
    m1, m2 = mid('ULMS-%06d' % (3 + 0)), mid('ULMS-%06d' % 6)
    rs = race([lambda: post(staff[0], '/circulation/checkout', {'action': 'confirm', 'member_id': m1, 'copy_ids[]': [copy]}),
               lambda: post(staff[1], '/circulation/checkout', {'action': 'confirm', 'member_id': m2, 'copy_ids[]': [copy]})])
    codes = sorted(r.status_code for r in rs)
    n_open = int(sql("select count(*) from loans where copy_id=%s and status='OPEN'" % copy))
    ok = ok and codes == [303, 422] and n_open == 1 and sql("select status from book_copies where id=%s" % copy) == 'CHECKED_OUT'
    # give both members their slot back for the next round
    loan = sql("select id from loans where copy_id=%s and status='OPEN'" % copy)
    post(staff[2], '/circulation/return', {'code': sql("select barcode from book_copies where id=%s" % copy)})
check('exactly one desk wins, one loan, copy CHECKED_OUT (6 rounds)', ok)

print('== two desks return the same copy at once')
ok = True
for rnd in range(4):
    copy = sql("select id from book_copies where status='AVAILABLE' and book_id in (7,8,10,11,12) order by id limit 1")
    post(staff[0], '/circulation/checkout', {'action': 'confirm', 'member_id': mid('ULMS-000004'), 'copy_ids[]': [copy]})
    bc = sql("select barcode from book_copies where id=%s" % copy)
    done_before = int(sql("select count(*) from loans where copy_id=%s and status='RETURNED'" % copy))
    rs = race([lambda: post(staff[0], '/circulation/return', {'code': bc}), lambda: post(staff[1], '/circulation/return', {'code': bc}), lambda: post(staff[2], '/circulation/return', {'code': bc})])
    codes = sorted(r.status_code for r in rs)
    ok = ok and codes == [303, 422, 422] and sql("select count(*) from loans where copy_id=%s and status='RETURNED'" % copy) == str(done_before + 1) and sql("select status from book_copies where id=%s" % copy) == 'AVAILABLE'
check('exactly one return wins, the others get NO_OPEN_LOAN', ok)

print('== two renewals of one loan at once')
loan = sql("select id from loans where copy_id=4")
rs = race([lambda: post(staff[0], '/loans/%s/renew' % loan, {}), lambda: post(staff[1], '/loans/%s/renew' % loan, {}), lambda: post(staff[2], '/loans/%s/renew' % loan, {})])
check('renewed once, not three times', sql("select renewal_count from loans where id=%s" % loan) == '1' and sql("select count(*) from renewals where loan_id=%s" % loan) == '1')

print('== the last free copy and a reservation at once')
# book 3 has one copy; returning it while a second desk returns again must give exactly one hold
copy6 = sql("select id from book_copies where id=6")
rs = race([lambda: post(staff[0], '/circulation/return', {'code': 'ULMS-COPY-00000006'}), lambda: post(staff[1], '/circulation/return', {'code': 'ULMS-COPY-00000006'})])
check('the copy goes to the queue once', sorted(r.status_code for r in rs) == [303, 422] and sql("select count(*) from reservations where book_id=3 and status='READY'") == '1' and sql("select status from book_copies where id=6") == 'RESERVED')

print('== database integrity')
out = subprocess.run(['php', os.path.join(os.path.dirname(os.path.dirname(os.path.abspath(__file__))), 'bin', 'ulms'), 'check-integrity'], capture_output=True, text=True)
check('bin/ulms check-integrity is clean after the races', out.returncode == 0, out.stdout[-400:])
summary()
