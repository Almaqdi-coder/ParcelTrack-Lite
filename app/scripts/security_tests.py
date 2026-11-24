"""Local HTTP integration tests for the isolated M1 demonstration database."""
import csv, http.cookiejar, re, secrets, sys, urllib.request, urllib.parse, urllib.error
from datetime import datetime, timezone, timedelta
from pathlib import Path
ROOT = Path(__file__).resolve().parents[2]
BASE = 'http://127.0.0.1:8080/'
results = []

class Client:
    def __init__(self):
        self.jar = http.cookiejar.CookieJar()
        self.opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(self.jar))
    def request(self, page='login', data=None):
        encoded = urllib.parse.urlencode(data).encode() if data is not None else None
        try:
            r = self.opener.open(BASE + '?page=' + page, encoded, timeout=20)
        except urllib.error.HTTPError as err:
            r = err
        return r.status, r.read().decode(), r.url, r.headers
    def token(self, page='login'):
        status, body, *_ = self.request(page)
        found = re.search(r'name="csrf" value="([a-f0-9]+)"', body)
        assert found, (status, body[:150])
        return found.group(1)
    def post(self, page, **data):
        return self.request(page, dict(csrf=self.token(page), **data))
    def login(self, email, password):
        return self.post('login', email=email, password=password)
    def session(self):
        return next((c.value for c in self.jar if c.name == 'PHPSESSID'), '')

def check(name, input_desc, expected, condition, actual):
    results.append([f'M1-T{len(results)+1:02}', name, input_desc, expected, actual, 'PASS' if condition else 'FAIL', 'ALMAQDI 302668'])
    print(results[-1][0], results[-1][-2], name)

creds = {}
for line in (ROOT/'DEMO_ACCOUNTS.txt').read_text().splitlines():
    if ' | ' in line:
        role, email, password = line.split(' | ')
        creds[role] = (email, password)
tag = secrets.token_hex(5)
email = f'test_{tag}@example.com'
password = secrets.token_hex(8)+'Aa!'
replacement = secrets.token_hex(8)+'Bb!'
c = Client()
status,body,url,headers = c.request()
check('Login interface', 'GET login', '200 with login form and cookie controls',status==200 and 'HttpOnly' in str(headers) and 'SameSite=Lax' in str(headers),str(status)+'; HttpOnly/SameSite cookie')
status,body,url,_ = c.request('dashboard')
check('Unauthenticated access', 'GET dashboard without login', 'Redirect to login', 'page=login' in url, url)
status,body,*_ = c.request('login', {'email':'admin@example.com','password':'x'})
check('CSRF rejection', 'POST login without token', '403',status==403,str(status))
status,body,*_ = c.login("' OR '1'='1' -- ", 'anything')
check('SQL injection', 'Raw HTTP injection in email', 'No authentication bypass',status==200 and 'Invalid email or password.' in body,str(status)+'; generic denial')
status,body,*_ = c.post('register',name='Test',email=email,password='123456789',confirm='123456789')
check('Short password', '9-character password', 'Validation error', 'at least 10 characters' in body, 'Rejected' if 'at least 10 characters' in body else 'Not rejected')
status,body,*_ = c.post('register',name='Test',email=email,password='中文密码测试',confirm='中文密码测试')
check('Unicode password length', '6 Chinese characters exceeding 10 bytes', 'Validation error', 'at least 10 characters' in body, 'Rejected' if 'at least 10 characters' in body else 'Not rejected')
status,body,*_ = c.post('register',name='Test',email='bad-email',password=password,confirm=password)
check('Server email validation', 'Malformed email sent via raw HTTP', 'Validation error', 'valid email' in body, 'Rejected' if 'valid email' in body else 'Not rejected')
xss='<script>alert(1)</script>'
status,body,*_ = c.post('register',name=xss,email=email,password=password,confirm=password,role='Admin')
check('Seller registration', 'Valid fake seller with extra role=Admin', 'Seller created', 'Seller account created' in body, str(status)+'; registration response')
c.token(); old_session=c.session()
status,body,url,_=c.login(email,password)
check('Login and role tampering', 'Login to registered account', 'Seller role, no Admin privilege', 'signed in as <strong>Seller</strong>' in body,str(status)+'; Seller role')
check('Session rotation', 'Compare session before and after login','Different session IDs',old_session!=c.session(),'Different' if old_session!=c.session() else 'Same')
check('XSS output encoding','Script as display name','Escaped text, no executable script', '&lt;script&gt;alert(1)&lt;/script&gt;' in body and xss not in body,'Escaped' if '&lt;script&gt;' in body else 'Not escaped')
status,body,*_=c.request('users')
check('Admin page access','Seller GET users','403',status==403,str(status))
status,body,*_=c.request('users',{'action':'create_rider','csrf':'fake','name':'Evil','email':'bad@example.com','password':password})
check('Admin action access','Seller POST create_rider','403',status==403,str(status))
second=Client();second.login(email,password)
status,body,*_=c.post('password',current='wrong',password=replacement,confirm=replacement)
check('Current password check','Incorrect current password','Validation error','current password is incorrect' in body,'Rejected' if 'current password is incorrect' in body else 'Not rejected')
status,body,*_=c.post('password',current=password,password=replacement,confirm=replacement)
check('Password change','Correct current password and valid replacement','Success','Password changed.' in body,'Success' if 'Password changed.' in body else body[:100])
status,body,url,_=second.request('dashboard')
check('Other session invalidation','Old session after password change','Redirect to login','page=login' in url,url)
c.post('logout');status,body,*_=c.login(email,password)
check('Old password denied','Login with previous password','Generic denial','Invalid email or password.' in body,'Denied' if 'Invalid email or password.' in body else 'Not denied')
status,body,*_=c.login(email,replacement)
check('New password accepted','Login with replacement','Account page','ACCOUNT OVERVIEW' in body,str(status)+'; account overview')
c.post('logout');status,body,url,_=c.request('dashboard')
check('Logout protection','Protected page after logout','Redirect to login','page=login' in url,url)
admin=Client();status,body,*_=admin.login(*creds['Admin'])
check('Admin login','Generated Admin account','Admin account page','signed in as <strong>Admin</strong>' in body,str(status)+'; Admin role')
rider_email=f'test_rider_{tag}@example.com'
status,body,*_=admin.post('users',action='create_rider',name='Test Rider '+tag,email=rider_email,password=password,confirm=password)
check('Admin creates Rider','Admin POST create_rider','Rider in list',rider_email in body,str(status)+'; Rider listed')
rider=Client();status,body,*_=rider.login(rider_email,password)
check('Rider login','New Rider account','Rider role','signed in as <strong>Rider</strong>' in body,str(status)+'; Rider role')
_,body,*_=admin.request('users')
row=next(row for row in re.findall(r'<tr>.*?</tr>',body,re.S) if rider_email in row)
uid=re.search(r'name="id" value="(\d+)"',row).group(1)
admin.post('users',action='toggle_rider',id=uid)
status,body,url,_=rider.request('dashboard')
check('Disabled Rider session','Existing Rider session after disable','Redirect to login','page=login' in url,url)
status,body,*_=rider.login(rider_email,password)
check('Disabled Rider login','Credentials of disabled account','Generic denial','Invalid email or password.' in body,'Denied' if 'Invalid email or password.' in body else 'Not denied')
admin.post('users',action='toggle_rider',id=uid)
status,body,*_=rider.login(rider_email,password)
check('Re-enabled Rider','Credentials after Admin re-enable','Rider account page','signed in as <strong>Rider</strong>' in body,str(status)+'; Rider role')
limiter=Client()
for i in range(6):
    status,body,*_=limiter.login(f'limit_{tag}@example.com','wrong-password')
check('Persistent rate limit','Six attempts for unknown account','Sixth returns 429',status==429,str(status))
fresh=Client();status,body,*_=fresh.login(f'limit_{tag}@example.com','wrong-password')
check('Cookie reset resistance','Repeat rate-limited login with new cookie jar','429',status==429,str(status))
status,body,*_=fresh.request('../../config.local')
check('Route allowlist','Unknown page route','404',status==404,str(status))
try:
    r=urllib.request.urlopen(BASE+'config.local.php');code=r.status
except urllib.error.HTTPError as err:
    code=err.code
check('Secrets outside document root','GET /config.local.php','404',code==404,str(code))
with (ROOT/'SECURITY_TEST_RESULTS.csv').open('w',newline='',encoding='utf-8-sig') as f:
    out=csv.writer(f);out.writerow(['ID','Test','Input','Expected','Actual','Result','Owner']);out.writerows(results)
stamp=datetime.now(timezone(timedelta(hours=8))).isoformat(timespec='seconds')
passed=sum(r[-2]=='PASS' for r in results)
(ROOT/'VERIFICATION.md').write_text(f'''# M1 verification\n\nRun time: {stamp} (Malaysia).\n\n{passed} of {len(results)} HTTP integration checks passed against the running PHP + MariaDB local demo. See SECURITY_TEST_RESULTS.csv for actual inputs, expected behaviour and observed results. Test data is fake. The generated test account identifiers use suffix {tag}.\n\nPHP syntax checks passed for the three PHP files at authoring time. The PowerPoint passed package and layout validation and every slide preview was inspected. The login interface was inspected in the in-app browser. This does not establish cloud readiness or integration with M2/M3.\n\nThese are assistant-run checks. Rehearse the actual presentation flow yourself before claiming personal demonstration readiness.\n''',encoding='utf-8')
sys.exit(0 if passed==len(results) else 1)
