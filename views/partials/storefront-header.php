<?php
declare(strict_types=1);

$nav = (string) ($activeNav ?? '');
$cur = static fn(string $key): string => $nav === $key ? ' aria-current="page"' : '';
?>
  <a class="skip-link" href="#main">Skip to content</a>
  <div class="topbar"><?= $nav === 'inventory'
    ? 'BRUTBOX &amp; CO. &middot; LIVE WAREHOUSE STOCK LEDGER'
    : 'BRUTBOX &amp; CO. &middot; FREE DELIVERY OVER ৳3,000 ACROSS BANGLADESH' ?></div>
  <header class="site-header">
    <div class="container header-inner">
      <div class="header-left">
        <details class="mobile-nav">
          <summary aria-label="Open navigation menu">&#9776; <span>Menu</span></summary>
          <nav aria-label="Mobile navigation" class="mobile-panel">
            <a href="<?= $e($url('')) ?>"<?= $cur('home') ?>>Home</a>
            <a href="<?= $e($url('products')) ?>"<?= $cur('products') ?>>Shop all</a>
            <a href="<?= $e($url('cart')) ?>"<?= $cur('cart') ?>>Shopping bag</a>
            <a href="<?= $e($url('track')) ?>"<?= $cur('track') ?>>Track order</a>
            <a href="<?= $e($url('login')) ?>"<?= $cur('account') ?>>Account</a>
            <a href="<?= $e($url('shipping')) ?>"<?= $cur('shipping') ?>>Shipping &amp; delivery</a>
            <a href="<?= $e($url('returns')) ?>"<?= $cur('returns') ?>>Returns &amp; refunds</a>
            <a href="<?= $e($url('contact')) ?>"<?= $cur('contact') ?>>Contact &amp; FAQ</a>
            <a href="<?= $e($url('admin/inventory')) ?>"<?= $cur('inventory') ?>>Live inventory</a>
            <a href="<?= $e($url('admin/login')) ?>">Admin portal</a>
            <a href="<?= $e($url('storeboy/login')) ?>">STOREBOY</a>
          </nav>
        </details>
        <a aria-label="BRUTBOX and CO. home" class="brand" href="<?= $e($url('')) ?>">
          <img class="brand-logo" src="<?= $e($asset('images/brand/logo.png')) ?>" alt="BRUTBOX &amp; CO. logo" width="40" height="40" />
          <span class="brand-text">BRUTBOX <span>&amp; CO.</span></span>
        </a>
      </div>
      <nav aria-label="Main navigation" class="desktop-nav">
        <a href="<?= $e($url('')) ?>"<?= $cur('home') ?>>Home</a>
        <a href="<?= $e($url('products')) ?>"<?= $cur('products') ?>>Shop</a>
        <a href="<?= $e($url('cart')) ?>"<?= $cur('cart') ?>>Cart</a>
        <a href="<?= $e($url('track')) ?>"<?= $cur('track') ?>>Track order</a>
        <a href="<?= $e($url('contact')) ?>"<?= $cur('contact') ?>>Contact</a>
      </nav>
      <div class="header-actions">
        <a class="header-login" href="<?= $e($url('login')) ?>"<?= $cur('account') ?>>Account</a>
        <a aria-label="View bag" class="cart-pill" href="<?= $e($url('cart')) ?>">Bag <span>0</span></a>
        <details class="admin-menu">
          <summary aria-label="Admin tools" title="Admin tools">
            <span class="admin-led" aria-hidden="true"></span>
            <span class="admin-label">ADMIN</span>
            <svg class="admin-caret" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 12 15 18 9"/></svg>
          </summary>
          <div class="admin-menu-panel" role="menu">
            <p class="admin-menu-title">Store Administration &middot; ID &amp; Password Required</p>
            <a href="<?= $e($url('admin/login')) ?>" data-admin-action="login" role="menuitem">Admin sign in</a>
            <a href="<?= $e($url('admin#dashboard')) ?>" data-admin-action="control" role="menuitem">Control center</a>
            <a href="<?= $e($url('admin/inventory')) ?>" data-admin-action="inventory"<?= $cur('inventory') ?> role="menuitem">Live inventory</a>
            <p class="admin-menu-title admin-menu-sep">Warehouse Stock Check &middot; Storeboy</p>
            <a href="<?= $e($url('storeboy/login')) ?>" data-admin-action="storeboy" class="admin-menu-storeboy" role="menuitem">STOREBOY</a>
          </div>
        </details>
      </div>
    </div>
  </header>
