<?php
declare(strict_types=1);
/**
 * Module 2 security + integration tests (MAHI ABDULLAH AL, 297176).
 * Run from the command line while the site is running (same style as m3_tests.php):
 *   php app/scripts/m2_tests.php http://127.0.0.1:8080 [http://127.0.0.1:8081]
 * The optional 2nd URL is a copy of the site whose config.local.php has a WRONG database
 * password (used for the generic-error test). Creates its own FAKE users/parcels in the local
 * demo database (INSERT/DELETE rights as in config.local.php). Local demo database only.
 * Writes app/scripts/m2_results_latest.txt.
 */
if (PHP_SAPI !== 'cli') { exit; }
$base = rtrim($argv[1] ?? 'http://127.0.0.1:8080', '/');
$badBase = isset($argv[2]) ? rtrim($argv[2], '/') : '';
$cfg = require dirname(__DIR__, 2) . '/config.local.php';
$pdo = new PDO($cfg['dsn'], $cfg['username'], $cfg['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
require dirname(__DIR__) . '/src/m2.php';          // only for the tracking-number generator / normaliser

$results = []; $pass = 0; $fail = 0;
function check(string $id, string $input, string $expected, bool $ok, string $actual): void {
    global $results, $pass, $fail;
    $ok ? $pass++ : $fail++;
    $results[] = [$id, $input, $expected, $actual, $ok ? 'PASS' : 'FAIL'];
}
function req(string $jar, string $method, string $url, array $post = []): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 20]);
    if ($method === 'POST') { curl_setopt($ch, CURLOPT_POST, true); curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post)); }
    $raw = (string)curl_exec($ch); $hs = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE); $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
    $h = []; foreach (explode("\r\n", substr($raw, 0, $hs)) as $l) { if (strpos($l, ':') !== false) { [$k, $v] = explode(':', $l, 2); $h[strtolower(trim($k))][] = trim($v); } }
    return ['code' => $code, 'body' => substr($raw, $hs), 'h' => $h, 'loc' => $h['location'][0] ?? ''];
}
function url(string $page, array $p = []): string { global $base; return $base . '/?' . http_build_query(['page' => $page] + $p); }
function jar(): string { return tempnam(sys_get_temp_dir(), 'm2jar'); }
function tok(string $jar, string $page = 'login'): string { $r = req($jar, 'GET', url($page)); preg_match('/name="csrf" value="([a-f0-9]{64})"/', $r['body'], $m); return $m[1] ?? ''; }
function login(string $email, string $pw): string { $j = jar(); $r = req($j, 'POST', url('login'), ['csrf' => tok($j), 'email' => $email, 'password' => $pw]); if ($r['code'] !== 303) { throw new RuntimeException("login failed for $email"); } return $j; }
function register(string $j, array $f, ?string $csrf = null): array { return req($j, 'POST', url('register_parcel'), ['csrf' => $csrf ?? tok($j, 'register_parcel')] + $f); }
function resetLimits(): void { global $pdo; $pdo->exec('DELETE FROM login_limits'); }
function parcels(): int { global $pdo; return (int)$pdo->query('SELECT COUNT(*) FROM parcels')->fetchColumn(); }
function plain(string $s): string { return trim(preg_replace('/\s+/', ' ', strip_tags($s))); }

$pass_ = 'M2-Test-Passw0rd-' . bin2hex(random_bytes(3)); $tag = bin2hex(random_bytes(3));
$mk = function (string $n, string $role, int $active = 1) use ($pdo, $pass_, $tag): array {
    $email = strtolower("m2-$n-$tag@test.local");
    $pdo->prepare('INSERT INTO users (name,email,password_hash,role,active) VALUES (?,?,?,?,?)')->execute(["M2 $n", $email, password_hash($pass_, PASSWORD_BCRYPT), $role, $active]);
    return [(int)$pdo->lastInsertId(), $email];
};
[$aId, $aMail] = $mk('sellerA', 'Seller'); [$bId, $bMail] = $mk('sellerB', 'Seller'); [$admId, $admMail] = $mk('admin', 'Admin'); [$ridId, $ridMail] = $mk('rider', 'Rider'); [$offId, $offMail] = $mk('sellerOff', 'Seller');
resetLimits();
$A = login($aMail, $pass_); resetLimits(); $B = login($bMail, $pass_); resetLimits(); $ADM = login($admMail, $pass_); resetLimits(); $RID = login($ridMail, $pass_); resetLimits(); $OFF = login($offMail, $pass_); resetLimits();
$valid = ['recipient_name' => 'Siti Aminah binti Hassan', 'phone' => '012-345 6789', 'address' => 'No 12, Jalan Bunga Raya, 06000 Jitra, Kedah', 'weight' => '1.50'];
$auditBefore = (int)$pdo->query('SELECT COALESCE(MAX(id),0) FROM audit_log')->fetchColumn();

/* ---- access control (P1) ---- */
foreach (['register_parcel', 'seller_parcels', 'parcel_detail'] as $pg) {
    $r = req(jar(), 'GET', url($pg, ['id' => 1]));
    check('AC-01', "Anonymous opens page=$pg", 'Redirect (303) to login', $r['code'] === 303 && strpos($r['loc'], 'page=login') !== false, "HTTP {$r['code']} -> {$r['loc']}");
}
$n = parcels(); $anon = jar(); $r = req($anon, 'POST', url('register_parcel'), ['csrf' => tok($anon), 'recipient_name' => 'X'] + $valid);
check('AC-02', 'Anonymous POST register_parcel (with a valid CSRF token from the login page)', 'Redirect to login, no parcel created', $r['code'] === 303 && parcels() === $n, "HTTP {$r['code']}, rows +" . (parcels() - $n));
foreach (['Admin' => $ADM, 'Rider' => $RID] as $who => $j) {
    $c = [req($j, 'GET', url('seller_parcels'))['code'], req($j, 'GET', url('register_parcel'))['code'], req($j, 'GET', url('parcel_detail', ['id' => 1]))['code']];
    check('AC-03', "$who opens the three seller pages", 'HTTP 403 on all', $c === [403, 403, 403], 'HTTP ' . implode(',', $c));
}
$pdo->prepare('UPDATE users SET active = 0 WHERE id = ?')->execute([$offId]);
$r = req($OFF, 'GET', url('seller_parcels'));
check('AC-04', 'Seller account disabled while signed in (policy P1)', 'Session no longer works: redirect to login', $r['code'] === 303 && strpos($r['loc'], 'page=login') !== false, "HTTP {$r['code']}");
$n = parcels(); $r = req($ADM, 'POST', url('register_parcel'), ['csrf' => tok($ADM, 'dashboard')] + $valid);
check('AC-05', 'Admin POSTs a parcel registration', 'HTTP 403, no parcel created', $r['code'] === 403 && parcels() === $n, "HTTP {$r['code']}");

/* ---- registration (functional) ---- */
$n = parcels(); $r = register($A, $valid);
$row = $pdo->query('SELECT * FROM parcels ORDER BY id DESC LIMIT 1')->fetch();
$hist = $pdo->query('SELECT * FROM status_history WHERE parcel_id = ' . (int)$row['id'])->fetchAll();
check('F-01', 'Seller A registers a valid parcel', '303 redirect; +1 row; Registered; rider_id NULL; seller_id = A', $r['code'] === 303 && parcels() === $n + 1 && $row['current_status'] === 'Registered' && $row['rider_id'] === null && (int)$row['seller_id'] === $aId, "HTTP {$r['code']}, rows +" . (parcels() - $n) . ", status={$row['current_status']}, rider_id=" . var_export($row['rider_id'], true) . ", seller_id match=" . ((int)$row['seller_id'] === $aId ? 'yes' : 'NO'));
check('F-02', 'Tracking number format', 'PT-XXXX-XXXX-XXXX-XXXX (32-symbol alphabet)', (bool)preg_match('/^PT(-[0-9A-HJKMNP-TV-Z]{4}){4}$/', $row['tracking_number']), 'Generated ' . substr($row['tracking_number'], 0, 7) . '...');
check('F-03', 'First status_history row', '1 row: NULL -> Registered by the seller', count($hist) === 1 && $hist[0]['status'] === 'Registered' && $hist[0]['old_status'] === null && (int)$hist[0]['changed_by'] === $aId, count($hist) . ' row(s)');
check('F-04', 'Phone "012-345 6789" normalised', 'Stored as 0123456789', $row['phone'] === '0123456789', 'Stored ' . $row['phone']);
$A_ID = (int)$row['id']; $A_TN = $row['tracking_number'];
$d = req($A, 'GET', url('parcel_detail', ['id' => $A_ID]));
check('F-05', 'Redirect target after registering (own detail page)', 'HTTP 200; tracking number, address and success notice', $r['loc'] === '/?page=parcel_detail&id=' . $A_ID && $d['code'] === 200 && strpos($d['body'], $A_TN) !== false && strpos($d['body'], 'Jalan Bunga Raya') !== false && strpos($d['body'], 'Parcel registered') !== false, "Location {$r['loc']}, HTTP {$d['code']}");
$l = req($A, 'GET', url('seller_parcels'));
check('F-06', 'Seller A list shows own parcel', 'Tracking number listed', strpos($l['body'], $A_TN) !== false, "HTTP {$l['code']}");
foreach ([['Ahmad bin Ali', '+60 12-345 6789'], ['Ravi a/l Kumar', '0412345678'], ["Nur O'Brien-Lee", '60123456789']] as [$nm, $ph]) {
    $n = parcels(); $x = register($A, ['recipient_name' => $nm, 'phone' => $ph] + $valid);
    check('F-07', "Valid name/phone variant: $nm / $ph", 'Accepted (303)', $x['code'] === 303 && parcels() === $n + 1, "HTTP {$x['code']}");
}

/* ---- validation ---- */
$bad = [['phone', 'abcdefghij'], ['phone', '123'], ['phone', '0123'], ['phone', '+1 555 123 4567'], ['phone', '0123456789012345'], ['phone', "0123456789'; DROP TABLE parcels;--"],
    ['weight', '-5'], ['weight', '0'], ['weight', 'abc'], ['weight', '1e2'], ['weight', '51'], ['weight', '1.234'], ['weight', ''],
    ['recipient_name', '<script>alert(1)</script>'], ['recipient_name', '<img src=x onerror=alert(1)>'], ['recipient_name', 'A'], ['recipient_name', "Robert'); DROP TABLE users;--"],
    ['address', 'short'], ['address', "bad\x00control chars in the address field"], ['address', str_repeat('A', 300)]];
foreach ($bad as [$f, $v]) {
    $n = parcels(); $x = register($A, [$f => $v] + $valid);
    check('V-01', "Invalid $f = \"" . substr(str_replace("\x00", '\\0', $v), 0, 40) . '"', 'Rejected: HTTP 400 with error message, no row', $x['code'] === 400 && strpos($x['body'], 'class="error"') !== false && parcels() === $n, "HTTP {$x['code']}, rows +" . (parcels() - $n));
}
$n = parcels(); $x = register($A, ['recipient_name' => ['x'], 'weight' => ['1']] + $valid);
check('V-02', 'Array parameters recipient_name[]=x, weight[]=1', 'Rejected, no row, no PHP error text', $x['code'] === 400 && parcels() === $n && !preg_match('/Warning|Fatal|Stack trace/i', $x['body']), "HTTP {$x['code']}");

/* ---- CSRF + tampering ---- */
$n = parcels(); $x = req($A, 'POST', url('register_parcel'), $valid);
check('C-01', 'POST without CSRF token', 'HTTP 403, no row', $x['code'] === 403 && parcels() === $n, "HTTP {$x['code']}");
$x = register($A, $valid, str_repeat('a', 64));
check('C-02', 'POST with wrong CSRF token', 'HTTP 403, no row', $x['code'] === 403 && parcels() === $n, "HTTP {$x['code']}");
$x = register($A, $valid + ['seller_id' => (string)$bId, 'rider_id' => (string)$ridId, 'current_status' => 'Delivered', 'tracking_number' => 'PT-AAAA-AAAA-AAAA-AAAA']);
$row = $pdo->query('SELECT * FROM parcels ORDER BY id DESC LIMIT 1')->fetch();
check('C-03', "Form tampering: seller_id=B, rider_id, current_status=Delivered, chosen tracking number", 'Extra fields ignored: seller = session user, Registered, rider NULL, random number', (int)$row['seller_id'] === $aId && $row['current_status'] === 'Registered' && $row['rider_id'] === null && $row['tracking_number'] !== 'PT-AAAA-AAAA-AAAA-AAAA', "seller match=" . ((int)$row['seller_id'] === $aId ? 'yes' : 'NO') . ", status={$row['current_status']}");

/* ---- XSS ---- */
register($A, ['address' => '<script>alert(1)</script> "><img src=x onerror=alert(2)> Jalan 5, Jitra'] + $valid);
$xid = (int)$pdo->query('SELECT MAX(id) FROM parcels')->fetchColumn();
$d = req($A, 'GET', url('parcel_detail', ['id' => $xid]));
check('X-01', 'Address containing <script> and <img onerror> (stored XSS)', 'Stored, but shown HTML-encoded; no executable tag', strpos($d['body'], '&lt;script&gt;alert(1)&lt;/script&gt;') !== false && strpos($d['body'], '<script>alert') === false && strpos($d['body'], '<img src=x') === false, "HTTP {$d['code']}");
$q = req($A, 'GET', url('seller_parcels', ['q' => '"><script>alert(3)</script>']));
check('X-02', 'Reflected XSS in search box', 'Echoed value encoded', strpos($q['body'], '<script>alert(3)') === false && strpos($q['body'], '&lt;script&gt;alert(3)') !== false, "HTTP {$q['code']}");
$t = req(jar(), 'GET', url('track', ['no' => '<script>alert(4)</script>']));
check('X-03', 'XSS payload in public tracking number', 'Not echoed as executable HTML', strpos($t['body'], '<script>alert(4)') === false, "HTTP {$t['code']}");
$x = register($A, ['recipient_name' => '"><svg onload=alert(5)>'] + $valid);
check('X-04', 'XSS payload in recipient name', 'Rejected by validation', $x['code'] === 400, "HTTP {$x['code']}");
$csp = $d['h']['content-security-policy'][0] ?? '';
check('X-05', 'Content-Security-Policy header present (M1 bootstrap)', "default-src 'self' (no inline script allowed)", strpos($csp, "default-src 'self'") !== false, $csp === '' ? 'missing' : 'present');

/* ---- SQL injection in search / parameters ---- */
register($B, ['recipient_name' => 'Bob Customer Ofb'] + $valid);
$B_ID = (int)$pdo->query('SELECT MAX(id) FROM parcels WHERE seller_id = ' . $bId)->fetchColumn();
foreach (["' OR '1'='1", "' OR 1=1 -- ", '%', '_', "'; DROP TABLE parcels; --", "' UNION SELECT id,email,password_hash,role,active,1 FROM users -- "] as $pl) {
    $q = req($A, 'GET', url('seller_parcels', ['q' => $pl]));
    $leak = stripos($q['body'], '@test.local') !== false || strpos($q['body'], '$2y$') !== false || strpos($q['body'], 'Bob Customer') !== false;
    $err = (bool)preg_match('/SQL syntax|mysql|PDOException|Stack trace|Warning:|SQLSTATE/i', $q['body']);
    check('S-01', "Search SQLi payload: $pl", 'HTTP 200, no rows, no other seller data, no SQL error', $q['code'] === 200 && !$leak && !$err && strpos($q['body'], 'No parcels found') !== false, "HTTP {$q['code']}, leak=" . ($leak ? 'YES' : 'no') . ', sql_error=' . ($err ? 'YES' : 'no'));
}
$tb = (int)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ('parcels','users','status_history')")->fetchColumn();
check('S-02', 'After DROP TABLE payloads', 'parcels, users, status_history still exist', $tb === 3, "$tb of 3 tables");
$q = req($A, 'GET', url('seller_parcels', ['status' => "' OR 1=1 -- "]));
check('S-03', "status filter = ' OR 1=1 -- (not in whitelist)", 'Ignored; only seller A rows', $q['code'] === 200 && strpos($q['body'], 'Bob Customer') === false && strpos($q['body'], $A_TN) !== false, "HTTP {$q['code']}");
$q = req($A, 'GET', url('seller_parcels', ['pg' => '1 OR 1=1']));
check('S-04', 'pg = "1 OR 1=1"', 'Treated as page 1, no error', $q['code'] === 200 && strpos($q['body'], $A_TN) !== false, "HTTP {$q['code']}");
$q = req($A, 'GET', url('seller_parcels', ['q' => 'Siti']));
check('S-05', 'Legitimate search by recipient name "Siti"', 'Own parcel returned', strpos($q['body'], $A_TN) !== false, "HTTP {$q['code']}");
$q = req($A, 'GET', url('seller_parcels', ['q' => substr($A_TN, 3, 9)]));
check('S-06', 'Legitimate search by part of tracking number', 'Own parcel returned', strpos($q['body'], $A_TN) !== false, "HTTP {$q['code']}");
$q = req($A, 'GET', url('seller_parcels', ['status' => 'Registered']));
check('S-07', 'Status filter = Registered', 'Own Registered parcels', $q['code'] === 200 && strpos($q['body'], $A_TN) !== false, "HTTP {$q['code']}");

/* ---- ownership / IDOR ---- */
$q = req($B, 'GET', url('seller_parcels'));
check('O-01', 'Seller B list', "B's parcel only, none of A's", strpos($q['body'], $A_TN) === false && strpos($q['body'], 'Bob Customer') !== false, "HTTP {$q['code']}");
$q = req($B, 'GET', url('seller_parcels', ['q' => $A_TN]));
check('O-02', "Seller B searches A's exact tracking number", 'No result row', strpos($q['body'], '<td class="tn">') === false && strpos($q['body'], 'No parcels found') !== false, "HTTP {$q['code']}");
$o = req($B, 'GET', url('parcel_detail', ['id' => $A_ID])); $none = req($B, 'GET', url('parcel_detail', ['id' => 99999999]));
check('O-03', "Seller B changes the URL to A's parcel id ($A_ID)", 'HTTP 404, no address/name, identical to a non-existent id', $o['code'] === 404 && strpos($o['body'], 'Jalan Bunga') === false && plain($o['body']) === plain($none['body']), "HTTP {$o['code']} vs nonexistent {$none['code']}; identical=" . (plain($o['body']) === plain($none['body']) ? 'yes' : 'NO'));
foreach (['abc', '-1', '0', '1 OR 1=1', "1'", '1.5', '9999999999999999999'] as $bid) {
    $x = req($A, 'GET', url('parcel_detail', ['id' => $bid]));
    check('O-04', "Parcel id = $bid", 'HTTP 404, generic text', $x['code'] === 404 && !preg_match('/SQL|PDOException|Stack trace/i', $x['body']), "HTTP {$x['code']}");
}
$bo = req($A, 'GET', url('parcel_detail', ['id' => $B_ID]));
check('O-05', "Seller A opens B's parcel id ($B_ID)", 'HTTP 404', $bo['code'] === 404, "HTTP {$bo['code']}");

/* ---- public tracking ---- */
resetLimits();
register($A, ['recipient_name' => 'Zaharah Privacymarker', 'phone' => '0198765432', 'address' => 'PRIVATEADDR77 Lorong Rahsia, 06000 Jitra', 'weight' => '7.25']);
$P = $pdo->query('SELECT * FROM parcels ORDER BY id DESC LIMIT 1')->fetch();
$t = req(jar(), 'GET', url('track', ['no' => $P['tracking_number']]));
$leak = false; foreach (['Zaharah', 'Privacymarker', '0198765432', '198765432', 'PRIVATEADDR77', 'Rahsia', '7.25', 'M2 sellerA', '@test.local'] as $s) { if (stripos($t['body'], $s) !== false) { $leak = true; } }
$h = $pdo->query('SELECT changed_at FROM status_history WHERE parcel_id = ' . (int)$P['id'])->fetchColumn();
$dt = new DateTime($h);
check('P-01', 'Public lookup (no login) of a valid number', 'HTTP 200; Registered + date + time', $t['code'] === 200 && strpos($t['body'], 'Registered') !== false && strpos($t['body'], $dt->format('d M Y')) !== false && strpos($t['body'], $dt->format('H:i')) !== false, "HTTP {$t['code']}; {$dt->format('d M Y')} {$dt->format('H:i')}");
check('P-02', 'Public page content (privacy)', 'NO name, phone, address, weight, seller in the response', !$leak, $leak ? 'PERSONAL DATA FOUND' : 'No personal data in response');
resetLimits(); $lower = req(jar(), 'GET', url('track', ['no' => strtolower(str_replace('-', '', $P['tracking_number']))]));
check('P-03', 'Number typed lower case without hyphens', 'Still found (200)', $lower['code'] === 200 && strpos($lower['body'], $P['tracking_number']) !== false, "HTTP {$lower['code']}");
$GEN = 'We could not find tracking information for that number'; $ok = true; $codes = [];
foreach (['PT-0000-0000-0000-0001', 'PT-AAAA-BBBB-CCCC-DDDD', "' OR 1=1 -- ", '1 UNION SELECT recipient_name,phone,address FROM parcels', str_repeat('A', 500), 'PT-', '../../etc/passwd'] as $s) {
    resetLimits(); $x = req(jar(), 'GET', url('track', ['no' => $s]));
    $ok = $ok && $x['code'] === 404 && strpos($x['body'], $GEN) !== false && !preg_match('/SQL|PDOException|Stack trace|mysql/i', $x['body']) && strpos($x['body'], 'Jitra') === false; $codes[] = $x['code'];
}
check('P-04', 'Unknown / guessed / sequential / malformed / SQLi / traversal numbers (7 inputs)', 'Each: HTTP 404 + same generic message, no SQL error, no data', $ok, 'HTTP ' . implode(',', $codes));
resetLimits(); $arr = req(jar(), 'GET', $base . '/?page=track&no[]=PT-AAAA');
check('P-05', 'Array parameter no[]=...', 'HTTP 404 generic, no PHP error', $arr['code'] === 404 && !preg_match('/Warning|Fatal/i', $arr['body']), "HTTP {$arr['code']}");
$none = req(jar(), 'GET', url('track'));
check('P-06', 'Tracking page without a number', 'HTTP 200 form only', $none['code'] === 200 && strpos($none['body'], 'Track your parcel') !== false, "HTTP {$none['code']}");

/* ---- integration with M3 (assign -> public status + seller list update) ---- */
resetLimits();
$as = req($ADM, 'POST', url('assign'), ['csrf' => tok($ADM, 'assign'), 'parcel_id' => (string)$P['id'], 'rider_id' => (string)$ridId]);
$t2 = req(jar(), 'GET', url('track', ['no' => $P['tracking_number']]));
$tt = req($A, 'GET', url('seller_parcels', ['q' => $P['tracking_number']]));
check('I-01', 'M3 admin assigns the M2 parcel to a rider', 'Parcel -> Assigned; public history shows Registered then Assigned', $as['code'] === 303 && strpos($t2['body'], 'Assigned') !== false && strpos($t2['body'], 'Registered') !== false, "assign HTTP {$as['code']}; public HTTP {$t2['code']}");
check('I-02', 'Seller list reflects the new status', 'Assigned badge in seller list', strpos($tt['body'], 'Assigned') !== false, "HTTP {$tt['code']}");
check('I-03', 'Public page after assignment still hides rider and personal data', 'No rider name / recipient / address', stripos($t2['body'], 'M2 rider') === false && stripos($t2['body'], 'Privacymarker') === false && stripos($t2['body'], 'PRIVATEADDR77') === false, 'Clean');
$rp = req($RID, 'GET', url('my_parcels'));
check('I-04', "M3 rider's list shows the M2 parcel", 'Parcel visible to the assigned rider (M3 page unaffected)', $rp['code'] === 200 && strpos($rp['body'], $P['tracking_number']) !== false, "HTTP {$rp['code']}");

/* ---- tracking number strength ---- */
$gen = []; $pos = array_fill(0, 16, []);
for ($i = 0; $i < 20000; $i++) { $tn = m2_generate_tracking_number(); $gen[$tn] = 1; $c = str_replace('-', '', substr($tn, 3)); for ($k = 0; $k < 16; $k++) { $pos[$k][$c[$k]] = 1; } }
check('R-01', 'Generate 20,000 tracking numbers', 'All unique, all in format', count($gen) === 20000 && count(array_filter(array_keys($gen), fn($t) => m2_normalise_tracking($t) === $t)) === 20000, count($gen) . ' unique');
check('R-02', 'Every one of the 16 positions uses all 32 symbols', 'No fixed / sequential pattern', min(array_map('count', $pos)) === 32, 'min symbols per position = ' . min(array_map('count', $pos)));
$ids = $pdo->query('SELECT tracking_number FROM parcels WHERE seller_id IN (' . $aId . ',' . $bId . ') ORDER BY id')->fetchAll(PDO::FETCH_COLUMN); $seq = false;
for ($i = 1; $i < count($ids); $i++) { if (substr($ids[$i], 0, 12) === substr($ids[$i - 1], 0, 12)) { $seq = true; } }
check('R-03', 'Consecutively registered parcels', 'No shared prefix / increment', !$seq && count($ids) === count(array_unique($ids)), count($ids) . ' parcels, all different');
$g = file_get_contents(dirname(__DIR__) . '/src/m2.php'); $fn = substr($g, strpos($g, 'function m2_generate_tracking_number'), 300);
check('R-04', 'Source check of generator', 'Uses random_int(); no rand/mt_rand/uniqid/time/md5', strpos($fn, 'random_int(0, 31)') !== false && !preg_match('/mt_rand|\brand\(|uniqid|time\(|md5/', $fn), 'Inspected m2_generate_tracking_number()');

/* ---- rate limiting ---- */
resetLimits(); $codes = []; for ($i = 0; $i < 25; $i++) { $codes[] = req(jar(), 'GET', url('track', ['no' => $P['tracking_number']]))['code']; }
$a = count(array_filter($codes, fn($c) => $c === 200)); $b = count(array_filter($codes, fn($c) => $c === 429));
check('L-01', '25 rapid valid lookups from one IP', 'First 20 succeed, rest 429', $a === 20 && $b === 5, "200 x$a, 429 x$b");
resetLimits(); $codes = []; for ($i = 0; $i < 12; $i++) { $codes[] = req(jar(), 'GET', url('track', ['no' => m2_generate_tracking_number()]))['code']; }
$a = count(array_filter($codes, fn($c) => $c === 404)); $b = count(array_filter($codes, fn($c) => $c === 429));
check('L-02', '12 rapid guesses of random tracking numbers (enumeration)', 'First 8 get 404, then 429', $a === 8 && $b === 4, "404 x$a, 429 x$b");
$x = req(jar(), 'GET', url('track', ['no' => $P['tracking_number']]));
check('L-03', 'Even a valid number is refused while blocked', 'HTTP 429 + Retry-After + generic message', $x['code'] === 429 && isset($x['h']['retry-after']) && stripos($x['body'], 'Too many requests') !== false, "HTTP {$x['code']}");
resetLimits(); $x = req(jar(), 'GET', url('track', ['no' => $P['tracking_number']]));
check('L-04', 'After the limit window is cleared (simulated)', 'Lookups work again', $x['code'] === 200, "HTTP {$x['code']}");

/* ---- headers / cookies ---- */
resetLimits(); $hp = req(jar(), 'GET', url('track')); $hs = req($A, 'GET', url('seller_parcels'));
$ok = true; foreach ([$hp, $hs] as $r) { $ok = $ok && ($r['h']['x-content-type-options'][0] ?? '') === 'nosniff' && isset($r['h']['content-security-policy']) && stripos($r['h']['cache-control'][0] ?? '', 'no-store') !== false; }
check('H-01', 'Security headers on public and seller pages', 'nosniff, CSP, no-store (X-Powered-By is a php.ini / M1 matter: expose_php=Off)', $ok, $ok ? 'All present' : 'Missing header');
$ck = req(jar(), 'GET', url('track'))['h']['set-cookie'][0] ?? '';
check('H-02', 'Session cookie flags', 'HttpOnly + SameSite=Lax', stripos($ck, 'HttpOnly') !== false && stripos($ck, 'SameSite=Lax') !== false, preg_replace('/PHPSESSID=[^;]+/', 'PHPSESSID=<hidden>', $ck));

/* ---- errors / logging ---- */
if ($badBase !== '') {
    $x = req(jar(), 'GET', $badBase . '/?page=track&no=' . urlencode($P['tracking_number']));
    $lk = (bool)preg_match('/PDOException|Access denied|Stack trace|SQLSTATE|using password|\.php on line|parceltrack_app/i', $x['body']);
    check('E-01', 'Database unavailable (wrong DB password, simulated)', 'HTTP 500 generic text; no SQL error, path, user or password', $x['code'] === 500 && !$lk && strpos($x['body'], 'temporarily unavailable') !== false, "HTTP {$x['code']}, leak=" . ($lk ? 'YES' : 'no'));
}
$ev = $pdo->query("SELECT event, COUNT(*) n FROM audit_log WHERE id > $auditBefore GROUP BY event")->fetchAll(PDO::FETCH_KEY_PAIR);
$need = ['parcel_registered', 'parcel_validation_failed', 'parcel_idor_blocked', 'access_denied', 'track_rate_limited'];
check('G-01', 'audit_log entries written by M2 (P5)', implode(', ', $need), count(array_diff($need, array_keys($ev))) === 0, json_encode(array_intersect_key($ev, array_flip($need))));
$cols = $pdo->query("SELECT COLUMN_NAME FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'audit_log'")->fetchAll(PDO::FETCH_COLUMN);
check('G-02', 'audit_log structure', 'Only user id, event name and time: cannot hold names, phones, addresses or tracking numbers', $cols === ['id', 'user_id', 'event', 'created_at'] || count(array_diff($cols, ['id', 'user_id', 'event', 'created_at'])) === 0, implode(',', $cols));

/* ---- static review ---- */
$src = file_get_contents(dirname(__DIR__) . '/src/m2.php'); $issues = [];
if (preg_match('/->query\s*\(|->exec\s*\(|mysqli_|mysql_query/', $src)) { $issues[] = 'direct query/exec'; }
if (preg_match('/(password|passwd|secret)\s*=\s*[\'"][^\'"]{3,}[\'"]/i', $src)) { $issues[] = 'hard-coded secret'; }
if (preg_match('/include|require.*\$_(GET|POST)|eval\(/', preg_replace('/require_once __DIR__[^;]*;/', '', $src))) { $issues[] = 'dynamic include/eval'; }
$raw = []; foreach (explode("\n", $src) as $i => $line) { if (preg_match_all('/<\?=\s*(.*?)\s*\?>/', $line, $ms)) { foreach ($ms[1] as $expr) { if (!preg_match('/^(e\(|m2_badge\(|csrf\(\)|\(int\))/', $expr) && !preg_match('/^[^?]+\?\s*(e\([^)]*\)|\'[^\']*\')\s*:\s*(e\([^)]*\)|\'[^\']*\')$/', $expr)) { $raw[] = ($i + 1) . ':' . $expr; } } } }
check('Z-01', 'Static review of m2.php: SQL via helpers only, no secrets, no dynamic include/eval', 'None found', !$issues, $issues ? implode(', ', $issues) : 'Clean');
check('Z-02', 'Static review: every <?= output is passed through e() / m2_badge() / (int)', 'No raw echo', !$raw, $raw ? implode(' | ', $raw) : 'All outputs encoded');

$out = "ParcelTrack Lite - Module 2 test run " . date('Y-m-d H:i:s') . "\nTotal: " . ($pass + $fail) . "  PASS: $pass  FAIL: $fail\n\n";
foreach ($results as [$id, $in, $exp, $act, $st]) { $out .= sprintf("[%s] %s | %s\n      expected: %s\n      actual:   %s\n", $st, $id, $in, $exp, $act); }
file_put_contents(__DIR__ . '/m2_results_latest.txt', $out);
echo $out;
exit($fail === 0 ? 0 : 1);
