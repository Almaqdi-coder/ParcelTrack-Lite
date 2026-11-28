<?php
declare(strict_types=1);
/**
 * Module 3 security tests (run from the command line while the site is running).
 *   php app/scripts/m3_tests.php http://127.0.0.1:8080
 * Creates its own fake users/parcels in the local database (config.local.php, needs
 * INSERT rights only) and removes nothing. Use only on your local demo database.
 */
if (PHP_SAPI !== 'cli') { exit; }
$base = rtrim($argv[1] ?? 'http://127.0.0.1:8080', '/');
$cfg = require dirname(__DIR__, 2) . '/config.local.php';
$pdo = new PDO($cfg['dsn'], $cfg['username'], $cfg['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pass = 'Test-Passw0rd-' . bin2hex(random_bytes(3));
$tag = bin2hex(random_bytes(3));
$mk = function (string $name, string $role) use ($pdo, $pass, $tag): array {
    $email = strtolower("m3-$name-$tag@test.local");
    $pdo->prepare('INSERT INTO users (name,email,password_hash,role) VALUES (?,?,?,?)')->execute(["M3 $name", $email, password_hash($pass, PASSWORD_BCRYPT), $role]);
    return [(int)$pdo->lastInsertId(), $email];
};
[$adminId, $adminEmail] = $mk('admin', 'Admin');
[$r1, $r1Email] = $mk('rider1', 'Rider');
[$r2, $r2Email] = $mk('rider2', 'Rider');
[$sellerId, $sellerEmail] = $mk('seller', 'Seller');
$parcel = function (string $n, ?int $rider, string $status) use ($pdo, $sellerId, $tag): int {
    $pdo->prepare('INSERT INTO parcels (tracking_number,seller_id,rider_id,recipient_name,phone,address,weight,current_status) VALUES (?,?,?,?,?,?,?,?)')
        ->execute(["T$tag-$n", $sellerId, $rider, "Recipient $n <b>x</b>", '0123', "Addr $n", 1.5, $status]);
    return (int)$pdo->lastInsertId();
};
$pA = $parcel('A', $r1, 'Assigned');
$pB = $parcel('B', $r2, 'Assigned');
$pC = $parcel('C', null, 'Registered');

function client(): array { return ['jar' => tempnam(sys_get_temp_dir(), 'jar')]; }
function req(array $c, string $method, string $path, array $post = [], bool $multipart = false): array {
    global $base;
    $ch = curl_init($base . $path);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_COOKIEJAR => $c['jar'], CURLOPT_COOKIEFILE => $c['jar'], CURLOPT_FOLLOWLOCATION => false]);
    if ($method === 'POST') { curl_setopt($ch, CURLOPT_POST, true); curl_setopt($ch, CURLOPT_POSTFIELDS, $multipart ? $post : http_build_query($post)); }
    $raw = (string)curl_exec($ch);
    $hs = curl_getinfo($ch, CURLINFO_HEADER_SIZE); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['code' => $code, 'head' => substr($raw, 0, $hs), 'body' => substr($raw, $hs)];
}
function csrfOf(string $html): string { return preg_match('/name="csrf" value="([a-f0-9]+)"/', $html, $m) ? $m[1] : ''; }
function login(string $email): array {
    global $pass;
    $c = client(); $r = req($c, 'GET', '/?page=login');
    $r = req($c, 'POST', '/?page=login', ['csrf' => csrfOf($r['body']), 'email' => $email, 'password' => $pass]);
    if ($r['code'] !== 303) { fwrite(STDERR, "login failed for $email ({$r['code']})\n"); }
    return $c;
}
function tokenFor(array $c, string $path): string { return csrfOf(req($c, 'GET', $path)['body']); }

$pass_n = 0; $fail_n = 0;
function check(string $name, bool $ok): void { global $pass_n, $fail_n; $ok ? $pass_n++ : $fail_n++; echo ($ok ? '[PASS] ' : '[FAIL] ') . $name . "\n"; }

// test images
$tmp = sys_get_temp_dir();
$im = imagecreatetruecolor(40, 30); imagejpeg($im, "$tmp/ok.jpg"); imagepng($im, "$tmp/ok.png");
file_put_contents("$tmp/fake.jpg", "<?php echo 'x'; ?>");
file_put_contents("$tmp/poly.png", file_get_contents("$tmp/ok.png") . "<?php system('id'); ?>");
file_put_contents("$tmp/big.jpg", file_get_contents("$tmp/ok.jpg") . str_repeat('A', 2 * 1024 * 1024));
file_put_contents("$tmp/shell.php", file_get_contents("$tmp/ok.jpg"));
file_put_contents("$tmp/png-as.jpg", file_get_contents("$tmp/ok.png"));
$up = fn(string $f, string $name, string $mime) => new CURLFile($f, $mime, $name);

$admin = login($adminEmail); $rider1 = login($r1Email); $rider2 = login($r2Email); $seller = login($sellerEmail);
$anon = client();

// --- access control
check('anonymous admin_dashboard -> redirected to login', in_array(req($anon, 'GET', '/?page=admin_dashboard')['code'], [302, 303], true));
check('anonymous my_parcels -> redirected to login', in_array(req($anon, 'GET', '/?page=my_parcels')['code'], [302, 303], true));
check('seller cannot open admin_dashboard (403)', req($seller, 'GET', '/?page=admin_dashboard')['code'] === 403);
check('rider cannot open admin_dashboard (403)', req($rider1, 'GET', '/?page=admin_dashboard')['code'] === 403);
check('rider cannot open assign (403)', req($rider1, 'GET', '/?page=assign')['code'] === 403);
check('admin cannot open my_parcels (403)', req($admin, 'GET', '/?page=my_parcels')['code'] === 403);
check('seller cannot open my_parcels (403)', req($seller, 'GET', '/?page=my_parcels')['code'] === 403);
check('seller cannot open proof (403)', req($seller, 'GET', '/?page=proof&id=1')['code'] === 403);

// --- dashboard (F3.4)
$d = req($admin, 'GET', '/?page=admin_dashboard');
check('admin dashboard 200 and shows status counts', $d['code'] === 200 && str_contains($d['body'], 'Out for Delivery') && str_contains($d['body'], 'Total parcels'));
check('CSP header present', str_contains(strtolower($d['head']), 'content-security-policy'));
check('no inline style attribute in M3 page', !preg_match('/\sstyle="/i', $d['body']));

// --- assignment (F3.1)
$a = req($admin, 'GET', '/?page=assign');
check('assign page 200 and lists parcel C', $a['code'] === 200 && str_contains($a['body'], "T$tag-C"));
check('output escaped (recipient <b>)', str_contains($a['body'], '&lt;b&gt;') && !str_contains($a['body'], '<b>x</b>'));
$t = csrfOf($a['body']);
check('assign without CSRF token -> 403', req($admin, 'POST', '/?page=assign', ['parcel_id' => $pC, 'rider_id' => $r1])['code'] === 403);
check('assign to a Seller id is rejected', req($admin, 'POST', '/?page=assign', ['csrf' => $t, 'parcel_id' => $pC, 'rider_id' => $sellerId])['code'] === 404);
check('assign with non-numeric id -> 400', req($admin, 'POST', '/?page=assign', ['csrf' => $t, 'parcel_id' => 'abc', 'rider_id' => "1 OR 1=1"])['code'] === 400);
check('rider cannot POST assign (403)', req($rider1, 'POST', '/?page=assign', ['csrf' => tokenFor($rider1, '/?page=my_parcels'), 'parcel_id' => $pC, 'rider_id' => $r1])['code'] === 403);
$r = req($admin, 'POST', '/?page=assign', ['csrf' => $t, 'parcel_id' => $pC, 'rider_id' => $r1]);
check('admin assigns parcel C to rider1 (303)', $r['code'] === 303);
$row = $pdo->query("SELECT current_status, rider_id FROM parcels WHERE id = $pC")->fetch();
check('DB: C is Assigned to rider1', $row['current_status'] === 'Assigned' && (int)$row['rider_id'] === $r1);
check('DB: history row written for assignment', (int)$pdo->query("SELECT COUNT(*) FROM status_history WHERE parcel_id = $pC AND status = 'Assigned' AND changed_by = $adminId")->fetchColumn() === 1);
check('DB: audit_log has parcel_assigned', (int)$pdo->query("SELECT COUNT(*) FROM audit_log WHERE event = 'parcel_assigned' AND user_id = $adminId")->fetchColumn() >= 1);

// --- rider sees only own parcels (F3.2)
$m = req($rider1, 'GET', '/?page=my_parcels');
check('rider1 sees A and C, not B', str_contains($m['body'], "T$tag-A") && str_contains($m['body'], "T$tag-C") && !str_contains($m['body'], "T$tag-B"));
check('IDOR: rider1 opening rider2 parcel -> 404', req($rider1, 'GET', "/?page=update_parcel&id=$pB")['code'] === 404);
check('IDOR: non-numeric id -> 404', req($rider1, 'GET', '/?page=update_parcel&id=1%20OR%201%3D1')['code'] === 404);
check('IDOR: rider1 POST to rider2 parcel -> 404', req($rider1, 'POST', "/?page=update_parcel&id=$pB", ['csrf' => tokenFor($rider1, '/?page=my_parcels'), 'new_status' => 'Out for Delivery', 'proof' => $up("$tmp/ok.jpg", 'a.jpg', 'image/jpeg')], true)['code'] === 404);

// --- status update + upload (F3.3)
$path = "/?page=update_parcel&id=$pA";
$t = tokenFor($rider1, $path);
$post = fn(array $x) => req($rider1, 'POST', $path, $x + ['csrf' => $t], true);
check('no CSRF token -> 403', req($rider1, 'POST', $path, ['new_status' => 'Out for Delivery', 'proof' => $up("$tmp/ok.jpg", 'a.jpg', 'image/jpeg')], true)['code'] === 403);
check('skip step Assigned -> Delivered rejected', $post(['new_status' => 'Delivered', 'proof' => $up("$tmp/ok.jpg", 'a.jpg', 'image/jpeg')])['code'] === 400);
check('invalid status value rejected', $post(['new_status' => 'Registered', 'proof' => $up("$tmp/ok.jpg", 'a.jpg', 'image/jpeg')])['code'] === 400);
check('photo required when recording Failed', $post(['new_status' => 'Failed'])['code'] === 400);
check('dispatch rejects a proof photo', $post(['new_status' => 'Out for Delivery', 'proof' => $up("$tmp/ok.jpg", 'a.jpg', 'image/jpeg')])['code'] === 400);
check('PHP code named .jpg rejected', $post(['new_status' => 'Failed', 'proof' => $up("$tmp/fake.jpg", 'a.jpg', 'image/jpeg')])['code'] === 400);
check('PNG with PHP appended rejected', $post(['new_status' => 'Failed', 'proof' => $up("$tmp/poly.png", 'a.png', 'image/png')])['code'] === 400);
check('file over 2 MB rejected', $post(['new_status' => 'Failed', 'proof' => $up("$tmp/big.jpg", 'a.jpg', 'image/jpeg')])['code'] === 400);
check('.php extension rejected', $post(['new_status' => 'Failed', 'proof' => $up("$tmp/shell.php", 'shell.php', 'image/jpeg')])['code'] === 400);
check('double extension .php.jpg with PHP rejected', $post(['new_status' => 'Failed', 'proof' => $up("$tmp/fake.jpg", 'x.php.jpg', 'image/jpeg')])['code'] === 400);
check('PNG content named .jpg rejected', $post(['new_status' => 'Failed', 'proof' => $up("$tmp/png-as.jpg", 'a.jpg', 'image/jpeg')])['code'] === 400);
check('DB: parcel A still Assigned after all failures', $pdo->query("SELECT current_status FROM parcels WHERE id = $pA")->fetchColumn() === 'Assigned');
$files = glob((getenv('PARCELTRACK_UPLOAD_DIR') ?: dirname(__DIR__, 2) . '/storage/uploads') . '/*');
$before = count($files ?: []);
check('no file stored by rejected uploads', $before === 0);
$r = $post(['new_status' => 'Out for Delivery', 'note' => 'Left the hub']);
check('Assigned -> Out for Delivery succeeds without photo', $r['code'] === 303);
$dispatch = $pdo->query("SELECT status, photo_path FROM status_history WHERE parcel_id = $pA AND status = 'Out for Delivery'")->fetch();
check('dispatch entry has no proof photo', $dispatch && $dispatch['photo_path'] === null);
check('admin cannot reassign a dispatched parcel', req($admin, 'POST', '/?page=assign', ['csrf' => tokenFor($admin, '/?page=assign'), 'parcel_id' => $pA, 'rider_id' => $r2])['code'] === 409);
$t = tokenFor($rider1, $path);
check('Out for Delivery -> Assigned (going back) rejected', $post(['new_status' => 'Assigned'])['code'] === 400);
check('photo required when recording Delivered', $post(['new_status' => 'Delivered'])['code'] === 400);
$r = $post(['new_status' => 'Delivered', 'proof' => $up("$tmp/ok.jpg", 'my photo.JPG', 'image/jpeg')]);
check('valid JPG: Out for Delivery -> Delivered', $r['code'] === 303);
$h = $pdo->query("SELECT id, photo_path FROM status_history WHERE parcel_id = $pA AND status = 'Delivered'")->fetch();
check('stored under random 32-hex name', $h && preg_match('/^[a-f0-9]{32}\.jpg$/', $h['photo_path']) === 1);
check('stored outside web root', $h && is_file((getenv('PARCELTRACK_UPLOAD_DIR') ?: dirname(__DIR__, 2) . '/storage/uploads') . '/' . $h['photo_path']) && !is_file(dirname(__DIR__) . '/public/' . $h['photo_path']));
check('direct URL to photo not served', req($anon, 'GET', '/storage/uploads/' . ($h['photo_path'] ?? 'x'))['code'] === 404);
check('rider1 can view own proof (image/jpeg)', ($pr = req($rider1, 'GET', '/?page=proof&id=' . $h['id']))['code'] === 200 && str_contains(strtolower($pr['head']), 'image/jpeg'));
check('admin can view proof', req($admin, 'GET', '/?page=proof&id=' . $h['id'])['code'] === 200);
check('rider2 cannot view rider1 proof (404)', req($rider2, 'GET', '/?page=proof&id=' . $h['id'])['code'] === 404);
check('anonymous cannot view proof', in_array(req($anon, 'GET', '/?page=proof&id=' . $h['id'])['code'], [302, 303], true));
$failedPath = "/?page=update_parcel&id=$pC";
$r = req($rider1, 'POST', $failedPath, ['csrf' => tokenFor($rider1, $failedPath), 'new_status' => 'Failed', 'proof' => $up("$tmp/ok.png", 'failed.png', 'image/png')], true);
check('valid PNG: Assigned -> Failed', $r['code'] === 303);
check('closed parcel cannot change again', $post(['new_status' => 'Failed', 'proof' => $up("$tmp/ok.jpg", 'a.jpg', 'image/jpeg')])['code'] === 400);
check('DB: audit_log has parcel_status_changed', (int)$pdo->query("SELECT COUNT(*) FROM audit_log WHERE event = 'parcel_status_changed' AND user_id = $r1")->fetchColumn() === 3);
check('DB: history who/when kept', (int)$pdo->query("SELECT COUNT(*) FROM status_history WHERE parcel_id = $pA AND changed_by = $r1 AND changed_at IS NOT NULL")->fetchColumn() === 2);
check('admin cannot reassign a Delivered parcel (409)', req($admin, 'POST', '/?page=assign', ['csrf' => tokenFor($admin, '/?page=assign'), 'parcel_id' => $pA, 'rider_id' => $r2])['code'] === 409);
check('dashboard counts Delivered', str_contains(req($admin, 'GET', '/?page=admin_dashboard')['body'], 'Delivered'));
$adminDetail = req($admin, 'GET', "/?page=admin_parcels&id=$pB");
check('admin can browse all parcels', str_contains(req($admin, 'GET', '/?page=admin_parcels')['body'], "T$tag-B"));
check('admin can view any parcel address without an update form', $adminDetail['code'] === 200 && str_contains($adminDetail['body'], 'Addr B') && !str_contains($adminDetail['body'], 'name="new_status"'));
check('seller cannot view admin parcel details', req($seller, 'GET', "/?page=admin_parcels&id=$pB")['code'] === 403);
check('M1 account page still works and links M3', ($dp = req($admin, 'GET', '/?page=dashboard'))['code'] === 200 && str_contains($dp['body'], 'page=admin_dashboard') && str_contains($dp['body'], 'page=users'));
check('M1 rider dashboard link', str_contains(req($rider1, 'GET', '/?page=dashboard')['body'], 'page=my_parcels'));

echo "\n$pass_n passed, $fail_n failed\n";
exit($fail_n ? 1 : 0);
