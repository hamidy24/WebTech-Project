<?php
declare(strict_types=1);

$title       = (string) ($pageTitle ?? 'Storeboy | BRUTBOX & CO.');
$description = (string) ($pageDescription ?? 'BRUTBOX & CO. Storeboy QR Inventory System.');
$cls         = (string) ($bodyClass ?? 'sb-body');
$bootVar     = (string) ($bootstrapVar ?? 'BB_STOREBOY');
$bootJson    = (string) ($bootstrapJson ?? '{}');
$scripts     = is_array($extraScripts ?? null) ? $extraScripts : [];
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
  <link rel="stylesheet" href="<?= $e($asset('css/storeboy.css')) ?>" />
</head>
<body class="<?= $e($cls) ?>">
  <?= $content ?? '' ?>

  <script>window.<?= $e($bootVar) ?> = <?= $bootJson !== '' ? $bootJson : '{}' ?>;</script>
<?php if (in_array('vendor/jsQR.js', $scripts, true)): ?>
  <script src="<?= $e($asset('js/vendor/jsQR.js')) ?>"></script>
<?php endif; ?>
  <script src="<?= $e($asset('js/admin-core.js')) ?>"></script>
  <script src="<?= $e($asset('js/storeboy-logic.js')) ?>"></script>
<?php foreach ($scripts as $jsFile): ?>
<?php if ($jsFile === 'vendor/jsQR.js') continue; ?>
  <script src="<?= $e($asset('js/' . ltrim((string) $jsFile, '/'))) ?>"></script>
<?php endforeach; ?>
  <script src="<?= $e($asset('js/theme-mode.js')) ?>"></script>
</body>
</html>
