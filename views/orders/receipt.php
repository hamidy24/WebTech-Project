<?php
declare(strict_types=1);
?>
  <main id="main" class="container">
    <section class="page-hero">
      <p class="breadcrumb"><a href="<?= $e($url('')) ?>">Home</a> / Receipt</p>
      <h1>Order Confirmation &amp; Receipt</h1>
      <p>Formatted to an 80 mm thermal receipt width. Use Print Receipt to save as PDF or send to a receipt printer.</p>
    </section>

    <div id="receipt-placed-banner" class="alert alert-success" role="status" hidden></div>

    <div class="receipt-layout">
      <div class="receipt-explainer">
        <p class="eyebrow dark">Dispatch &amp; Verification</p>
        <h2>Your parcel slip is ready</h2>
        <p>Every BRUTBOX &amp; CO. order generates a unique order number and courier tracking code stored in the database. Share your order ID or tracking code alongside the last four digits of your phone number on the tracking page to follow all six delivery steps.</p>
        <div class="receipt-actions">
          <button type="button" id="receipt-print-btn" class="btn btn-primary">Print 80 mm receipt</button>
          <a id="receipt-track-link" href="<?= $e($url('track')) ?>" class="btn btn-ghost">Track this order</a>
          <a href="<?= $e($url('products')) ?>" class="btn btn-ghost">Continue shopping</a>
        </div>
      </div>

      <article class="receipt-paper" aria-label="80mm printable receipt">
        <div class="receipt-center">
          <h2>BRUTBOX &amp; CO.</h2>
          <p>Men's Essentials &middot; Banani, Dhaka</p>
          <hr />
          <p>Loading receipt...</p>
        </div>
      </article>
    </div>
  </main>
