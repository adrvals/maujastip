<!doctype html>
<html lang="id"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title ?: '') ?> · <?= e(Settings::get('business_name')) ?></title>
<meta name="robots" content="noindex">
<link rel="stylesheet" href="<?= e(Util::asset('assets/app.css')) ?>?v=<?= APP_VERSION ?>.<?= Util::mt('assets/app.css') ?>">
<?php if (is_file(PUBLIC_PATH . '/assets/admin-journey.css')): ?><link rel="stylesheet" href="<?= e(Util::asset('assets/admin-journey.css')) ?>?v=<?= APP_VERSION ?>.<?= Util::mt('assets/admin-journey.css') ?>"><?php endif; ?>
</head><body class="halaman-kosong">
<main class="content" id="isi" style="max-width:900px;margin:0 auto">
  <?php foreach (Util::takeFlash() as $f): ?>
    <div class="alert alert-<?= e($f['type'] === 'error' ? 'error' : ($f['type'] === 'warn' ? 'warn' : 'ok')) ?>"><?= $f['msg'] ?></div>
  <?php endforeach; ?>
  <?= $content ?>
</main>
<script src="<?= e(Util::asset('assets/app.js')) ?>?v=<?= APP_VERSION ?>.<?= Util::mt('assets/app.js') ?>"></script>
</body></html>
