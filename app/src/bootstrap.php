<?php
declare(strict_types=1);
ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('zend.exception_ignore_args', '1');
date_default_timezone_set('Asia/Kuala_Lumpur');
set_exception_handler(function (Throwable $e): void {
    error_log((string)$e);
    http_response_code(500);
    echo 'The service is temporarily unavailable. Please try again later.';
});
header('Content-Type: text/html; charset=UTF-8');
header("Content-Security-Policy: default-src 'self'; style-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('Cache-Control: no-store');
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
session_set_cookie_params(['httponly' => true, 'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off', 'samesite' => 'Lax', 'path' => '/']);
session_start();

function db(): PDO {
    static $pdo;
    if (!$pdo) {
        $file = dirname(__DIR__, 2) . '/config.local.php';
        if (!is_file($file)) { throw new RuntimeException('Create config.local.php from config.example.php and set the database connection.'); }
        $cfg = require $file;
        $pdo = new PDO($cfg['dsn'], $cfg['username'], $cfg['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]);
        $pdo->exec("SET time_zone = '+08:00'");
    }
    return $pdo;
}
function query(string $sql, array $values = []): PDOStatement {
    $q = db()->prepare($sql);
    $q->execute($values);
    return $q;
}
function e(mixed $value): string { return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function go(string $page): never { header('Location: /?page=' . rawurlencode($page), true, 303); exit; }
function token(): string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(32)); }
function csrf(): string { return '<input type="hidden" name="csrf" value="' . e(token()) . '">'; }
function text(string $key): string {
    $v = $_POST[$key] ?? '';
    return is_string($v) ? trim($v) : '';
}
function password_input(string $key): string {
    $v = $_POST[$key] ?? '';
    return is_string($v) ? $v : '';
}
function audit(string $event, ?int $uid = null): void { query('INSERT INTO audit_log (user_id,event) VALUES (?,?)', [$uid, $event]); }
function current_user(): ?array {
    if (!isset($_SESSION['uid'])) { return null; }
    $user = query('SELECT * FROM users WHERE id = ? AND active = 1', [$_SESSION['uid']])->fetch();
    if (!$user || (int)$user['session_version'] !== (int)($_SESSION['version'] ?? 0) || time() - (int)($_SESSION['last_seen'] ?? 0) > 1800) {
        $_SESSION = [];
        session_regenerate_id(true);
        return null;
    }
    $_SESSION['last_seen'] = time();
    return $user;
}
function require_user(): array { $u = current_user(); if (!$u) { go('login'); } return $u; }
function require_admin(): array {
    $u = require_user();
    if ($u['role'] !== 'Admin') { http_response_code(403); exit('Access denied. Administrator permission is required.'); }
    return $u;
}
function password_error(string $p): ?string {
    $characters = preg_match_all('/./us', $p);
    if ($characters === false || $characters < 10 || strlen($p) > 72 || str_contains($p, "\0")) { return 'Use at least 10 characters and no more than 72 bytes.'; }
    return null;
}
function identity_errors(string $name, string $email): array {
    $errors = [];
    if ($name === '' || strlen($name) > 100) { $errors[] = 'Enter a name of up to 100 bytes.'; }
    if (strlen($email) > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL)) { $errors[] = 'Enter a valid email address.'; }
    return $errors;
}
function create_user(string $name, string $email, string $password, string $role): bool {
    try { query('INSERT INTO users (name,email,password_hash,role) VALUES (?,?,?,?)', [$name, $email, password_hash($password, PASSWORD_BCRYPT), $role]); return true; }
    catch (PDOException $e) { if ($e->getCode() === '23000') { return false; } throw $e; }
}
// Database-backed rate limits survive cookie deletion. Buckets contain hashes, not raw email/IP.
function rate_bucket(string $kind, string $value): string { return hash('sha256', $kind . ':' . $value); }
function limited(string $bucket, int $max, int $window): bool {
    $r = query('SELECT attempts,window_started FROM login_limits WHERE bucket = ?', [$bucket])->fetch();
    return $r && time() - (int)$r['window_started'] < $window && (int)$r['attempts'] >= $max;
}
function record_attempt(string $bucket, int $window): void {
    $now = time();
    query('INSERT INTO login_limits (bucket,attempts,window_started) VALUES (?,1,?) ON DUPLICATE KEY UPDATE attempts = IF(window_started <= ?,1,attempts + 1), window_started = IF(window_started <= ?,?,window_started)', [$bucket, $now, $now - $window, $now - $window, $now]);
}

$page = $_GET['page'] ?? ($_SERVER['REQUEST_METHOD'] === 'POST' ? 'login' : 'home');
if (!is_string($page) || !in_array($page, ['home','setup','login','register','dashboard','users','password','logout','admin_dashboard','admin_parcels','assign','my_parcels','update_parcel','proof','register_parcel','seller_parcels','parcel_detail','track'], true)) { http_response_code(404); exit('Page not found.'); }
$errors = [];
$notice = $_SESSION['notice'] ?? null;
unset($_SESSION['notice']);
$user = current_user();
if (in_array($page, ['dashboard','password','logout'], true)) { $user = require_user(); }
if ($page === 'users') { $user = require_admin(); }
require_once __DIR__ . '/m3.php';   // Module 3 (delivery update + admin dashboard)
$user = m3_authorize($page, $user);
require_once __DIR__ . '/m2.php';   // Module 2 (parcel registration + public tracking)
$user = m2_authorize($page, $user);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals(token(), text('csrf'))) { http_response_code(403); exit('Your form expired. Refresh the page and try again.'); }
    if ($page === 'login') {
        $email = strtolower(text('email'));
        $password = password_input('password');
        $accountBucket = rate_bucket('account', $email);
        $ipBucket = rate_bucket('ip', $_SERVER['REMOTE_ADDR'] ?? 'unknown');
        if (limited($accountBucket, 5, 900) || limited($ipBucket, 30, 900)) {
            http_response_code(429);
            header('Retry-After: 900');
            $errors[] = 'Too many attempts. Please wait 15 minutes before trying again.';
            audit('login_rate_limited');
        } else {
            record_attempt($accountBucket, 900);
            record_attempt($ipBucket, 900);
            $u = query('SELECT * FROM users WHERE email = ?', [$email])->fetch();
            // A valid dummy bcrypt hash makes unknown accounts perform password verification too.
            $valid = password_verify($password, $u['password_hash'] ?? '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.');
            $valid = $valid && strlen($password) <= 72 && !str_contains($password, "\0");
            if ($u && $valid && (int)$u['active'] === 1) {
                query('DELETE FROM login_limits WHERE bucket = ?', [$accountBucket]);
                session_regenerate_id(true);
                $_SESSION = ['uid' => (int)$u['id'], 'version' => (int)$u['session_version'], 'last_seen' => time(), 'csrf' => bin2hex(random_bytes(32))];
                audit('login_success', (int)$u['id']);
                go('dashboard');
            }
            audit('login_failed', $u ? (int)$u['id'] : null);
            $errors[] = 'Invalid email or password.';
        }
    } elseif ($page === 'register' || ($page === 'users' && text('action') === 'create_rider')) {
        if ($page === 'users') { require_admin(); }
        $name = text('name'); $email = strtolower(text('email')); $password = password_input('password');
        $errors = identity_errors($name, $email);
        if ($err = password_error($password)) { $errors[] = $err; }
        if ($password !== password_input('confirm')) { $errors[] = 'The passwords do not match.'; }
        $bucket = rate_bucket('registration', $_SERVER['REMOTE_ADDR'] ?? 'unknown');
        if ($page === 'register' && limited($bucket, 10, 900)) { http_response_code(429); $errors[] = 'Too many registration attempts. Try again later.'; }
        if (!$errors) {
            if ($page === 'register') { record_attempt($bucket, 900); }
            // Never trust a role sent by the browser. These two paths fix the role server-side.
            $role = $page === 'register' ? 'Seller' : 'Rider';
            if (create_user($name, $email, $password, $role)) {
                audit($role === 'Seller' ? 'seller_registered' : 'rider_created', $user ? (int)$user['id'] : null);
                $_SESSION['notice'] = $role === 'Seller'
                    ? 'Seller account created successfully. Sign in with the email you just registered.'
                    : 'Rider account created successfully.';
                go($page === 'register' ? 'login' : 'users');
            }
            $errors[] = 'Account could not be created. Check the details or use a different email.';
        }
    } elseif ($page === 'users' && text('action') === 'toggle_rider') {
        require_admin();
        $id = filter_var(text('id'), FILTER_VALIDATE_INT);
        $target = query("SELECT * FROM users WHERE id = ? AND role = 'Rider'", [$id ?: 0])->fetch();
        if (!$target) { http_response_code(400); $errors[] = 'Select a valid Rider account.'; }
        else {
            query("UPDATE users SET active = ?,session_version = session_version + 1 WHERE id = ? AND role = 'Rider'", [(int)!$target['active'], $id]);
            audit($target['active'] ? 'rider_disabled' : 'rider_enabled', (int)$user['id']);
            $_SESSION['notice'] = 'Rider access updated. Existing sessions are invalidated.';
            go('users');
        }
    } elseif ($page === 'password') {
        $user = require_user();
        $bucket = rate_bucket('password_change', (string)$user['id']);
        if (limited($bucket, 5, 900)) { http_response_code(429); $errors[] = 'Too many attempts. Try again in 15 minutes.'; }
        else {
            record_attempt($bucket, 900);
            $new = password_input('password');
            if (!password_verify(password_input('current'), $user['password_hash'])) { $errors[] = 'Your current password is incorrect.'; }
            if ($err = password_error($new)) { $errors[] = $err; }
            if ($new !== password_input('confirm')) { $errors[] = 'The new passwords do not match.'; }
            if (password_verify($new, $user['password_hash'])) { $errors[] = 'Choose a different password.'; }
            if (!$errors) {
                query('UPDATE users SET password_hash = ?,session_version = session_version + 1 WHERE id = ?', [password_hash($new, PASSWORD_BCRYPT), $user['id']]);
                audit('password_changed', (int)$user['id']);
                session_regenerate_id(true);
                $_SESSION['version'] = (int)$user['session_version'] + 1;
                $_SESSION['csrf'] = bin2hex(random_bytes(32));
                query('DELETE FROM login_limits WHERE bucket = ?', [$bucket]);
                $_SESSION['notice'] = 'Password changed. Other sessions have been signed out.';
                go('dashboard');
            }
        }
    } elseif ($page === 'logout') {
        $user = require_user(); audit('logout', (int)$user['id']);
        $_SESSION = [];
        setcookie(session_name(), '', ['expires' => time() - 3600, 'path' => '/', 'httponly' => true, 'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off', 'samesite' => 'Lax']);
        session_destroy();
        go('login');
    } elseif (m2_handles($page)) {
        m2_post($page, $user, $errors);
    } elseif (m3_handles($page)) {
        m3_post($page, $user, $errors);
    } else { http_response_code(400); $errors[] = 'Invalid action.'; }
}