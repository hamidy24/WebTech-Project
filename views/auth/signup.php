<?php
declare(strict_types=1);

use App\Core\View;
?>
  <main id="main" class="container">
    <section class="auth-section">
      <aside class="auth-aside">
        <p class="eyebrow">Join BRUTBOX &amp; CO.</p>
        <h1>Faster checkout &amp; <em>saved boxes.</em></h1>
        <p>Create a customer profile to store multiple Bangladesh delivery addresses, track orders from one screen, and keep your wishlist synced.</p>
        <div class="auth-deco">WELCOME10 &middot; 10% OFF ৳1,000+</div>
      </aside>

      <div class="auth-card">
        <p class="eyebrow dark">New Member</p>
        <h2>Create account</h2>
        <p class="muted">Use at least 8 characters with a number, uppercase letter, or symbol.</p>

        <?= View::partial('flash-message', get_defined_vars()) ?>
        <div id="signup-error" class="alert alert-danger" role="alert" hidden></div>

        <form id="customer-signup-form" class="form-stack" method="post" action="<?= $e($url('signup')) ?>" novalidate>
          <input type="hidden" name="csrf_token" value="<?= $e((string) ($csrfToken ?? '')) ?>" />
          <div class="field">
            <label for="reg-name">Full name</label>
            <input id="reg-name" name="name" type="text" autocomplete="name" placeholder="e.g. Tanvir Chowdhury" required />
          </div>
          <div class="field">
            <label for="reg-email">Email address</label>
            <input id="reg-email" name="email" type="email" autocomplete="email" placeholder="tanvir@example.com" required />
          </div>
          <div class="field">
            <label for="reg-pass">Password</label>
            <input id="reg-pass" name="password" type="password" autocomplete="new-password" placeholder="Minimum 8 characters" required />
            <small id="pw-strength" class="pw-strength" aria-live="polite"></small>
          </div>
          <div class="field">
            <label for="reg-confirm">Confirm password</label>
            <input id="reg-confirm" name="confirmPassword" type="password" autocomplete="new-password" placeholder="Repeat your password" required />
          </div>
          <button type="submit" class="btn btn-primary btn-wide">Create account</button>
        </form>

        <p class="auth-bottom">Already registered? <a href="<?= $e($url('login')) ?>">Sign in here</a></p>
      </div>
    </section>
  </main>
