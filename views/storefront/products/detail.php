<?php
declare(strict_types=1);
?>
  <main id="main" class="container pdp-wrap" data-product-id="<?= $e((string) ($productId ?? '')) ?>">
    <p class="breadcrumb">
      <a href="<?= $e($url('')) ?>">Home</a> /
      <a href="<?= $e($url('products')) ?>">Shop</a> /
      <a id="pdp-bc-cat" href="<?= $e($url('products')) ?>">Category</a> /
      <span id="pdp-bc-name">Product</span>
    </p>
    <div id="pdp-mount"></div>
  </main>
