<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { exit; }
ini_set('zend.exception_ignore_args', '1');
if ($argc > 2 || ($argc === 2 && $argv[1] !== '--apply')) {
    fwrite(STDERR, "Usage: php app/scripts/anonymise_deliveries.php [--apply]\n");
    exit(1);
}

$apply = $argc === 2;
$root = dirname(__DIR__, 2);
$config = require $root . '/config.local.php';
$pdo = new PDO($config['dsn'], $config['username'], $config['password'], [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_EMULATE_PREPARES => false,
]);
$pdo->exec("SET time_zone = '+08:00'");
$eligible = "parcels.current_status = 'Delivered'
    AND parcels.recipient_name <> '[Anonymised]'
    AND (SELECT MAX(h.changed_at) FROM status_history h
         WHERE h.parcel_id = parcels.id AND h.status = 'Delivered')
        <= DATE_SUB(CURRENT_TIMESTAMP, INTERVAL 12 MONTH)";

if (!$apply) {
    $count = $pdo->query("SELECT COUNT(*) FROM parcels WHERE $eligible")->fetchColumn();
    echo "$count delivered parcels eligible for anonymisation. Use --apply to process them.\n";
    exit;
}

$uploadDir = getenv('PARCELTRACK_UPLOAD_DIR') ?: $root . '/storage/uploads';
$photos = $pdo->prepare('SELECT photo_path FROM status_history WHERE parcel_id = ? AND photo_path IS NOT NULL');
$clearHistory = $pdo->prepare("UPDATE status_history SET note = '', photo_path = NULL WHERE parcel_id = ?");
$clearRecipient = $pdo->prepare("UPDATE parcels SET recipient_name = '[Anonymised]', phone = '', address = '[Anonymised]' WHERE id = ?");
$count = 0;
while (true) {
    $pdo->beginTransaction();
    try {
        $id = $pdo->query("SELECT id FROM parcels WHERE $eligible ORDER BY id LIMIT 1 FOR UPDATE")->fetchColumn();
        if ($id === false) {
            $pdo->commit();
            break;
        }
        $photos->execute([$id]);
        foreach ($photos->fetchAll(PDO::FETCH_COLUMN) as $name) {
            if (!preg_match('/^[a-f0-9]{32}\.(jpg|png)$/D', $name)) {
                throw new RuntimeException("Unexpected proof filename for parcel $id.");
            }
            $path = $uploadDir . DIRECTORY_SEPARATOR . $name;
            if (is_file($path) && !unlink($path)) {
                throw new RuntimeException("Could not remove the expired proof for parcel $id.");
            }
        }
        // If the run stops after file removal, retrying also clears any references to missing files.
        $clearHistory->execute([$id]);
        $clearRecipient->execute([$id]);
        $pdo->commit();
        $count++;
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        throw $error;
    }
}
echo "$count delivered parcels anonymised.\n";
