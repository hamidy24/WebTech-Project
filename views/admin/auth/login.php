<?php
declare(strict_types=1);
?>
  <main class="login-wrap">
    <section class="login-card" aria-labelledby="admin-login-title">
      <div style="display:flex;justify-content:space-between;align-items:center;gap:0.75rem;margin-bottom:0.5rem;">
        <p id="admin-gate-eyebrow" class="eyebrow">Control centre</p>
        <div class="admin-side-theme" style="padding:0;"></div>
      </div>
      <h1 id="admin-login-title">BRUTBOX &amp; CO. Admin</h1>
      <p id="admin-login-subtitle" class="muted">Sign in to manage products, orders, and the live database (up to 3 concurrent admin sessions).</p>

      <div id="login-alert" class="alert" role="alert" hidden></div>

      <!-- Standard Sign In Form -->
      <form id="admin-login-form" novalidate>
        <label>
          Admin ID
          <input id="admin-id" class="input" type="text" autocomplete="username" placeholder="Enter admin ID" required />
        </label>
        <label>
          Password
          <input id="admin-password" class="input" type="password" autocomplete="current-password" placeholder="Enter password" required />
        </label>
        <button type="submit" class="btn btn-primary btn-block">Sign in to control center</button>
      </form>

      <!-- First-Run Admin Claim Form -->
      <form id="admin-setup-form" novalidate hidden>
        <label>
          Choose Admin ID
          <input id="setup-admin-id" class="input" type="text" autocomplete="username" value="admin1" required />
        </label>
        <label>
          Create Admin Password (8+ chars, number/uppercase/symbol)
          <input id="setup-admin-pass" class="input" type="password" autocomplete="new-password" placeholder="Create strong password" required />
        </label>
        <label>
          Confirm Admin Password
          <input id="setup-admin-confirm" class="input" type="password" autocomplete="new-password" placeholder="Repeat password" required />
        </label>
        <button type="submit" class="btn btn-primary btn-block">Claim admin account &amp; sign in</button>
      </form>

      <p id="seat-count" class="seat-line">Checking active sessions...</p>
      <p class="fine-print" style="text-align:center;">Sessions expire automatically after 30 minutes of inactivity.</p>
      <div style="text-align:center;margin-top:0.9rem;">
        <a href="<?= $e($url('')) ?>" class="link-btn">&larr; Back to storefront</a>
      </div>
    </section>
  </main>
