<?php
declare(strict_types=1);

use App\Core\View;

$title       = (string) ($pageTitle ?? 'BRUTBOX & CO.');
$description = (string) ($pageDescription ?? "BRUTBOX & CO. Men's Essentials storefront.");
$styles      = is_array($extraStyles ?? null) ? $extraStyles : [];
$scripts     = is_array($extraScripts ?? null) ? $extraScripts : [];
$hasPreview  = in_array('preview.css', $styles, true);
$hasAdminAuth = in_array('admin-auth.js', $scripts, true);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <script>(function(){try{var m=localStorage.getItem("bb_theme");if(!m&&window.matchMedia&&window.matchMedia("(prefers-color-scheme: dark)").matches)m="dark";if(m==="dark")document.documentElement.setAttribute("data-theme","dark");}catch(e){}})();</script>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title><?= $e($title) ?></title>
  <meta name="description" content="<?= $e($description) ?>" />
  <meta property="og:title" content="<?= $e($title) ?>" />
  <meta property="og:description" content="<?= $e($description) ?>" />
  <meta property="og:type" content="website" />
  <meta name="theme-color" content="#1F2D4D" />
  <link rel="icon" type="image/png" sizes="32x32" href="<?= $e($asset('images/brand/favicon-32.png')) ?>" />
  <link rel="icon" type="image/png" sizes="64x64" href="<?= $e($asset('images/brand/favicon-64.png')) ?>" />
  <link rel="apple-touch-icon" href="<?= $e($asset('images/brand/apple-touch-icon.png')) ?>" />
  <link rel="stylesheet" href="<?= $e($asset('css/style.css')) ?>" />
<?php foreach ($styles as $cssFile): ?>
  <link rel="stylesheet" href="<?= $e($asset('css/' . ltrim((string) $cssFile, '/'))) ?>" />
<?php endforeach; ?>
  <link rel="stylesheet" href="<?= $e($asset('css/motion.css')) ?>" />
  <link rel="stylesheet" href="<?= $e($asset('css/dark.css')) ?>" />
</head>
<body>
  <?= View::partial('storefront-header', get_defined_vars()) ?>

  <?= $content ?? '' ?>

  <?= View::partial('storefront-footer', get_defined_vars()) ?>

  <script src="<?= $e($asset('js/store-logic.js')) ?>"></script>
  <script src="<?= $e($asset('js/catalog-data.js')) ?>"></script>
  <script src="<?= $e($asset('js/orders.js')) ?>"></script>
  <script src="<?= $e($asset('js/admin-core.js')) ?>"></script>
<?php if ($hasAdminAuth): ?>
  <script src="<?= $e($asset('js/admin-auth.js')) ?>"></script>
<?php endif; ?>
  <script src="<?= $e($asset('js/main.js')) ?>"></script>
<?php if ($hasPreview): ?>
  <script src="<?= $e($asset('js/preview.js')) ?>"></script>
<?php endif; ?>
<?php foreach ($scripts as $jsFile): ?>
<?php if ($jsFile === 'admin-auth.js') continue; ?>
  <script src="<?= $e($asset('js/' . ltrim((string) $jsFile, '/'))) ?>"></script>
<?php endforeach; ?>
  <script src="<?= $e($asset('js/theme-mode.js')) ?>"></script>
  <script src="<?= $e($asset('js/motion.js')) ?>"></script>
</body>
</html>
