<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex">
  <title>Registro</title>
  <link rel="stylesheet" href="<?= Http::e($base) ?>/assets/css/styles.css">
</head>
<body>
  <main class="card form-card">
    <h1>Formulario de registro</h1>
    <!-- Escape de salida: el nombre del líder viene de la BD y se imprime con Http::e() -->
    <p class="muted">Registro gestionado por <strong><?= Http::e($lider) ?></strong></p>

    <form id="form-registro" novalidate
          data-endpoint="<?= Http::e($base . '/api/registro/' . $token) ?>">
      <div class="field">
        <label for="nombres">Nombres *</label>
        <input id="nombres" name="nombres" required maxlength="60" autocomplete="given-name"
               pattern="[\p{L}][\p{L} '.\-]*">
        <small class="error" data-for="nombres"></small>
      </div>
      <div class="field">
        <label for="apellidos">Apellidos *</label>
        <input id="apellidos" name="apellidos" required maxlength="60" autocomplete="family-name"
               pattern="[\p{L}][\p{L} '.\-]*">
        <small class="error" data-for="apellidos"></small>
      </div>
      <div class="field">
        <label for="numero_documento">Número de documento *</label>
        <input id="numero_documento" name="numero_documento" required maxlength="15"
               pattern="[A-Za-z0-9]{5,15}" inputmode="numeric">
        <small class="error" data-for="numero_documento"></small>
      </div>
      <div class="field">
        <label for="telefono">Teléfono *</label>
        <input id="telefono" name="telefono" type="tel" required maxlength="16"
               pattern="\+?[0-9]{7,15}" autocomplete="tel">
        <small class="error" data-for="telefono"></small>
      </div>
      <div class="field">
        <label for="correo">Correo electrónico</label>
        <input id="correo" name="correo" type="email" maxlength="120" autocomplete="email">
        <small class="error" data-for="correo"></small>
      </div>

      <button type="submit" class="btn">Registrarme</button>
      <p id="mensaje" class="mensaje" role="status" aria-live="polite"></p>
    </form>
  </main>
  <script src="<?= Http::e($base) ?>/assets/js/registro.js"></script>
</body>
</html>
