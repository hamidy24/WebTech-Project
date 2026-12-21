<?php
declare(strict_types=1);
?>
  <main id="main">
    <section class="hero">
      <div class="container hero-grid">
        <div class="hero-copy">
          <p class="eyebrow">Dhaka Haberdashery &middot; 60 Essentials</p>
          <h1>Refined daily layers, <em>tailored to endure.</em></h1>
          <p>From combed cotton underwear and ribbed dress socks to pure mulberry silk bow ties, full-grain wallets, and travel eyewear cases.</p>
          <div class="hero-buttons">
            <a class="btn btn-gold" href="<?= $e($url('products')) ?>">Shop collection</a>
            <a class="hero-text-link" href="<?= $e($url('track')) ?>">Track your parcel</a>
          </div>
          <div class="hero-stat">
            <div><strong class="num">60</strong> Styles</div>
            <i aria-hidden="true"></i>
            <div><strong class="num">3</strong> Shades each</div>
            <i aria-hidden="true"></i>
            <div><strong class="num">৳120</strong> Flat shipping</div>
          </div>
        </div>
        <figure class="hero-banner">
          <img src="<?= $e($asset('images/banner/hero.jpg')) ?>" alt="BRUTBOX &amp; CO. tailored men's essentials flatlay" width="800" height="600" />
          <figcaption>
            <span>2026 Tailored Edit</span>
            <strong>Everyday Wardrobe Foundations</strong>
          </figcaption>
        </figure>
      </div>
    </section>

    <div class="promise-bar">
      <div class="container promise-inner">
        <span>Free Delivery Over ৳3,000</span>
        <span>In stock by size</span>
        <span>14-Day Unworn Exchange</span>
        <span>Cash, bKash, Nagad &amp; Card</span>
      </div>
    </div>

    <section class="section container">
      <div class="section-heading">
        <div>
          <p class="eyebrow dark">Six Focused Disciplines</p>
          <h2>Shop by category</h2>
        </div>
        <a class="text-arrow" href="<?= $e($url('products')) ?>">Explore the collection &rarr;</a>
      </div>
      <div class="category-grid">
        <a class="category-tile category-tile--photo" href="<?= $e($url('products?cat=underwear')) ?>" data-reveal>
          <span class="category-tile-img"><img src="<?= $e($asset('images/products/underwear/uw-03.jpg')) ?>" alt="Classic men's modal boxer briefs and underwear collection" loading="lazy" /></span>
          <span class="category-tile-body">
            <span class="category-index">01 &middot; 10 STYLES</span>
            <strong>Underwear</strong>
            <small>Modal trunks, boxer briefs &amp; ribbed undershirts</small>
            <span class="category-arrow">&rarr;</span>
          </span>
        </a>
        <a class="category-tile category-tile--photo" href="<?= $e($url('products?cat=bow-ties')) ?>" data-reveal>
          <span class="category-tile-img"><img src="<?= $e($asset('images/products/bow-ties/bt-01.webp')) ?>" alt="Silk Bow Ties collection" loading="lazy" /></span>
          <span class="category-tile-body">
            <span class="category-index">02 &middot; 10 STYLES</span>
            <strong>Bow Ties</strong>
            <small>Self-tie silk barathea, velvet &amp; jacquard ties</small>
            <span class="category-arrow">&rarr;</span>
          </span>
        </a>
        <a class="category-tile category-tile--photo" href="<?= $e($url('products?cat=pocket-squares')) ?>" data-reveal>
          <span class="category-tile-img"><img src="<?= $e($asset('images/products/pocket-squares/ps-01.jpg')) ?>" alt="Pocket Squares collection" loading="lazy" /></span>
          <span class="category-tile-body">
            <span class="category-index">03 &middot; 10 STYLES</span>
            <strong>Pocket Squares</strong>
            <small>Hand-rolled Italian silk &amp; crisp Irish linen</small>
            <span class="category-arrow">&rarr;</span>
          </span>
        </a>
        <a class="category-tile category-tile--photo" href="<?= $e($url('products?cat=socks')) ?>" data-reveal>
          <span class="category-tile-img"><img src="<?= $e($asset('images/products/socks/sk-01.jpg')) ?>" alt="Men's Socks collection" loading="lazy" /></span>
          <span class="category-tile-body">
            <span class="category-index">04 &middot; 10 STYLES</span>
            <strong>Men's Socks</strong>
            <small>Combed crew, merino calf &amp; no-show loafers</small>
            <span class="category-arrow">&rarr;</span>
          </span>
        </a>
        <a class="category-tile category-tile--photo" href="<?= $e($url('products?cat=wallets')) ?>" data-reveal>
          <span class="category-tile-img"><img src="<?= $e($asset('images/products/wallets/wl-01.webp')) ?>" alt="Leather Wallets collection" loading="lazy" /></span>
          <span class="category-tile-body">
            <span class="category-index">05 &middot; 10 STYLES</span>
            <strong>Wallets</strong>
            <small>Full-grain leather bifolds, cardholders &amp; clips</small>
            <span class="category-arrow">&rarr;</span>
          </span>
        </a>
        <a class="category-tile category-tile--photo" href="<?= $e($url('products?cat=eyeglass-cases')) ?>" data-reveal>
          <span class="category-tile-img"><img src="<?= $e($asset('images/products/eyeglass-cases/ec-01.webp')) ?>" alt="Eyeglass Cases collection" loading="lazy" /></span>
          <span class="category-tile-body">
            <span class="category-index">06 &middot; 10 STYLES</span>
            <strong>Eyeglass Cases</strong>
            <small>Suede-lined hardshells, slim sleeves &amp; rolls</small>
            <span class="category-arrow">&rarr;</span>
          </span>
        </a>
      </div>
    </section>

    <section class="section container" style="padding-top: 0;">
      <article class="campaign-banner" data-reveal>
        <img src="<?= $e($asset('images/banner/campaign-atelier.jpg')) ?>" alt="Tailored deep navy blazer beside a burgundy silk bow tie, ivory linen pocket square, and brass cufflinks" loading="lazy" />
        <div class="campaign-banner-copy">
          <p class="eyebrow">Atelier Capsule &middot; Silk &amp; Eveningwear</p>
          <h2>Formal finishings crafted in 16-momme silk.</h2>
          <p>Pair self-tie mulberry silk bow ties with hand-rolled Irish linen pocket squares for weddings, boardrooms, and evening gatherings.</p>
          <a class="btn btn-gold" href="<?= $e($url('products?cat=bow-ties')) ?>">Explore Bow Ties &amp; Squares</a>
        </div>
      </article>
    </section>

    <section class="section section-muted">
      <div class="container">
        <div class="section-heading">
          <div>
            <p class="eyebrow dark">Fresh from Banani Atelier</p>
            <h2>New arrivals</h2>
          </div>
          <a class="text-arrow" href="<?= $e($url('products?cat=all')) ?>">Browse full edit &rarr;</a>
        </div>
        <div id="home-new-arrivals" class="shop-grid"></div>
      </div>
    </section>

    <section class="section container">
      <div class="section-heading">
        <div>
          <p class="eyebrow dark">Customer Favourites</p>
          <h2>Best sellers</h2>
        </div>
        <a class="text-arrow" href="<?= $e($url('products')) ?>">View all best sellers &rarr;</a>
      </div>
      <div id="home-best-sellers" class="shop-grid"></div>
    </section>

    <section class="section container" style="padding-top: 0;">
      <div class="promo-banners">
        <a class="promo-card" href="<?= $e($url('products?cat=wallets')) ?>" data-reveal>
          <img src="<?= $e($asset('images/banner/banner-leather.jpg')) ?>" alt="Full-grain cognac and obsidian leather wallets beside a navy suede-lined eyewear case on dark walnut" loading="lazy" />
          <div class="promo-card-body">
            <p class="eyebrow">Benchmade Leathercraft</p>
            <h3>Full-Grain Wallets &amp; Eyewear Cases</h3>
            <p>Vegetable-tanned bifolds and structured hardshell cases lined in brushed navy suede.</p>
            <span class="promo-cta">Shop leather essentials &rarr;</span>
          </div>
        </a>
        <a class="promo-card" href="<?= $e($url('products?cat=underwear')) ?>" data-reveal>
          <img src="<?= $e($asset('images/banner/banner-essentials.jpg')) ?>" alt="Folded obsidian black and royal navy modal boxer briefs with ribbed merino dress socks beside a navy gift box" loading="lazy" />
          <div class="promo-card-body">
            <p class="eyebrow">Everyday Rotation Box</p>
            <h3>Modal Underwear &amp; Merino Socks</h3>
            <p>Breathable combed cotton trunks paired with reinforced over-the-calf dress socks.</p>
            <span class="promo-cta">Build daily essentials &rarr;</span>
          </div>
        </a>
      </div>

      <div class="editorial-banner" data-reveal>
        <div>
          <p class="eyebrow">Welcome Offer &middot; Save up to ৳500</p>
          <h2>Use WELCOME10 or BRUT20 in your bag.</h2>
          <p>Take 10% off orders over ৳1,000 with WELCOME10, ৳500 off over ৳2,500 with BRUT20, or waive shipping over ৳500 with FREESHIP.</p>
        </div>
        <a class="btn btn-gold" href="<?= $e($url('products')) ?>">Build your box</a>
      </div>
    </section>

    <section class="section section-muted">
      <div class="container values-grid">
        <div data-reveal>
          <span class="value-num">01</span>
          <h3>Honest materials</h3>
          <p>Austrian modal, long-staple combed cotton, full-grain vegetable-tanned hides, and 16-momme silk chosen for daily durability.</p>
        </div>
        <div data-reveal>
          <span class="value-num">02</span>
          <h3>Accurate stock</h3>
          <p>Stock is counted per colour and size. When a size is running low, the remaining count is shown before you check out.</p>
        </div>
        <div data-reveal>
          <span class="value-num">03</span>
          <h3>Nationwide dispatch</h3>
          <p>Flat ৳120 shipping anywhere in Bangladesh, free above ৳3,000, with 6-step tracking from Banani warehouse to doorstep.</p>
        </div>
      </div>
    </section>
  </main>
