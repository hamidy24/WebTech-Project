<?php
declare(strict_types=1);
?>
  <main id="main" class="container">
    <section class="page-hero">
      <p class="breadcrumb"><a href="<?= $e($url('')) ?>">Home</a> / <a href="<?= $e($url('products')) ?>">Shop</a> / Bag</p>
      <h1>Your Shopping Bag</h1>
      <p>Delivery is ৳120 across Bangladesh and free on orders of ৳3,000 or more. 5% VAT applies to the discounted subtotal.</p>
    </section>

    <div class="cart-layout">
      <section class="cart-items" aria-label="Items in your bag">
        <div class="cart-heading">
          <h2>Shopping bag</h2>
          <span class="num">0 items</span>
        </div>
      </section>

      <aside class="summary-card" aria-label="Order summary">
        <h2>Order summary</h2>
        <div id="summary-breakdown"></div>
        <div class="summary-row summary-total">
          <span>Total (BDT)</span>
          <strong id="summary-total-amount" class="num">৳0</strong>
        </div>
        <p class="fine-print"></p>
        <div class="cta-stack" style="display:grid;gap:0.65rem;margin-top:1rem;">
          <a href="<?= $e($url('checkout')) ?>" class="btn btn-primary btn-wide">Proceed to checkout</a>
          <a href="<?= $e($url('products')) ?>" class="btn btn-ghost btn-wide">Continue shopping</a>
        </div>
      </aside>
    </div>
  </main>
