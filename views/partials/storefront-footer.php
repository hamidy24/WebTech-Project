<?php
declare(strict_types=1);
?>
  <footer class="site-footer">
    <div class="container footer-grid">
      <div class="footer-brand">
        <a class="brand" href="<?= $e($url('')) ?>" style="color:#fff">
          <img class="brand-logo" src="<?= $e($asset('images/brand/logo.png')) ?>" alt="BRUTBOX &amp; CO. logo" width="44" height="44" />
          <span class="brand-text">BRUTBOX <span>&amp; CO.</span></span>
        </a>
        <p>Understated daily tailoring and wardrobe essentials for the modern gentleman, dispatched from Banani, Dhaka.</p>
        <div class="footer-socials" aria-label="Social links">
          <a href="https://instagram.com" target="_blank" rel="noopener noreferrer">Instagram</a>
          <a href="https://facebook.com" target="_blank" rel="noopener noreferrer">Facebook</a>
          <a href="https://linkedin.com" target="_blank" rel="noopener noreferrer">LinkedIn</a>
        </div>
      </div>
      <nav class="footer-col" aria-label="Shop categories">
        <h4>Shop</h4>
        <a href="<?= $e($url('products')) ?>">Shop all</a>
        <a href="<?= $e($url('products?cat=underwear')) ?>">Underwear</a>
        <a href="<?= $e($url('products?cat=bow-ties')) ?>">Bow Ties</a>
        <a href="<?= $e($url('products?cat=pocket-squares')) ?>">Pocket Squares</a>
        <a href="<?= $e($url('products?cat=socks')) ?>">Men's Socks</a>
        <a href="<?= $e($url('products?cat=wallets')) ?>">Wallets</a>
        <a href="<?= $e($url('products?cat=eyeglass-cases')) ?>">Eyeglass Cases</a>
      </nav>
      <nav class="footer-col" aria-label="Policies and support">
        <h4>Policies &amp; Care</h4>
        <a href="<?= $e($url('track')) ?>">Track Order</a>
        <a href="<?= $e($url('shipping')) ?>">Shipping &amp; Delivery</a>
        <a href="<?= $e($url('returns')) ?>">Returns &amp; Refunds</a>
        <a href="<?= $e($url('contact')) ?>">Contact &amp; FAQ</a>
        <a href="<?= $e($url('account')) ?>">My Account</a>
        <a href="<?= $e($url('admin/login')) ?>">Admin Panel</a>
      </nav>
      <div class="footer-col">
        <h4>Dhaka Atelier</h4>
        <p>House 14, Road 11, Banani, Dhaka 1213</p>
        <p class="num">+880 1711-000111</p>
        <p>care@brutbox.co</p>
        <p>Sat–Thu, 10:00 AM – 8:00 PM BST</p>
      </div>
    </div>
    <div class="container footer-bottom">
      <span>&copy; 2026 BRUTBOX &amp; CO. All rights reserved.</span>
      <span>Delivery ৳120 &middot; Free over ৳3,000 &middot; VAT included</span>
    </div>
  </footer>
