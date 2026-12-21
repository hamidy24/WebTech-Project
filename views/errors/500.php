<?php
declare(strict_types=1);

$msg = (string) ($message ?? 'An unexpected server error occurred.');
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <script>(function(){try{var m=localStorage.getItem("bb_theme");if(!m&&window.matchMedia&&window.matchMedia("(prefers-color-scheme: dark)").matches)m="dark";if(m==="dark")document.documentElement.setAttribute("data-theme","dark");}catch(e){}})();</script>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title><?= $e((string) ($pageTitle ?? 'Server Error | BRUTBOX & CO.')) ?></title>
  <link rel="icon" type="image/png" sizes="32x32" href="<?= $e($asset('images/brand/favicon-32.png')) ?>" />
  <link rel="stylesheet" href="<?= $e($asset('css/style.css')) ?>" />
  <link rel="stylesheet" href="<?= $e($asset('css/dark.css')) ?>" />
</head>
<body>
  <main class="container" style="padding:4.5rem 1.25rem;max-width:680px;margin:0 auto;">
    <section class="panel-card" style="padding:2rem;">
      <p class="eyebrow dark">HTTP 500</p>
      <h1 style="margin-top:0.35rem;">System Error</h1>
      <p class="muted"><?= $e($msg) ?></p>
      <div style="display:flex;gap:0.75rem;flex-wrap:wrap;margin-top:1.25rem;">
        <a class="btn btn-primary" href="<?= $e($url('')) ?>">Retry storefront</a>
      </div>
    </section>
  </main>
</body>
</html>
