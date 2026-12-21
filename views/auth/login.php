<?php
declare(strict_types=1);

use App\Core\View;
?>
  <main id="main" class="container">
    <section class="auth-section">
      <aside class="auth-aside">
        <p class="eyebrow">BRUTBOX &amp; CO. Member Desk</p>
        <h1>Return to your <em>wardrobe ledger.</em></h1>
        <p>Sign in with your account to prefill Banani or nationwide delivery addresses, review receipts, and manage your wishlist.</p>
        <div class="auth-deco">Member sign in</div>
      </aside>

      <div class="auth-card">
        <p class="eyebrow dark">Customer Access</p>
        <h2>Sign in</h2>
        <p class="muted">Enter your registered email and password.</p>

        <?= View::partial('flash-message', get_defined_vars()) ?>
        <div id="login-error" class="alert alert-danger" role="alert" hidden></div>

        <form id="customer-login-form" class="form-stack" method="post" action="<?= $e($url('login')) ?>" novalidate>
          <input type="hidden" name="csrf_token" value="<?= $e((string) ($csrfToken ?? '')) ?>" />
          <div class="field">
            <label for="login-email">Email address</label>
            <input id="login-email" name="email" type="email" autocomplete="email" placeholder="you@example.com" required />
          </div>
          <div class="field">
            <label for="login-password">Password</label>
            <input id="login-password" name="password" type="password" autocomplete="current-password" placeholder="Enter your password" required />
          </div>
          <button type="submit" class="btn btn-primary btn-wide">Sign in to account</button>
        </form>

        <p class="auth-bottom">New to BRUTBOX &amp; CO.? <a href="<?= $e($url('signup')) ?>">Create an account</a></p>
      </div>
    </section>
  </main>
