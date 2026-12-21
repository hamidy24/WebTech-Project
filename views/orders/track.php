<?php
declare(strict_types=1);
?>
  <main id="main" class="container track-wrap">
    <section class="page-hero">
      <p class="breadcrumb"><a href="<?= $e($url('')) ?>">Home</a> / Track Order</p>
      <h1>Track Your Parcel</h1>
      <p>Follow every step from placed to confirmed, packed, shipped, out for delivery, and delivered across Bangladesh.</p>
    </section>

    <form id="track-form" class="panel-card track-form" novalidate>
      <div class="track-fields">
        <label class="field-stack">
          <span>Order number or tracking code</span>
          <input id="track-query" type="text" placeholder="e.g. BB-1042 or BBX7K4M2P9Q" required />
        </label>
        <label class="field-stack">
          <span>Last 4 digits of phone</span>
          <input id="track-phone" type="text" inputmode="numeric" maxlength="4" placeholder="e.g. 3344" required />
        </label>
      </div>
      <p class="track-note">Try seeded sample order <strong class="num">BB-1042</strong> (or tracking <strong class="num">BBX7K4M2P9Q</strong>) with phone digits <strong class="num">3344</strong>, or enter any order you placed.</p>
      <button type="submit" class="btn btn-primary">Track parcel</button>
    </form>

    <div id="track-result" aria-live="polite"></div>
  </main>
