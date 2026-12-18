"""Tiny HTTP test helper (PHPUnit is not available here). Used by tests/*.py against `php -S`."""
import os, re, sys, requests

BASE = os.environ.get('ULMS_BASE', 'http://127.0.0.1:8081')
FAILS = []
PASSES = 0

class Client:
    def __init__(self, base=BASE):
        self.s = requests.Session()
        self.base = base
        self.last = None

    def get(self, path, **kw):
        self.last = self.s.get(self.base + path, allow_redirects=kw.pop('follow', False), **kw)
        return self.last

    def post(self, path, data=None, csrf=True, token_from=None, **kw):
        data = dict(data or {})
        if csrf and '_csrf' not in data:
            data['_csrf'] = self.token(token_from or '/login')
        self.last = self.s.post(self.base + path, data=data, allow_redirects=kw.pop('follow', False), **kw)
        return self.last

    def token(self, path):
        r = self.s.get(self.base + path, allow_redirects=True)
        m = re.search(r'name="_csrf" value="([0-9a-f]{64})"', r.text)
        return m.group(1) if m else ''

    def login(self, email, password):
        self.get('/login')
        r = self.post('/login', {'email': email, 'password': password})
        return r

def check(name, cond, extra=''):
    global PASSES
    if cond:
        PASSES += 1
        print('  ok   ' + name)
    else:
        FAILS.append(name)
        print('  FAIL ' + name + (' :: ' + str(extra) if extra else ''))

def summary():
    print('\n%d passed, %d failed' % (PASSES, len(FAILS)))
    if FAILS:
        print('Failed: ' + '; '.join(FAILS))
        sys.exit(1)
