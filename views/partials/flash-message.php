<?php
declare(strict_types=1);

$msg = trim((string) ($errorMessage ?? ($flashMessage ?? '')));
$kind = (string) ($flashKind ?? 'danger');
?>
<?php if ($msg !== ''): ?>
  <div class="alert alert-<?= $e($kind) ?>" role="alert"><?= $e($msg) ?></div>
<?php endif; ?>
