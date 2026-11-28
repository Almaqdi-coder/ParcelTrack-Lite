<?php
declare(strict_types=1);

$isSetup = $page === 'setup';
$accountUrl = $user ? '/?page=dashboard' : '/?page=login';
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= $isSetup ? 'Account setup' : 'Parcel tracking for delivery teams' ?> | ParcelTrack Lite</title>
  <link rel="stylesheet" href="/landing.css">
</head>
<body>
  <a class="skip-link" href="#content">Skip to content</a>
  <header class="site-header">
    <div class="frame header-inner">
      <a class="wordmark" href="/"><span class="brand-symbol" aria-hidden="true"><span></span></span>ParcelTrack<span class="brand-lite">Lite</span></a>
      <nav class="site-nav" aria-label="Main navigation">
        <a href="<?= $isSetup ? '/#tracking' : '#tracking' ?>">Track a parcel</a>
        <a href="<?= $isSetup ? '/#workflow' : '#workflow' ?>">How it works</a>
      </nav>
      <nav class="header-actions" aria-label="Account">
        <a href="<?= e($accountUrl) ?>"><?= $user ? 'Dashboard' : 'Log in' ?></a>
        <?php if (!$user): ?>
          <a class="button button-accent header-cta" href="/?page=setup" <?= $isSetup ? 'aria-current="page"' : '' ?>>Sign up <span aria-hidden="true">→</span></a>
        <?php endif; ?>
      </nav>
    </div>
  </header>

  <?php if ($isSetup): ?>
    <main id="content" class="frame setup">
      <a class="back-link" href="/"><span aria-hidden="true">←</span> Back to home</a>
      <div class="setup-intro">
        <p class="overline">Account setup</p>
        <h1>Start with the right account.</h1>
        <p class="lede">Choose how you’ll use ParcelTrack Lite.</p>
      </div>
      <div class="setup-options">
        <section class="setup-option setup-primary" aria-labelledby="seller-title">
          <span class="role-label">For sellers</span>
          <h2 id="seller-title">Set up a seller account</h2>
          <p>Use your name and email to create an account, then sign in to register your first parcel.</p>
          <a class="button button-accent" href="/?page=register">Create seller account <span aria-hidden="true">→</span></a>
        </section>
        <section class="setup-option" aria-labelledby="team-title">
          <span class="role-label">For riders and admins</span>
          <h2 id="team-title">Join your delivery team</h2>
          <p>Sign in with the account your administrator gave you. Ask them for an account if you’re new to the team.</p>
          <a class="button button-outline" href="/?page=login">Log in <span aria-hidden="true">→</span></a>
        </section>
      </div>
      <p class="setup-track">Have a tracking number? <a href="/#tracking">Track a parcel</a>.</p>
    </main>
  <?php else: ?>
    <main id="content">
      <section class="hero" aria-labelledby="hero-title">
        <div class="frame">
          <div class="hero-heading">
            <h1 id="hero-title">Track your <em>parcel.</em></h1>
            <p class="lede">Enter your tracking number to see the latest delivery updates.</p>
          </div>
          <div class="hero-stage">
            <div id="tracking" class="tracking-panel">
              <form action="/" method="get" class="tracking-form">
                <input type="hidden" name="page" value="track">
                <label for="tracking-number">Tracking number</label>
                <input id="tracking-number" type="text" name="no" placeholder="PT-XXXX-XXXX-XXXX-XXXX"
                       aria-describedby="tracking-help" maxlength="40" autocomplete="off" spellcheck="false" required>
                <button class="button button-accent" type="submit">Track parcel <span aria-hidden="true">→</span></button>
                <p id="tracking-help">Use the number your seller shared. No account needed.</p>
              </form>
            </div>
            <figure class="hero-art hero-parcels">
              <img src="/images/parcel-boxes.webp" alt="Stacked cardboard parcels sealed with orange tape" width="1122" height="1402" fetchpriority="high">
            </figure>
            <figure class="hero-art hero-van">
              <img src="/images/parcel-van.webp" alt="Orange parcel delivery van" width="1122" height="1402">
            </figure>
          </div>
        </div>
      </section>

      <section id="workflow" class="frame workflow" aria-labelledby="workflow-title">
        <h2 id="workflow-title">How it works</h2>
        <ol class="workflow-steps">
          <li><span class="role-label">Seller</span><h3>Register a parcel</h3><p>Enter the delivery details and share the tracking number with your customer.</p></li>
          <li><span class="role-label">Admin</span><h3>Assign a rider</h3><p>Pick an available rider and follow the parcel from the delivery dashboard.</p></li>
          <li><span class="role-label">Rider</span><h3>Confirm delivery</h3><p>Update the parcel’s progress and upload a photo when you record the outcome.</p></li>
        </ol>
      </section>
    </main>
  <?php endif; ?>

  <footer class="site-footer">
    <div class="frame footer-inner">
      <a class="wordmark" href="/"><span class="brand-symbol" aria-hidden="true"><span></span></span>ParcelTrack<span class="brand-lite">Lite</span></a>
      <a href="<?= e($accountUrl) ?>"><?= $user ? 'Open dashboard' : 'Log in' ?> <span aria-hidden="true">→</span></a>
    </div>
  </footer>
</body>
</html>
