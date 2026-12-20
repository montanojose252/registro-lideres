<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex">
  <title>Código QR · <?= Http::e($lider) ?></title>
  <link rel="stylesheet" href="<?= Http::e($base) ?>/assets/css/styles.css?v=<?= (int) @filemtime(APP_ROOT . '/public/assets/css/styles.css') ?>">
</head>
<body>
  <main class="card form-card qr-page" id="qr-page"
        data-enlace="<?= Http::e($enlace) ?>"
        data-nombre="<?= Http::e($lider) ?>"
        data-id="<?= (int) $id ?>">
    <h1>Código QR</h1>
    <p class="muted">Líder: <strong><?= Http::e($lider) ?></strong></p>
    <img id="qr-img" alt="Código QR del enlace de registro" width="320" height="320">
    <p class="small mono"><?= Http::e($enlace) ?></p>
    <a id="qr-descargar" class="btn">Descargar QR (PNG)</a>
    <p class="muted small">La descarga inicia automáticamente. Si no, usa el botón.</p>
  </main>
  <script src="<?= Http::e($base) ?>/assets/vendor/qrcode.js"></script>
  <script src="<?= Http::e($base) ?>/assets/js/qr-util.js?v=<?= (int) @filemtime(APP_ROOT . '/public/assets/js/qr-util.js') ?>"></script>
  <script src="<?= Http::e($base) ?>/assets/js/qr.js?v=<?= (int) @filemtime(APP_ROOT . '/public/assets/js/qr.js') ?>"></script>
</body>
</html>
