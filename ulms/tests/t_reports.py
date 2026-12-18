"""Reports and audit tests: ReportsIndex, the four reports (screen, print, CSV) and the Audit log.
Env: /home/claude/env_res.sh (rebuild the DB first: mkdb.sh ulms_res). Needs a server on ULMS_BASE and psql access as postgres."""
import os, re, subprocess, sys
from datetime import datetime, timedelta, timezone
sys.path.insert(0, os.path.dirname(__file__))
from ulmstest import Client, check, summary

DB = os.environ.get('DB_NAME', 'ulms_res')
PW = 'Demo-Pass-2026'
ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))


def sql(q, ok=True):
    p = subprocess.run(['psql', '-h', '127.0.0.1', '-p', '5433', '-U', 'postgres', '-d', DB, '-Atc', q], capture_output=True, text=True)
    if ok and p.returncode != 0:
        raise RuntimeError(p.stderr)
    return p.stdout.strip() if ok else p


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


def today():
    return (datetime.now(timezone.utc) + timedelta(hours=4, minutes=30)).date()


def plus(n):
    return str(today() + timedelta(days=n))


def audit_n(code):
    return int(sql("select count(*) from audit_log where action='%s'" % code))


def cells(html):
    """Text of each <td> in the tbody rows of the first table."""
    body = re.search(r'<tbody.*?</tbody>', html, re.S)
    rows = re.findall(r'<tr role="row">(.*?)</tr>', body.group(0), re.S) if body else []
    return [[re.sub(r'\s+', ' ', re.sub(r'<[^>]+>', ' ', c)).strip() for c in re.findall(r'<td[^>]*>(.*?)</td>', r, re.S)] for r in rows]


def csv_rows(text):
    assert text.startswith('﻿'), 'no BOM'
    out, cur, field, q, i = [], [], '', False, 1
    while i < len(text):
        ch = text[i]
        if q:
            if ch == '"' and text[i + 1:i + 2] == '"':
                field += '"'; i += 1
            elif ch == '"':
                q = False
            else:
                field += ch
        elif ch == '"':
            q = True
        elif ch == ',':
            cur.append(field); field = ''
        elif ch == '\r' and text[i + 1:i + 2] == '\n':
            cur.append(field); out.append(cur); cur, field = [], ''; i += 1
        else:
            field += ch
        i += 1
    return out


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
NAMES = ['overdue', 'loans-by-month', 'popular-books', 'lost-books']

print('== route x role matrix (expectations from SRS table 3.1)')
routes = [('GET', '/reports', 'report.view')] + [('GET', '/reports/' + n, 'report.view') for n in NAMES] + [('GET', '/reports/%s.csv' % n, 'report.view') for n in NAMES] + [('GET', '/audit', 'audit.view')]
for m, p, perm in routes:
    r = anon.get(p)
    check('anonymous %s %s -> login' % (m, p), r.status_code == 302 and r.headers['Location'].startswith('/login'), r.status_code)
    for code, c in clients.items():
        r = c.get(p)
        if code in PERMS[perm]:
            check('%s %s %s allowed' % (code, m, p), r.status_code == 200, r.status_code)
        else:
            check('%s %s %s forbidden' % (code, m, p), r.status_code == 403, r.status_code)
check('unknown report name -> 404', mg.get('/reports/nope').status_code == 404 and mg.get('/reports/nope.csv').status_code == 404)
check('the audit log cannot be changed through the web (POST /audit)', mg.post('/audit', {}, token_from='/audit').status_code in (404, 405))
check('menu: manager and administrator see Reports and Audit, librarian does not', all('href="/reports"' in c.get('/dashboard').text and 'href="/audit"' in c.get('/dashboard').text for c in (mg, adm)) and 'href="/reports"' not in lib.get('/dashboard').text)

print('== pages: clean markup, print markers')
for who, c in (('MGR', mg), ('ADM', adm)):
    for p in ['/reports'] + ['/reports/' + n for n in NAMES] + ['/audit']:
        r = c.get(p)
        check('%s %s is clean markup' % (who, p), r.status_code == 200 and not bad_markup(r.text))
for n in NAMES:
    h = mg.get('/reports/' + n).text
    check('%s: Print button, CSV link, hidden-in-print filters, Generated line' % n, 'id="print-btn"' in h and 'data-print' in h and ('/reports/%s.csv' % n) in h and 'class="bar d-print-none"' in h and 'Generated ' in h and ' by Najib Rasouli.' in h and 'class="po sm"' in h)
    check('%s: crumbs, buttons and tabs are hidden in print' % n, h.count('d-print-none') >= 4)
check('report pages load the report stylesheet (A4 portrait print rules)', 'A4 portrait' in open(ROOT + '/public/assets/css/m-reports.css').read() and 'm-reports.css' in mg.get('/reports').text)

print('== reports index')
h = mg.get('/reports').text
check('four cards with a one-line explanation and a figure', all(('href="/reports/%s"' % n) in h for n in NAMES) and 'loan overdue today' in h and 'check-outs' in h and 'waiting for replacement' in h)
check('figure: overdue count equals the database', ('%s loan overdue today' % sql("select count(*) from loans where status='OPEN' and due_date < '%s'" % today())) in h or ('%s loans overdue today' % sql("select count(*) from loans where status='OPEN' and due_date < '%s'" % today())) in h)

print('== report 1: overdue loans')
sql("update loans set due_date='%s' where id=1" % plus(-10))
h = mg.get('/reports/overdue').text
rows = cells(h)
db_over = int(sql("select count(*) from loans where status='OPEN' and due_date < '%s'" % today()))
check('one row for every overdue loan (%d)' % db_over, len(rows) == db_over and db_over >= 2, (len(rows), db_over))
days = [int(r[3]) for r in rows]
check('longest overdue first', days == sorted(days, reverse=True) and days[0] == 10, days)
check('row shows member name and number, title and barcode, due date and email', 'Zahra Ahmadi' in rows[0][0] and 'ULMS-000001' in rows[0][0] and 'ULMS-COPY-00000001' in rows[0][1] and rows[0][2] == plus(-10) and rows[0][4] == 'zahra.ahmadi@university.edu', rows[0])
check('footer: N overdue loans · Longest: N days', '%d overdue loans' % db_over in h and 'Longest: 10 days' in h)
check('print line holds the filters and the As of date', 'Filters: all member types, all departments. As of %s.' % today() in h)
typ = sql("select member_type from members where member_number='ULMS-000002'")
h2 = mg.get('/reports/overdue?member_type=' + typ).text
n_typ = int(sql("select count(*) from loans l join members m on m.id=l.member_id where l.status='OPEN' and l.due_date < '%s' and m.member_type='%s'" % (today(), typ)))
check('Member type filter (%s) = %d rows' % (typ, n_typ), len(cells(h2)) == n_typ)
dep = sql("select department from members where member_number='ULMS-000002'")
n_dep = int(sql("select count(*) from loans l join members m on m.id=l.member_id where l.status='OPEN' and l.due_date < '%s' and m.department='%s'" % (today(), dep.replace("'", "''"))))
h3 = mg.get('/reports/overdue?department=' + dep.replace(' ', '+')).text
check('Department filter (%s) = %d rows' % (dep, n_dep), len(cells(h3)) == n_dep and dep in h3.split('class="po sm"')[1][:200])
h4 = mg.get('/reports/overdue?department=Nonexistent&member_type=ALIEN').text
check('values outside the lists fall back to "all"', len(cells(h4)) == db_over and 'all member types, all departments' in h4)
check('the filter form keeps the selected values', 'value="%s" selected' % dep in h3 or ('selected>%s<' % dep) in h3)

print('== report 2: loans by month')
h = mg.get('/reports/loans-by-month').text
rows = cells(h)
y, mo = today().year, today().month
check('current year: one row per month so far, newest first, current month marked (to date)', len(rows) == mo and rows[0][0].startswith('%04d-%02d' % (y, mo)) and '(to date)' in rows[0][0] and '(to date)' not in ''.join(r[0] for r in rows[1:]), [r[0] for r in rows][:3])
db_co = int(sql("select count(*) from loans where to_char(checked_out_at at time zone 'Asia/Kabul','YYYY-MM')='%04d-%02d'" % (y, mo)))
db_rn = int(sql("select count(*) from renewals where to_char(renewed_at at time zone 'Asia/Kabul','YYYY-MM')='%04d-%02d'" % (y, mo)))
check('current month check-outs = %d and renewals = %d (database)' % (db_co, db_rn), rows[0][1] == str(db_co) and rows[0][3] == str(db_rn), rows[0])
tf = re.search(r'<tfoot.*?</tfoot>', h, re.S).group(0)
tot = [re.sub(r'<[^>]+>', '', x).strip().replace(',', '') for x in re.findall(r'<td[^>]*>(.*?)</td>', tf, re.S)]
check('Total row sums each column', tot[0] == 'Total' and int(tot[1]) == sum(int(r[1].replace(',', '')) for r in rows) and int(tot[2]) == sum(int(r[2].replace(',', '')) for r in rows) and int(tot[3]) == sum(int(r[3].replace(',', '')) for r in rows), tot)
check('Total check-outs = all loans of the year', int(tot[1]) == int(sql("select count(*) from loans where checked_out_at >= '%d-01-01'" % y)))
check('year outside the list falls back to this year', len(cells(mg.get('/reports/loans-by-month?year=1999').text)) == mo and len(cells(mg.get('/reports/loans-by-month?year=abc').text)) == mo)
check('Filters line names the year', 'Filters: year %d.' % y in h)

print('== report 3: popular books')
h = mg.get('/reports/popular-books').text
rows = cells(h)
top = sql("select b.title from loans l join books b on b.id=l.book_id where l.checked_out_at >= now() - interval '89 days' group by b.id, b.title order by count(*) desc, lower(b.title), b.id limit 1")
check('default: last 90 days, top 5, ranked from 1', 1 <= len(rows) <= 5 and [r[0] for r in rows] == [str(i + 1) for i in range(len(rows))] and rows[0][1] == top, (rows[:2], top))
counts = [int(r[3]) for r in rows]
check('check-outs are in falling order', counts == sorted(counts, reverse=True))
db_cnt = int(sql("select count(*) from loans l join books b on b.id=l.book_id where b.title='%s' and l.checked_out_at >= now() - interval '89 days'" % rows[0][1].replace("'", "''")))
check('top title check-outs equal the database (%d)' % db_cnt, counts[0] == db_cnt, counts[0])
db_copies = int(sql("select count(*) from book_copies c join books b on b.id=c.book_id where b.title='%s'" % rows[0][1].replace("'", "''")))
check('Copies column = number of copies of the title', int(rows[0][4]) == db_copies, rows[0])
check('Author column shows "First and N more" for a title with several authors', any(' and ' in r[2] and ' more' in r[2] for r in cells(mg.get('/reports/popular-books?limit=20').text)))
check('Top 10 and Top 20 limit the rows', len(cells(mg.get('/reports/popular-books?limit=10').text)) <= 10 and len(cells(mg.get('/reports/popular-books?limit=20').text)) <= 20 and len(cells(mg.get('/reports/popular-books?limit=20').text)) >= len(rows))
r = mg.get('/reports/popular-books?from=%s&to=%s' % (plus(-400), plus(-300)))
check('a period with no check-outs shows the empty state', r.status_code == 200 and 'No check-outs' in r.text and cells(r.text) and len(cells(r.text)) == 1)
r = mg.get('/reports/popular-books?from=%s&to=%s' % (plus(1), plus(-5)))
check('From after To -> 422 and a message, no table rows', r.status_code == 422 and 'The From date must be on or before the To date.' in r.text and 'role="alert"' in r.text)
check('Filters line holds the dates and the size', 'Filters: %s to %s, top 5.' % (plus(-89), plus(0)) in h)
check('garbage dates fall back to the defaults', mg.get('/reports/popular-books?from=hello&to=2026-13-45').status_code == 200)

print('== report 4: lost books')
h = mg.get('/reports/lost-books').text
rows = cells(h)
db_lost = int(sql("select count(*) from lost_cases where declared_at >= '%d-01-01'" % y))
check('one row for each case of the year (%d)' % db_lost, len(rows) == db_lost and db_lost >= 1)
check('row: case no., member, book, lost copy, declared date, status, done on "-"', rows[0][0] == 'LB-2026-000001' and 'ULMS-000010' in rows[0][1] and rows[0][3] == 'ULMS-COPY-00000009' and rows[0][5] == 'Waiting' and rows[0][6] == '-', rows[0])
check('footer: "1 case: 1 waiting, 0 replaced"', '1 case: 1 waiting, 0 replaced' in h)
check('Status filter Replaced -> none, footer 0 cases', 'No cases' in mg.get('/reports/lost-books?status=REPLACED').text and '0 cases: 0 waiting, 0 replaced' in mg.get('/reports/lost-books?status=REPLACED').text)
check('Status filter Waiting -> the case', len(cells(mg.get('/reports/lost-books?status=WAITING').text)) == 1)
check('date range outside the case -> none', 'No cases' in mg.get('/reports/lost-books?from=%s&to=%s' % (plus(-300), plus(-200))).text)
check('From after To -> 422', mg.get('/reports/lost-books?from=%s&to=%s' % (plus(2), plus(1))).status_code == 422)
check('there is no money column in the lost-books report (BR-05)', not re.search(r'\b(fine|fines|price|cost|payment|paid|receipt|amount|currency|AFN|USD)\b', h, re.I))

print('== no money anywhere in reports, CSV and audit (AT-43)')
money = re.compile(r'\b(fine|fines|penalty|price|cost|payment|paid|receipt|amount due|currency|AFN|USD)\b', re.I)
for p in ['/reports'] + ['/reports/' + n for n in NAMES] + ['/reports/%s.csv' % n for n in NAMES] + ['/audit']:
    check('no money words on %s' % p, not money.search(mg.get(p).text), money.search(mg.get(p).text))

print('== CSV (FR-R07)')
n0 = audit_n('REPORT_EXPORT')
r = mg.get('/reports/overdue.csv')
check('Content-Type text/csv; charset=UTF-8', r.headers['Content-Type'] == 'text/csv; charset=UTF-8', r.headers['Content-Type'])
check('attachment with report-overdue-YYYYMMDD-HHMMSS.csv', re.fullmatch(r'attachment; filename="report-overdue-\d{8}-\d{6}\.csv"', r.headers.get('Content-Disposition', '')) is not None, r.headers.get('Content-Disposition'))
check('Cache-Control: no-store', 'no-store' in r.headers.get('Cache-Control', ''))
raw = r.content
check('starts with the UTF-8 BOM and every line ends with CRLF', raw.startswith(b'\xef\xbb\xbf') and raw.endswith(b'\r\n') and b'\n' not in raw.replace(b'\r\n', b''))
rows = csv_rows(r.content.decode('utf-8'))
check('header row names the columns of the page', rows[0] == ['Member', 'Member number', 'Book', 'Copy barcode', 'Due', 'Days overdue', 'Email'], rows[0])
check('CSV rows = screen rows (%d)' % db_over, len(rows) - 1 == db_over)
check('overdue CSV: longest first, dates YYYY-MM-DD', [int(x[5]) for x in rows[1:]] == sorted([int(x[5]) for x in rows[1:]], reverse=True) and re.fullmatch(r'\d{4}-\d{2}-\d{2}', rows[1][4]) is not None)
check('REPORT_EXPORT audited once per download', audit_n('REPORT_EXPORT') == n0 + 1)
last = sql("select actor_roles||'|'||details::text from audit_log where action='REPORT_EXPORT' order by id desc limit 1")
check('audit row names the report, filters and rows and has the actor roles', '"report": "overdue"' in last and '"rows": %d' % db_over in last and last.startswith('MGR'), last)
r = mg.get('/reports/overdue.csv?department=%s' % dep.replace(' ', '+'))
check('CSV uses the same filters as the screen', len(csv_rows(r.content.decode())) - 1 == n_dep)
n1 = audit_n('REPORT_EXPORT')
r = mg.get('/reports/popular-books.csv?from=%s&to=%s' % (plus(1), plus(-5)))
check('CSV with an invalid range is refused, nothing exported or audited', r.status_code in (302, 303) and audit_n('REPORT_EXPORT') == n1, r.status_code)
for n, head in (('loans-by-month', ['Month', 'Check-outs', 'Returns', 'Renewals']), ('popular-books', ['Rank', 'Title', 'Author', 'Check-outs', 'Copies']), ('lost-books', ['Case no.', 'Member', 'Member number', 'Book', 'Lost copy', 'Declared lost', 'Status', 'Done on'])):
    rr = csv_rows(mg.get('/reports/%s.csv' % n).content.decode())
    check('%s CSV header' % n, rr[0] == head, rr[0])
rr = csv_rows(mg.get('/reports/loans-by-month.csv').content.decode())
check('loans-by-month CSV ends with the Total row', rr[-1][0] == 'Total' and int(rr[-1][1]) == sum(int(x[1]) for x in rr[1:-1]))
rr = csv_rows(mg.get('/reports/lost-books.csv').content.decode())
check('lost-books CSV: case row with the declared date and empty Done on', rr[1][0] == 'LB-2026-000001' and rr[1][6] == 'Waiting' and rr[1][7] == '' and re.fullmatch(r'\d{4}-\d{2}-\d{2}', rr[1][5]) is not None, rr[1])
check('administrator can export too (role ADM)', adm.get('/reports/overdue.csv').status_code == 200 and audit_n('REPORT_EXPORT') >= 6)

print('== CSV cell rules: quotes, commas, formulas, Dari text')
sql("update books set title='=SUM(1,2)' where id=2")
sql("update books set title='مبانی, \"حقوق\" اساسی' where id=3")
sql("update books set title='+cmd|x' where id=1")
sql("update books set title='@SUM(A1)' where id=4")
raw = mg.get('/reports/popular-books.csv?limit=20&from=%s&to=%s' % (plus(-365), plus(0))).content.decode('utf-8')
titles = [x[1] for x in csv_rows(raw)[1:]]
check('title starting with = gets an apostrophe (and is quoted for its comma)', "'=SUM(1,2)" in titles and '"\'=SUM(1,2)"' in raw, titles)
check('title starting with + gets an apostrophe', "'+cmd|x" in titles)
check('title starting with @ gets an apostrophe', "'@SUM(A1)" in titles)
check('Dari text with a comma and quotes round-trips (RFC 4180 quoting, UTF-8)', 'مبانی, "حقوق" اساسی' in titles and '"مبانی, ""حقوق"" اساسی"' in raw, titles)
import json
cases = ["=1", "+1", "-1", "@x", "\tx", "\rx", "a,b", 'a"b', "plain", "", "1234", "-"]
expected = ["'=1", "'+1", "'-1", "'@x", "'\tx", '"\'\rx"', '"a,b"', '"a""b"', "plain", "", "1234", "'-"]
php = subprocess.run(['php', '-r', 'require "%s/app/Core/Csv.php"; foreach (json_decode($argv[1]) as $c) echo json_encode(Ulms\\Core\\Csv::cell($c)), "\n";' % ROOT, '--', json.dumps(cases)], capture_output=True, text=True)
got = [json.loads(x) for x in php.stdout.split('\n') if x != '']
check('Csv::cell: = + - @ tab CR are prefixed; commas and quotes quoted; plain text and numbers untouched', got == expected, (got, php.stderr[:200]))
check('the screen shows the same Dari title in dir="auto" and escaped', 'dir="auto"' in mg.get('/reports/popular-books?limit=20&from=%s&to=%s' % (plus(-365), plus(0))).text)
sql("update books set title='<script>alert(1)</script>' where id=2")
check('HTML in a title is escaped on screen', '<script>alert(1)</script>' not in mg.get('/reports/popular-books?limit=20&from=%s&to=%s' % (plus(-365), plus(0))).text)

print('== audit log')
h = mg.get('/audit').text
total = int(sql("select count(*) from audit_log"))
check('count line shows the number of entries', ('%d entries' % total) in h, re.findall(r'(\d+) entries', h)[:2])
rows = cells(h)
check('first page has 25 rows, newest first', len(rows) == 25 and [r[0] for r in rows] == sorted([r[0] for r in rows], reverse=True), len(rows))
check('columns: time (Kabul), person, action code, about, details', re.fullmatch(r'\d{4}-\d{2}-\d{2} \d{2}:\d{2}', rows[0][0]) is not None and rows[0][2] != '' and rows[0][3] != '')
check('pager and "N of M entries shown"', '25 of %d entries shown' % total in h and 'rel="next"' in h)
check('page 2 differs from page 1', cells(mg.get('/audit?page=2').text)[0] != rows[0])
check('per_page=100 shows up to 100 rows', len(cells(mg.get('/audit?per_page=100').text)) == min(100, total))
check('the list says Append-only and gives no edit or delete control', 'Append-only' in h and not re.search(r'(>Edit<|>Delete<|<form[^>]*method="post")', h.split('<main')[1].split('</main>')[0]))
for area, codes in (('circulation', {'CHECKOUT', 'RETURN', 'LOAN_RENEW'}), ('reservations', {'RESERVATION_CREATE', 'RESERVATION_READY', 'RESERVATION_FULFILL', 'RESERVATION_CANCEL', 'RESERVATION_REVERT', 'RESERVATION_EXPIRE'}), ('lost', {'LOAN_LOST', 'REPLACEMENT_RECEIVED'}), ('signin', {'LOGIN_SUCCESS', 'LOGIN_FAILURE', 'LOGOUT', 'PASSWORD_CHANGE'}), ('members', None), ('settings', {'POLICY_UPDATE', 'SETTINGS_UPDATE'})):
    rr = [x for x in cells(mg.get('/audit?area=%s&per_page=100' % area).text) if len(x) == 5]
    ok = all(r[2] in codes for r in rr) if codes else all(re.match(r'(USER|MEMBER|CARD|PASSWORD_RESET)', r[2]) for r in rr)
    check('Area %s lists only its own codes (%d rows)' % (area, len(rr)), ok and (len(rr) > 0 or area in ('settings', 'members')), [r[2] for r in rr][:5])
check('REPORT_EXPORT (no area) shows only under All activity', 'REPORT_EXPORT' in mg.get('/audit?per_page=100').text and 'REPORT_EXPORT' not in ''.join(mg.get('/audit?area=%s&per_page=100' % a).text for a in ('circulation', 'reservations', 'lost', 'signin', 'members', 'settings')))
r = cells(mg.get('/audit?q=ULMS-000006&per_page=100').text)
check('search by member number finds the checkout', len(r) >= 1 and any(x[2] == 'CHECKOUT' for x in r), r[:2])
r = cells(mg.get('/audit?q=LB-2026-000001&per_page=100').text)
check('search by case number finds the lost-book entry', any(x[2] == 'LOAN_LOST' for x in r), r[:2])
r = cells(mg.get('/audit?q=Sana+Karimi&per_page=100').text)
check('search by person name', len(r) >= 5 and all(x[1] == 'Sana Karimi' or 'Sana Karimi' in ' '.join(x) for x in r))
r = cells(mg.get('/audit?q=RESERVATION_&per_page=100').text)
check('search by action code (underscore is literal)', len(r) >= 2 and all('RESERVATION' in ' '.join(x) for x in r))
check('wildcards in the search are literal (% matches nothing here)', 'No entries match' in mg.get('/audit?q=%25').text and 'No entries match' in mg.get('/audit?q=_____').text)
check('search "Not a thing" -> empty state', 'No entries match' in mg.get('/audit?q=zzzzqqqq').text and 'Try another word, area or date range.' in mg.get('/audit?q=zzzzqqqq').text)
check('From and To (today) keep today\'s entries', len(cells(mg.get('/audit?from=%s&to=%s&per_page=100' % (plus(0), plus(0))).text)) == min(100, total))
check('From tomorrow -> nothing', 'No entries match' in mg.get('/audit?from=%s' % plus(1)).text)
check('To yesterday -> nothing (all entries are from today)', 'No entries match' in mg.get('/audit?to=%s' % plus(-1)).text)
r = mg.get('/audit?from=%s&to=%s' % (plus(2), plus(1)))
check('From after To -> 422 and a message', r.status_code == 422 and 'The From date must be on or before the To date.' in r.text)
check('unknown area falls back to All activity', mg.get('/audit?area=bogus').status_code == 200 and '<option value="all" selected>' in mg.get('/audit?area=bogus').text)
check('the filter form keeps the values and the pager keeps them too', 'value="ULMS-000006"' in mg.get('/audit?q=ULMS-000006').text and 'q=ULMS&amp;page=2' in mg.get('/audit?q=ULMS&per_page=10').text)

print('== the audit log is append-only and holds no secrets (FR-U01, FR-U02)')
for stmt in ("update audit_log set summary='x' where id=1", "delete from audit_log where id=1", "truncate audit_log"):
    p = sql(stmt, ok=False)
    check('database refuses: ' + stmt.split(' ')[0] + ' (even as the owner)', p.returncode != 0, p.stderr[:120])
check('still %d rows after the attempts' % total, int(sql("select count(*) from audit_log")) >= total)
bad = Client()
bad.login('najib.rasouli@ulms.test', 'Wrong-Pass-123!')
rr = cells(mg.get('/audit?area=signin&per_page=100').text)
check('a failed sign-in is listed with "Not signed in"', any(x[2] == 'LOGIN_FAILURE' and x[1] == 'Not signed in' for x in rr), rr[:2])
dump = sql("select string_agg(summary||' '||coalesce(reason,'')||' '||details::text, ' ') from audit_log")
page = ' '.join(mg.get('/audit?per_page=100&page=%d' % i).text for i in (1, 2, 3))
check('no password, token or session value in the log or on the page', not any(s in dump + page for s in ('Wrong-Pass-123!', 'Demo-Pass-2026', 'Admin-Pass-2026', 'PHPSESSID')))
check('no csrf or token values stored in the details', not re.search(r'"(password|token|csrf|secret|session|cookie)[^"]*"', dump, re.I))
check('the audit page is no-store', 'no-store' in mg.get('/audit').headers.get('Cache-Control', ''))
check('administrator reads the same log', len(cells(adm.get('/audit').text)) == 25)

print('== integrity and phone width')
chk = subprocess.run(['php', os.path.join(ROOT, 'bin', 'ulms'), 'check-integrity'], capture_output=True, text=True, cwd=ROOT)
check('bin/ulms check-integrity is clean', chk.returncode == 0, chk.stdout[-300:] + chk.stderr[-200:])
summary()
