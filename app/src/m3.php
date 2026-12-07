<?php
declare(strict_types=1);

/**
 * Module 3 - Delivery Update and Admin Dashboard (ZHOUXINGCHEN, 297164).
 *
 * Loaded by bootstrap.php. It reuses M1's helpers: db(), query(), e(), text(),
 * csrf(), audit(), require_user() and require_admin().
 */

const M3_PAGES = ['admin_dashboard', 'admin_parcels', 'assign', 'my_parcels', 'update_parcel', 'proof'];
const M3_STATUSES = ['Registered', 'Assigned', 'Out for Delivery', 'Delivered', 'Failed'];

/** What a rider may change a status to. No skipping, no going back. */
const M3_RIDER_TRANSITIONS = [
    'Assigned'         => ['Out for Delivery', 'Failed'],
    'Out for Delivery' => ['Delivered', 'Failed'],
];

const M3_MAX_PHOTO_BYTES = 2 * 1024 * 1024;
const M3_MAX_PHOTO_PIXELS = 12_000_000;
const M3_ADMIN_PAGE_SIZE = 20;

function m3_handles(string $page): bool { return in_array($page, M3_PAGES, true); }
function m3_url(string $page, array $params = []): string { return '/?' . http_build_query(['page' => $page] + $params); }
function m3_go(string $page, array $params = []): never
{
    header('Location: ' . m3_url($page, $params), true, 303);
    exit;
}
function m3_deny(int $code, string $message): never
{
    http_response_code($code);
    exit($message);
}

/** Outside app/public, so a photo can never be requested directly. */
function m3_upload_dir(): string
{
    return getenv('PARCELTRACK_UPLOAD_DIR') ?: dirname(__DIR__, 2) . '/storage/uploads';
}

function m3_int(mixed $value): int|false
{
    return is_string($value) ? filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;
}

function m3_substr(string $value, int $length): string
{
    return function_exists('mb_substr') ? mb_substr($value, 0, $length, 'UTF-8') : substr($value, 0, $length);
}

// ---------------------------------------------------------------- authorisation

function m3_authorize(string $page, ?array $user): ?array
{
    if (!m3_handles($page)) { return $user; }
    if (in_array($page, ['admin_dashboard', 'admin_parcels', 'assign'], true)) {
        $admin = require_admin();
        if ($page === 'admin_parcels' && isset($_GET['id'])) {
            $GLOBALS['m3_parcel'] = m3_load_parcel();
        } elseif ($page === 'admin_parcels' && isset($_GET['tn']) && is_string($_GET['tn'])) {
            $tn = strtoupper(trim($_GET['tn']));
            $row = $tn !== '' ? query('SELECT id FROM parcels WHERE tracking_number = ?', [$tn])->fetch() : false;
            if ($row) { m3_go('admin_parcels', ['id' => (int)$row['id']]); }
            $GLOBALS['m3_scan_error'] = 'No parcel found matching scanned tracking number.';
        }
        return $admin;
    }
    $u = require_user();
    if ($page === 'proof') {
        if (!in_array($u['role'], ['Admin', 'Rider'], true)) { m3_deny(403, 'Access denied.'); }
        m3_send_proof($u);
    }
    if ($u['role'] !== 'Rider') { m3_deny(403, 'Access denied. Rider permission is required.'); }
    if ($page === 'update_parcel') { $GLOBALS['m3_parcel'] = m3_load_parcel((int)$u['id']); }
    if ($page === 'my_parcels' && isset($_GET['tn']) && is_string($_GET['tn'])) {
        $tn = strtoupper(trim($_GET['tn']));
        $row = $tn !== '' ? query('SELECT id FROM parcels WHERE tracking_number = ? AND rider_id = ?', [$tn, (int)$u['id']])->fetch() : false;
        if ($row) { m3_go('update_parcel', ['id' => (int)$row['id']]); }
        $GLOBALS['m3_scan_error'] = 'Scanned parcel is not in your assigned delivery queue.';
    }
    return $u;
}

function m3_load_parcel(?int $riderId = null): array
{
    $id = m3_int($_GET['id'] ?? null);
    if (!$id) { m3_deny(404, 'Parcel not found.'); }
    $sql = 'SELECT id, tracking_number, recipient_name, phone, address, weight, current_status, rider_id
            FROM parcels WHERE id = ?';
    $params = [$id];
    if ($riderId !== null) {
        $sql .= ' AND rider_id = ?';
        $params[] = $riderId;
    }
    $parcel = query($sql, $params)->fetch();
    if (!$parcel) { m3_deny(404, 'Parcel not found.'); }
    return $parcel;
}

function m3_send_proof(array $user): never
{
    $id = m3_int($_GET['id'] ?? null);
    if (!$id) { m3_deny(404, 'Not found.'); }
    $row = query(
        'SELECT h.photo_path, p.rider_id FROM status_history h JOIN parcels p ON p.id = h.parcel_id
         WHERE h.id = ? AND h.photo_path IS NOT NULL',
        [$id]
    )->fetch();
    if (!$row || ($user['role'] === 'Rider' && (int)$row['rider_id'] !== (int)$user['id'])) { m3_deny(404, 'Not found.'); }
    if (!preg_match('/^[a-f0-9]{32}\.(jpg|png)$/', (string)$row['photo_path'], $m)) { m3_deny(404, 'Not found.'); }
    $path = m3_upload_dir() . DIRECTORY_SEPARATOR . $row['photo_path'];
    if (!is_file($path)) { m3_deny(404, 'Not found.'); }
    header('Content-Type: ' . ($m[1] === 'png' ? 'image/png' : 'image/jpeg'));
    header('Content-Length: ' . (string)filesize($path));
    header('Content-Disposition: inline');
    readfile($path);
    exit;
}

// -------------------------------------------------------------------- uploads

function m3_save_photo(?array $file): string
{
    if (!$file || !isset($file['error']) || is_array($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        throw new RuntimeException('A proof photo (JPG or PNG) is required.');
    }
    if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE) {
        throw new RuntimeException('Photo must be 2 MB or smaller.');
    }
    if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file((string)$file['tmp_name'])) {
        throw new RuntimeException('Upload failed. Please try again.');
    }
    if ((int)$file['size'] > M3_MAX_PHOTO_BYTES) { throw new RuntimeException('Photo must be 2 MB or smaller.'); }
    if ((int)$file['size'] === 0) { throw new RuntimeException('The uploaded file is empty.'); }

    $ext = strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg', 'jpeg', 'png'], true)) { throw new RuntimeException('Only JPG or PNG files are allowed.'); }

    $info = @getimagesize($file['tmp_name']);
    $type = $info[2] ?? null;
    if (!$info || !in_array($type, [IMAGETYPE_JPEG, IMAGETYPE_PNG], true)
        || $info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > M3_MAX_PHOTO_PIXELS) {
        throw new RuntimeException('File content is not a valid JPG or PNG image.');
    }
    $data = (string)file_get_contents($file['tmp_name']);
    if (preg_match('/<\?(php|=)/i', $data)) {
        throw new RuntimeException('File content is not a valid JPG or PNG image.');
    }
    if (function_exists('imagecreatefromstring')) {
        if (@imagecreatefromstring($data) === false) {
            throw new RuntimeException('File content is not a valid JPG or PNG image.');
        }
    } else {
        $isValidPng = $type === IMAGETYPE_PNG && str_starts_with($data, "\x89PNG\r\n\x1a\n");
        $isValidJpg = $type === IMAGETYPE_JPEG && str_starts_with($data, "\xFF\xD8\xFF");
        if (!$isValidPng && !$isValidJpg) {
            throw new RuntimeException('File content is not a valid JPG or PNG image.');
        }
    }
    if (($type === IMAGETYPE_PNG) !== ($ext === 'png')) { throw new RuntimeException('File extension does not match file content.'); }

    $dir = m3_upload_dir();
    if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) { throw new RuntimeException('Upload failed. Please try again.'); }
    $name = bin2hex(random_bytes(16)) . ($type === IMAGETYPE_PNG ? '.png' : '.jpg');
    if (!@move_uploaded_file($file['tmp_name'], $dir . DIRECTORY_SEPARATOR . $name)) {
        throw new RuntimeException('Upload failed. Please try again.');
    }
    @chmod($dir . DIRECTORY_SEPARATOR . $name, 0640);
    return $name;
}

// ---------------------------------------------------------------- POST handlers

function m3_post(string $page, array $user, array &$errors): void
{
    if ($page === 'assign') { m3_post_assign($user, $errors); return; }
    if ($page === 'update_parcel') { m3_post_update($user, $errors); return; }
    http_response_code(400);
    $errors[] = 'Invalid action.';
}

function m3_post_assign(array $user, array &$errors): void
{
    $parcelId = m3_int($_POST['parcel_id'] ?? null);
    $riderId = m3_int($_POST['rider_id'] ?? null);
    if (!$parcelId || !$riderId) { http_response_code(400); $errors[] = 'Select a valid parcel and rider.'; return; }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $parcel = query('SELECT current_status, rider_id FROM parcels WHERE id = ? FOR UPDATE', [$parcelId])->fetch();
        $rider = query("SELECT id, name FROM users WHERE id = ? AND role = 'Rider' AND active = 1 FOR UPDATE", [$riderId])->fetch();
        if (!$parcel || !$rider) {
            $pdo->rollBack();
            http_response_code(404);
            $errors[] = 'Parcel or rider not found.';
            return;
        }
        if (!in_array($parcel['current_status'], ['Registered', 'Assigned'], true)) {
            $pdo->rollBack();
            http_response_code(409);
            $errors[] = 'This parcel is already being delivered and cannot be reassigned.';
            return;
        }
        // Prevent duplicate "Assigned" history rows when the same rider is already assigned.
        if ($parcel['current_status'] === 'Assigned' && (int)$parcel['rider_id'] === $riderId) {
            $pdo->rollBack();
            $_SESSION['notice'] = 'This parcel is already assigned to ' . $rider['name'] . '.';
            m3_go('assign');
        }

        $isReassign = $parcel['current_status'] === 'Assigned' && (int)$parcel['rider_id'] !== $riderId;
        $note = $isReassign ? 'Reassigned to ' . $rider['name'] . ' by admin' : 'Assigned to ' . $rider['name'] . ' by admin';

        query("UPDATE parcels SET rider_id = ?, current_status = 'Assigned' WHERE id = ?", [$riderId, $parcelId]);
        query(
            "INSERT INTO status_history (parcel_id, old_status, status, changed_by, note) VALUES (?, ?, 'Assigned', ?, ?)",
            [$parcelId, $parcel['current_status'], (int)$user['id'], m3_substr($note, 200)]
        );
        audit('parcel_assigned', (int)$user['id']);
        $pdo->commit();
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        throw $ex;
    }

    $_SESSION['notice'] = $isReassign ? 'Parcel reassigned to ' . $rider['name'] . '.' : 'Parcel assigned to ' . $rider['name'] . '.';
    m3_go('assign');
}

function m3_post_update(array $user, array &$errors): void
{
    $parcel = $GLOBALS['m3_parcel'];
    $allowed = M3_RIDER_TRANSITIONS[$parcel['current_status']] ?? [];
    $new = text('new_status');
    if (!in_array($new, $allowed, true)) { http_response_code(400); $errors[] = 'That status change is not allowed.'; return; }

    $note = m3_substr(text('note'), 200);
    $pdo = db();
    $saved = null;
    $file = $_FILES['proof'] ?? null;
    try {
        if ($new === 'Delivered' || $new === 'Failed') {
            $saved = m3_save_photo($file);
        } elseif ($file && ($file['error'] ?? null) !== UPLOAD_ERR_NO_FILE) {
            throw new RuntimeException('Do not attach a proof photo for Out for Delivery. Update to Out for Delivery first without a photo, then mark Delivered with your proof photo.');
        }
    } catch (RuntimeException $ex) {
        http_response_code(400);
        $errors[] = $ex->getMessage();
        return;
    }

    try {
        $pdo->beginTransaction();
        $changed = query(
            'UPDATE parcels SET current_status = ? WHERE id = ? AND rider_id = ? AND current_status = ?',
            [$new, (int)$parcel['id'], (int)$user['id'], $parcel['current_status']]
        )->rowCount();
        if ($changed !== 1) { throw new RuntimeException('conflict'); }
        query(
            'INSERT INTO status_history (parcel_id, old_status, status, changed_by, photo_path, note) VALUES (?, ?, ?, ?, ?, ?)',
            [(int)$parcel['id'], $parcel['current_status'], $new, (int)$user['id'], $saved, $note]
        );
        audit('parcel_status_changed', (int)$user['id']);
        $pdo->commit();
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        if ($saved !== null) { @unlink(m3_upload_dir() . DIRECTORY_SEPARATOR . $saved); }
        if ($ex instanceof RuntimeException && $ex->getMessage() === 'conflict') {
            http_response_code(409);
            $errors[] = 'This parcel was just changed. Reload the page and try again.';
            return;
        }
        throw $ex;
    }

    $_SESSION['notice'] = 'Status updated to ' . $new . '.';
    if ($new === 'Out for Delivery') {
        m3_go('update_parcel', ['id' => (int)$parcel['id']]);
    }
    m3_go('my_parcels');
}

// ------------------------------------------------------------------------ views

function m3_badge(string $status): string
{
    return '<span class="badge s-' . e(strtolower(str_replace(' ', '-', $status))) . '">' . e($status) . '</span>';
}

function m3_nav_links(array $user): void
{
    if ($user['role'] === 'Admin') {
        echo '<a class="button" href="' . e(m3_url('admin_dashboard')) . '">Parcel dashboard →</a>';
        echo '<a class="button" href="' . e(m3_url('assign')) . '">Assign parcels to riders →</a>';
    } elseif ($user['role'] === 'Rider') {
        echo '<a class="button" href="' . e(m3_url('my_parcels')) . '">My assigned parcels →</a>';
    }
}

function m3_subnav(array $user, string $page): void
{
    $items = $user['role'] === 'Admin'
        ? ['admin_dashboard' => 'Dashboard', 'admin_parcels' => 'All parcels', 'assign' => 'Assign parcels']
        : ['my_parcels' => 'My parcels'];
    echo '<div class="subnav">';
    foreach ($items as $key => $label) {
        echo '<a href="' . e(m3_url($key)) . '"' . ($key === $page ? ' class="on"' : '') . '>' . e($label) . '</a>';
    }
    echo '<a href="' . e(m3_url('dashboard')) . '">Account</a></div>';
}

function m3_render(string $page, array $user): void
{
    m3_subnav($user, $page);
    match ($page) {
        'admin_dashboard' => m3_view_dashboard(),
        'admin_parcels'   => isset($GLOBALS['m3_parcel'])
            ? m3_view_parcel($GLOBALS['m3_parcel'], false)
            : m3_view_admin_parcels(),
        'assign'          => m3_view_assign(),
        'my_parcels'      => m3_view_my_parcels($user),
        'update_parcel'   => m3_view_parcel($GLOBALS['m3_parcel'], true),
        default           => null,
    };
}

function m3_view_dashboard(): void
{
    $counts = array_fill_keys(M3_STATUSES, 0);
    foreach (query('SELECT current_status AS s, COUNT(*) AS n FROM parcels GROUP BY current_status')->fetchAll() as $r) {
        $counts[$r['s']] = (int)$r['n'];
    }
    $recent = query(
        'SELECT h.id, h.changed_at, p.tracking_number, h.old_status, h.status, u.name, h.photo_path
         FROM status_history h JOIN parcels p ON p.id = h.parcel_id JOIN users u ON u.id = h.changed_by
         ORDER BY h.id DESC LIMIT 10'
    )->fetchAll();
    ?>
    <p class="eyebrow">ADMINISTRATOR</p>
    <h2>Parcel dashboard</h2>
    <p class="muted">Parcels counted by delivery status.</p>
    <div class="stats">
      <div class="stat"><strong><?= e(array_sum($counts)) ?></strong><span>Total parcels</span></div>
      <?php foreach ($counts as $status => $n): ?>
        <div class="stat"><strong><?= e($n) ?></strong><span><?= e($status) ?></span></div>
      <?php endforeach; ?>
    </div>
    <h3>Recent status updates</h3>
    <div class="table-wrap">
      <table>
        <thead><tr><th>Time</th><th>Tracking no.</th><th>Change</th><th>By</th><th>Proof</th></tr></thead>
        <tbody>
          <?php foreach ($recent as $r): ?>
            <tr>
              <td><?= e($r['changed_at']) ?></td>
              <td><?= e($r['tracking_number']) ?></td>
              <td><?= e($r['old_status']) ?> → <?= m3_badge((string)$r['status']) ?></td>
              <td><?= e($r['name']) ?></td>
              <td><?php if ($r['photo_path']): ?><a href="<?= e(m3_url('proof', ['id' => $r['id']])) ?>">View</a><?php else: ?>-<?php endif; ?></td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$recent): ?><tr><td colspan="5" class="muted">No updates yet.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
    <?php
}

function m3_view_assign(): void
{
    $parcels = query(
        "SELECT p.id, p.tracking_number, p.recipient_name, p.current_status, p.rider_id, r.name AS rider_name
         FROM parcels p LEFT JOIN users r ON r.id = p.rider_id
         WHERE p.current_status IN ('Registered', 'Assigned') ORDER BY p.id"
    )->fetchAll();
    $riders = query("SELECT id, name FROM users WHERE role = 'Rider' AND active = 1 ORDER BY name")->fetchAll();
    ?>
    <p class="eyebrow">ADMINISTRATOR</p>
    <h2>Assign parcels to riders</h2>
    <p class="muted">Only parcels that are Registered or Assigned can be assigned or reassigned to a different rider.</p>
    <?php if (!$riders): ?>
      <div class="error">No active rider accounts yet. <a href="<?= e(m3_url('users')) ?>">Create a rider account</a> first.</div>
    <?php endif; ?>
    <div class="table-wrap">
      <table>
        <thead><tr><th>Tracking no.</th><th>Recipient</th><th>Status</th><th>Current rider</th><th>Assign to</th></tr></thead>
        <tbody>
          <?php foreach ($parcels as $p): ?>
            <?php $alreadyAssigned = $p['current_status'] === 'Assigned' && $p['rider_name'] !== null; ?>
            <tr>
              <td class="tn"><?= e($p['tracking_number']) ?></td>
              <td><?= e($p['recipient_name']) ?></td>
              <td><?= m3_badge((string)$p['current_status']) ?></td>
              <td><?= $p['rider_name'] !== null ? e($p['rider_name']) : '—' ?></td>
              <td>
                <?php if ($riders): ?>
                  <?php if ($alreadyAssigned && count($riders) <= 1): ?>
                    <span class="muted">Already assigned</span>
                  <?php else: ?>
                    <form method="post" action="<?= e(m3_url('assign')) ?>" class="inline">
                      <?= csrf() ?>
                      <input type="hidden" name="parcel_id" value="<?= e($p['id']) ?>">
                      <select name="rider_id" aria-label="Rider for <?= e($p['tracking_number']) ?>">
                        <?php foreach ($riders as $r): ?>
                          <option value="<?= e($r['id']) ?>"<?= (int)$p['rider_id'] === (int)$r['id'] ? ' selected' : '' ?>><?= e($r['name']) ?></option>
                        <?php endforeach; ?>
                      </select>
                      <button class="small<?= $alreadyAssigned ? ' outline' : '' ?>"><?= $alreadyAssigned ? 'Change rider' : 'Assign' ?></button>
                    </form>
                  <?php endif; ?>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$parcels): ?><tr><td colspan="5" class="muted">No parcels waiting for a rider.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
    <?php
}

function m3_view_my_parcels(array $user): void
{
    $parcels = query(
        'SELECT id, tracking_number, recipient_name, address, current_status FROM parcels WHERE rider_id = ? ORDER BY id',
        [(int)$user['id']]
    )->fetchAll();
    ?>
    <p class="eyebrow">RIDER</p>
    <div class="qr-page-head">
      <div>
        <h2>My assigned parcels</h2>
        <p class="muted">You only see parcels the administrator assigned to you.</p>
      </div>
      <button type="button" class="small outline" data-qr-scan-open data-qr-target="rider_parcel">Scan Parcel QR</button>
    </div>
    <?php if (!empty($GLOBALS['m3_scan_error'])): ?>
      <div class="error" role="alert"><?= e($GLOBALS['m3_scan_error']) ?></div>
    <?php endif; ?>
    <div class="table-wrap">
      <table>
        <thead><tr><th>Tracking no.</th><th>Recipient</th><th>Address</th><th>Status</th><th></th></tr></thead>
        <tbody>
          <?php foreach ($parcels as $p): ?>
            <tr>
              <td class="tn"><?= e($p['tracking_number']) ?></td>
              <td><?= e($p['recipient_name']) ?></td>
              <td><?= e($p['address']) ?></td>
              <td><?= m3_badge((string)$p['current_status']) ?></td>
              <td><a class="small button" href="<?= e(m3_url('update_parcel', ['id' => $p['id']])) ?>">Open</a></td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$parcels): ?><tr><td colspan="5" class="muted">No parcels assigned to you yet.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
    <?php
}

function m3_view_admin_parcels(): void
{
    $before = m3_int($_GET['before'] ?? null);
    $stmt = db()->prepare(
        'SELECT id, tracking_number, current_status FROM parcels'
        . ($before ? ' WHERE id < ?' : '') . ' ORDER BY id DESC LIMIT ?'
    );
    if ($before) { $stmt->bindValue(1, $before, PDO::PARAM_INT); }
    $stmt->bindValue($before ? 2 : 1, M3_ADMIN_PAGE_SIZE + 1, PDO::PARAM_INT);
    $stmt->execute();
    $parcels = $stmt->fetchAll();
    $more = count($parcels) > M3_ADMIN_PAGE_SIZE;
    if ($more) { array_pop($parcels); }
    ?>
    <div class="qr-page-head">
      <div>
        <h2>All parcels</h2>
      </div>
      <button type="button" class="small outline" data-qr-scan-open data-qr-target="admin_parcel">Scan QR</button>
    </div>
    <?php if (!empty($GLOBALS['m3_scan_error'])): ?>
      <div class="error" role="alert"><?= e($GLOBALS['m3_scan_error']) ?></div>
    <?php endif; ?>
    <div class="table-wrap">
      <table>
        <thead><tr><th>Tracking no.</th><th>Status</th><th>Details</th></tr></thead>
        <tbody>
          <?php foreach ($parcels as $p): ?>
            <tr>
              <td class="tn"><?= e($p['tracking_number']) ?></td>
              <td><?= m3_badge((string)$p['current_status']) ?></td>
              <td><a href="<?= e(m3_url('admin_parcels', ['id' => $p['id']])) ?>">View</a></td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$parcels): ?><tr><td colspan="3" class="muted">No parcels to show.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
    <?php if ($before): ?><a href="<?= e(m3_url('admin_parcels')) ?>">Newest parcels</a><?php endif; ?>
    <?php if ($more): ?><a href="<?= e(m3_url('admin_parcels', ['before' => end($parcels)['id']])) ?>">Older parcels →</a><?php endif; ?>
    <?php
}

function m3_view_parcel(array $parcel, bool $canUpdate): void
{
    $allowed = M3_RIDER_TRANSITIONS[$parcel['current_status']] ?? [];
    $history = query(
        'SELECT id, changed_at, old_status, status, note, photo_path FROM status_history WHERE parcel_id = ? ORDER BY id DESC',
        [(int)$parcel['id']]
    )->fetchAll();
    ?>
    <p class="eyebrow"><?= $canUpdate ? 'RIDER' : 'ADMINISTRATOR' ?></p>
    <h2><span class="tn"><?= e($parcel['tracking_number']) ?></span> <?= m3_badge((string)$parcel['current_status']) ?></h2>
    <div class="account">
      <div><span>Recipient</span><strong><?= e($parcel['recipient_name']) ?></strong></div>
      <div><span>Address</span><strong><?= e($parcel['address']) ?></strong></div>
      <div><span>Phone and weight</span><strong><?= e($parcel['phone']) ?> · <?= e($parcel['weight']) ?> kg</strong></div>
    </div>
    <div
      class="qr-box"
      data-qr-tn="<?= e($parcel['tracking_number']) ?>"
      data-qr-recipient="<?= e($parcel['recipient_name']) ?>"
      data-qr-phone="<?= e($parcel['phone']) ?>"
      data-qr-address="<?= e($parcel['address']) ?>"
      data-qr-weight="<?= e($parcel['weight']) ?>"
    >
      <canvas class="qr-canvas" width="160" height="160" aria-label="QR code for <?= e($parcel['tracking_number']) ?>"></canvas>
      <div class="qr-meta">
        <p class="eyebrow">PARCEL TRACKING QR</p>
        <p class="tn"><?= e($parcel['tracking_number']) ?></p>
        <p class="muted">Scan or download the label to track this parcel directly.</p>
        <div class="qr-actions">
          <button type="button" class="small outline" data-qr-download>Download QR</button>
          <button type="button" class="small" data-qr-label-download>Download Shipping Label</button>
        </div>
      </div>
    </div>
    <?php if ($canUpdate && $allowed): ?>
      <?php if ($parcel['current_status'] === 'Assigned'): ?>
        <div class="notice"><strong>Step 1 of 2:</strong> Choose <strong>Out for Delivery</strong> first and leave the proof photo empty. Once Out for Delivery, <strong>Delivered</strong> will appear so you can upload your proof photo.</div>
      <?php elseif ($parcel['current_status'] === 'Out for Delivery'): ?>
        <div class="notice"><strong>Step 2 of 2:</strong> Select <strong>Delivered</strong> (or <strong>Failed</strong>) and attach a JPG or PNG proof photo (max 2 MB).</div>
      <?php endif; ?>
      <form method="post" action="<?= e(m3_url('update_parcel', ['id' => $parcel['id']])) ?>" enctype="multipart/form-data">
        <?= csrf() ?>
        <label>
          New status
          <select name="new_status" required>
            <?php foreach ($allowed as $s): ?><option><?= e($s) ?></option><?php endforeach; ?>
          </select>
        </label>
        <label>
          Proof photo — required for Delivered or Failed only (leave empty for Out for Delivery)
          <input type="file" name="proof" accept=".jpg,.jpeg,.png,image/jpeg,image/png">
        </label>
        <label>
          Note (optional)
          <input name="note" maxlength="200">
        </label>
        <button class="small">Update status</button>
      </form>
    <?php elseif ($canUpdate): ?>
      <div class="notice">This parcel is closed. No further updates are possible.</div>
    <?php endif; ?>
    <h3>History</h3>
    <div class="table-wrap">
      <table>
        <thead><tr><th>Time</th><th>Change</th><th>Note</th><th>Proof</th></tr></thead>
        <tbody>
          <?php foreach ($history as $h): ?>
            <tr>
              <td><?= e($h['changed_at']) ?></td>
              <td><?= e($h['old_status']) ?> → <?= e($h['status']) ?></td>
              <td><?= e($h['note']) ?></td>
              <td><?php if ($h['photo_path']): ?><a href="<?= e(m3_url('proof', ['id' => $h['id']])) ?>">View</a><?php else: ?>-<?php endif; ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <p class="foot"><a href="<?= e(m3_url($canUpdate ? 'my_parcels' : 'admin_parcels')) ?>">← Back to parcels</a></p>
    <?php
}
