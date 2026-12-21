<?php
declare(strict_types=1);
?>
  <main id="main" class="container">
    <section class="page-hero">
      <p class="breadcrumb"><a href="<?= $e($url('')) ?>">Home</a> / <a href="<?= $e($url('cart')) ?>">Bag</a> / Checkout</p>
      <h1>Delivery &amp; Payment</h1>
      <p><strong>DEMO MODE:</strong> Demo payment only, no real money is charged. Orders are saved to the store database and generate an instant 80 mm printable receipt.</p>
    </section>

    <div class="checkout-layout">
      <div class="checkout-main">
        <div id="checkout-auth-banner" class="checkout-auth-banner" role="status" hidden></div>
        <form id="checkout-form" class="panel-card delivery-card" novalidate>
          <p class="form-intro">Fields marked <em>*</em> are required for courier dispatch across Bangladesh.</p>

          <section class="form-block">
            <h2 class="block-title"><span class="block-no">01</span> Recipient &amp; Contact</h2>
            <div class="field-grid">
              <div class="field full">
                <label for="ship-name">Full name <em>*</em></label>
                <input id="ship-name" type="text" autocomplete="name" placeholder="e.g. Rafiqul Islam" required />
                <small class="field-error" id="err-ship-name"></small>
              </div>
              <div class="field">
                <label for="ship-email">Email address <em>*</em></label>
                <input id="ship-email" type="email" autocomplete="email" placeholder="rafiq@example.com" required />
                <small class="field-error" id="err-ship-email"></small>
              </div>
              <div class="field">
                <label for="ship-phone">Bangladeshi mobile number <em>*</em></label>
                <input id="ship-phone" type="tel" autocomplete="tel" placeholder="+88017XXXXXXXX or 017XXXXXXXX" required />
                <small class="field-error" id="err-ship-phone"></small>
              </div>
            </div>
          </section>

          <section class="form-block">
            <h2 class="block-title"><span class="block-no">02</span> Delivery Address</h2>
            <div id="checkout-saved-addresses" class="saved-addresses-box" hidden></div>
            <div class="field-grid">
              <div class="field full">
                <label for="ship-district">District <em>*</em></label>
                <select id="ship-district" required>
                  <option value="">Select a district</option>
                </select>
                <small class="field-error" id="err-ship-district"></small>
              </div>
              <div class="field full">
                <label for="ship-address">Full street address <em>*</em></label>
                <textarea id="ship-address" rows="3" placeholder="House / flat number, road, sector or block, area" required></textarea>
                <small class="field-error" id="err-ship-address"></small>
              </div>
            </div>
          </section>

          <section class="form-block">
            <h2 class="block-title"><span class="block-no">03</span> Payment Method</h2>
            <fieldset class="payment-group">
              <legend class="sr-only">Choose payment method</legend>
              <label class="payment-option">
                <input type="radio" name="payment-method" value="COD" checked />
                <span><strong>Cash on Delivery</strong><small>Pay courier upon parcel delivery</small></span>
                <b>DEMO</b>
              </label>
              <label class="payment-option">
                <input type="radio" name="payment-method" value="bKash" />
                <span><strong>bKash</strong><small>Simulated mobile wallet checkout</small></span>
                <b>DEMO</b>
              </label>
              <label class="payment-option">
                <input type="radio" name="payment-method" value="Nagad" />
                <span><strong>Nagad</strong><small>Simulated mobile wallet checkout</small></span>
                <b>DEMO</b>
              </label>
              <label class="payment-option">
                <input type="radio" name="payment-method" value="CARD" />
                <span><strong>Debit / Credit Card</strong><small>Simulated card authorization</small></span>
                <b>DEMO</b>
              </label>
            </fieldset>
            <p class="payment-note" id="payment-method-note">Demo payment, no real money is charged.</p>
          </section>

          <div class="checkout-bottom">
            <a href="<?= $e($url('cart')) ?>" class="subtle-link">&larr; Return to bag</a>
            <button id="place-order-btn" type="submit" class="btn btn-primary">Place order</button>
          </div>
        </form>
      </div>

      <aside class="checkout-summary summary-card" aria-label="Order summary">
        <h2>Order summary</h2>
        <div id="checkout-items-list" class="checkout-items-list"></div>
        <div id="summary-breakdown"></div>
        <div class="summary-row summary-total">
          <span>Total (BDT)</span>
          <strong id="summary-total-amount" class="num">৳0</strong>
        </div>
        <p class="fine-print"></p>
        <p class="muted small" style="margin-top:0.75rem;">Demo payment, no real money is charged.</p>
      </aside>
    </div>
  </main>
