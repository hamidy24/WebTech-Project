<?php
declare(strict_types=1);
?>
    <aside id="admin-side" class="admin-side" aria-label="Admin navigation">
      <div class="side-brand">
        <img class="brand-logo" src="<?= $e($asset('images/brand/logo.png')) ?>" alt="BRUTBOX &amp; CO. logo" width="40" height="40" />
        <div>
          <strong>BRUTBOX &amp; CO.</strong>
          <small>Control Center</small>
        </div>
        <button id="side-close" class="side-close" type="button" aria-label="Close menu">&times;</button>
      </div>

      <nav class="admin-tabs" aria-label="Admin sections">
        <button type="button" data-view="dashboard" class="is-active"><span class="ico">1</span> Dashboard</button>
        <button type="button" data-view="upload"><span class="ico">2</span> Product studio</button>
        <button type="button" data-view="products"><span class="ico">3</span> Products &amp; stock</button>
        <button type="button" data-view="orders"><span class="ico">4</span> Orders &amp; delivery</button>
        <button type="button" data-view="reviews"><span class="ico">5</span> Reviews moderation</button>
        <button type="button" data-view="coupons"><span class="ico">6</span> Coupons</button>
        <button type="button" data-view="reports"><span class="ico">7</span> Reports &amp; CSV</button>
        <button type="button" data-view="activity"><span class="ico">8</span> Activity log</button>
        <button type="button" data-view="database"><span class="ico">9</span> Database explorer</button>
        <button type="button" data-view="qr-codes"><span class="ico">10</span> QR labels &amp; codes</button>
        <button type="button" data-view="storeboys"><span class="ico">11</span> Storeboy staff</button>
      </nav>

      <div class="side-foot">
        <div class="admin-side-theme"><span>Theme</span></div>
        <span id="seat-badge" class="seat-badge">Admins: &mdash;</span>
        <a class="side-link" href="<?= $e($url('admin/inventory')) ?>">Live inventory ledger</a>
        <a class="side-link" href="<?= $e($url('storeboy/login')) ?>">Storeboy portal</a>
        <a class="side-link" href="<?= $e($url('')) ?>">View storefront</a>
        <button id="logout-btn" class="side-link danger" type="button">Sign out</button>
      </div>
    </aside>
