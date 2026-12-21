<?php
declare(strict_types=1);
?>
  <main class="sb-login-main">
    <section class="sb-login-card" aria-labelledby="sb-login-title">
      <div class="sb-login-head">
        <div>
          <p class="sb-eyebrow">BRUTBOX &amp; CO. &middot; STOREBOY</p>
          <h1 id="sb-login-title">Warehouse Stock Sign In</h1>
        </div>
        <div class="admin-side-theme" style="padding:0;"></div>
      </div>
      <p id="sb-login-desc" class="sb-login-desc">Sign in with your assigned Storeboy ID and password to inspect live product stock.</p>

      <div id="sb-login-alert" class="sb-alert" role="alert" hidden></div>

      <form id="sb-login-form" novalidate>
        <div class="sb-field">
          <label for="sb-id">Storeboy ID</label>
          <input id="sb-id" name="storeboyId" class="sb-input sb-input-id" type="text"
                 autocomplete="username" autocapitalize="none" spellcheck="false"
                 maxlength="32" placeholder="storeboy1" required />
        </div>

        <div class="sb-field">
          <label for="sb-pin">Password</label>
          <div class="sb-pin-wrap">
            <input id="sb-pin" name="password" class="sb-input sb-pin-input" type="password"
                   minlength="6" maxlength="64"
                   autocomplete="current-password" placeholder="Enter password" required />
            <button id="sb-pin-toggle" type="button" class="sb-btn sb-btn-ghost sb-btn-sm"
                    aria-pressed="false" aria-controls="sb-pin">Show</button>
          </div>
        </div>

        <button id="sb-login-submit" type="submit" class="sb-btn sb-btn-primary sb-btn-block">
          Sign In to Storeboy
        </button>
      </form>

      <form id="sb-setup-form" novalidate hidden>
        <div class="sb-field">
          <label for="sb-setup-id">Storeboy ID</label>
          <input id="sb-setup-id" name="storeboyId" class="sb-input sb-input-id" type="text"
                 autocomplete="username" autocapitalize="none" spellcheck="false"
                 maxlength="32" value="storeboy1" required />
        </div>

        <div class="sb-field">
          <label for="sb-setup-name">Staff Name</label>
          <input id="sb-setup-name" name="fullName" class="sb-input" type="text"
                 maxlength="120" value="Warehouse Storeboy" placeholder="Warehouse Storeboy" required />
        </div>

        <div class="sb-field">
          <label for="sb-setup-pass">Create Password (min 6 characters)</label>
          <div class="sb-pin-wrap">
            <input id="sb-setup-pass" name="password" class="sb-input sb-pin-input" type="password"
                   minlength="6" maxlength="64" autocomplete="new-password"
                   placeholder="Enter password" required />
            <button id="sb-setup-toggle" type="button" class="sb-btn sb-btn-ghost sb-btn-sm"
                    aria-pressed="false" aria-controls="sb-setup-pass">Show</button>
          </div>
        </div>

        <div class="sb-field">
          <label for="sb-setup-confirm">Confirm Password</label>
          <input id="sb-setup-confirm" name="confirmPassword" class="sb-input sb-pin-input" type="password"
                 minlength="6" maxlength="64" autocomplete="new-password"
                 placeholder="Repeat password" required />
        </div>

        <button id="sb-setup-submit" type="submit" class="sb-btn sb-btn-primary sb-btn-block">
          Set Password &amp; Sign In
        </button>
      </form>

      <div class="sb-login-foot">
        <p style="margin:0 0 0.5rem;">Accounts are issued and managed exclusively by BRUTBOX Administrators.</p>
        <a href="<?= $e($url('')) ?>">&larr; Return to storefront</a>
      </div>
    </section>
  </main>
