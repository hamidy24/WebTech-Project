<?php
declare(strict_types=1);
?>
  <main id="main" class="container inventory-overview" hidden>
    <section class="page-hero">
      <p class="breadcrumb"><a href="<?= $e($url('')) ?>">Home</a> / <a href="<?= $e($url('admin/login')) ?>">Admin</a> / Live Inventory</p>
      <h1>Live Variant Inventory</h1>
      <p>Real-time colour &times; size stock synced with checkout deductions, order cancellations, and warehouse restocks.</p>
    </section>

    <section class="inventory-intro-grid" aria-label="Stock summary">
      <div class="stat-card">
        <span>Total units on hand</span>
        <strong id="inv-kpi-total" class="num">0</strong>
        <small>Across all styles &amp; variants</small>
      </div>
      <div class="stat-card">
        <span>Low-stock variants (&le; 5)</span>
        <strong id="inv-kpi-low" class="num">0</strong>
        <small>Highlighted for replenishment</small>
      </div>
      <div class="stat-card">
        <span>Sold-out variants</span>
        <strong id="inv-kpi-out" class="num">0</strong>
        <small>Add-to-bag disabled until restocked</small>
      </div>
    </section>

    <section aria-label="Stock table">
      <div class="inventory-toolbar">
        <div class="field">
          <label for="inv-search">Filter by SKU, product name, colour, or size</label>
          <input id="inv-search" type="search" placeholder="Search SKU, product, colour..." />
        </div>
        <div class="field">
          <label for="inv-cat">Category</label>
          <select id="inv-cat">
            <option value="all">All categories</option>
            <option value="underwear">Underwear</option>
            <option value="bow-ties">Bow Ties</option>
            <option value="pocket-squares">Pocket Squares</option>
            <option value="socks">Men's Socks</option>
            <option value="wallets">Wallets</option>
            <option value="eyeglass-cases">Eyeglass Cases</option>
          </select>
        </div>
      </div>

      <div class="responsive-table">
        <table>
          <thead>
            <tr>
              <th>SKU</th>
              <th>Product</th>
              <th>Colour</th>
              <th>Size</th>
              <th>Available</th>
              <th>Status</th>
            </tr>
          </thead>
          <tbody id="inv-table-body"></tbody>
        </table>
      </div>
    </section>

    <section class="inventory-bottom-grid" aria-label="Restock and activity log">
      <form id="inv-restock-form" class="panel-card inventory-form">
        <h2>Quick restock SKU</h2>
        <div class="field">
          <label for="sku-select">Choose variant SKU</label>
          <select id="sku-select"></select>
        </div>
        <div class="field">
          <label for="stock-add">Units to add</label>
          <input id="stock-add" type="number" min="1" max="500" value="10" required />
        </div>
        <div class="field">
          <label for="stock-reason">Batch note / reason</label>
          <select id="stock-reason">
            <option value="Supplier restock">Supplier restock</option>
            <option value="Banani warehouse transfer">Banani warehouse transfer</option>
            <option value="Return inspection restock">Return inspection restock</option>
            <option value="Cycle count adjustment">Cycle count adjustment</option>
          </select>
        </div>
        <button type="submit" class="btn btn-primary">Apply restock</button>
      </form>

      <div class="panel-card">
        <h2>Warehouse activity log</h2>
        <ul id="inv-activity-list" class="inv-activity-list"></ul>
      </div>
    </section>
  </main>
