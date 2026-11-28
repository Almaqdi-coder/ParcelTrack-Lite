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
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>ParcelTrack Lite | <?= e(ucfirst($page)) ?></title>
  <link rel="stylesheet" href="style.css">
</head>
<body>
  <header>
    <a class="brand" href="/">
      <span class="mark">P</span> ParcelTrack <b>Lite</b>
    </a>
    <span class="top-label">ACCOUNT PORTAL</span>
  </header>

  <main<?= (m3_handles($page) || m2_handles($page)) ? ' class="wide"' : '' ?>>
    <aside>
      <p class="eyebrow">RAPIDEXPRESS / PARCELTRACK LITE</p>
      <h1>Every delivery starts with trusted access.</h1>
      <p class="intro">One account. The right permissions. A clear path from parcel registration to delivery.</p>
      <div class="route">
        <span>01</span> Register <i></i><span>02</span> Assign <i></i><span>03</span> Deliver
      </div>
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
          <button>Sign in <span>→</span></button>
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
          <button>Create seller account <span>→</span></button>
        </form>
        <p class="foot"><a href="/?page=setup">Back to account setup</a> · <a href="/?page=login">Sign in</a></p>

      <?php elseif ($page === 'dashboard'): ?>
        <p class="eyebrow">ACCOUNT OVERVIEW</p>
        <h2>Hello, <?= e($user['name']) ?>.</h2>
        <p class="muted">You are signed in as <strong><?= e($user['role']) ?></strong>.</p>
        <div class="account">
          <span>Email address</span>
          <strong><?= e($user['email']) ?></strong>
          <span>Account status</span>
          <strong>Active</strong>
        </div>
        <nav>
          <?php if ($user['role'] === 'Admin'): ?>
            <a class="button" href="/?page=users">Manage rider accounts →</a>
          <?php endif; ?>
          <?php m3_nav_links($user); ?>
          <?php m2_nav_links($user); ?>
          <a class="secondary" href="/?page=password">Change password</a>
        </nav>
        <form method="post" action="/?page=logout">
          <?= csrf() ?>
          <button class="outline">Sign out</button>
        </form>

      <?php elseif ($page === 'password'): ?>
        <p class="eyebrow">ACCOUNT SECURITY</p>
        <h2>Change your password</h2>
        <form method="post">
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
          <button>Update password</button>
        </form>
        <p class="foot"><a href="/?page=dashboard">Back to account</a></p>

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
          <button>Create rider account</button>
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
        <p class="foot"><a href="/?page=dashboard">Back to account</a></p>

      <?php elseif (m2_handles($page)): ?>
        <?php m2_render($page, $user); ?>

      <?php elseif (m3_handles($page)): ?>
        <?php m3_render($page, $user); ?>

      <?php else: ?>
        <h2>Sign out</h2>
        <form method="post">
          <?= csrf() ?>
          <button>Confirm sign out</button>
        </form>
      <?php endif; ?>
    </section>
  </main>

  <footer>ParcelTrack Lite · Secure parcel tracking for RapidExpress</footer>
</body>

</html>