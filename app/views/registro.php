<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex">
  <title>Registro</title>
  <link rel="stylesheet" href="<?= Http::e($base) ?>/assets/css/styles.css?v=<?= (int) @filemtime(APP_ROOT . '/public/assets/css/styles.css') ?>">
</head>
<body>
<?php require APP_ROOT . '/app/views/partials/nav.php'; ?>
  <main class="card form-card">
    <h1>Formulario de registro</h1>
    <!-- Escape de salida: el nombre del líder viene de la BD y se imprime con Http::e() -->
    <?php if ($lider !== null): ?>
      <p class="muted">Registro gestionado por <strong><?= Http::e($lider) ?></strong></p>
    <?php endif; ?>
    <p class="muted small">Evento: <strong><?= Http::e($evento) ?></strong> ·
      ¿Ya te registraste? <a href="<?= Http::e($base) ?>/mi-qr">Recuperar mi QR</a></p>

    <form id="form-registro" novalidate
          data-endpoint="<?= Http::e($base . $endpoint) ?>">
      <?php if (!empty($lideres)): ?>
        <!-- Formulario general: la persona busca y elige su líder (solo aparecen líderes con cupo en el evento activo) -->
        <div class="field">
          <label for="lider_buscar">Líder *</label>
          <!-- Lista desplegable con búsqueda: al escribir se muestran solo los líderes que coinciden -->
          <div class="combo">
            <input id="lider_buscar" type="text" role="combobox" aria-autocomplete="list" aria-expanded="false"
                   aria-controls="lider_lista" placeholder="Escribe o selecciona tu líder" autocomplete="off">
            <input type="hidden" id="lider_id" name="lider_id" value="">
            <ul id="lider_lista" class="combo-lista" role="listbox" hidden>
              <?php foreach ($lideres as $l): ?>
                <li role="option" data-id="<?= (int) $l['id'] ?>"><?= Http::e($l['nombre']) ?></li>
              <?php endforeach; ?>
            </ul>
          </div>
          <small class="error" data-for="lider_id"></small>
        </div>
      <?php endif; ?>
      <div class="field">
        <label for="nombre_completo">Nombre completo *</label>
        <input id="nombre_completo" name="nombre_completo" required maxlength="120" autocomplete="name">
        <small class="error" data-for="nombre_completo"></small>
      </div>
      <div class="field">
        <label for="cedula">Cédula *</label>
        <input id="cedula" name="cedula" required maxlength="13" inputmode="numeric" placeholder="Solo números">
        <small class="error" data-for="cedula"></small>
      </div>
      <div class="field">
        <label for="telefono">Teléfono celular *</label>
        <input id="telefono" name="telefono" type="tel" required maxlength="16" inputmode="numeric"
               autocomplete="tel-national" placeholder="3001234567">
        <small class="error" data-for="telefono"></small>
      </div>
      <div class="field">
        <label for="direccion">Dirección *</label>
        <input id="direccion" name="direccion" required maxlength="150" autocomplete="street-address"
               placeholder="Ej.: Calle 5 # 38-25">
        <small class="error" data-for="direccion"></small>
      </div>
      <div class="field">
        <label for="ubicacion_id">Comuna o corregimiento *</label>
        <select id="ubicacion_id" name="ubicacion_id" required>
          <option value="">Selecciona una opción</option>
          <?php foreach (['comuna' => 'Comunas (zona urbana)', 'corregimiento' => 'Corregimientos (zona rural)'] as $tipo => $grupo): ?>
            <optgroup label="<?= Http::e($grupo) ?>">
              <?php foreach ($ubicaciones as $u): if ($u['tipo'] !== $tipo) { continue; } ?>
                <option value="<?= (int) $u['id'] ?>"><?= Http::e($u['nombre']) ?></option>
              <?php endforeach; ?>
            </optgroup>
          <?php endforeach; ?>
        </select>
        <small class="error" data-for="ubicacion_id"></small>
      </div>
      <div class="field">
        <label for="correo">Correo electrónico (opcional)</label>
        <input id="correo" name="correo" type="email" maxlength="120" autocomplete="email">
        <small class="error" data-for="correo"></small>
      </div>

      <div class="field consentimiento">
        <details>
          <summary>Leer autorización de tratamiento de datos personales</summary>
          <div class="texto-legal"><?php require APP_ROOT . '/app/views/partials/autorizacion-datos.php'; ?></div>
        </details>
        <label class="check">
          <input id="acepta_tratamiento" name="acepta_tratamiento" type="checkbox" required>
          <span>He leído y autorizo el tratamiento de mis datos personales. *</span>
        </label>
        <small class="error" data-for="acepta_tratamiento"></small>
      </div>

      <button type="submit" class="btn">Registrarme</button>
      <p id="mensaje" class="mensaje" role="status" aria-live="polite"></p>
    </form>
    <?php require APP_ROOT . '/app/views/partials/qr-persona.php'; ?>
  </main>
  <script src="<?= Http::e($base) ?>/assets/vendor/qrcode.js"></script>
  <script src="<?= Http::e($base) ?>/assets/js/qr-util.js?v=<?= (int) @filemtime(APP_ROOT . '/public/assets/js/qr-util.js') ?>"></script>
  <script src="<?= Http::e($base) ?>/assets/js/api-util.js?v=<?= (int) @filemtime(APP_ROOT . '/public/assets/js/api-util.js') ?>"></script>
  <script src="<?= Http::e($base) ?>/assets/js/registro.js?v=<?= (int) @filemtime(APP_ROOT . '/public/assets/js/registro.js') ?>"></script>
</body>
</html>
