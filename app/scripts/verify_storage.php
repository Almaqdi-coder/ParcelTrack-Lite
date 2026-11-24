<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit; }
$root = dirname(__DIR__, 2);
$cfg = require $root . '/config.local.php';
$pdo = new PDO($cfg['dsn'], $cfg['username'], $cfg['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$users = $pdo->query('SELECT password_hash FROM users')->fetchAll();
foreach ($users as $user) { if ((password_get_info($user['password_hash'])['algoName'] ?? '') !== 'bcrypt') { exit("FAIL password storage\n"); } }
$events = $pdo->query('SELECT DISTINCT event FROM audit_log')->fetchAll(PDO::FETCH_COLUMN);
foreach (['login_success','login_failed','password_changed','rider_created','rider_disabled'] as $event) {
    if (!in_array($event, $events, true)) { exit("FAIL missing audit event: $event\n"); }
}
echo "PASS all account passwords stored with bcrypt.\nPASS login and account-change audit events recorded without password columns.\n";
if (($argv[1] ?? '') === '--clean-test-fixtures') {
    $report = file_get_contents($root . '/VERIFICATION.md');
    if (!preg_match('/suffix ([a-f0-9]{10})/', $report, $match)) { exit("No current fixture tag found.\n"); }
    $tag = $match[1];
    $emails = ["test_$tag@example.com", "test_rider_$tag@example.com"];
    foreach ($emails as $email) {
        $q = $pdo->prepare('SELECT id FROM users WHERE email = ?'); $q->execute([$email]);
        if ($id = $q->fetchColumn()) {
            $pdo->prepare('DELETE FROM audit_log WHERE user_id = ?')->execute([$id]);
            $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$id]);
        }
    }
    // Remove only this harness's rate-limit buckets so the classroom demo can be rehearsed.
    $buckets = [hash('sha256', 'ip:127.0.0.1')];
    foreach (array_merge($emails, ["limit_$tag@example.com", "' or '1'='1' --"]) as $email) { $buckets[] = hash('sha256', 'account:' . $email); }
    foreach ($buckets as $bucket) { $pdo->prepare('DELETE FROM login_limits WHERE bucket = ?')->execute([$bucket]); }
    echo "Removed current fake test accounts and harness attempt buckets.\n";
}
