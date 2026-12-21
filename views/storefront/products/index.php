<?php
declare(strict_types=1);
?>
  <main id="main" class="container shop-wrap">
    <section class="page-hero" style="padding-bottom: 1.2rem;">
      <p class="breadcrumb"><a href="<?= $e($url('')) ?>">Home</a> / Shop</p>
      <figure class="shop-banner-wide">
        <img src="<?= $e($asset('images/banner/shop-banner.jpg')) ?>" alt="BRUTBOX &amp; CO. curated men's haberdashery showcase" />
        <figcaption>
          <span>Full 2026 Collection</span>
          Everyday essentials, three shades of each
        </figcaption>
      </figure>
      <h1>The Essentials Catalogue</h1>
      <p>Filter by category, search by fabric or style, sort by price or rating, or hover any piece to open Quick View.</p>
    </section>

    <section aria-label="Catalogue controls">
      <div class="shop-toolbar">
        <div class="field">
          <label for="shop-search">Search products</label>
          <input id="shop-search" type="search" placeholder="Search by name, fabric, or category (e.g. silk, modal, wallet)..." />
        </div>
        <div class="field">
          <label for="shop-sort">Sort by</label>
          <select id="shop-sort">
            <option value="featured">Featured</option>
            <option value="price-asc">Price: Low to High</option>
            <option value="price-desc">Price: High to Low</option>
            <option value="newest">Newest</option>
            <option value="top-rated">Top rated</option>
          </select>
        </div>
        <div id="shop-count" class="shop-count num" role="status">Loading&hellip;</div>
      </div>

      <div id="shop-chips" class="shop-chips-row" role="navigation" aria-label="Category filters"></div>
    </section>

    <div id="shop-root"></div>
  </main>
