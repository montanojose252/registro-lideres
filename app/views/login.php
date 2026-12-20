<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex">
  <title>Administración · Ingreso</title>
  <link rel="stylesheet" href="<?= Http::e($base) ?>/assets/css/styles.css?v=<?= (int) @filemtime(APP_ROOT . '/public/assets/css/styles.css') ?>">
</head>
<body>
  <main class="card form-card">
    <h1>Administración</h1>
    <form method="post" action="<?= Http::e($base) ?>/admin">
      <input type="hidden" name="csrf" value="<?= Http::e($csrf) ?>">
      <div class="field">
        <label for="password">Contraseña</label>
        <input id="password" name="password" type="password" required autocomplete="current-password" autofocus>
      </div>
      <?php if ($error): ?>
        <p class="mensaje error-msg"><?= Http::e($error) ?></p>
      <?php endif; ?>
      <button class="btn" type="submit">Ingresar</button>
    </form>
  </main>
</body>
</html>
