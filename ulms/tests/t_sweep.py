"""Route sweep: every route of config/routes.php, as every role and as a guest. No request may end in a server error,
a guest never gets past the login page (except the public pages), and a role never gets a page its permission does not allow.
Env: any module env (ULMS_BASE); run on a freshly built demo database."""
import json, os, re, subprocess, sys
sys.path.insert(0, os.path.dirname(__file__))
from ulmstest import Client, check, summary

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
routes = json.loads(subprocess.check_output(['php', '-r', 'echo json_encode(require "%s/config/routes.php");' % ROOT]))
role_perms = json.loads(subprocess.check_output(['php', '-r', 'echo json_encode(require "%s/config/permissions.php");' % ROOT]))
perms = {}
for role, codes in role_perms.items():
    for code in codes:
        perms.setdefault(code, []).append(role)
PW = 'Demo-Pass-2026'
ROLES = {'ADM': ('admin@ulms.test', 'Admin-Pass-2026'), 'MGR': ('najib.rasouli@ulms.test', PW), 'LIB': ('sana.karimi@ulms.test', PW),
         'AST': ('omid.naseri@ulms.test', PW), 'MEM': ('zahra.ahmadi@university.edu', PW)}
clients = {}
for code, (em, pw) in ROLES.items():
    c = Client()
    assert c.login(em, pw).status_code == 303, em
    clients[code] = c
anon = Client()
SKIP = {'/logout'}


def fill(path):
    return path.replace('{name}', 'overdue').replace('{type}', 'authors').replace('{token}', 'a' * 32).replace('{id}', '1')


print('== %d routes x 5 roles + guest' % len(routes))
n = 0
for route in routes:
    method, path, handler = route[0], route[1], route[2]
    perm = route[3]
    if path in SKIP or perm == 'loopback':
        continue
    url = fill(path)
    public = perm == 'guest'
    anyuser = perm == 'auth'
    r = anon.get(url) if method == 'GET' else anon.post(url, {}, csrf=False)
    if public:
        check('guest %s %s is not a server error' % (method, path), r.status_code < 500, r.status_code)
    else:
        check('guest %s %s is sent to sign in (or refused)' % (method, path), (method == 'GET' and r.status_code == 302 and r.headers.get('Location', '').startswith('/login')) or (method == 'POST' and r.status_code in (302, 403, 419)), r.status_code)
    for code, c in clients.items():
        r = c.get(url) if method == 'GET' else c.post(url, {}, token_from='/me' if code == 'MEM' else '/dashboard')
        n += 1
        allowed = True if (public or anyuser) else code in perms.get(perm, [])
        if r.status_code >= 500:
            check('%s %s %s no server error' % (code, method, path), False, r.status_code)
        elif not allowed:
            check('%s %s %s is refused' % (code, method, path), r.status_code in (403, 302), r.status_code)
        else:
            check('%s %s %s answers (not 403, not 5xx)' % (code, method, path), r.status_code != 403 and r.status_code < 500, r.status_code)
print('requests sent: %d' % n)
summary()
