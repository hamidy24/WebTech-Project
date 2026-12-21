<?php
declare(strict_types=1);

use App\Core\View;
?>
  <?= View::partial('storeboy-header', get_defined_vars()) ?>

  <main class="sb-main">
    <!-- View 1: Dashboard (Strictly 2 Primary Cards Only) -->
    <section id="sb-view-dashboard" aria-label="Storeboy inventory dashboard">
      <div class="sb-intro">
        <h1>Inventory Stock Check</h1>
        <p>Select a lookup method below to check live stock quantities for any BRUTBOX variant.</p>
      </div>

      <div class="sb-two-cards">
        <article class="sb-action-card">
          <div>
            <div class="sb-action-icon" aria-hidden="true">
              <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9">
                <rect x="3" y="5" width="18" height="14" rx="2" />
                <path d="M7 10h10M7 14h6" />
              </svg>
            </div>
            <h2>Manual Product ID Entry</h2>
            <p>Type or paste the unique QR identifier printed on the product label (e.g. <span class="sb-mono">BBQ-7H4K9M</span>).</p>
          </div>
          <button id="sb-card-manual" type="button" class="sb-btn sb-btn-primary sb-btn-block">
            Enter QR Identifier
          </button>
        </article>

        <article class="sb-action-card">
          <div>
            <div class="sb-action-icon" aria-hidden="true">
              <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9">
                <path d="M4 7V4h3M17 4h3v3M4 17v3h3M17 20h3v-3" />
                <rect x="7" y="7" width="4" height="4" />
                <rect x="13" y="7" width="4" height="4" />
                <rect x="7" y="13" width="4" height="4" />
                <path d="M13 13h4v4h-4z" />
              </svg>
            </div>
            <h2>Scan Product QR Code</h2>
            <p>Open your device camera to scan a BRUTBOX product QR label and view live stock immediately.</p>
          </div>
          <button id="sb-card-camera" type="button" class="sb-btn sb-btn-gold sb-btn-block">
            Open QR Camera Scanner
          </button>
        </article>
      </div>
    </section>

    <!-- View 2A: Manual Product ID Entry -->
    <section id="sb-view-manual" class="sb-panel" hidden aria-labelledby="sb-manual-heading">
      <div class="sb-panel-top">
        <div>
          <h2 id="sb-manual-heading">Manual QR Identifier Lookup</h2>
          <p class="sb-muted" style="margin:0;">Enter the product QR identifier printed beneath the QR square.</p>
        </div>
        <button type="button" class="sb-btn sb-btn-ghost sb-btn-sm" data-sb-home>Return to Dashboard</button>
      </div>

      <div id="sb-manual-alert" class="sb-alert" role="alert" hidden></div>

      <form id="sb-manual-form" novalidate>
        <div class="sb-field">
          <label for="sb-qr-input">Product QR Identifier</label>
          <input id="sb-qr-input" class="sb-input sb-input-code" type="text"
                 autocapitalize="characters" autocomplete="off" spellcheck="false"
                 maxlength="40" placeholder="BBQ-7H4K9M" required />
        </div>
        <div class="sb-panel-actions">
          <button id="sb-manual-submit" type="submit" class="sb-btn sb-btn-primary">Check Stock</button>
          <button id="sb-manual-clear" type="button" class="sb-btn sb-btn-ghost">Clear</button>
          <button id="sb-manual-to-cam" type="button" class="sb-btn sb-btn-ghost">Use Camera Scanner</button>
        </div>
      </form>
    </section>

    <!-- View 2B: Live Camera QR Scanner -->
    <section id="sb-view-scanner" class="sb-panel" hidden aria-labelledby="sb-scanner-heading">
      <div class="sb-panel-top">
        <div>
          <h2 id="sb-scanner-heading">Scan Product QR Code</h2>
          <p class="sb-muted" style="margin:0;">Hold the BRUTBOX QR label steady inside the frame.</p>
        </div>
        <button type="button" class="sb-btn sb-btn-ghost sb-btn-sm" data-sb-home>Return to Dashboard</button>
      </div>

      <div id="sb-scanner-alert" class="sb-alert" role="alert" hidden></div>

      <div class="sb-cam-frame" id="sb-cam-frame">
        <video id="sb-video" playsinline muted autoplay></video>
        <div class="sb-cam-reticle" aria-hidden="true"></div>
      </div>
      <canvas id="sb-scan-canvas" hidden></canvas>
      <p id="sb-cam-status" class="sb-cam-status">Ready to scan.</p>

      <div class="sb-panel-actions" style="justify-content:center;">
        <button id="sb-cam-switch" type="button" class="sb-btn sb-btn-ghost" hidden>Switch Camera</button>
        <button id="sb-cam-to-manual" type="button" class="sb-btn sb-btn-ghost">Enter ID Manually</button>
        <button id="sb-cam-stop" type="button" class="sb-btn sb-btn-ghost">Stop Camera</button>
      </div>
    </section>

    <!-- View 3: Read-Only Stock Result Card -->
    <section id="sb-view-result" class="sb-panel" hidden aria-labelledby="sb-result-title">
      <div class="sb-panel-top">
        <span class="sb-muted sb-mono" style="font-size:0.84rem;" id="sb-result-checked-at">Checked</span>
        <button type="button" class="sb-btn sb-btn-ghost sb-btn-sm" data-sb-home>Return to Dashboard</button>
      </div>

      <div id="sb-result-banner" class="sb-result-banner is-success">
        <div>
          <span id="sb-result-status-pill" class="sb-stock-pill">IN STOCK</span>
        </div>
        <div class="sb-qty-readout" id="sb-result-qty">0 units</div>
      </div>

      <div class="sb-result-product">
        <div id="sb-result-media"></div>
        <div>
          <div id="sb-result-category" class="sb-result-cat">Category</div>
          <h2 id="sb-result-title" class="sb-result-title">Product Name</h2>
          <div id="sb-result-price" class="sb-result-price">&#2547;0</div>
        </div>
      </div>

      <dl class="sb-specs-grid" id="sb-result-specs"></dl>

      <p class="sb-readonly-note">Read-only warehouse lookup &middot; Stock edits and pricing updates require an Administrator account.</p>

      <div class="sb-panel-actions">
        <button id="sb-scan-another" type="button" class="sb-btn sb-btn-primary">Scan Another Product</button>
        <button id="sb-result-home" type="button" class="sb-btn sb-btn-ghost" data-sb-home>Return to Dashboard</button>
        <button id="sb-result-logout" type="button" class="sb-btn sb-btn-ghost">Logout</button>
      </div>
    </section>
  </main>
