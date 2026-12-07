<?php
$requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if (!in_array($requestPath, ['/', '/index.php'], true)) {
  http_response_code(404);
  exit('Page not found.');
}

require dirname(__DIR__) . '/src/bootstrap.php';

if ($page === 'setup' && $user) {
    go('dashboard');
}
if ($page === 'home' || $page === 'setup') {
    require dirname(__DIR__) . '/src/landing.php';
    return;
}

$isWorkspace = $user !== null && in_array($page, [
    'dashboard', 'password', 'users',
    'register_parcel', 'seller_parcels', 'parcel_detail',
    'admin_dashboard', 'admin_parcels', 'assign',
    'my_parcels', 'update_parcel',
], true);

$breadcrumbs = [
    'dashboard'       => 'Account Overview',
    'password'        => 'Change Password',
    'users'           => 'Manage Riders',
    'register_parcel' => 'Register Parcel',
    'seller_parcels'  => 'My Parcels',
    'parcel_detail'   => 'Parcel Details',
    'admin_dashboard' => 'Admin Dashboard',
    'admin_parcels'   => 'All Parcels',
    'assign'          => 'Assign Parcels',
    'my_parcels'      => 'My Assigned Parcels',
    'update_parcel'   => 'Update Parcel',
];
$breadcrumbLabel = $breadcrumbs[$page] ?? ucfirst(str_replace('_', ' ', $page));

$primaryAction = null;
if ($user) {
    if ($user['role'] === 'Admin' && $page !== 'assign') {
        $primaryAction = ['url' => '/?page=assign', 'label' => 'Assign Parcels'];
    } elseif ($user['role'] === 'Seller' && $page !== 'register_parcel') {
        $primaryAction = ['url' => '/?page=register_parcel', 'label' => 'Register Parcel'];
    } elseif ($user['role'] === 'Rider' && $page !== 'my_parcels') {
        $primaryAction = ['url' => '/?page=my_parcels', 'label' => 'Assigned Queue'];
    }
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>ParcelTrack Lite | <?= e($breadcrumbLabel) ?></title>
  <link rel="stylesheet" href="style.css">
</head>
<body>
  <header class="site-header">
    <div class="header-inner">
      <a class="brand" href="/">
        <span class="mark" aria-hidden="true">
          <svg width="16" height="16" viewBox="0 0 16 16" fill="none">
            <rect x="2" y="3" width="12" height="10" rx="1.5" stroke="currentColor" stroke-width="1.6" />
            <path d="M8 3V7.5" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" />
          </svg>
        </span>
        <span>ParcelTrack Lite</span>
      </a>

      <nav class="header-links" aria-label="Main navigation">
        <a href="/?page=track"<?= $page === 'track' ? ' class="active"' : '' ?>>Track Parcel</a>
        <a href="/#workflow">How It Works</a>
        <?php if ($user): ?>
          <a href="<?= e($user['role'] === 'Admin' ? '/?page=admin_dashboard' : ($user['role'] === 'Rider' ? '/?page=my_parcels' : '/?page=seller_parcels')) ?>"<?= $isWorkspace && $page !== 'dashboard' ? ' class="active"' : '' ?>>Workspace</a>
          <a href="/?page=dashboard"<?= $page === 'dashboard' ? ' class="active"' : '' ?>>Account</a>
        <?php else: ?>
          <a href="/?page=login"<?= $page === 'login' ? ' class="active"' : '' ?>>Sign In</a>
          <a href="/?page=register"<?= $page === 'register' ? ' class="active"' : '' ?>>Seller Setup</a>
        <?php endif; ?>
      </nav>

      <div class="header-action">
        <?php if ($user): ?>
          <form method="post" action="/?page=logout" class="header-logout">
            <?= csrf() ?>
            <button type="submit" class="outline small">Sign Out</button>
          </form>
        <?php else: ?>
          <a class="button small" href="/?page=setup">Get Started</a>
        <?php endif; ?>
      </div>
    </div>
  </header>

  <?php if ($isWorkspace): ?>
    <div class="workspace-shell">
      <aside class="sidebar">
        <div class="sidebar-card">
          <div class="sidebar-user">
            <span class="sidebar-role"><?= e($user['role']) ?></span>
            <strong class="sidebar-name"><?= e($user['name']) ?></strong>
            <span class="sidebar-email"><?= e($user['email']) ?></span>
          </div>

          <nav class="sidebar-nav" aria-label="Workspace navigation">
            <?php if ($user['role'] === 'Admin'): ?>
              <a href="/?page=admin_dashboard"<?= $page === 'admin_dashboard' ? ' class="on"' : '' ?>>
                <svg class="nav-ico" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect width="7" height="9" x="3" y="3" rx="1"/><rect width="7" height="5" x="14" y="3" rx="1"/><rect width="7" height="9" x="14" y="12" rx="1"/><rect width="7" height="5" x="3" y="16" rx="1"/></svg>
                <span>Admin Dashboard</span>
              </a>
              <a href="/?page=assign"<?= $page === 'assign' ? ' class="on"' : '' ?>>
                <svg class="nav-ico" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 18V6a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2v11a1 1 0 0 0 1 1h2"/><path d="M15 18H9"/><path d="M19 18h2a1 1 0 0 0 1-1v-3.65a1 1 0 0 0-.22-.624l-3.48-4.35A1 1 0 0 0 17.52 8H14"/><circle cx="17" cy="18" r="2"/><circle cx="7" cy="18" r="2"/></svg>
                <span>Assign Parcels</span>
              </a>
              <a href="/?page=admin_parcels"<?= $page === 'admin_parcels' ? ' class="on"' : '' ?>>
                <svg class="nav-ico" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect width="8" height="4" x="8" y="2" rx="1" ry="1"/><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/><path d="M12 11h4"/><path d="M12 16h4"/><path d="M8 11h.01"/><path d="M8 16h.01"/></svg>
                <span>All Parcels</span>
              </a>
              <a href="/?page=users"<?= $page === 'users' ? ' class="on"' : '' ?>>
                <svg class="nav-ico" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                <span>Manage Riders</span>
              </a>
            <?php elseif ($user['role'] === 'Seller'): ?>
              <a href="/?page=seller_parcels"<?= in_array($page, ['seller_parcels', 'parcel_detail'], true) ? ' class="on"' : '' ?>>
                <svg class="nav-ico" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m7.5 4.27 9 5.15"/><path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"/><path d="m3.3 7 8.7 5 8.7-5"/><path d="M12 22V12"/></svg>
                <span>My Parcels</span>
              </a>
              <a href="/?page=register_parcel"<?= $page === 'register_parcel' ? ' class="on"' : '' ?>>
                <svg class="nav-ico" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M8 12h8"/><path d="M12 8v8"/></svg>
                <span>Register Parcel</span>
              </a>
            <?php elseif ($user['role'] === 'Rider'): ?>
              <a href="/?page=my_parcels"<?= in_array($page, ['my_parcels', 'update_parcel'], true) ? ' class="on"' : '' ?>>
                <svg class="nav-ico" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 18V6a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2v11a1 1 0 0 0 1 1h2"/><path d="M15 18H9"/><path d="M19 18h2a1 1 0 0 0 1-1v-3.65a1 1 0 0 0-.22-.624l-3.48-4.35A1 1 0 0 0 17.52 8H14"/><circle cx="17" cy="18" r="2"/><circle cx="7" cy="18" r="2"/></svg>
                <span>My Assigned Parcels</span>
              </a>
            <?php endif; ?>
            <a href="/?page=track">
              <svg class="nav-ico" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
              <span>Public Tracking</span>
            </a>
            <a href="/?page=dashboard"<?= $page === 'dashboard' ? ' class="on"' : '' ?>>
              <svg class="nav-ico" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
              <span>Account Overview</span>
            </a>
            <a href="/?page=password"<?= $page === 'password' ? ' class="on"' : '' ?>>
              <svg class="nav-ico" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="7.5" cy="15.5" r="5.5"/><path d="m21 2-9.6 9.6"/><path d="m15.5 7.5 3 3L22 7l-3-3"/></svg>
              <span>Change Password</span>
            </a>
          </nav>

          <form method="post" action="/?page=logout" class="sidebar-logout">
            <?= csrf() ?>
            <button type="submit" class="outline small">
              <svg class="nav-ico" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" x2="9" y1="12" y2="12"/></svg>
              <span>Sign out</span>
            </button>
          </form>
        </div>
      </aside>

      <main class="workspace-main">
        <div class="workspace-topbar">
          <div class="breadcrumb">
            <span><?= e($user['role']) ?> Workspace</span>
            <span aria-hidden="true">/</span>
            <strong><?= e($breadcrumbLabel) ?></strong>
          </div>
          <?php if ($primaryAction): ?>
            <a class="button small" href="<?= e($primaryAction['url']) ?>"><?= e($primaryAction['label']) ?></a>
          <?php endif; ?>
        </div>

        <?php if ($notice): ?>
          <div class="notice" role="status"><?= e($notice) ?></div>
        <?php endif; ?>
        <?php foreach ($errors as $err): ?>
          <div class="error" role="alert"><?= e($err) ?></div>
        <?php endforeach; ?>

        <section class="panel<?= $page === 'admin_dashboard' ? ' panel-dashboard' : '' ?>">
          <?php if ($page === 'dashboard'): ?>
            <p class="eyebrow">ACCOUNT OVERVIEW</p>
            <h2>Hello, <?= e($user['name']) ?>.</h2>
            <p class="muted">You are signed in as <strong><?= e($user['role']) ?></strong>.</p>
            <div class="account">
              <div>
                <span>Email address</span>
                <strong><?= e($user['email']) ?></strong>
              </div>
              <div>
                <span>Role</span>
                <strong><?= e($user['role']) ?></strong>
              </div>
              <div>
                <span>Account status</span>
                <strong class="status-active">Active</strong>
              </div>
            </div>
            <div class="overview-actions">
              <?php if ($user['role'] === 'Admin'): ?>
                <a class="button small" href="/?page=admin_dashboard">Open Admin Dashboard</a>
                <a class="button outline small" href="/?page=users">Manage Rider Accounts</a>
              <?php elseif ($user['role'] === 'Seller'): ?>
                <a class="button small" href="/?page=register_parcel">Register a Parcel</a>
                <a class="button outline small" href="/?page=seller_parcels">View My Parcels</a>
              <?php elseif ($user['role'] === 'Rider'): ?>
                <a class="button small" href="/?page=my_parcels">Open Assigned Parcels</a>
              <?php endif; ?>
              <a class="button outline small" href="/?page=password">Change Password</a>
            </div>
          <?php elseif ($page === 'password'): ?>
            <p class="eyebrow">ACCOUNT SECURITY</p>
            <h2>Change your password</h2>
            <form method="post" class="narrow-form">
              <?= csrf() ?>
              <label>
                Current password
                <input type="password" name="current" autocomplete="current-password" required>
              </label>
              <label>
                New password
                <input type="password" name="password" minlength="10" maxlength="72" autocomplete="new-password" required>
              </label>
              <small>Use at least 10 characters and a password unique to this system.</small>
              <label>
                Confirm new password
                <input type="password" name="confirm" autocomplete="new-password" required>
              </label>
              <button class="small">Update password</button>
            </form>
          <?php elseif ($page === 'users'): ?>
            <p class="eyebrow">ADMINISTRATOR</p>
            <h2>Manage rider accounts</h2>
            <p class="muted">Create individual accounts and disable access when a rider leaves.</p>
            <form method="post">
              <?= csrf() ?>
              <input type="hidden" name="action" value="create_rider">
              <div class="grid">
                <label>
                  Full name
                  <input name="name" maxlength="100" required>
                </label>
                <label>
                  Email address
                  <input type="email" name="email" maxlength="190" required>
                </label>
              </div>
              <div class="grid">
                <label>
                  Initial password
                  <input type="password" name="password" minlength="10" maxlength="72" autocomplete="new-password" required>
                </label>
                <label>
                  Confirm password
                  <input type="password" name="confirm" autocomplete="new-password" required>
                </label>
              </div>
              <button class="small">Create rider account</button>
            </form>
            <h3>Riders</h3>
            <div class="table-wrap">
              <table>
                <thead>
                  <tr>
                    <th>Name</th>
                    <th>Email</th>
                    <th>Access</th>
                    <th>Action</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach (query("SELECT id,name,email,active FROM users WHERE role = 'Rider' ORDER BY id DESC")->fetchAll() as $r): ?>
                    <tr>
                      <td><?= e($r['name']) ?></td>
                      <td><?= e($r['email']) ?></td>
                      <td><?= $r['active'] ? 'Active' : 'Disabled' ?></td>
                      <td>
                        <form method="post">
                          <?= csrf() ?>
                          <input type="hidden" name="action" value="toggle_rider">
                          <input type="hidden" name="id" value="<?= e($r['id']) ?>">
                          <button class="small outline"><?= $r['active'] ? 'Disable' : 'Enable' ?></button>
                        </form>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php elseif (m2_handles($page)): ?>
            <?php m2_render($page, $user); ?>
          <?php elseif (m3_handles($page)): ?>
            <?php m3_render($page, $user); ?>
          <?php endif; ?>
        </section>
      </main>
    </div>
  <?php else: ?>
    <main<?= (m3_handles($page) || m2_handles($page)) ? ' class="wide"' : '' ?>>
      <aside>
        <p class="eyebrow">RAPIDEXPRESS / PARCELTRACK LITE</p>
        <h1>Every delivery starts with trusted access.</h1>
        <p class="intro">One account. Role-scoped permissions. A clear path from parcel registration to verified delivery.</p>
        <ol class="route">
          <li><span>01</span> Register parcel and issue tracking ID</li>
          <li><span>02</span> Assign active rider from dispatch</li>
          <li><span>03</span> Deliver with verified photo proof</li>
        </ol>
        <div class="owner">
          <strong>Login and User Management</strong><br>
          Module 1 · ALMAQDI · 302668
        </div>
      </aside>

      <section class="panel">
        <?php if ($notice): ?>
          <div class="notice" role="status"><?= e($notice) ?></div>
        <?php endif; ?>
        <?php foreach ($errors as $err): ?>
          <div class="error" role="alert"><?= e($err) ?></div>
        <?php endforeach; ?>

        <?php if ($page === 'login'): ?>
          <p class="eyebrow">WELCOME BACK</p>
          <h2>Sign in to your account</h2>
          <p class="muted">For sellers, riders and administrators.</p>
          <form method="post">
            <?= csrf() ?>
            <label>
              Email address
              <input type="email" name="email" autocomplete="username" maxlength="190" required value="<?= e(text('email')) ?>">
            </label>
            <label>
              Password
              <input type="password" name="password" autocomplete="current-password" required>
            </label>
            <button>Sign in <span aria-hidden="true">→</span></button>
          </form>
          <p class="foot">New seller? <a href="/?page=setup">Set up your account</a></p>
          <p class="foot">Have a tracking number? <a href="/?page=track">Track a parcel</a></p>

        <?php elseif ($page === 'register'): ?>
          <p class="eyebrow">START SHIPPING</p>
          <h2>Create a seller account</h2>
          <p class="muted">Rider accounts are created by an administrator.</p>
          <form method="post">
            <?= csrf() ?>
            <label>
              Full name
              <input name="name" autocomplete="name" maxlength="100" required value="<?= e(text('name')) ?>">
            </label>
            <label>
              Email address
              <input type="email" name="email" autocomplete="email" maxlength="190" required value="<?= e(text('email')) ?>">
            </label>
            <label>
              Password
              <input type="password" name="password" minlength="10" maxlength="72" autocomplete="new-password" required>
            </label>
            <small>Use at least 10 characters and a password unique to ParcelTrack Lite.</small>
            <label>
              Confirm password
              <input type="password" name="confirm" autocomplete="new-password" required>
            </label>
            <button>Create seller account <span aria-hidden="true">→</span></button>
          </form>
          <p class="foot"><a href="/?page=setup">Back to account setup</a> · <a href="/?page=login">Sign in</a></p>

        <?php elseif (m2_handles($page)): ?>
          <?php m2_render($page, $user); ?>
        <?php else: ?>
          <h2>Sign out</h2>
          <form method="post">
            <?= csrf() ?>
            <button>Confirm sign out</button>
          </form>
        <?php endif; ?>
      </section>
    </main>
  <?php endif; ?>

  <footer>ParcelTrack Lite · Secure parcel tracking for RapidExpress</footer>
  <script src="/qr-app.js" defer></script>
</body>
</html>
