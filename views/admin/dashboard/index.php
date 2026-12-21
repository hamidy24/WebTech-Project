<?php
declare(strict_types=1);

use App\Core\View;
?>
  <div id="admin-auth-gate" class="admin-auth-gate">Checking your session&hellip;</div>
  <div id="admin-shell" class="admin-shell" hidden>
    <?= View::partial('admin-sidebar', get_defined_vars()) ?>

    <div class="admin-content">
      <?= View::partial('admin-header', get_defined_vars()) ?>

      <main class="admin-main">
        <!-- 1. Dashboard -->
        <section class="view is-visible" data-section="dashboard">
          <div class="section-head">
            <div>
              <h1>Store Overview</h1>
              <p class="muted">Live figures across the catalogue, orders, customers, and storage.</p>
            </div>
            <div class="form-actions">
              <button type="button" class="btn btn-primary btn-sm" data-goto="upload">Upload new product</button>
              <button type="button" class="btn btn-ghost btn-sm" data-goto="orders">Manage orders</button>
              <button type="button" class="btn btn-ghost btn-sm" data-goto="database">Database explorer</button>
            </div>
          </div>

          <div id="status-strip" class="status-strip" hidden></div>
          <div id="kpis" class="kpi-grid"></div>

          <div class="panel">
            <div class="panel-head">
              <h2>Database &amp; cache storage</h2>
              <span id="db-engine-label" class="muted small">Checking database&hellip;</span>
            </div>
            <div id="storage-meter"></div>
          </div>

          <div class="panel">
            <div class="panel-head">
              <h2>14-Day Revenue Trend</h2>
              <span class="muted small">Excludes cancelled orders</span>
            </div>
            <div id="revenue-chart" class="chart"></div>
          </div>

          <div class="two-col">
            <div class="panel">
              <div class="panel-head">
                <h2>Low-Stock Watchlist</h2>
                <button type="button" class="link-btn" data-goto="products">Edit stock</button>
              </div>
              <div id="low-stock"></div>
            </div>
            <div class="panel">
              <div class="panel-head">
                <h2>Best-Selling Styles</h2>
                <button type="button" class="link-btn" data-goto="reports">Full report</button>
              </div>
              <div id="best-sellers"></div>
            </div>
          </div>
        </section>

        <!-- 2. Product Setup Studio -->
        <section class="view" data-section="upload">
          <div class="section-head">
            <div>
              <h1>Product Setup Studio</h1>
              <p class="muted">Set up categories, colours, size groups, and spec templates once — then stage bulk photos, generate SKUs, and preview before publishing.</p>
            </div>
            <div class="form-actions">
              <div class="studio-mode-switch" role="tablist" aria-label="Studio workspace mode">
                <button id="studio-tab-builder" type="button" class="btn btn-primary btn-sm" role="tab" aria-selected="true" data-studio-mode="builder">Product Builder Wizard</button>
                <button id="studio-tab-master" type="button" class="btn btn-ghost btn-sm" role="tab" aria-selected="false" data-studio-mode="master">Master Data &amp; Drafts</button>
              </div>
              <button id="st-save-draft-top" type="button" class="btn btn-ghost btn-sm">Save draft</button>
              <button id="st-export-json" type="button" class="btn btn-ghost btn-sm">Export JSON</button>
              <button id="st-import-json-btn" type="button" class="btn btn-ghost btn-sm">Import JSON</button>
              <input id="st-import-json-file" type="file" accept=".json,application/json" hidden />
            </div>
          </div>

          <!-- Mode A: 6-Step Product Builder Wizard + Live Preview -->
          <div id="studio-builder-panel">
            <nav id="studio-steps" class="studio-steps" aria-label="Product builder steps">
              <button type="button" class="studio-step-btn is-active" data-step="1"><span>01</span> Basic &amp; Pricing</button>
              <button type="button" class="studio-step-btn" data-step="2"><span>02</span> Bulk Media</button>
              <button type="button" class="studio-step-btn" data-step="3"><span>03</span> Colours &amp; Sizes</button>
              <button type="button" class="studio-step-btn" data-step="4"><span>04</span> Variant Matrix</button>
              <button type="button" class="studio-step-btn" data-step="5"><span>05</span> Specs &amp; Collections</button>
              <button type="button" class="studio-step-btn" data-step="6"><span>06</span> Preview &amp; Publish</button>
            </nav>

            <div class="studio-grid">
              <form id="upload-form" class="panel studio-form" novalidate>
                <!-- Step 1: Basic Info & Pricing -->
                <div class="studio-pane is-active" data-studio-pane="1">
                  <div class="panel-head">
                    <h2>01 &middot; Basic Product Information &amp; Pricing</h2>
                    <span id="st-draft-indicator" class="muted small">New product</span>
                  </div>
                  <div class="field-row">
                    <label>Product name<input id="up-name" class="input" type="text" placeholder="e.g. Silk Barathea Evening Bow Tie" required /></label>
                    <label>Primary category<select id="up-category" class="input"></select></label>
                  </div>
                  <div id="up-custom-cat-wrap" hidden>
                    <label>Custom category name (added to Master Data automatically)
                      <input id="up-custom-cat" class="input" type="text" placeholder="e.g. Silk Scarves, Cufflinks, Knitwear..." />
                    </label>
                  </div>
                  <div class="field-row">
                    <label>Selling price (BDT)<input id="up-price" class="input" type="number" min="1" placeholder="1450" required /></label>
                    <label>Compare-at price (optional)<input id="up-original-price" class="input" type="number" min="0" placeholder="1750" /></label>
                  </div>
                  <div class="field-row">
                    <label>Admin purchase cost (BDT &middot; hidden from customers)<input id="st-cost-price" class="input" type="number" min="0" placeholder="650" /></label>
                    <label>SKU prefix (auto-fills variant SKUs)<input id="st-sku-prefix" class="input" type="text" value="BB" maxlength="8" placeholder="BB" /></label>
                  </div>
                  <div class="field-row">
                    <label>Badge
                      <select id="up-badge" class="input">
                        <option value="">None</option>
                        <option value="New" selected>New</option>
                        <option value="Best seller">Best seller</option>
                        <option value="Sale">Sale</option>
                      </select>
                    </label>
                    <label>Search tags (comma-separated)<input id="st-tags" class="input" type="text" placeholder="e.g. Formal, Breathable, Gift" /></label>
                  </div>
                  <label>Description<textarea id="up-desc" class="input" rows="3" placeholder="Describe fabric weight, tailoring finish, and styling notes..."></textarea></label>
                </div>

                <!-- Step 2: Bulk Media Staging & Colour/Role Assignment -->
                <div class="studio-pane" data-studio-pane="2" hidden>
                  <div class="panel-head">
                    <h2>02 &middot; Bulk Image Staging &amp; Assignment</h2>
                    <span id="upload-photo-count" class="upload-count">0 / 24</span>
                  </div>
                  <p id="st-media-guide" class="muted small" style="margin:0 0 0.7rem;">
                    Drag &amp; drop up to 24 photos into the staging queue in chunked batches (max 8 gallery photos per published product; recommended 1200 &times; 1200 px). Select thumbnails below to bulk-assign colour &amp; role.
                  </p>
                  <div id="drop-zone" class="drop-zone" tabindex="0" role="button" aria-label="Upload product images">
                    <p><strong>Drop multiple product photos here</strong><br /><span id="st-drop-guide" class="muted">or click to choose JPG, PNG, or WebP files (up to 24 staged, max 15 MB each, 1200&times;1200 px recommended)</span></p>
                    <input id="file-input" type="file" accept="image/*" multiple hidden />
                  </div>
                  <p id="st-upload-progress" class="small muted" hidden style="margin:0.45rem 0 0;"></p>

                  <div id="upload-bar" class="upload-bar" hidden>
                    <div class="studio-filter-pills" id="st-media-filters">
                      <button type="button" class="quick-chip is-used" data-media-filter="all">All</button>
                      <button type="button" class="quick-chip" data-media-filter="unassigned">Unassigned</button>
                      <button type="button" class="quick-chip" data-media-filter="assigned">Colour Assigned</button>
                    </div>
                    <div style="display:flex;gap:0.45rem;align-items:center;">
                      <button id="up-add-more-photos" type="button" class="btn btn-ghost btn-sm">+ Add photos</button>
                      <button id="up-clear-photos" type="button" class="link-btn danger">Clear queue</button>
                    </div>
                  </div>

                  <div id="st-media-bulk-bar" class="bulk-stage-bar" hidden>
                    <div class="bulk-stage-left">
                      <label class="bulk-select-all"><input id="st-select-all-media" type="checkbox" /> Select visible (<span id="st-selected-count">0</span> selected)</label>
                    </div>
                    <div class="bulk-stage-controls">
                      <select id="st-bulk-color" class="input" aria-label="Bulk assign colour"></select>
                      <select id="st-bulk-role" class="input" aria-label="Bulk assign image role">
                        <option value="">Keep role</option>
                        <option value="Front">Role: Front</option>
                        <option value="Back">Role: Back</option>
                        <option value="Side">Role: Side</option>
                        <option value="Detail">Role: Detail</option>
                        <option value="Gallery">Role: Gallery</option>
                      </select>
                      <button id="st-bulk-apply" type="button" class="btn btn-primary btn-sm">Apply to selected</button>
                      <button id="st-bulk-remove" type="button" class="btn btn-danger btn-sm">Remove selected</button>
                    </div>
                  </div>

                  <div id="upload-gallery" class="upload-gallery" hidden></div>
                </div>

                <!-- Step 3: Colours & Sizes -->
                <div class="studio-pane" data-studio-pane="3" hidden>
                  <div class="panel-head">
                    <h2>03 &middot; Product Colours &amp; Size Group</h2>
                  </div>
                  <div class="builder-box">
                    <div class="builder-head">
                      <span class="field-label" style="margin:0;">Master Colour Library (click to toggle)</span>
                      <span class="muted small">Or add a custom shade directly below</span>
                    </div>
                    <div id="st-master-colors" class="quick-row" aria-label="Master colour library"></div>
                    <p class="field-label" style="margin:0.4rem 0 0.3rem;">Selected colours for this product</p>
                    <div id="up-color-chips" class="chip-list"></div>
                    <div class="builder-add-row">
                      <input id="up-color-hex" class="color-picker-btn" type="color" value="#1f2d4d" aria-label="Pick colour hex" title="Pick swatch colour" />
                      <input id="up-color-name" class="input" type="text" placeholder="Custom colour name (e.g. Midnight Indigo)" aria-label="Custom colour name" />
                      <button id="up-color-add" type="button" class="btn btn-ghost btn-sm">+ Add colour</button>
                    </div>
                  </div>

                  <div class="builder-box">
                    <div class="builder-head">
                      <span class="field-label" style="margin:0;">Size Group &amp; Custom Sizes</span>
                      <select id="st-size-group" class="input" style="max-width:260px;" aria-label="Apply size group"></select>
                    </div>
                    <div id="up-size-chips" class="chip-list"></div>
                    <div class="builder-add-row">
                      <input id="up-size-name" class="input" type="text" placeholder="Add custom size (e.g. XXXL, 42R, 100cm)" aria-label="Custom size name" />
                      <button id="up-size-add" type="button" class="btn btn-ghost btn-sm">+ Add size</button>
                    </div>
                  </div>
                </div>

                <!-- Step 4: Dynamic Variant & Stock Matrix -->
                <div class="studio-pane" data-studio-pane="4" hidden>
                  <div class="panel-head">
                    <h2>04 &middot; Variant Generator &amp; Stock Matrix</h2>
                    <span id="st-variant-summary" class="upload-count">0 variants</span>
                  </div>
                  <div class="stock-fill-bar">
                    <p class="muted small" style="margin:0;">Set stock per Colour &times; Size, customize SKUs, override price if needed, or disable unavailable pairs.</p>
                    <div class="stock-fill-controls">
                      <input id="up-stock-all" class="input stock-fill-input" type="number" min="0" value="10" aria-label="Set stock for all active variants" />
                      <button id="up-stock-apply" type="button" class="btn btn-ghost btn-sm">Fill active stock</button>
                      <button id="st-regen-skus" type="button" class="btn btn-ghost btn-sm">Auto SKUs</button>
                    </div>
                  </div>
                  <div class="table-wrap">
                    <table id="st-variant-table" class="data-table variant-table">
                      <thead>
                        <tr>
                          <th>Active</th>
                          <th>Colour</th>
                          <th>Size</th>
                          <th>Variant SKU</th>
                          <th>Stock</th>
                          <th>Price override (BDT)</th>
                        </tr>
                      </thead>
                      <tbody id="st-variant-rows"></tbody>
                    </table>
                  </div>
                </div>

                <!-- Step 5: Category-Specific Specs & Collections -->
                <div class="studio-pane" data-studio-pane="5" hidden>
                  <div class="panel-head">
                    <h2>05 &middot; Specifications, Attributes &amp; Collections</h2>
                  </div>
                  <div class="builder-box">
                    <div class="builder-head">
                      <span class="field-label" style="margin:0;">Occasions &amp; Collections</span>
                      <span class="muted small">Assign secondary storefront collections</span>
                    </div>
                    <div id="st-collections-wrap" class="quick-row"></div>
                  </div>

                  <div class="builder-box">
                    <div class="builder-head">
                      <span class="field-label" style="margin:0;">Category Attribute Template</span>
                      <span id="st-attr-cat-label" class="muted small">Fields tailored to category</span>
                    </div>
                    <div id="st-template-specs" class="template-specs-grid"></div>
                  </div>

                  <div class="builder-box">
                    <div class="builder-head">
                      <span class="field-label" style="margin:0;">Additional Custom Criteria</span>
                      <button id="up-spec-add" type="button" class="quick-chip">+ Add custom criterion</button>
                    </div>
                    <div id="up-specs-list" class="specs-list"></div>
                  </div>
                </div>

                <!-- Step 6: Readiness & Publish -->
                <div class="studio-pane" data-studio-pane="6" hidden>
                  <div class="panel-head">
                    <h2>06 &middot; Final Validation &amp; Publish</h2>
                  </div>
                  <p class="muted small" style="margin:0 0 0.75rem;">Check every required item below before this product goes live on the storefront.</p>
                  <ul id="st-checklist" class="studio-checklist"></ul>
                  <div class="builder-box" style="margin-top:0.85rem;">
                    <label style="display:flex;align-items:center;gap:0.5rem;margin:0;cursor:pointer;">
                      <input id="st-publish-hidden" type="checkbox" />
                      <span>Publish as Hidden (store in catalog without showing publicly yet)</span>
                    </label>
                  </div>
                  <div class="form-actions" style="margin-top:1rem;">
                    <button id="st-publish-btn" type="submit" class="btn btn-primary">Publish product</button>
                    <button id="st-save-draft-btn" type="button" class="btn btn-ghost">Save as draft</button>
                    <button id="up-reset" type="button" class="btn btn-ghost">Reset studio</button>
                  </div>
                  <div id="st-post-publish-qr" class="alert alert-success" hidden style="margin-top:0.85rem;display:flex;align-items:center;justify-content:space-between;gap:0.75rem;flex-wrap:wrap;">
                    <span id="st-post-publish-msg"></span>
                    <button id="st-open-published-qr" type="button" class="btn btn-primary btn-sm">View &amp; Print Variant QR Labels</button>
                  </div>
                </div>

                <div class="studio-nav-foot">
                  <button id="st-prev-step" type="button" class="btn btn-ghost btn-sm" disabled>&larr; Previous step</button>
                  <span id="st-step-pos" class="muted small num">Step 1 of 6</span>
                  <button id="st-next-step" type="button" class="btn btn-primary btn-sm">Next step &rarr;</button>
                </div>
              </form>

              <!-- Live Customer Card & Summary Preview -->
              <aside class="panel studio-preview" aria-label="Live customer product preview">
                <div class="panel-head">
                  <h2>Live Storefront Preview</h2>
                  <span class="pill pill-ok">Customer View</span>
                </div>
                <div id="st-live-preview"></div>
              </aside>
            </div>
          </div>

          <!-- Mode B: Master Data & Saved Drafts Manager -->
          <div id="studio-master-panel" hidden>
            <div class="two-col">
              <div class="panel">
                <div class="panel-head">
                  <h2>Category Manager</h2>
                  <span class="muted small">Categories &amp; default sizes</span>
                </div>
                <div id="md-categories-list" class="md-list"></div>
                <div class="md-add-form">
                  <div class="field-row">
                    <label>Category name<input id="md-cat-name" class="input" type="text" placeholder="e.g. Silk Scarves" /></label>
                    <label>Default sizes (comma-separated)<input id="md-cat-sizes" class="input" type="text" value="One Size" /></label>
                  </div>
                  <button id="md-cat-add" type="button" class="btn btn-primary btn-sm">+ Add category</button>
                </div>
              </div>

              <div class="panel">
                <div class="panel-head">
                  <h2>Colour Library Manager</h2>
                  <span class="muted small">Standardized hex swatches</span>
                </div>
                <div id="md-colors-list" class="md-list"></div>
                <div class="md-add-form">
                  <div class="builder-add-row">
                    <input id="md-color-hex" class="color-picker-btn" type="color" value="#1f2d4d" aria-label="Master colour hex" />
                    <input id="md-color-name" class="input" type="text" placeholder="Colour name (e.g. Midnight Navy)" />
                    <button id="md-color-add" type="button" class="btn btn-primary btn-sm">+ Add colour</button>
                  </div>
                </div>
              </div>
            </div>

            <div class="two-col">
              <div class="panel">
                <div class="panel-head">
                  <h2>Size Group Manager</h2>
                  <span class="muted small">Reusable sizing presets</span>
                </div>
                <div id="md-size-groups-list" class="md-list"></div>
                <div class="md-add-form">
                  <div class="field-row">
                    <label>Group name<input id="md-sg-name" class="input" type="text" placeholder="e.g. Tailored Suit Sizes" /></label>
                    <label>Unit<input id="md-sg-unit" class="input" type="text" value="Standard" placeholder="Inch / cm / EU" /></label>
                  </div>
                  <label>Sizes (comma-separated)<input id="md-sg-sizes" class="input" type="text" placeholder="38R, 40R, 42R, 44R" /></label>
                  <button id="md-sg-add" type="button" class="btn btn-primary btn-sm">+ Add size group</button>
                </div>
              </div>

              <div class="panel">
                <div class="panel-head">
                  <h2>Collections &amp; Occasions</h2>
                  <span class="muted small">Filter &amp; merchandising tags</span>
                </div>
                <div id="md-collections-list" class="md-list"></div>
                <div class="md-add-form">
                  <div class="field-row">
                    <label>Collection name<input id="md-col-name" class="input" type="text" placeholder="e.g. Eid Capsule" /></label>
                    <label>Description<input id="md-col-desc" class="input" type="text" placeholder="Short collection summary" /></label>
                  </div>
                  <button id="md-col-add" type="button" class="btn btn-primary btn-sm">+ Add collection</button>
                </div>
              </div>
            </div>

            <div class="two-col">
              <div class="panel">
                <div class="panel-head">
                  <h2>Category Attribute Templates</h2>
                  <span class="muted small">Dynamic specs per category</span>
                </div>
                <div id="md-attrs-list" class="md-list"></div>
                <div class="md-add-form">
                  <div class="field-row">
                    <label>Category<select id="md-attr-cat" class="input"></select></label>
                    <label>Attribute label<input id="md-attr-label" class="input" type="text" placeholder="e.g. Cuff Style" /></label>
                  </div>
                  <div class="field-row">
                    <label>Input type
                      <select id="md-attr-type" class="input">
                        <option value="text">Text</option>
                        <option value="select">Dropdown</option>
                        <option value="boolean">Yes / No</option>
                        <option value="number">Number</option>
                      </select>
                    </label>
                    <label>Options (comma-separated if dropdown)<input id="md-attr-opts" class="input" type="text" placeholder="e.g. French Cuff, Barrel Cuff" /></label>
                  </div>
                  <button id="md-attr-add" type="button" class="btn btn-primary btn-sm">+ Add specification field</button>
                </div>
              </div>

              <div class="panel">
                <div class="panel-head">
                  <h2>Saved Product Drafts</h2>
                  <span class="muted small">Resume incomplete products</span>
                </div>
                <div id="md-drafts-list" class="md-list"></div>
              </div>
            </div>
          </div>
        </section>

        <!-- 3. Products & Stock -->
        <section class="view" data-section="products">
          <div class="section-head">
            <div>
              <h1>Products &amp; Stock</h1>
              <p class="muted">Edit names, categories, prices, badges, photos (up to 8), and variant stock counts.</p>
            </div>
          </div>

          <div class="panel">
            <div class="tool-row">
              <label>Search products<input id="pf-search" class="input" type="search" placeholder="Search name or description..." /></label>
              <label>Category<select id="pf-category" class="input"></select></label>
              <label>Status
                <select id="pf-status" class="input">
                  <option value="all">All products</option>
                  <option value="live">Live in store</option>
                  <option value="hidden">Hidden</option>
                  <option value="low">Low stock / sold out</option>
                </select>
              </label>
            </div>
          </div>

          <div class="two-col">
            <details class="panel tool-panel">
              <summary>Quick variant restock</summary>
              <div class="field-row">
                <label>Product<select id="rs-product" class="input"></select></label>
                <label>Colour<select id="rs-color" class="input"></select></label>
              </div>
              <div class="field-row">
                <label>Size<select id="rs-size" class="input"></select></label>
                <label>Add units<input id="rs-amount" class="input" type="number" min="1" value="10" /></label>
              </div>
              <button id="rs-apply" type="button" class="btn btn-primary btn-sm">Add stock</button>
            </details>

            <details class="panel tool-panel">
              <summary>Bulk price adjustment</summary>
              <div class="field-row">
                <label>Category<select id="bp-category" class="input"></select></label>
                <label>Percentage (1–90%)<input id="bp-percent" class="input" type="number" min="1" max="90" value="10" /></label>
              </div>
              <div class="form-actions">
                <button type="button" class="btn btn-ghost btn-sm" data-bulk="up">Increase prices</button>
                <button type="button" class="btn btn-ghost btn-sm" data-bulk="down">Decrease prices</button>
              </div>
            </details>
          </div>

          <div id="product-list" class="product-list"></div>
        </section>

        <!-- 4. Orders & Delivery -->
        <section class="view" data-section="orders">
          <div class="section-head">
            <div>
              <h1>Orders &amp; Delivery</h1>
              <p class="muted">Advance orders through the 6-step pipeline, assign Bangladesh couriers, or cancel to restore stock.</p>
            </div>
            <button id="export-orders-inline" type="button" class="btn btn-ghost btn-sm">Export orders CSV</button>
          </div>

          <div class="panel">
            <div class="tool-row" style="grid-template-columns: 1fr 220px;margin-bottom:0.85rem;">
              <label>Search orders<input id="od-search" class="input" type="search" placeholder="Order ID, tracking code, customer, or phone..." /></label>
              <label>Order status
                <select id="od-status" class="input">
                  <option value="all">All statuses</option>
                  <option value="placed">Placed</option>
                  <option value="confirmed">Confirmed</option>
                  <option value="packed">Packed</option>
                  <option value="shipped">Shipped</option>
                  <option value="out">Out for delivery</option>
                  <option value="delivered">Delivered</option>
                  <option value="cancelled">Cancelled</option>
                </select>
              </label>
            </div>

            <div class="table-wrap">
              <table class="data-table orders-table">
                <thead>
                  <tr>
                    <th>Order / Tracking</th>
                    <th>Date</th>
                    <th>Customer</th>
                    <th>Total</th>
                    <th>Status</th>
                    <th>Courier</th>
                    <th>Action</th>
                  </tr>
                </thead>
                <tbody id="order-rows"></tbody>
              </table>
            </div>
          </div>
        </section>

        <!-- 5. Reviews Moderation -->
        <section class="view" data-section="reviews">
          <div class="section-head">
            <div>
              <h1>Reviews Moderation</h1>
              <p class="muted">Approve, hide, or delete customer reviews; product ratings recalculate immediately.</p>
            </div>
          </div>

          <div class="panel">
            <div class="tool-row" style="grid-template-columns: 1fr 200px;margin-bottom:0.85rem;">
              <label>Search reviews<input id="rv-search" class="input" type="search" placeholder="Product, author, headline, or text..." /></label>
              <label>Visibility
                <select id="rv-status" class="input">
                  <option value="all">All reviews</option>
                  <option value="approved">Approved</option>
                  <option value="hidden">Hidden</option>
                </select>
              </label>
            </div>

            <div class="table-wrap">
              <table class="data-table">
                <thead>
                  <tr>
                    <th>Product</th>
                    <th>Author</th>
                    <th>Rating</th>
                    <th>Review</th>
                    <th>Status</th>
                    <th>Actions</th>
                  </tr>
                </thead>
                <tbody id="reviews-rows"></tbody>
              </table>
            </div>
          </div>
        </section>

        <!-- 6. Coupons -->
        <section class="view" data-section="coupons">
          <div class="section-head">
            <div>
              <h1>Coupon Codes</h1>
              <p class="muted">Create new promo codes, adjust minimum spends, or enable/disable active offers.</p>
            </div>
          </div>

          <div class="two-col" style="align-items:start;">
            <form id="coupon-create-form" class="panel" novalidate>
              <h2>Create Promo Code</h2>
              <label>Coupon code<input id="cp-code" class="input" type="text" placeholder="e.g. EID15" required /></label>
              <div class="field-row">
                <label>Discount type
                  <select id="cp-type" class="input">
                    <option value="percent">Percentage (%)</option>
                    <option value="fixed">Fixed amount (৳)</option>
                    <option value="delivery">Delivery off (৳)</option>
                  </select>
                </label>
                <label>Value<input id="cp-value" class="input" type="number" min="1" placeholder="15" required /></label>
              </div>
              <label>Minimum subtotal (BDT)<input id="cp-min" class="input" type="number" min="0" value="1000" /></label>
              <label>Description<input id="cp-desc" class="input" type="text" placeholder="e.g. 15% off orders over ৳1,000" /></label>
              <button type="submit" class="btn btn-primary">Create coupon</button>
            </form>

            <div class="panel">
              <h2>Active &amp; Disabled Coupons</h2>
              <div class="table-wrap">
                <table class="data-table">
                  <thead>
                    <tr>
                      <th>Code</th>
                      <th>Type</th>
                      <th>Value</th>
                      <th>Min Spend</th>
                      <th>Status</th>
                      <th>Actions</th>
                    </tr>
                  </thead>
                  <tbody id="coupon-rows"></tbody>
                </table>
              </div>
            </div>
          </div>
        </section>

        <!-- 7. Reports & CSV -->
        <section class="view" data-section="reports">
          <div class="section-head">
            <div>
              <h1>Sales Reports &amp; CSV Exports</h1>
              <p class="muted">Category mix, demand anomalies, and downloadable CSV spreadsheets.</p>
            </div>
            <div class="section-tools">
              <label>Range
                <select id="report-range" class="input">
                  <option value="14">Last 14 days</option>
                  <option value="30">Last 30 days</option>
                  <option value="90">Last 90 days</option>
                  <option value="all">All time</option>
                </select>
              </label>
              <button id="export-orders" type="button" class="btn btn-ghost btn-sm">Export orders CSV</button>
              <button id="export-stock" type="button" class="btn btn-ghost btn-sm">Export stock CSV</button>
            </div>
          </div>

          <div id="report-kpis" class="kpi-grid"></div>

          <div class="two-col">
            <div class="panel">
              <h2>Category Revenue Share</h2>
              <div id="category-pie" class="pie-wrap"></div>
            </div>
            <div class="panel">
              <h2>Revenue by Category</h2>
              <div id="category-sales"></div>
              <h3 style="margin-top:1.25rem;">Sales Anomaly Monitor</h3>
              <div id="spike-list"></div>
            </div>
          </div>

          <div class="panel">
            <h2>Daily Breakdown</h2>
            <div class="table-wrap">
              <table class="data-table">
                <thead>
                  <tr><th>Date</th><th>Orders</th><th>Units</th><th>Revenue</th></tr>
                </thead>
                <tbody id="daily-rows"></tbody>
              </table>
            </div>
          </div>
        </section>

        <!-- 8. Activity Log -->
        <section class="view" data-section="activity">
          <div class="section-head">
            <div>
              <h1>Admin &amp; Warehouse Activity Log</h1>
              <p class="muted">Chronological record of every action taken in the control centre.</p>
            </div>
          </div>
          <div class="panel">
            <ul id="activity-list" class="activity-list"></ul>
          </div>
        </section>

        <!-- 9. Database Explorer -->
        <section class="view" data-section="database">
          <div class="section-head">
            <div>
              <h1>SQL Database Explorer</h1>
              <p class="muted">Inspect tables, filter records, insert or edit rows manually, and export MySQL-compatible dumps.</p>
            </div>
            <div class="form-actions">
              <a class="btn btn-ghost btn-sm" href="<?= $e($url('php-mysql/README-PHP-MYSQL.md')) ?>" target="_blank" rel="noopener">PHP &amp; MySQL Guide</a>
              <a id="db-export-sql" class="btn btn-primary btn-sm" href="/api/admin/db/export/sql" download="brutbox-mysql-dump.sql">Export MySQL (.sql)</a>
            </div>
          </div>

          <div class="panel">
            <div id="db-table-tabs" class="db-table-pills" role="tablist" aria-label="Database tables"></div>

            <div class="db-toolbar">
              <label class="db-search-label">
                <span class="sr-only">Filter rows in selected table</span>
                <input id="db-search" class="input" type="search" placeholder="Search any column in this table..." />
              </label>
              <div class="db-toolbar-actions">
                <button id="db-refresh-btn" type="button" class="btn btn-ghost btn-sm">Refresh</button>
                <button id="db-insert-btn" type="button" class="btn btn-primary btn-sm">+ Insert row</button>
                <button id="db-export-csv" type="button" class="btn btn-ghost btn-sm">Export table CSV</button>
              </div>
            </div>

            <div id="db-meta-bar" class="db-meta-bar"></div>

            <div class="table-wrap">
              <table class="data-table db-grid">
                <thead id="db-head"></thead>
                <tbody id="db-rows"></tbody>
              </table>
            </div>
          </div>
        </section>

        <!-- 10. Product QR Codes & Labels -->
        <section class="view" data-section="qr-codes">
          <div class="section-head">
            <div>
              <h1>Product QR Codes &amp; Printable Labels</h1>
              <p class="muted">Generate, regenerate, revoke, download (PNG/SVG), or batch-print scannable variant QR labels for Storeboy scanning.</p>
            </div>
            <div class="form-actions">
              <button id="qr-backfill-btn" type="button" class="btn btn-primary btn-sm">Generate Missing QRs</button>
              <button id="qr-print-selected-btn" type="button" class="btn btn-ghost btn-sm" disabled>Print Selected (0)</button>
              <button id="qr-refresh-btn" type="button" class="btn btn-ghost btn-sm">Refresh</button>
            </div>
          </div>

          <div id="qr-env-note" class="alert alert-warning" hidden></div>

          <div class="panel">
            <div class="tool-row qr-filter-row">
              <label>Search QR / SKU / Product<input id="qr-search" class="input" type="search" placeholder="BBQ-7H4K9M, SKU, colour, or product name..." /></label>
              <label>Category<select id="qr-category" class="input"></select></label>
              <label>Product<select id="qr-product" class="input"><option value="">All products</option></select></label>
              <label>QR status
                <select id="qr-status" class="input">
                  <option value="all">All variants</option>
                  <option value="assigned">Active QR assigned</option>
                  <option value="missing">Missing active QR</option>
                  <option value="revoked">Previously revoked</option>
                </select>
              </label>
            </div>

            <div class="qr-toolbar-bar">
              <label class="bulk-select-all"><input id="qr-select-all" type="checkbox" /> Select visible active QRs (<span id="qr-selected-count">0</span> selected)</label>
              <span id="qr-summary-counts" class="muted small num">0 variants</span>
            </div>

            <div class="table-wrap">
              <table class="data-table">
                <thead>
                  <tr>
                    <th style="width:34px;"></th>
                    <th>Product &amp; Variant</th>
                    <th>SKU</th>
                    <th>Stock</th>
                    <th>QR Identifier</th>
                    <th>QR Status</th>
                    <th>Actions</th>
                  </tr>
                </thead>
                <tbody id="qr-rows"></tbody>
              </table>
            </div>
          </div>
        </section>

        <!-- 11. Storeboy Staff & Scan Audit Logs -->
        <section class="view" data-section="storeboys">
          <div class="section-head">
            <div>
              <h1>Storeboy Warehouse Staff &amp; Scan Logs</h1>
              <p class="muted">Create Storeboy accounts, activate or deactivate access, reset 6-digit PINs, and inspect QR lookup audit logs.</p>
            </div>
            <div class="form-actions">
              <a class="btn btn-ghost btn-sm" href="<?= $e($url('storeboy/login')) ?>">Open Storeboy Login</a>
              <button id="sb-admin-refresh-btn" type="button" class="btn btn-ghost btn-sm">Refresh</button>
            </div>
          </div>

          <div id="sb-env-note" class="alert alert-warning" hidden></div>

          <div class="two-col" style="align-items:start;">
            <form id="sb-admin-create-form" class="panel" novalidate>
              <h2>Create Storeboy Account</h2>
              <label>Employee full name<input id="sb-admin-name" class="input" type="text" placeholder="e.g. Tariqul Islam" required /></label>
              <div class="field-row">
                <label>Storeboy ID (optional)<input id="sb-admin-code" class="input num" type="text" maxlength="32" placeholder="storeboy1 (or auto)" /></label>
                <label>Password or 6-digit PIN (optional)<input id="sb-admin-pin" class="input num" type="text" maxlength="64" placeholder="Min 6 chars (or auto PIN)" /></label>
              </div>
              <button id="sb-admin-create-submit" type="submit" class="btn btn-primary">Create Storeboy Account</button>
            </form>

            <div id="sb-credential-card" class="panel">
              <div class="panel-head">
                <h2>Issued Storeboy Credentials</h2>
                <span class="pill pill-muted">One-Time Display</span>
              </div>
              <div id="sb-credential-body">
                <p class="muted" style="margin:0;">When you create a Storeboy account or reset credentials, the Storeboy ID and password/PIN will display here once so you can share them securely with your warehouse staff. Credentials are always hashed on the server and cannot be viewed again.</p>
              </div>
            </div>
          </div>

          <div class="panel">
            <div class="panel-head">
              <h2>Storeboy Staff Accounts</h2>
              <span id="sb-accounts-count" class="muted small num">0 accounts</span>
            </div>
            <div class="table-wrap">
              <table class="data-table">
                <thead>
                  <tr>
                    <th>Storeboy ID</th>
                    <th>Employee</th>
                    <th>Status</th>
                    <th>Failed Attempts</th>
                    <th>Last Login</th>
                    <th>Total Scans</th>
                    <th>Actions</th>
                  </tr>
                </thead>
                <tbody id="sb-accounts-rows"></tbody>
              </table>
            </div>
          </div>

          <div class="panel">
            <div class="panel-head">
              <h2>Storeboy QR Scan Audit Log</h2>
              <span id="sb-logs-count" class="muted small num">0 logs</span>
            </div>
            <div class="tool-row sb-log-filter-row">
              <label>Search code / SKU / product<input id="sb-log-search" class="input" type="search" placeholder="BBQ-..., SKU, or product name..." /></label>
              <label>Storeboy<select id="sb-log-staff" class="input"><option value="">All Storeboys</option></select></label>
              <label>Outcome
                <select id="sb-log-outcome" class="input">
                  <option value="all">All outcomes</option>
                  <option value="found">Found</option>
                  <option value="out_of_stock">Out of stock</option>
                  <option value="revoked">Revoked</option>
                  <option value="inactive">Inactive</option>
                  <option value="not_found">Not found</option>
                  <option value="rate_limited">Rate limited</option>
                </select>
              </label>
              <label>From date<input id="sb-log-from" class="input" type="date" /></label>
              <label>To date<input id="sb-log-to" class="input" type="date" /></label>
            </div>
            <div class="table-wrap">
              <table class="data-table">
                <thead>
                  <tr>
                    <th>Timestamp</th>
                    <th>Storeboy</th>
                    <th>Lookup Code</th>
                    <th>Method</th>
                    <th>Product &amp; Variant</th>
                    <th>Outcome</th>
                  </tr>
                </thead>
                <tbody id="sb-logs-rows"></tbody>
              </table>
            </div>
          </div>
        </section>
      </main>
    </div>
  </div>

  <!-- Database Row Editor Modal -->
  <div id="db-modal" class="db-modal-backdrop" hidden role="dialog" aria-modal="true" aria-labelledby="db-modal-title">
    <div class="db-modal">
      <div class="db-modal-head">
        <h2 id="db-modal-title">Edit Row</h2>
        <button id="db-modal-close" type="button" class="side-close db-modal-x" aria-label="Close row editor">&times;</button>
      </div>
      <form id="db-modal-form" class="db-modal-form" novalidate>
        <div id="db-modal-error" class="alert alert-danger" hidden></div>
        <div id="db-modal-fields" class="db-modal-body"></div>
        <div class="db-modal-foot">
          <button id="db-modal-cancel" type="button" class="btn btn-ghost">Cancel</button>
          <button id="db-modal-save" type="submit" class="btn btn-primary">Save changes</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Variant QR Code Preview & Label Modal -->
  <div id="qr-modal" class="db-modal-backdrop" hidden role="dialog" aria-modal="true" aria-labelledby="qr-modal-title">
    <div class="db-modal" style="max-width:480px;">
      <div class="db-modal-head">
        <h2 id="qr-modal-title">Variant QR Label</h2>
        <button id="qr-modal-close" type="button" class="side-close db-modal-x" aria-label="Close QR preview">&times;</button>
      </div>
      <div class="db-modal-body" style="text-align:center;">
        <div class="qr-preview-box">
          <div class="qr-print-brand">BRUTBOX &amp; CO.</div>
          <canvas id="qr-modal-canvas" width="260" height="260" style="max-width:240px;height:auto;border-radius:6px;background:#fff;padding:6px;border:1px solid var(--line);"></canvas>
          <div id="qr-modal-code" class="num" style="font-size:1.15rem;font-weight:700;letter-spacing:0.08em;margin-top:0.5rem;"></div>
          <div id="qr-modal-product" style="font-weight:700;margin-top:0.2rem;"></div>
          <div id="qr-modal-variant" class="muted small"></div>
          <div id="qr-modal-sku" class="muted small num"></div>
        </div>
      </div>
      <div class="db-modal-foot" style="justify-content:center;flex-wrap:wrap;">
        <button id="qr-modal-png" type="button" class="btn btn-ghost btn-sm">Download PNG</button>
        <button id="qr-modal-svg" type="button" class="btn btn-ghost btn-sm">Download SVG</button>
        <button id="qr-modal-print" type="button" class="btn btn-primary btn-sm">Print Label</button>
        <button id="qr-modal-regen" type="button" class="btn btn-danger btn-sm">Regenerate QR</button>
      </div>
    </div>
  </div>

  <!-- Dedicated Print-Only QR Label Sheet (No window.open required) -->
  <section id="qr-print-sheet" class="qr-print-sheet" aria-hidden="true"></section>

  <div id="toast-root" class="toast-root" aria-live="polite"></div>
