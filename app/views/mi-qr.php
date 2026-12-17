<?php $titulo = 'Recuperar mi QR'; require APP_ROOT . '/app/views/partials/head.php'; ?>
  <main class="card form-card">
    <h1>Recuperar mi código QR</h1>
    <p class="muted">Escribe la cédula y el celular con los que te registraste.</p>
    <form id="form-mi-qr" novalidate data-endpoint="<?= Http::e($base . '/api/mi-qr') ?>">
      <div class="field">
        <label for="cedula">Cédula</label>
        <input id="cedula" name="cedula" required maxlength="13" inputmode="numeric">
      </div>
      <div class="field">
        <label for="telefono">Celular</label>
        <input id="telefono" name="telefono" type="tel" required maxlength="16" inputmode="numeric" placeholder="3001234567">
      </div>
      <button class="btn" type="submit">Buscar mi QR</button>
      <p id="mensaje" class="mensaje" role="status" aria-live="polite"></p>
    </form>
    <?php require APP_ROOT . '/app/views/partials/qr-persona.php'; ?>
  </main>
  <script src="<?= Http::e($base) ?>/assets/vendor/qrcode.js"></script>
  <script src="<?= Http::e($base) ?>/assets/js/qr-util.js?v=<?= (int) @filemtime(APP_ROOT . '/public/assets/js/qr-util.js') ?>"></script>
  <script src="<?= Http::e($base) ?>/assets/js/api-util.js?v=<?= (int) @filemtime(APP_ROOT . '/public/assets/js/api-util.js') ?>"></script>
  <script src="<?= Http::e($base) ?>/assets/js/mi-qr.js?v=<?= (int) @filemtime(APP_ROOT . '/public/assets/js/mi-qr.js') ?>"></script>
</body>
</html>
