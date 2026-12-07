<?php
declare(strict_types=1);
/**
 * Module 2 - Parcel Registration and Public Tracking (MAHI ABDULLAH AL, 297176).
 *
 * Loaded by bootstrap.php (same pattern as Module 3). It reuses M1's helpers: db(), query(),
 * e(), text(), csrf(), audit(), require_user(), rate_bucket(), limited(), record_attempt().
 * It needs NO new database table: the rate limit uses M1's login_limits table.
 *
 * Pages (all reached as /?page=NAME):
 *   register_parcel  Seller  register a parcel (name, phone, address, weight)
 *   seller_parcels   Seller  list + search OWN parcels
 *   parcel_detail    Seller  one OWN parcel (?id=N)
 *   track            PUBLIC  tracking by number (?no=PT-...): status, date and time only
 *
 * Security controls: server-side role check before anything is rendered; ownership is part
 * of the SQL (seller_id = session user); CSRF token (checked in bootstrap.php); prepared
 * statements only; server-side validation; output escaping with e(); tracking numbers from
 * random_int() (80 bits) with a UNIQUE column; the public page never selects a personal
 * column; public lookups are rate limited per IP; generic error messages; audit_log entries
 * hold ids/event names only (no name, phone, address or tracking number).
 */

const M2_PAGES = ['register_parcel', 'seller_parcels', 'parcel_detail', 'track'];
const M2_STATUSES = ['Registered', 'Assigned', 'Out for Delivery', 'Delivered', 'Failed'];
const M2_ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';   // 32 symbols, no I L O U
const M2_PAGE_SIZE = 20;
const M2_TRACK_PER_MINUTE = 20;   // lookups per IP per 60 s
const M2_TRACK_MISSES = 8;        // unknown / malformed numbers per IP per 10 min

function m2_handles(string $page): bool { return in_array($page, M2_PAGES, true); }

function m2_url(string $page, array $params = []): string { return '/?' . http_build_query(['page' => $page] + $params); }

function m2_go(string $page, array $params = []): never
{
    header('Location: ' . m2_url($page, $params), true, 303);
    exit;
}

function m2_deny(int $code, string $message): never
{
    http_response_code($code);
    exit($message);
}

function m2_int(mixed $value): int|false
{
    return is_string($value) ? filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;
}

// ---------------------------------------------------------------- authorisation
/**
 * Called by bootstrap.php before any output. Public page: no login needed.
 * Seller pages: not logged in -> login page; any other role -> 403;
 * a parcel that is not the seller's own -> 404 (identical to a parcel that does not exist).
 */
function m2_authorize(string $page, ?array $user): ?array
{
    if (!m2_handles($page)) { return $user; }
    if ($page === 'track') { m2_prepare_track(); return $user; }

    $u = require_user();
    if ($u['role'] !== 'Seller') {
        audit('access_denied', (int)$u['id']);
        m2_deny(403, 'Access denied. Seller permission is required.');
    }
    if ($page === 'parcel_detail') { $GLOBALS['m2_parcel'] = m2_own_parcel($u); }
    if ($page === 'seller_parcels') { $GLOBALS['m2_list'] = m2_load_list($u); }
    return $u;
}

/** The seller_id condition IS the access-control check (anti IDOR). */
function m2_own_parcel(array $seller): array
{
    $id = m2_int($_GET['id'] ?? null);
    if (!$id) { audit('parcel_bad_id', (int)$seller['id']); m2_deny(404, 'Parcel not found.'); }
    $parcel = query(
        'SELECT id, tracking_number, recipient_name, phone, address, weight, current_status
         FROM parcels WHERE id = ? AND seller_id = ?',
        [$id, (int)$seller['id']]
    )->fetch();
    if (!$parcel) {
        if (query('SELECT 1 FROM parcels WHERE id = ?', [$id])->fetchColumn()) { audit('parcel_idor_blocked', (int)$seller['id']); }
        m2_deny(404, 'Parcel not found.');
    }
    return $parcel;
}

// ------------------------------------------------------------------ validation
/** Returns [cleanValues, errorMessages]. Server-side only; client attributes are a convenience. */
function m2_validate(array $in): array
{
    $clean = ['recipient_name' => '', 'phone' => '', 'address' => '', 'weight' => ''];
    $err = [];
    foreach ($clean as $f => $_) {
        if (!isset($in[$f]) || !is_string($in[$f])) { $in[$f] = ''; if (isset($_POST[$f])) { $err[$f] = 'Invalid value for ' . str_replace('_', ' ', $f) . '.'; } }
    }

    $name = trim(preg_replace('/\s+/u', ' ', $in['recipient_name']) ?? '');
    $len = mb_strlen($name, 'UTF-8');
    if (!isset($err['recipient_name'])) {
        if ($len < 2 || $len > 100) { $err['recipient_name'] = 'Recipient name must be 2 to 100 characters.'; }
        elseif (!preg_match('/^[\p{L}\p{M}][\p{L}\p{M} .\'\-\/@]*$/u', $name)) { $err['recipient_name'] = "Recipient name may contain only letters, spaces and . ' - / @"; }
    }
    $clean['recipient_name'] = $name;

    if (!isset($err['phone'])) {
        $p = preg_replace('/[\s\-()]/', '', $in['phone']) ?? '';
        if (!preg_match('/^(?:\+?60|0)(?:1\d{8,9}|[3-9]\d{7,8})$/', $p)) { $err['phone'] = 'Enter a valid Malaysian phone number, e.g. 012-3456789.'; }
        else { $clean['phone'] = preg_replace('/^\+?60/', '0', $p); }
    }

    $addr = trim(preg_replace('/\s+/u', ' ', $in['address']) ?? '');
    $len = mb_strlen($addr, 'UTF-8');
    if (!isset($err['address'])) {
        if ($len < 10 || $len > 255) { $err['address'] = 'Address must be 10 to 255 characters.'; }
        elseif (preg_match('/[\x00-\x1F\x7F]/', $addr)) { $err['address'] = 'Address contains invalid characters.'; }
    }
    $clean['address'] = $addr;

    if (!isset($err['weight'])) {
        $w = trim($in['weight']);
        if (!preg_match('/^\d{1,2}(?:\.\d{1,2})?$/', $w) || (float)$w < 0.01 || (float)$w > 50.0) { $err['weight'] = 'Weight must be a number from 0.01 to 50 kg (up to 2 decimals).'; }
        else { $clean['weight'] = number_format((float)$w, 2, '.', ''); }
    }
    return [$clean, array_values($err)];
}

// ------------------------------------------------------------- tracking numbers
/** PT-XXXX-XXXX-XXXX-XXXX: 16 symbols from 32 = 80 bits, drawn with random_int() (OS CSPRNG). */
function m2_generate_tracking_number(): string
{
    $chars = '';
    for ($i = 0; $i < 16; $i++) { $chars .= M2_ALPHABET[random_int(0, 31)]; }
    return 'PT-' . implode('-', str_split($chars, 4));
}

/** Accepts lower case, spaces or missing hyphens. Returns the canonical form, or null if malformed. */
function m2_normalise_tracking(mixed $input): ?string
{
    if (!is_string($input) || strlen($input) > 40) { return null; }
    $s = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $input) ?? '');
    return preg_match('/^PT[0-9A-HJKMNP-TV-Z]{16}$/', $s) ? 'PT-' . implode('-', str_split(substr($s, 2), 4)) : null;
}

/**
 * Inserts the parcel (Registered, rider_id NULL) and its first status_history row in ONE
 * transaction. seller_id always comes from the session. Returns [parcelId, trackingNumber].
 */
function m2_create_parcel(int $sellerId, array $c): array
{
    $pdo = db();
    for ($try = 0; $try < 5; $try++) {
        $tn = m2_generate_tracking_number();
        try {
            $pdo->beginTransaction();
            query(
                "INSERT INTO parcels (tracking_number, seller_id, rider_id, recipient_name, phone, address, weight, current_status)
                 VALUES (?, ?, NULL, ?, ?, ?, ?, 'Registered')",
                [$tn, $sellerId, $c['recipient_name'], $c['phone'], $c['address'], $c['weight']]
            );
            $id = (int)$pdo->lastInsertId();
            query(
                "INSERT INTO status_history (parcel_id, old_status, status, changed_by, note) VALUES (?, NULL, 'Registered', ?, 'Registered by seller')",
                [$id, $sellerId]
            );
            audit('parcel_registered', $sellerId);
            $pdo->commit();
            return [$id, $tn];
        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            if ($ex->getCode() === '23000' && str_contains($ex->getMessage(), 'tracking_number')) { continue; }   // duplicate number: draw again
            throw $ex;
        }
    }
    throw new RuntimeException('Could not allocate a unique tracking number');
}

// ---------------------------------------------------------------- POST handlers
/** Called by bootstrap.php after the CSRF check. */
function m2_post(string $page, array $user, array &$errors): void
{
    if ($page !== 'register_parcel') { http_response_code(400); $errors[] = 'Invalid action.'; return; }
    [$clean, $errs] = m2_validate($_POST);
    if ($errs) { http_response_code(400); foreach ($errs as $m) { $errors[] = $m; } audit('parcel_validation_failed', (int)$user['id']); return; }
    [$id, $tn] = m2_create_parcel((int)$user['id'], $clean);
    $_SESSION['notice'] = 'Parcel registered. Tracking number: ' . $tn;
    m2_go('parcel_detail', ['id' => $id]);
}

// -------------------------------------------------------------- seller list/search
function m2_load_list(array $seller): array
{
    $q = isset($_GET['q']) && is_string($_GET['q']) ? trim(mb_substr($_GET['q'], 0, 50, 'UTF-8')) : '';
    $status = isset($_GET['status']) && is_string($_GET['status']) && in_array($_GET['status'], M2_STATUSES, true) ? $_GET['status'] : '';
    $pg = filter_var($_GET['pg'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100000]]) ?: 1;

    $where = 'p.seller_id = ?';
    $vals = [(int)$seller['id']];
    if ($q !== '') {
        $like = '%' . addcslashes($q, '\\%_') . '%';     // % and _ typed by the user are literal
        $where .= ' AND (p.tracking_number LIKE ? OR p.recipient_name LIKE ?)';
        array_push($vals, $like, $like);
    }
    if ($status !== '') { $where .= ' AND p.current_status = ?'; $vals[] = $status; }

    $total = (int)query("SELECT COUNT(*) FROM parcels p WHERE $where", $vals)->fetchColumn();
    $pages = max(1, (int)ceil($total / M2_PAGE_SIZE));
    $pg = min($pg, $pages);
    $st = db()->prepare("SELECT p.id, p.tracking_number, p.recipient_name, p.current_status,
                                (SELECT MIN(h.changed_at) FROM status_history h WHERE h.parcel_id = p.id) AS registered_at
                         FROM parcels p WHERE $where ORDER BY p.id DESC LIMIT ? OFFSET ?");
    $i = 1;
    foreach ($vals as $v) { $st->bindValue($i++, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR); }
    $st->bindValue($i++, M2_PAGE_SIZE, PDO::PARAM_INT);
    $st->bindValue($i, ($pg - 1) * M2_PAGE_SIZE, PDO::PARAM_INT);
    $st->execute();
    return ['rows' => $st->fetchAll(), 'total' => $total, 'pages' => $pages, 'pg' => $pg, 'q' => $q, 'status' => $status];
}

// ------------------------------------------------------------------ public tracking
/**
 * Runs BEFORE output so the HTTP status can be set. The queries select only parcels.id,
 * parcels.current_status and status_history.status/changed_at - never a personal column.
 */
function m2_prepare_track(): void
{
    $GLOBALS['m2_track'] = ['state' => 'form'];
    $raw = $_GET['no'] ?? null;
    if ($raw === null || $raw === '') { return; }

    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    $perMinute = rate_bucket('track', $ip);
    $misses = rate_bucket('track_miss', $ip);
    if (limited($perMinute, M2_TRACK_PER_MINUTE, 60) || limited($misses, M2_TRACK_MISSES, 600)) {
        http_response_code(429);
        header('Retry-After: 600');
        audit('track_rate_limited');
        $GLOBALS['m2_track'] = ['state' => 'limited'];
        return;
    }
    record_attempt($perMinute, 60);

    $tn = m2_normalise_tracking($raw);
    $parcel = $tn === null ? false : query('SELECT id, current_status FROM parcels WHERE tracking_number = ?', [$tn])->fetch();
    if (!$parcel) {
        record_attempt($misses, 600);
        http_response_code(404);      // same generic answer for malformed and unknown numbers
        $GLOBALS['m2_track'] = ['state' => 'notfound', 'tn' => $tn];
        return;
    }
    $history = query('SELECT status, changed_at FROM status_history WHERE parcel_id = ? ORDER BY changed_at ASC, id ASC', [(int)$parcel['id']])->fetchAll();
    $GLOBALS['m2_track'] = ['state' => 'found', 'tn' => $tn, 'status' => (string)$parcel['current_status'], 'history' => $history];
}

// ------------------------------------------------------------------------ views
function m2_badge(string $status): string
{
    return '<span class="badge s-' . e(strtolower(str_replace(' ', '-', $status))) . '">' . e($status) . '</span>';
}

function m2_when(?string $dt): string
{
    $d = $dt ? DateTime::createFromFormat('Y-m-d H:i:s', $dt) : false;
    return $d ? $d->format('d M Y') . ' · ' . $d->format('H:i') : '-';
}

/** Links added to the M1 account overview. */
function m2_nav_links(array $user): void
{
    if ($user['role'] === 'Seller') {
        echo '<a class="button" href="' . e(m2_url('register_parcel')) . '">Register a parcel →</a>';
        echo '<a class="button" href="' . e(m2_url('seller_parcels')) . '">My parcels →</a>';
    }
    echo '<a class="secondary" href="' . e(m2_url('track')) . '">Track a parcel</a>';
}

function m2_subnav(string $page): void
{
    $items = ['register_parcel' => 'Register parcel', 'seller_parcels' => 'My parcels', 'track' => 'Track a parcel'];
    echo '<div class="subnav">';
    foreach ($items as $key => $label) {
        echo '<a href="' . e(m2_url($key)) . '"' . ($key === $page || ($page === 'parcel_detail' && $key === 'seller_parcels') ? ' class="on"' : '') . '>' . e($label) . '</a>';
    }
    echo '<a href="' . e(m2_url('dashboard')) . '">Account</a></div>';
}

function m2_render(string $page, ?array $user): void
{
    if ($user && $user['role'] === 'Seller') { m2_subnav($page); }
    match ($page) {
        'register_parcel' => m2_view_register(),
        'seller_parcels'  => m2_view_list($GLOBALS['m2_list']),
        'parcel_detail'   => m2_view_detail($GLOBALS['m2_parcel']),
        'track'           => m2_view_track($GLOBALS['m2_track'], $user),
        default           => null,
    };
}

function m2_view_register(): void
{
    ?>
    <p class="eyebrow">SELLER</p>
    <h2>Register a new parcel</h2>
    <p class="muted">A secure, random tracking number is generated automatically.</p>
    <form method="post" action="<?= e(m2_url('register_parcel')) ?>">
      <?= csrf() ?>
      <label>Recipient name
        <input name="recipient_name" maxlength="100" required value="<?= e(text('recipient_name')) ?>">
      </label>
      <label>Recipient phone
        <input name="phone" maxlength="20" inputmode="tel" placeholder="012-3456789" required value="<?= e(text('phone')) ?>">
      </label>
      <label>Delivery address
        <input name="address" maxlength="255" required value="<?= e(text('address')) ?>">
      </label>
      <label>Weight (kg)
        <input name="weight" maxlength="5" inputmode="decimal" placeholder="1.50" required value="<?= e(text('weight')) ?>">
      </label>
      <small>Weight: 0.01 to 50 kg, up to 2 decimals.</small>
      <button>Save parcel</button>
    </form>
    <p class="foot"><a href="<?= e(m2_url('seller_parcels')) ?>">← Back to my parcels</a></p>
    <?php
}

function m2_view_list(array $l): void
{
    $link = static fn(int $pg): string => m2_url('seller_parcels', array_filter(['q' => $l['q'], 'status' => $l['status'], 'pg' => $pg > 1 ? $pg : null]));
    ?>
    <p class="eyebrow">SELLER</p>
    <h2>My parcels</h2>
    <p class="muted">Only parcels you registered are shown.</p>
    <form method="get" action="/" class="inline m2-search">
      <input type="hidden" name="page" value="seller_parcels">
      <input type="search" name="q" maxlength="50" placeholder="Tracking number or recipient" aria-label="Search" value="<?= e($l['q']) ?>">
      <select name="status" aria-label="Status">
        <option value="">All statuses</option>
        <?php foreach (M2_STATUSES as $s): ?><option<?= $s === $l['status'] ? ' selected' : '' ?>><?= e($s) ?></option><?php endforeach; ?>
      </select>
      <button class="small">Search</button>
    </form>
    <div class="table-wrap">
      <table>
        <thead><tr><th>Tracking no.</th><th>Recipient</th><th>Status</th><th>Registered</th><th></th></tr></thead>
        <tbody>
          <?php foreach ($l['rows'] as $r): ?>
            <tr>
              <td class="tn"><?= e($r['tracking_number']) ?></td>
              <td><?= e($r['recipient_name']) ?></td>
              <td><?= m2_badge((string)$r['current_status']) ?></td>
              <td><?= e(m2_when($r['registered_at'])) ?></td>
              <td><a class="small button" href="<?= e(m2_url('parcel_detail', ['id' => $r['id']])) ?>">View</a></td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$l['rows']): ?><tr><td colspan="5" class="muted">No parcels found.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
    <p class="muted"><?= e($l['total']) ?> parcel<?= $l['total'] === 1 ? '' : 's' ?> · page <?= e($l['pg']) ?> of <?= e($l['pages']) ?>
      <?php if ($l['pg'] > 1): ?> · <a href="<?= e($link($l['pg'] - 1)) ?>">← Previous</a><?php endif; ?>
      <?php if ($l['pg'] < $l['pages']): ?> · <a href="<?= e($link($l['pg'] + 1)) ?>">Next →</a><?php endif; ?></p>
    <?php
}

function m2_view_timeline(array $history): void
{
    if (!$history) { echo '<p class="muted">No status updates recorded yet.</p>'; return; }
    echo '<ul class="m2-timeline">';
    foreach ($history as $h) {
        echo '<li><strong>' . e($h['status']) . '</strong><span>' . e(m2_when($h['changed_at'])) . '</span></li>';
    }
    echo '</ul>';
}

function m2_view_detail(array $p): void
{
    $history = query('SELECT status, changed_at FROM status_history WHERE parcel_id = ? ORDER BY changed_at ASC, id ASC', [(int)$p['id']])->fetchAll();
    ?>
    <p class="eyebrow">SELLER</p>
    <h2><span class="tn"><?= e($p['tracking_number']) ?></span> <?= m2_badge((string)$p['current_status']) ?></h2>
    <div class="account">
      <div><span>Recipient</span><strong><?= e($p['recipient_name']) ?></strong></div>
      <div><span>Phone</span><strong><?= e($p['phone']) ?></strong></div>
      <div><span>Address</span><strong><?= e($p['address']) ?></strong></div>
      <div><span>Weight</span><strong><?= e($p['weight']) ?> kg</strong></div>
    </div>
    <div
      class="qr-box"
      data-qr-tn="<?= e($p['tracking_number']) ?>"
      data-qr-recipient="<?= e($p['recipient_name']) ?>"
      data-qr-phone="<?= e($p['phone']) ?>"
      data-qr-address="<?= e($p['address']) ?>"
      data-qr-weight="<?= e($p['weight']) ?>"
    >
      <canvas class="qr-canvas" width="160" height="160" aria-label="QR code for <?= e($p['tracking_number']) ?>"></canvas>
      <div class="qr-meta">
        <p class="eyebrow">PARCEL TRACKING QR</p>
        <p class="tn"><?= e($p['tracking_number']) ?></p>
        <p class="muted">Scan with a phone camera or the built-in scanner to open live tracking updates.</p>
        <div class="qr-actions">
          <button type="button" class="small outline" data-qr-download>Download QR</button>
          <button type="button" class="small" data-qr-label-download>Download Shipping Label</button>
        </div>
      </div>
    </div>
    <h3>Status history</h3>
    <?php m2_view_timeline($history); ?>
    <p class="foot">
      <a href="<?= e(m2_url('seller_parcels')) ?>">← Back to my parcels</a> ·
      <a href="<?= e(m2_url('track', ['no' => $p['tracking_number']])) ?>">Open public tracking page</a>
    </p>
    <?php
}

function m2_view_track(array $t, ?array $user): void
{
    ?>
    <p class="eyebrow">RAPIDEXPRESS / PARCELTRACK LITE</p>
    <h2>Track your parcel</h2>
    <p class="muted">Enter the tracking number you received from the seller or scan the parcel QR code. No login needed.</p>
    <form method="get" action="/" class="inline m2-search">
      <input type="hidden" name="page" value="track">
      <input name="no" maxlength="40" placeholder="PT-XXXX-XXXX-XXXX-XXXX" aria-label="Tracking number" autocomplete="off" spellcheck="false" required value="<?= e($t['tn'] ?? '') ?>">
      <button class="small">Track</button>
      <button type="button" class="small outline" data-qr-scan-open data-qr-target="track">Scan QR</button>
    </form>
    <?php if ($t['state'] === 'notfound'): ?>
      <div class="error" role="alert">We could not find tracking information for that number. Check the number your seller shared and try again.</div>
    <?php elseif ($t['state'] === 'limited'): ?>
      <div class="error" role="alert">Too many requests. Please wait a few minutes and try again.</div>
    <?php elseif ($t['state'] === 'found'): ?>
      <div class="account">
        <div><span>Tracking number</span><strong class="tn"><?= e($t['tn']) ?></strong></div>
        <div><span>Current status</span><strong><?= m2_badge($t['status']) ?></strong></div>
      </div>
      <div class="qr-box" data-qr-tn="<?= e($t['tn']) ?>">
        <canvas class="qr-canvas" width="160" height="160" aria-label="QR code for <?= e($t['tn']) ?>"></canvas>
        <div class="qr-meta">
          <p class="eyebrow">PARCEL TRACKING QR</p>
          <p class="tn"><?= e($t['tn']) ?></p>
          <p class="muted">Save or share this QR code to check parcel progress without signing in.</p>
          <div class="qr-actions">
            <button type="button" class="small outline" data-qr-download>Download QR</button>
          </div>
        </div>
      </div>
      <h3>Status history</h3>
      <?php m2_view_timeline($t['history']); ?>
      <small>For privacy, recipient and address details are never shown here.</small>
    <?php endif; ?>
    <p class="foot"><a href="<?= e($user ? m2_url('dashboard') : '/') ?>">← <?= $user ? 'Back to account' : 'Back to home' ?></a></p>
    <?php
}
