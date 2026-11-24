<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root = dirname(__DIR__, 2);
$password = getenv('PARCELTRACK_SETUP_PASSWORD');
$port = getenv('PARCELTRACK_DB_PORT') ?: '3307';
if (!$password) { exit("Missing temporary setup credential. Use Start-Demo.ps1.\n"); }
$pdo = new PDO("mysql:host=127.0.0.1;port=$port;charset=utf8mb4", 'root', $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('CREATE DATABASE IF NOT EXISTS parceltrack_m1 CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
$pdo->exec('USE parceltrack_m1');
$pdo->exec(file_get_contents($root . '/app/database/schema.sql'));
if (!is_file($root . '/config.local.php')) {
    $appPassword = bin2hex(random_bytes(24));
    $pdo->exec("CREATE USER IF NOT EXISTS 'parceltrack_app'@'127.0.0.1' IDENTIFIED BY " . $pdo->quote($appPassword));
    $pdo->exec("ALTER USER 'parceltrack_app'@'127.0.0.1' IDENTIFIED BY " . $pdo->quote($appPassword));
    $pdo->exec("GRANT SELECT,INSERT,UPDATE,DELETE ON parceltrack_m1.* TO 'parceltrack_app'@'127.0.0.1'");
    $cfg = ['dsn' => "mysql:host=127.0.0.1;port=$port;dbname=parceltrack_m1;charset=utf8mb4", 'username' => 'parceltrack_app', 'password' => $appPassword];
    file_put_contents($root . '/config.local.php', "<?php\nreturn " . var_export($cfg, true) . ";\n");
}
$credentials = [];
foreach (['Admin' => 'admin@example.com','Seller' => 'seller@example.com','Rider' => 'rider@example.com'] as $role => $email) {
    $q = $pdo->prepare('SELECT id FROM users WHERE email = ?'); $q->execute([$email]);
    if (!$q->fetch()) {
        $pass = bin2hex(random_bytes(8)) . '!Aa';
        $q = $pdo->prepare('INSERT INTO users (name,email,password_hash,role) VALUES (?,?,?,?)');
        $q->execute(['Demo ' . $role, $email, password_hash($pass, PASSWORD_BCRYPT), $role]);
        $credentials[] = "$role | $email | $pass";
    }
}
if ($credentials) { file_put_contents($root . '/DEMO_ACCOUNTS.txt', "LOCAL DEMO ACCOUNTS - fake data only - do not commit this file\n" . implode("\n", $credentials) . "\n", FILE_APPEND); }
echo "Database and demo accounts ready.\n";
