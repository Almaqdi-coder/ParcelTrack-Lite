<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root = dirname(__DIR__, 2);
ini_set('zend.exception_ignore_args', '1');
$password = getenv('PARCELTRACK_SETUP_PASSWORD');
$port = filter_var(getenv('PARCELTRACK_DB_PORT') ?: '3306', FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1, 'max_range' => 65535],
]);
$database = getenv('PARCELTRACK_DB_NAME') ?: 'parceltrack_m1';
$appUser = getenv('PARCELTRACK_DB_USER') ?: 'parceltrack_app';
if ($password === false || $password === '' || $port === false ||
    !preg_match('/^[a-zA-Z0-9_]{1,64}$/D', $database) ||
    !preg_match('/^[a-zA-Z0-9_]{1,32}$/D', $appUser)) {
    fwrite(STDERR, "Set PARCELTRACK_SETUP_PASSWORD and use valid database settings for the local demo.\n");
    exit(1);
}
$dsn = "mysql:host=127.0.0.1;port=$port;dbname=$database;charset=utf8mb4";
$configPath = $root . '/config.local.php';
$hasConfig = is_file($configPath);
if ($hasConfig && (require $configPath)['dsn'] !== $dsn) {
    fwrite(STDERR, "config.local.php points to a different connection. Use matching demo settings.\n");
    exit(1);
}
$pdo = new PDO("mysql:host=127.0.0.1;port=$port;charset=utf8mb4", 'root', $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec("CREATE DATABASE IF NOT EXISTS `$database` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$pdo->exec("USE `$database`");
$pdo->exec(file_get_contents($root . '/app/database/schema.sql'));
if (!$hasConfig) {
    $account = "'$appUser'@'127.0.0.1'";
    $existing = $pdo->prepare("SELECT 1 FROM mysql.user WHERE User = ? AND Host = '127.0.0.1'");
    $existing->execute([$appUser]);
    if ($existing->fetchColumn()) {
        fwrite(STDERR, "The demo account already exists. Configure it locally or choose PARCELTRACK_DB_USER.\n");
        exit(1);
    }
    $appPassword = bin2hex(random_bytes(24));
    $pdo->exec("CREATE USER $account IDENTIFIED BY " . $pdo->quote($appPassword));
    $pdo->exec("GRANT SELECT,INSERT,UPDATE,DELETE ON `$database`.* TO $account");
    $cfg = ['dsn' => $dsn, 'username' => $appUser, 'password' => $appPassword];
    umask(0077);
    if (file_put_contents($configPath, "<?php\nreturn " . var_export($cfg, true) . ";\n") === false) {
        fwrite(STDERR, "Could not write the local demo configuration.\n");
        exit(1);
    }
}
umask(0077);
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
