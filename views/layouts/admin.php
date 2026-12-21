<?php
declare(strict_types=1);

$title       = (string) ($pageTitle ?? 'Admin | BRUTBOX & CO.');
$description = (string) ($pageDescription ?? 'BRUTBOX & CO. Store Administration.');
$cls         = (string) ($bodyClass ?? 'admin-login-body');
$control     = !empty($isControlCenter);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <script>(function(){try{var m=localStorage.getItem("bb_theme");if(!m&&window.matchMedia&&window.matchMedia("(prefers-color-scheme: dark)").matches)m="dark";if(m==="dark")document.documentElement.setAttribute("data-theme","dark");}catch(e){}})();</script>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title><?= $e($title) ?></title>
  <meta name="description" content="<?= $e($description) ?>" />
  <meta name="theme-color" content="#182536" />
  <link rel="icon" type="image/png" sizes="32x32" href="<?= $e($asset('images/brand/favicon-32.png')) ?>" />
  <link rel="icon" type="image/png" sizes="64x64" href="<?= $e($asset('images/brand/favicon-64.png')) ?>" />
  <link rel="apple-touch-icon" href="<?= $e($asset('images/brand/apple-touch-icon.png')) ?>" />
  <link rel="stylesheet" href="<?= $e($asset('css/admin.css')) ?>" />
  <link rel="stylesheet" href="<?= $e($asset('css/dark.css')) ?>" />
</head>
<body class="<?= $e($cls) ?>">
  <?= $content ?? '' ?>

<?php if ($control): ?>
  <script src="<?= $e($asset('js/vendor/qrcode.js')) ?>"></script>
<?php endif; ?>
  <script src="<?= $e($asset('js/store-logic.js')) ?>"></script>
<?php if ($control): ?>
  <script src="<?= $e($asset('js/storeboy-logic.js')) ?>"></script>
<?php endif; ?>
  <script src="<?= $e($asset('js/catalog-data.js')) ?>"></script>
  <script src="<?= $e($asset('js/orders.js')) ?>"></script>
  <script src="<?= $e($asset('js/admin-core.js')) ?>"></script>
  <script src="<?= $e($asset('js/admin-auth.js')) ?>"></script>
<?php if ($control): ?>
  <script src="<?= $e($asset('js/product-studio.js')) ?>"></script>
  <script src="<?= $e($asset('js/admin.js')) ?>"></script>
<?php endif; ?>
  <script src="<?= $e($asset('js/theme-mode.js')) ?>"></script>
</body>
</html>
