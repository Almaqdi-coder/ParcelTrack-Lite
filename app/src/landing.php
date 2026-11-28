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
      <a class="wordmark" href="/">
        <span class="brand-symbol" aria-hidden="true"><span></span></span>
        <span>ParcelTrack Lite</span>
      </a>

      <nav class="site-nav" aria-label="Main navigation">
        <a href="<?= $isSetup ? '/#tracking' : '#tracking' ?>">Track Parcel</a>
        <a href="<?= $isSetup ? '/#workflow' : '#workflow' ?>">How It Works</a>
        <a href="<?= e($accountUrl) ?>"><?= $user ? 'Workspace' : 'Sign In' ?></a>
        <?php if (!$user): ?>
          <a href="/?page=register">Seller Setup</a>
        <?php else: ?>
          <a href="/?page=dashboard">Account</a>
        <?php endif; ?>
      </nav>

      <div class="header-actions">
        <?php if ($user): ?>
          <a class="button button-outline header-cta" href="/?page=dashboard">Open Dashboard</a>
        <?php else: ?>
          <a class="button button-accent header-cta" href="/?page=setup" <?= $isSetup ? 'aria-current="page"' : '' ?>>Get Started</a>
        <?php endif; ?>
      </div>
    </div>
  </header>

  <?php if ($isSetup): ?>
    <main id="content" class="frame setup">
      <a class="back-link" href="/"><span aria-hidden="true">←</span> Back to home</a>

      <div class="setup-intro">
        <p class="overline">Account Setup</p>
        <h1>Start with the right account.</h1>
        <p class="lede">Choose how you will use ParcelTrack Lite across the RapidExpress network.</p>
      </div>

      <div class="setup-options">
        <section class="setup-option setup-primary" aria-labelledby="seller-title">
          <span class="role-label">For sellers</span>
          <h2 id="seller-title">Set up a seller account</h2>
          <p>Register with your name and email, then sign in to create parcels and share generated tracking numbers with your customers.</p>
          <a class="button button-accent" href="/?page=register">Create seller account <span aria-hidden="true">→</span></a>
        </section>

        <section class="setup-option" aria-labelledby="team-title">
          <span class="role-label">For riders and admins</span>
          <h2 id="team-title">Join your delivery team</h2>
          <p>Sign in with the credentials your administrator issued. Ask dispatch for an account if you are new to the team.</p>
          <a class="button button-outline" href="/?page=login">Sign in to team portal <span aria-hidden="true">→</span></a>
        </section>
      </div>

      <p class="setup-track">Have a tracking number? <a href="/#tracking">Track a parcel without signing in</a>.</p>
    </main>
  <?php else: ?>
    <main id="content">
      <section class="hero" aria-labelledby="hero-title">
        <div class="frame">
          <div class="hero-grid">
            <div class="hero-copy">
              <p class="overline">RapidExpress Dispatch Network</p>
              <h1 id="hero-title">Track every parcel from hub to doorstep.</h1>
              <p class="lede">Instant public parcel tracking, structured seller registration, rider dispatch assignment, and photo-verified delivery outcomes in one lightweight portal.</p>

              <div id="tracking" class="tracking-panel">
                <form action="/" method="get" class="tracking-form">
                  <input type="hidden" name="page" value="track">
                  <label for="tracking-number">Tracking number</label>
                  <div class="tracking-row">
                    <input
                      id="tracking-number"
                      type="text"
                      name="no"
                      placeholder="PT-XXXX-XXXX-XXXX-XXXX"
                      aria-describedby="tracking-help"
                      maxlength="40"
                      autocomplete="off"
                      spellcheck="false"
                      required
                    >
                    <button class="button button-accent" type="submit">Track Parcel <span aria-hidden="true">→</span></button>
                  </div>
                  <p id="tracking-help" class="tracking-help">Use the tracking number your seller shared. No login needed.</p>
                </form>
              </div>
            </div>

            <figure class="hero-art hero-hub">
              <img src="/images/hero-logistics-hub.jpg" alt="Stacked kraft cardboard shipping parcels sealed with vermilion packing tape on a modern concrete dispatch counter" width="1280" height="720" fetchpriority="high">
            </figure>
          </div>

          <div class="metrics-strip" aria-label="Operational standards">
            <div>
              <p class="metric-value">98.4%</p>
              <p class="metric-label">On-time regional delivery rate across Kedah &amp; Penang</p>
            </div>
            <div>
              <p class="metric-value">&lt; 90s</p>
              <p class="metric-label">Average seller parcel registration to tracking ID issue</p>
            </div>
            <div>
              <p class="metric-value">100%</p>
              <p class="metric-label">Photo-verified delivery and failure outcome records</p>
            </div>
            <div>
              <p class="metric-value">0 PII</p>
              <p class="metric-label">Recipient names and addresses hidden on public tracking</p>
            </div>
          </div>
        </div>
      </section>

      <section id="workflow" class="frame workflow" aria-labelledby="workflow-title">
        <div class="workflow-header">
          <h2 id="workflow-title">Three roles, one traceable chain of custody.</h2>
          <p class="lede">Every parcel moves strictly through verified handoffs—from seller intake to administrator dispatch and rider confirmation.</p>
        </div>

        <ol class="workflow-steps">
          <li>
            <div class="step-top">
              <div class="step-meta">
                <span class="step-index">01</span>
                <span class="role-label">Seller Portal</span>
              </div>
              <h3>Register parcels &amp; issue tracking IDs</h3>
              <p>Enter recipient contact details, delivery address, and weight. A unique <span class="mono-inline">PT-XXXX</span> tracking number is generated immediately.</p>
            </div>
            <div class="step-foot">
              <a class="step-link" href="<?= e($user && $user['role'] === 'Seller' ? '/?page=seller_parcels' : '/?page=login') ?>">Open Seller workspace <span aria-hidden="true">→</span></a>
            </div>
          </li>
          <li>
            <div class="step-top">
              <div class="step-meta">
                <span class="step-index">02</span>
                <span class="role-label">Admin Dispatch</span>
              </div>
              <h3>Assign riders &amp; monitor fleet progress</h3>
              <p>Review newly registered parcels, assign or reassign active couriers, manage rider accounts, and inspect live delivery logs.</p>
            </div>
            <div class="step-foot">
              <a class="step-link" href="<?= e($user && $user['role'] === 'Admin' ? '/?page=admin_dashboard' : '/?page=login') ?>">Open Admin dashboard <span aria-hidden="true">→</span></a>
            </div>
          </li>
          <li>
            <div class="step-top">
              <div class="step-meta">
                <span class="step-index">03</span>
                <span class="role-label">Rider Execution</span>
              </div>
              <h3>Update status with photo proof</h3>
              <p>Couriers see only their assigned queue and enforce sequential updates with mandatory JPG/PNG proof photos for final outcomes.</p>
            </div>
            <div class="step-foot">
              <a class="step-link" href="<?= e($user && $user['role'] === 'Rider' ? '/?page=my_parcels' : '/?page=login') ?>">Open Rider queue <span aria-hidden="true">→</span></a>
            </div>
          </li>
        </ol>
      </section>

      <section class="showcase-band" aria-label="Fleet and delivery verification">
        <div class="frame showcase-grid">
          <article class="showcase-card showcase-wide">
            <figure class="showcase-media showcase-media-wide">
              <img src="/images/delivery-van-dispatch.jpg" alt="Compact electric delivery van parked beside a modern concrete loading dock" width="1200" height="750">
            </figure>
            <div class="showcase-body">
              <p class="showcase-kicker">Route Dispatch · Enforced Status Transitions</p>
              <h3>Zero skipped milestones or unverified handoffs.</h3>
              <p>ParcelTrack Lite prevents invalid state jumps—riders advance parcels cleanly from Assigned to Out for Delivery, then record Delivered or Failed with attached photo evidence and notes.</p>
            </div>
          </article>

          <article class="showcase-card showcase-narrow">
            <figure class="showcase-media showcase-media-narrow">
              <img src="/images/parcel-handover-proof.jpg" alt="Courier handing a neatly labeled parcel box to a recipient at a sunlit doorstep" width="1200" height="900">
            </figure>
            <div class="showcase-body">
              <p class="showcase-kicker">Privacy-First Public Tracking</p>
              <h3>Shareable tracking without exposing recipient data.</h3>
              <p>Public tracking pages display milestone timestamps only—recipient names, phone numbers, and street addresses stay protected inside authenticated seller and dispatch portals.</p>
              <div class="showcase-cta">
                <a class="button button-dark" href="/?page=setup">Set Up Your Account <span aria-hidden="true">→</span></a>
              </div>
            </div>
          </article>
        </div>
      </section>
    </main>
  <?php endif; ?>

  <footer class="site-footer">
    <div class="frame footer-inner">
      <div class="footer-brand">
        <a class="wordmark" href="/">
          <span>ParcelTrack Lite</span>
        </a>
        <span aria-hidden="true">·</span>
        <span>RapidExpress Parcel &amp; Delivery Operations</span>
      </div>
      <div class="footer-links">
        <a href="/?page=track">Track Parcel</a>
        <a href="/?page=login">Portal Sign In</a>
        <a href="/?page=register">Seller Registration</a>
      </div>
    </div>
  </footer>
</body>
</html>
