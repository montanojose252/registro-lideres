<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex">
  <title><?= Http::e($titulo ?? 'Registro') ?></title>
  <link rel="stylesheet" href="<?= Http::e($base) ?>/assets/css/styles.css?v=<?= (int) @filemtime(APP_ROOT . '/public/assets/css/styles.css') ?>">
</head>
<body>
<?php require APP_ROOT . '/app/views/partials/nav.php'; ?>
