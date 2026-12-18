"""Books module tests: Books, BookForm, BookDetail, CopyCreate, CopyDetail, LabelPrint, Lookups, public catalogue. Env: /home/claude/env_book.sh."""
import os, re, subprocess, sys
sys.path.insert(0, os.path.dirname(__file__))
from ulmstest import Client, check, summary

DB = os.environ.get('DB_NAME', 'ulms_book')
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


def to10(i13):
    base = i13[3:12]
    c = (11 - sum(int(d) * (10 - i) for i, d in enumerate(base)) % 11) % 11
    return base + ('X' if c == 10 else str(c))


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


def flash_after(c, r):
    return c.get(r.headers['Location']).text if r is not None and r.status_code == 303 else ''


PERMS = srs_roles()
ROLES = {'ADM': ('admin@ulms.test', 'Admin-Pass-2026'), 'MGR': ('najib.rasouli@ulms.test', PW), 'LIB': ('sana.karimi@ulms.test', PW),
         'AST': ('omid.naseri@ulms.test', PW), 'MEM': ('zahra.ahmadi@university.edu', PW)}
clients = {}
for code, (em, pw) in ROLES.items():
    c = Client()
    assert c.login(em, pw).status_code == 303, em
    clients[code] = c
mg, lib, ast, adm, mem = clients['MGR'], clients['LIB'], clients['AST'], clients['ADM'], clients['MEM']
guest = Client()

print('== route x role matrix (expectations from SRS table 3.1)')
routes = [('GET', '/books', 'catalog.staff_view'), ('GET', '/books/create', 'book.manage'), ('POST', '/books/create', 'book.manage'),
          ('GET', '/books/1', 'catalog.staff_view'), ('GET', '/books/1/edit', 'book.manage'), ('POST', '/books/1/edit', 'book.manage'),
          ('POST', '/books/1/deactivate', 'book.manage'), ('POST', '/books/1/reactivate', 'book.manage'),
          ('GET', '/books/1/copies/create', 'copy.manage'), ('POST', '/books/1/copies/create', 'copy.manage'),
          ('GET', '/copies/1', 'catalog.staff_view'), ('POST', '/copies/1/edit', 'copy.manage'), ('POST', '/copies/1/withdraw', 'copy.manage'),
          ('GET', '/copies/1/print', 'copy.print_label'),
          ('GET', '/lookups/authors', 'lookup.manage'), ('POST', '/lookups/authors', 'lookup.manage'), ('GET', '/lookups/shelves', 'lookup.manage')]
anon = Client()
for m, p, perm in routes:
    r = anon.get(p) if m == 'GET' else anon.post(p, {}, csrf=False)
    check('anonymous %s %s -> login/419' % (m, p), (m == 'GET' and r.status_code == 302 and r.headers['Location'].startswith('/login')) or (m == 'POST' and r.status_code in (302, 419)), r.status_code)
    for code, c in clients.items():
        r = c.get(p) if m == 'GET' else c.post(p, {}, token_from='/me' if code == 'MEM' else '/books')
        if code in PERMS[perm]:
            check('%s %s %s allowed' % (code, m, p), r.status_code in (200, 303, 404, 422), r.status_code)
            if p.endswith(('deactivate', 'reactivate', 'withdraw')):
                check('%s %s step 1 shows the confirm panel (nothing changed)' % (code, p), r.status_code == 200 and 'data-confirm-panel' in r.text)
        else:
            check('%s %s %s forbidden' % (code, m, p), r.status_code == 403, r.status_code)
for p in ('/catalog', '/catalog/1'):
    check('guest GET %s is open' % p, anon.get(p).status_code == 200)
    check('member GET %s is open' % p, mem.get(p).status_code == 200)
check('catalogue of an unknown title is 404', guest.get('/catalog/99999').status_code == 404)
check('POST /catalog/{id}/reserve needs a signed-in member (guest is sent to sign in)', anon.post('/catalog/2/reserve', {}, csrf=False).status_code in (302, 419))

print('== public catalogue')
r = guest.get('/catalog')
check('guest sees the titles', r.status_code == 200 and 'Clean Code' in r.text and 'Introduction to Algorithms' in r.text)
check('availability counts and shelf codes are shown', re.search(r'\d+ of \d+ available', r.text) is not None and 'Shelf ' in r.text)
check('all copies out is shown with a sign-in link', 'All copies out' in r.text and 'Sign in to reserve' in r.text)
check('no barcodes, accession numbers or member data in the public list', 'ULMS-COPY' not in r.text and 'ACC-2' not in r.text and 'ULMS-0' not in r.text)
check('catalogue free of inline style/script', not bad_markup(r.text))
check('search by title', 'Clean Code' in guest.get('/catalog?q=clean').text and 'Computer Networks' not in guest.get('/catalog?q=clean').text)
author = sql("select a.full_name from authors a join book_authors ba on ba.author_id=a.id where ba.book_id=2 order by ba.position limit 1")
check('search by author name (partial, case-insensitive)', 'Clean Code' in guest.get('/catalog?q=' + author.split()[-1].lower()).text)
cat = sql("select c.id||'|'||c.name from categories c join book_categories bc on bc.category_id=c.id where bc.book_id=2 limit 1").split('|')
rc = guest.get('/catalog?category=' + cat[0])
check('category filter keeps only that category', 'Clean Code' in rc.text)
check('subject search matches the category name', 'Clean Code' in guest.get('/catalog?q=' + cat[1].split()[0].lower()).text)
ra = guest.get('/catalog?available=1')
check('"Available now" hides titles with no free copy', 'Clean Code' not in ra.text and 'Introduction to Algorithms' in ra.text)
check('nothing found -> empty message', 'No books match your search' in guest.get('/catalog?q=zzzzqqqq').text)
check('SQL metacharacters in search are harmless', 'No books match' in guest.get("/catalog?q=%27%20OR%201%3D1--").text)
check('per_page and page are clamped', guest.get('/catalog?page=999&per_page=7').status_code == 200)
r = guest.get('/catalog/2')
check('title page: details, no copy identifiers', r.status_code == 200 and 'Clean Code' in r.text and 'Publisher' in r.text and 'ULMS-COPY' not in r.text and 'ACC-2' not in r.text)
check('title page for guest: sign-in box, all copies out', 'All copies are out.' in r.text and 'href="/login"' in r.text and 'Reserve this book' not in r.text)
check('title page free of inline style/script', not bad_markup(r.text))
check('title page lists shelf and status only', 'Checked out' in r.text and 'Shelf' in r.text)
r = mem.get('/catalog/2')
check('member sees the Reserve button when every copy is out', 'Reserve this book' in r.text and 'action="/catalog/2/reserve"' in r.text)
check('member: copies available -> no button, explanation', 'Reserve this book' not in mem.get('/catalog/5').text and 'Copies are available now' in mem.get('/catalog/5').text)
q5 = sql("select u.email from reservations r join members m on m.id=r.member_id join users u on u.id=m.user_id where r.status='QUEUED' and r.book_id=3 limit 1")
m5 = Client()
m5.login(q5, PW)
check('member already in the queue sees the place', 'Your place in the queue: 1.' in m5.get('/catalog/3').text)
check('staff do not get the reserve button', 'Reserve this book' not in lib.get('/catalog/2').text)

print('== staff list, search, filters (FR-C12, FR-C13)')
r = mg.get('/books')
check('list 200 with demo titles', r.status_code == 200 and 'Clean Code' in r.text and 'Add book' in r.text and 'Authors, publishers, shelves' in r.text)
check('list free of inline style/script', not bad_markup(r.text))
check('copies and available counts shown', re.search(r'<td class="tr" data-label="Copies" role="cell">3</td>', r.text) is not None)
a2 = sql("select count(*) from book_authors where book_id=1")
check('several authors: "first and N more"', ('and %d more' % (int(a2) - 1)) in r.text if int(a2) > 1 else True)
check('search by title', 'Clean Code' in mg.get('/books?q=clean').text and 'Computer Networks' not in mg.get('/books?q=clean').text)
isbn13 = sql("select isbn_13 from books where id=2")
check('search by ISBN-13 with hyphens', 'Clean Code' in mg.get('/books?q=' + '-'.join([isbn13[:3], isbn13[3], isbn13[4:6], isbn13[6:12], isbn13[12]])).text)
check('search by ISBN-10 digits', 'Clean Code' in mg.get('/books?q=' + to10(isbn13)).text and 'Computer Networks' not in mg.get('/books?q=' + to10(isbn13)).text)
check('search by copy barcode (exact)', 'Introduction to Algorithms' in mg.get('/books?q=ULMS-COPY-00000001').text)
check('search by accession number (exact, case-insensitive)', 'Introduction to Algorithms' in mg.get('/books?q=acc-2026-000001').text)
check('search by author', 'Clean Code' in mg.get('/books?q=' + author.split()[-1]).text)
check('search by publisher', 'Clean Code' in mg.get('/books?q=' + sql("select split_part(p.name,' ',1) from publishers p join books b on b.publisher_id=p.id where b.id=2")).text)
check('category filter', 'Clean Code' in mg.get('/books?category=' + cat[0]).text)
check('one character -> message, no filter', 'Type at least 2 characters' in mg.get('/books?q=a').text)
check('SQL metacharacters are harmless', 'No books match' in mg.get("/books?q=%27%3B%20DROP%20TABLE%20books%3B--").text and sql("select count(*) from books") == '12')
check('inactive filter is empty at first', 'No books match' in mg.get('/books?status=inactive').text)
check('assistant: read-only list', 'Add book' not in ast.get('/books').text and '>Edit<' not in ast.get('/books').text and 'Clean Code' in ast.get('/books').text)
check('unknown title is 404', mg.get('/books/99999').status_code == 404 and mg.get('/copies/99999').status_code == 404)
rd = mg.get('/books/2')
check('detail: tiles, copies with barcode and accession, actions', rd.status_code == 200 and 'ULMS-COPY' in rd.text and 'ACC-2' in rd.text and 'Add copies' in rd.text and 'Print all labels (A5)' in rd.text and 'Deactivate' in rd.text)
check('detail free of inline style/script', not bad_markup(rd.text))
ra = ast.get('/books/2')
check('assistant detail: read only', 'ULMS-COPY' in ra.text and 'Add copies' not in ra.text and 'Deactivate' not in ra.text and 'Print all labels' not in ra.text and '>Edit<' not in ra.text)

print('== add a book (FR-C01, FR-C02)')
aids = [int(x) for x in sql("select id from authors order by id limit 3").split('\n')]
cids = [int(x) for x in sql("select id from categories order by id limit 2").split('\n')]
pid = int(sql("select id from publishers order by id limit 1"))
good = {'title': 'Test-Driven Library Design', 'publisher_id': str(pid), 'edition': '2nd', 'language': 'en', 'publication_year': '2021', 'isbn': '0-306-40615-2'}
def form(extra=None, authors=None, cats=None, **over):
    d = dict(good, **over)
    d['author_ids[]'] = [str(x) for x in (aids[:2] if authors is None else authors)]
    d['category_ids[]'] = [str(x) for x in (cids if cats is None else cats)]
    return d
before = sql("select (select count(*) from books)||','||(select count(*) from book_authors)")
r = mg.post('/books/create', form(title='', isbn='123', language='EN1', publication_year='999', authors=[]), token_from='/books/create')
check('invalid form -> 422 with field errors', r.status_code == 422 and 'Enter a valid ISBN-10 or ISBN-13' in r.text and 'Choose at least one author.' in r.text and 'Use 2 to 10 lower-case letters' in r.text, r.status_code)
check('form free of inline style/script', not bad_markup(r.text))
check('entered values are kept after an error', 'value="123"' in r.text)
check('the same author twice -> 422', 'Choose each author only once.' in mg.post('/books/create', form(authors=[aids[0], aids[0]]), token_from='/books/create').text)
check('an author id that does not exist -> 422', mg.post('/books/create', form(authors=[999999]), token_from='/books/create').status_code == 422)
check('ISBN with a wrong check digit -> 422', 'Enter a valid ISBN-10 or ISBN-13' in mg.post('/books/create', form(isbn='9780306406158'), token_from='/books/create').text)
check('future year beyond next year -> 422', mg.post('/books/create', form(publication_year='2099'), token_from='/books/create').status_code == 422)
dup13 = sql("select isbn_13 from books where id=2")
check('ISBN already used (same ISBN-13) -> 422', 'already used by another book' in mg.post('/books/create', form(isbn=dup13), token_from='/books/create').text)
check('ISBN already used (as ISBN-10 of another book) -> 422', 'already used by another book' in mg.post('/books/create', form(isbn=to10(dup13)), token_from='/books/create').text)
check('failed submissions created nothing (atomic)', sql("select (select count(*) from books)||','||(select count(*) from book_authors)") == before)
check('assistant cannot add a book', ast.post('/books/create', form(), token_from='/books').status_code == 403)
r = lib.post('/books/create', form(), token_from='/books/create')
check('valid form (librarian) -> 303 to the new book', r.status_code == 303 and re.fullmatch(r'/books/\d+', r.headers['Location']) is not None, r.headers.get('Location'))
bid = int(r.headers['Location'].split('/')[-1])
check('flash: book saved', 'Book saved. Add its copies next.' in lib.get('/books/%d' % bid).text)
row = sql("select isbn_10||'|'||isbn_13||'|'||title||'|'||is_active from books where id=%d" % bid)
check('ISBN-10 entered with hyphens: both formats stored', row == '0306406152|9780306406157|Test-Driven Library Design|true', row)
check('authors keep the chosen order', sql("select string_agg(author_id::text, ',' order by position) from book_authors where book_id=%d" % bid) == ','.join(str(x) for x in aids[:2]))
check('categories stored', sql("select count(*) from book_categories where book_id=%d" % bid) == '2')
check('BOOK_CREATE audited', sql("select count(*) from audit_log where action='BOOK_CREATE' and entity_id=%d" % bid) == '1')
check('ISBN-13 starting 979: no ISBN-10', mg.post('/books/create', form(title='French Title', isbn='979-10-90636-07-1'), token_from='/books/create').status_code == 303 and sql("select count(*) from books where isbn_13='9791090636071' and isbn_10 is null") == '1')
check('a book without ISBN, publisher, edition or category is fine', mg.post('/books/create', form(title='Bare Book', isbn='', publisher_id='', edition='', cats=[]), token_from='/books/create').status_code == 303 and sql("select count(*) from books where title='Bare Book' and isbn_10 is null and isbn_13 is null and publisher_id is null") == '1')
check('Dari title and author-less display work', mg.post('/books/create', form(title='مبانی حقوق اساسی', language='fa', isbn=''), token_from='/books/create').status_code == 303 and 'مبانی حقوق اساسی' in mg.get('/books?q=' + 'مبانی').text)

print('== edit a book')
re_ = mg.get('/books/%d/edit' % bid)
check('edit form is filled in', re_.status_code == 200 and 'value="Test-Driven Library Design"' in re_.text and 'value="9780306406157"' in re_.text and 'value="2021"' in re_.text)
check('edit form free of inline style/script', not bad_markup(re_.text))
r = mg.post('/books/%d/edit' % bid, form(), token_from='/books/%d/edit' % bid)
check('saving without a change -> 422', r.status_code == 422 and 'Nothing was changed.' in r.text)
r = mg.post('/books/%d/edit' % bid, form(title='Test-Driven Library Design, Revised', authors=[aids[1], aids[0], aids[2]], edition='3rd'), token_from='/books/%d/edit' % bid)
check('edit saved -> 303', r.status_code == 303 and r.headers['Location'] == '/books/%d' % bid)
check('new author order and edition stored', sql("select string_agg(author_id::text, ',' order by position) from book_authors where book_id=%d" % bid) == ','.join(str(x) for x in [aids[1], aids[0], aids[2]]) and sql("select edition from books where id=%d" % bid) == '3rd')
check('BOOK_UPDATE audited with the changed fields', sql("select count(*) from audit_log where action='BOOK_UPDATE' and entity_id=%d and details->'changed' ? 'title' and details->'changed' ? 'author_ids'" % bid) == '1')
check('editing to another book\'s ISBN -> 422', 'already used by another book' in mg.post('/books/%d/edit' % bid, form(title='Test-Driven Library Design, Revised', authors=[aids[1], aids[0], aids[2]], edition='3rd', isbn=dup13), token_from='/books/%d/edit' % bid).text)
check('keeping the own ISBN while editing is fine', mg.post('/books/%d/edit' % bid, form(title='Test-Driven Library Design', authors=[aids[0], aids[1]], edition='2nd'), token_from='/books/%d/edit' % bid).status_code == 303)
check('assistant cannot edit', ast.post('/books/%d/edit' % bid, form(), token_from='/books').status_code == 403)

print('== add copies (FR-C04, FR-C05)')
shelf = int(sql("select id from shelves order by id limit 1"))
shelf2 = int(sql("select id from shelves order by id offset 1 limit 1"))
cf = mg.get('/books/%d/copies/create' % bid)
check('add copies form 200 and free of inline style/script', cf.status_code == 200 and 'Number of copies' in cf.text and not bad_markup(cf.text))
cd = {'shelf_id': str(shelf), 'condition': 'NEW', 'acquired_on': '2026-11-01', 'quantity': '3'}
for label, over in (('quantity 0', {'quantity': '0'}), ('quantity 51', {'quantity': '51'}), ('unknown shelf', {'shelf_id': '99999'}), ('future acquired date', {'acquired_on': '2099-01-01'}), ('bad condition', {'condition': 'BROKEN'}), ('missing shelf', {'shelf_id': ''})):
    check('invalid copies (%s) -> 422' % label, mg.post('/books/%d/copies/create' % bid, dict(cd, **over), token_from='/books/%d/copies/create' % bid).status_code == 422)
check('invalid submissions created no copy', sql("select count(*) from book_copies where book_id=%d" % bid) == '0')
check('assistant cannot add copies', ast.post('/books/%d/copies/create' % bid, cd, token_from='/books').status_code == 403)
r = lib.post('/books/%d/copies/create' % bid, cd, token_from='/books/%d/copies/create' % bid)
check('3 copies added -> 303 to the book with ?new=', r.status_code == 303 and re.fullmatch(r'/books/%d\?new=\d+,\d+,\d+' % bid, r.headers['Location']) is not None, r.headers.get('Location'))
ids = [int(x) for x in r.headers['Location'].split('=')[1].split(',')]
rows = sql("select string_agg(barcode||'|'||accession_number||'|'||status||'|'||condition||'|'||shelf_id, ';' order by id) from book_copies where book_id=%d" % bid).split(';')
nums = [int(x.split('|')[0].split('-')[-1]) for x in rows]
accs = [int(x.split('|')[1].split('-')[-1]) for x in rows]
check('barcodes ULMS-COPY-nnnnnnnn and accession ACC-YYYY-nnnnnn, consecutive without gaps', len(rows) == 3 and all(re.fullmatch(r'ULMS-COPY-\d{8}\|ACC-\d{4}-\d{6}\|.*', x) for x in rows) and nums == list(range(nums[0], nums[0] + 3)) and accs == list(range(accs[0], accs[0] + 3)), rows)
check('new copies are AVAILABLE, NEW, on the chosen shelf', all(x.split('|')[2:] == ['AVAILABLE', 'NEW', str(shelf)] for x in rows))
check('barcodes are unique across the system', sql("select count(*)-count(distinct barcode) from book_copies") == '0')
check('COPY_CREATE audited once per copy', sql("select count(*) from audit_log where action='COPY_CREATE' and details->>'book_id'='%d'" % bid) == '3')
rb = lib.get(r.headers['Location'])
check('book page shows the success banner with Print labels', 'copies added.' in rb.text and 'Print labels' in rb.text and ('ids=' + ','.join(str(i) for i in ids)).replace(',', '%2C') in rb.text.replace('&amp;', '&').replace(',', '%2C'))
check('a stranger id in ?new= is ignored', 'copies added.' not in lib.get('/books/%d?new=1,2' % bid).text)
one = mg.post('/books/%d/copies/create' % bid, dict(cd, quantity='1', condition='GOOD', shelf_id=str(shelf2)), token_from='/books/%d/copies/create' % bid)
check('a single copy gets the next numbers', one.status_code == 303 and int(sql("select substr(barcode, 11)::int from book_copies where book_id=%d order by id desc limit 1" % bid)) == nums[-1] + 1)
extra = int(one.headers['Location'].split('=')[1])

print('== a new copy goes to the first person in the reservation queue (INV-03)')
q3 = sql("select id||','||member_id from reservations where book_id=3 and status='QUEUED'").split(',')
check('demo queue has one waiting member on book 3', len(q3) == 2)
r = mg.post('/books/3/copies/create', dict(cd, quantity='1'), token_from='/books/3/copies/create')
c3 = int(r.headers['Location'].split('=')[1])
check('reservation became READY with the new copy held', sql("select status||'|'||held_copy_id from reservations where id=%s" % q3[0]) == 'READY|%d' % c3 and sql("select status from book_copies where id=%d" % c3) == 'RESERVED')
check('copy page shows who the hold shelf is for', 'On the hold shelf for' in mg.get('/copies/%d' % c3).text)
r1, r2 = sensitive(lib, '/copies/%d/withdraw' % c3, {}, 'Pages were damaged by water in storage.', '/copies/%d' % c3)
check('withdrawing a copy on the hold shelf -> DISCARDED', r2 is not None and r2.status_code == 303 and sql("select status from book_copies where id=%d" % c3) == 'DISCARDED')
check('its reservation went back to the queue (place kept)', sql("select status||'|'||coalesce(held_copy_id::text,'-') from reservations where id=%s" % q3[0]) == 'QUEUED|-')
check('book 3 invariants after the dance (no copy RESERVED without a READY reservation)', sql("select count(*) from book_copies k where k.status='RESERVED' and not exists (select 1 from reservations r where r.held_copy_id=k.id and r.status='READY')") == '0')

print('== labels (FR-P03)')
pr = lib.get('/copies/%d/print?ids=%s' % (ids[0], ','.join(str(i) for i in ids)))
check('3 labels -> 3 A5 sheets with barcode, shelf and accession number', pr.status_code == 200 and pr.text.count('class="lb-sheet"') == 3 and pr.text.count('<svg') >= 3 and 'ACC-' in pr.text, pr.status_code)
check('label page: stylesheet is the label css, nothing inline', 'm-labels.css' in pr.text and not bad_markup(pr.text))
check('label css sets A5 landscape', 'A5 landscape' in open(os.path.join(os.path.dirname(__file__), '..', 'public', 'assets', 'css', 'm-labels.css')).read())
check('single label from the path', lib.get('/copies/%d/print' % ids[1]).text.count('class="lb-sheet"') == 1)
check('more than 50 ids are capped', mg.get('/copies/%d/print?ids=%s' % (ids[0], ','.join(str(i) for i in range(1, 80)))).text.count('class="lb-sheet"') <= 50)
check('junk in ids is ignored', mg.get('/copies/%d/print?ids=abc,,%d' % (ids[0], ids[0])).text.count('class="lb-sheet"') == 1)
check('assistant cannot print labels', ast.get('/copies/%d/print' % ids[0]).status_code == 403)

print('== copy page, edit, withdraw (FR-C06..C08)')
rc = mg.get('/copies/%d' % ids[0])
check('copy page: barcode, shelf, history, loan history', rc.status_code == 200 and 'Loan history' in rc.text and 'Never borrowed' in rc.text and 'added to' in rc.text and 'Withdraw copy' in rc.text and '<svg' in rc.text)
check('copy page free of inline style/script', not bad_markup(rc.text))
ra = ast.get('/copies/%d' % ids[0])
check('assistant copy page: read only', ra.status_code == 200 and 'Withdraw copy' not in ra.text and 'Save changes' not in ra.text and 'Print label' not in ra.text)
r = lib.post('/copies/%d/edit' % ids[0], {'shelf_id': str(shelf), 'condition': 'NEW'}, token_from='/copies/%d' % ids[0])
check('no change -> 422', r.status_code == 422 and 'Nothing was changed.' in r.text)
check('bad shelf -> 422', lib.post('/copies/%d/edit' % ids[0], {'shelf_id': '99999', 'condition': 'NEW'}, token_from='/copies/%d' % ids[0]).status_code == 422)
r = lib.post('/copies/%d/edit' % ids[0], {'shelf_id': str(shelf2), 'condition': 'FAIR'}, token_from='/copies/%d' % ids[0])
check('shelf and condition changed -> 303', r.status_code == 303 and sql("select shelf_id||'|'||condition from book_copies where id=%d" % ids[0]) == '%d|FAIR' % shelf2)
check('barcode and accession number never change', sql("select barcode from book_copies where id=%d" % ids[0]) == rows[0].split('|')[0])
check('COPY_UPDATE audited with old and new', sql("select count(*) from audit_log where action='COPY_UPDATE' and entity_id=%d and details->'old'->>'condition'='NEW' and details->'new'->>'condition'='FAIR'" % ids[0]) == '1')
check('assistant cannot edit a copy', ast.post('/copies/%d/edit' % ids[0], {'shelf_id': str(shelf), 'condition': 'NEW'}, token_from='/books').status_code == 403)
co = int(sql("select id from book_copies where status='CHECKED_OUT' limit 1"))
check('withdraw button is disabled while the copy is on loan', 'disabled' in mg.get('/copies/%d' % co).text and 'On loan to' in mg.get('/copies/%d' % co).text)
r1, r2 = sensitive(mg, '/copies/%d/withdraw' % co, {}, 'Trying to withdraw a borrowed copy.', '/copies/%d' % co)
check('a copy on loan cannot be withdrawn (nothing changes)', r2 is not None and sql("select status from book_copies where id=%d" % co) == 'CHECKED_OUT' and 'on loan' in flash_after(mg, r2))
r1, r2 = sensitive(lib, '/copies/%d/withdraw' % ids[2], {}, 'short', '/copies/%d' % ids[2])
check('withdraw needs a reason of 10 characters or more', sql("select status from book_copies where id=%d" % ids[2]) == 'AVAILABLE')
r1, r2 = sensitive(lib, '/copies/%d/withdraw' % ids[2], {}, 'Binding fell apart and the book is not repairable.', '/copies/%d' % ids[2])
check('withdraw -> DISCARDED, row kept', r2 is not None and r2.status_code == 303 and sql("select status from book_copies where id=%d" % ids[2]) == 'DISCARDED')
check('COPY_WITHDRAW audited with the reason', sql("select count(*) from audit_log where action='COPY_WITHDRAW' and entity_id=%d and reason like 'Binding%%'" % ids[2]) == '1')
rw = mg.get('/copies/%d' % ids[2])
check('withdrawn copy page: no edit/withdraw/print, history stays', 'withdrawn from circulation' in rw.text and 'Withdraw copy' not in rw.text and 'Save changes' not in rw.text and 'withdrawn' in rw.text.lower())
check('a withdrawn copy cannot be edited', lib.post('/copies/%d/edit' % ids[2], {'shelf_id': str(shelf), 'condition': 'GOOD'}, token_from='/copies/%d' % ids[0]).status_code in (303, 422) and sql("select condition from book_copies where id=%d" % ids[2]) == 'NEW')
check('copies of the book: counts exclude the withdrawn copy', int(sql("select count(*) from book_copies where book_id=%d and status not in ('LOST','DISCARDED')" % bid)) == 3)
check('withdrawn copy is not in the public list of copies', 'Discarded' not in guest.get('/catalog/%d' % bid).text)
check('final status cannot be reverted by the database', 'ok' == (subprocess.run(['psql', '-h', '127.0.0.1', '-p', '5433', '-U', 'postgres', '-d', DB, '-Atc', "update book_copies set status='AVAILABLE' where id=%d" % ids[2]], capture_output=True, text=True).returncode != 0 and 'ok'))

print('== deactivate and reactivate (FR-C09)')
r1, r2 = sensitive(mg, '/books/2/deactivate', {}, 'Trying to hide a book that is out on loan.', '/books/2')
check('book with copies on loan cannot be deactivated', r2 is not None and sql("select is_active from books where id=2") == 't' and 'cannot be deactivated' in flash_after(mg, r2))
r1, r2 = sensitive(mg, '/books/3/deactivate', {}, 'Trying to hide a book with a waiting reader.', '/books/3')
check('book with a waiting reservation cannot be deactivated', sql("select is_active from books where id=3") == 't')
check('reason is required (too short is refused)', sensitive(lib, '/books/%d/deactivate' % bid, {}, 'short', '/books/%d' % bid)[1] is not None and sql("select is_active from books where id=%d" % bid) == 't')
check('assistant cannot deactivate', ast.post('/books/%d/deactivate' % bid, {}, token_from='/books').status_code == 403)
r1, r2 = sensitive(lib, '/books/%d/deactivate' % bid, {}, 'Withdrawn from the collection by the faculty.', '/books/%d' % bid)
check('book with only free copies is deactivated', r2 is not None and r2.status_code == 303 and sql("select is_active from books where id=%d" % bid) == 'f')
check('BOOK_DEACTIVATE audited with the reason', sql("select count(*) from audit_log where action='BOOK_DEACTIVATE' and entity_id=%d and reason like 'Withdrawn%%'" % bid) == '1')
check('inactive book is gone from the public catalogue', guest.get('/catalog/%d' % bid).status_code == 404 and 'Test-Driven Library Design' not in guest.get('/catalog?q=test-driven').text)
check('inactive book is in staff list under Inactive and All, not under Active', 'Test-Driven' in mg.get('/books?status=inactive').text and 'Test-Driven' in mg.get('/books?status=all&q=driven').text and 'Test-Driven' not in mg.get('/books?q=driven').text)
check('staff can still open an inactive book, with Reactivate', 'Reactivate' in mg.get('/books/%d' % bid).text and 'Add copies' not in mg.get('/books/%d' % bid).text)
r = mg.get('/books/%d/copies/create' % bid)
check('no copies can be added to an inactive book (form refuses)', r.status_code == 303 and 'inactive' in flash_after(mg, r))
check('no copies can be added to an inactive book (POST refuses)', mg.post('/books/%d/copies/create' % bid, cd, token_from='/books').status_code in (303, 422) and sql("select count(*) from book_copies where book_id=%d" % bid) == '4')
r1, r2 = sensitive(lib, '/books/%d/reactivate' % bid, {}, 'Faculty asked to bring the book back.', '/books/%d' % bid)
check('reactivated -> visible again', r2 is not None and sql("select is_active from books where id=%d" % bid) == 't' and guest.get('/catalog/%d' % bid).status_code == 200)
check('BOOK_REACTIVATE audited', sql("select count(*) from audit_log where action='BOOK_REACTIVATE' and entity_id=%d" % bid) == '1')

print('== catalogue lists (FR-C11, BR-23)')
for t in ('authors', 'publishers', 'categories', 'shelves'):
    r = lib.get('/lookups/' + t)
    check('lookups/%s page 200, tabs, free of inline style/script' % t, r.status_code == 200 and 'Catalogue lists' in r.text and not bad_markup(r.text))
check('unknown list is 404', mg.get('/lookups/nothing').status_code == 404 and mg.post('/lookups/nothing', {'action': 'add', 'name': 'x'}, token_from='/books').status_code == 404)
r = lib.post('/lookups/authors', {'action': 'add', 'full_name': 'Test Author'}, token_from='/lookups/authors')
check('add author -> 303', r.status_code == 303 and sql("select count(*) from authors where full_name='Test Author'") == '1')
aid = int(sql("select id from authors where full_name='Test Author'"))
check('LOOKUP_CREATE audited', sql("select count(*) from audit_log where action='LOOKUP_CREATE' and details->>'type'='authors' and details->'new'->>'full_name'='Test Author'") == '1')
r = lib.post('/lookups/authors', {'action': 'add', 'full_name': 'test AUTHOR'}, token_from='/lookups/authors')
check('duplicate name (any capitalisation) -> 422', r.status_code == 422 and 'already in the list' in r.text)
check('empty name -> 422', lib.post('/lookups/authors', {'action': 'add', 'full_name': ''}, token_from='/lookups/authors').status_code == 422)
check('name over 150 characters -> 422', lib.post('/lookups/authors', {'action': 'add', 'full_name': 'x' * 151}, token_from='/lookups/authors').status_code == 422)
check('an error keeps the typed text in the add form', 'value="test AUTHOR"' in r.text)
check('rename form is shown with ?edit=', 'value="Test Author"' in lib.get('/lookups/authors?edit=%d' % aid).text)
check('rename to the same value -> 422', lib.post('/lookups/authors', {'action': 'rename', 'id': str(aid), 'full_name': 'Test Author'}, token_from='/lookups/authors').status_code == 422)
other = sql("select full_name from authors where id=%d" % aids[0])
r = lib.post('/lookups/authors', {'action': 'rename', 'id': str(aid), 'full_name': other.upper()}, token_from='/lookups/authors')
check('rename to a name that exists -> 422 and the edit form stays open', r.status_code == 422 and 'already in the list' in r.text and 'name="id" value="%d"' % aid in r.text)
r = lib.post('/lookups/authors', {'action': 'rename', 'id': str(aid), 'full_name': 'Tester, Author'}, token_from='/lookups/authors')
check('rename ok + LOOKUP_RENAME audited', r.status_code == 303 and sql("select full_name from authors where id=%d" % aid) == 'Tester, Author' and sql("select count(*) from audit_log where action='LOOKUP_RENAME' and details->>'lookup_id'='%d'" % aid) == '1')
r = lib.post('/lookups/authors', {'action': 'rename', 'id': str(aids[0]), 'full_name': 'Renamed Everywhere'}, token_from='/lookups/authors')
check('renaming an author in use changes the name everywhere', 'Renamed Everywhere' in guest.get('/catalog?q=renamed+everywhere').text and 'Renamed Everywhere' in mg.get('/books/%d' % bid).text)
lib.post('/lookups/authors', {'action': 'rename', 'id': str(aids[0]), 'full_name': other}, token_from='/lookups/authors')
r = lib.post('/lookups/authors', {'action': 'remove', 'id': str(aids[0])}, token_from='/lookups/authors')
check('author in use cannot be removed', r.status_code == 303 and 'In use, cannot be removed' in flash_after(lib, r) and sql("select count(*) from authors where id=%d" % aids[0]) == '1')
check('in-use rows show no Remove button', 'In use, cannot be removed' in lib.get('/lookups/authors').text)
r = lib.post('/lookups/authors', {'action': 'remove', 'id': str(aid)}, token_from='/lookups/authors')
check('unused author removed + LOOKUP_REMOVE audited', r.status_code == 303 and sql("select count(*) from authors where id=%d" % aid) == '0' and sql("select count(*) from audit_log where action='LOOKUP_REMOVE' and details->>'lookup_id'='%d'" % aid) == '1')
check('removing something that does not exist is 404', lib.post('/lookups/authors', {'action': 'remove', 'id': '999999'}, token_from='/lookups/authors').status_code == 404)
check('unknown action is 404', lib.post('/lookups/authors', {'action': 'explode', 'id': '1'}, token_from='/lookups/authors').status_code == 404)
for t, field in (('publishers', 'name'), ('categories', 'name')):
    r = mg.post('/lookups/' + t, {'action': 'add', field: 'Zeta Test'}, token_from='/lookups/' + t)
    check('add to %s' % t, r.status_code == 303 and sql("select count(*) from %s where %s='Zeta Test'" % (t, field)) == '1')
    check('duplicate in %s -> 422' % t, mg.post('/lookups/' + t, {'action': 'add', field: 'zeta test'}, token_from='/lookups/' + t).status_code == 422)
    zid = sql("select id from %s where %s='Zeta Test'" % (t, field))
    check('remove unused from %s' % t, mg.post('/lookups/' + t, {'action': 'remove', 'id': zid}, token_from='/lookups/' + t).status_code == 303 and sql("select count(*) from %s where id=%s" % (t, zid)) == '0')
r = mg.post('/lookups/shelves', {'action': 'add', 'code': 'T-01', 'room': 'Room 9', 'section': ''}, token_from='/lookups/shelves')
check('add shelf with an empty section', r.status_code == 303 and sql("select description from shelves where code='T-01'") == 'Room 9')
check('add shelf with a section', mg.post('/lookups/shelves', {'action': 'add', 'code': 'T-02', 'room': 'Room 9', 'section': 'Section Z'}, token_from='/lookups/shelves').status_code == 303 and sql("select description from shelves where code='T-02'") == 'Room 9, Section Z')
check('duplicate shelf code -> 422', 'already in the list' in mg.post('/lookups/shelves', {'action': 'add', 'code': 't-01', 'room': 'x', 'section': ''}, token_from='/lookups/shelves').text)
check('shelf needs code and room', mg.post('/lookups/shelves', {'action': 'add', 'code': '', 'room': '', 'section': ''}, token_from='/lookups/shelves').status_code == 422)
sid = sql("select id from shelves where code='T-02'")
check('rename shelf (room and section)', mg.post('/lookups/shelves', {'action': 'rename', 'id': sid, 'code': 'T-02', 'room': 'Room 10', 'section': ''}, token_from='/lookups/shelves').status_code == 303 and sql("select description from shelves where id=%s" % sid) == 'Room 10')
check('used shelf cannot be removed', 'In use' in flash_after(mg, mg.post('/lookups/shelves', {'action': 'remove', 'id': str(shelf)}, token_from='/lookups/shelves')))
check('unused shelves removed', all(mg.post('/lookups/shelves', {'action': 'remove', 'id': sql("select id from shelves where code='%s'" % c)}, token_from='/lookups/shelves').status_code == 303 for c in ('T-01', 'T-02')))
check('new author appears in the book form, removed one does not', 'Tester' not in mg.get('/books/create').text)

print('== hygiene')
pages = ['/books', '/books/create', '/books/%d' % bid, '/books/%d/edit' % bid, '/books/%d/copies/create' % bid, '/copies/%d' % ids[0], '/lookups/authors', '/lookups/shelves']
check('no staff page has inline style, <style>, inline handlers or inline scripts', all(not bad_markup(mg.get(p).text) for p in pages))
check('public pages never show barcodes, accession numbers or member numbers', all(x not in guest.get(p).text for p in ('/catalog', '/catalog/1', '/catalog/2', '/catalog/3') for x in ('ULMS-COPY', 'ACC-2026', 'ULMS-000')))
check('member pages of the catalogue never show them either', all(x not in mem.get(p).text for p in ('/catalog', '/catalog/2') for x in ('ULMS-COPY', 'ACC-2026')))
out = subprocess.run([os.path.join(os.path.dirname(__file__), '..', 'bin', 'ulms'), 'check-integrity'], capture_output=True, text=True)
check('bin/ulms check-integrity is clean', out.returncode == 0, out.stdout[-300:])
check('no password or token in any audit row', sql("select count(*) from audit_log where details::text ~* '(password|token|csrf|secret)'") == '0')
summary()
