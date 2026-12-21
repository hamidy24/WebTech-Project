<?php
declare(strict_types=1);
?>
  <main id="main" class="container">
    <section class="page-hero">
      <p class="breadcrumb"><a href="<?= $e($url('')) ?>">Home</a> / Contact &amp; FAQ</p>
      <h1>Contact Us &amp; Common Questions</h1>
      <p>Reach our Banani atelier team for sizing advice, gift boxes, or order support.</p>
    </section>

    <div class="contact-layout">
      <form id="contact-form" class="panel-card contact-form" novalidate>
        <h2>Send a message</h2>
        <div id="ct-status" class="alert alert-success" role="status" hidden></div>
        <div class="field">
          <label for="ct-name">Your name</label>
          <input id="ct-name" type="text" placeholder="e.g. Farhan Kabir" required />
          <small class="field-error" id="err-ct-name"></small>
        </div>
        <div class="field">
          <label for="ct-email">Email address</label>
          <input id="ct-email" type="email" placeholder="farhan@example.com" required />
          <small class="field-error" id="err-ct-email"></small>
        </div>
        <div class="field">
          <label for="ct-topic">Topic</label>
          <select id="ct-topic">
            <option value="Order support">Order support &amp; tracking</option>
            <option value="Sizing & fit">Sizing &amp; fabric care</option>
            <option value="Returns & exchanges">Returns &amp; exchanges</option>
            <option value="Corporate gifting">Corporate gift boxes</option>
          </select>
        </div>
        <div class="field">
          <label for="ct-message">Message</label>
          <textarea id="ct-message" rows="4" placeholder="Include your order number if asking about a parcel..." required></textarea>
          <small class="field-error" id="err-ct-message"></small>
        </div>
        <button type="submit" class="btn btn-primary">Send inquiry</button>
      </form>

      <div>
        <div class="panel-card" style="margin-bottom:1.5rem;">
          <h2>Banani Studio Details</h2>
          <p><strong>Address:</strong> House 14, Road 11, Banani, Dhaka 1213</p>
          <p><strong>Phone:</strong> <span class="num">+880 1711-000111</span></p>
          <p><strong>Email:</strong> care@brutbox.co</p>
          <p style="margin-bottom:0;"><strong>Hours:</strong> Saturday – Thursday, 10:00 AM – 8:00 PM BST</p>
        </div>

        <section aria-label="Frequently asked questions">
          <h2>Frequently asked questions</h2>
          <div class="faq-list">
            <details class="faq-item">
              <summary>Which coupon codes can I test in my bag?</summary>
              <p>Use <strong class="num">WELCOME10</strong> for 10% off orders over ৳1,000, <strong class="num">BRUT20</strong> for ৳500 off orders over ৳2,500, or <strong class="num">FREESHIP</strong> to waive the ৳120 delivery charge on orders over ৳500.</p>
            </details>
            <details class="faq-item">
              <summary>How do I qualify for free nationwide delivery?</summary>
              <p>Any order with a merchandise subtotal of ৳3,000 or more receives complimentary nationwide delivery automatically—no coupon required.</p>
            </details>
            <details class="faq-item">
              <summary>How is VAT calculated at checkout?</summary>
              <p>A 5% VAT rate is calculated strictly on your discounted merchandise subtotal before delivery fees are added.</p>
            </details>
            <details class="faq-item">
              <summary>Can I track an order without creating an account?</summary>
              <p>Yes. Visit the <a href="<?= $e($url('track')) ?>">Track Order</a> page and enter your order number or tracking code along with the last four digits of your phone number.</p>
            </details>
            <details class="faq-item">
              <summary>Is real money charged during checkout?</summary>
              <p>No. Cash on Delivery, bKash, Nagad, and Card options on this project run as simulated demonstrations—no real payment is processed.</p>
            </details>
          </div>
        </section>
      </div>
    </div>
  </main>
