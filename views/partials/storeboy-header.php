<?php
declare(strict_types=1);

$staff = is_array($safeStoreboy ?? null) ? $safeStoreboy : [];
$staffName = (string) ($staff['fullName'] ?? 'Warehouse Storeboy');
$staffCode = (string) ($staff['storeboyCode'] ?? 'STOREBOY1');
?>
  <header class="sb-header">
    <div class="sb-header-inner">
      <div class="sb-brand-block">
        <img class="sb-brand-logo" src="<?= $e($asset('images/brand/logo.png')) ?>" alt="BRUTBOX &amp; CO." width="38" height="38" />
        <div>
          <div class="sb-brand-title">
            <span>BRUTBOX &amp; CO.</span>
            <span class="sb-role-tag">STOREBOY</span>
          </div>
          <span class="sb-staff-sub"><?= $e($staffName) ?> &middot; <span class="sb-mono"><?= $e($staffCode) ?></span></span>
        </div>
      </div>
      <div class="sb-header-actions">
        <div class="admin-side-theme" style="padding:0;"></div>
        <button id="sb-logout-btn" type="button" class="sb-btn sb-btn-sm sb-btn-logout">Logout</button>
      </div>
    </div>
  </header>
