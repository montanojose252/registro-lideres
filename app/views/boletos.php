<?php $titulo = 'Boletos de entrada'; require APP_ROOT . '/app/views/partials/head.php'; ?>
  <main class="card form-card boletos-card" id="boletos" data-endpoint="<?= Http::e($base . $endpoint) ?>">
    <h1>Boletos de entrada</h1>
    <p id="boletos-evento" class="muted small"></p>
    <input id="boletos-buscar" type="search" class="buscador" placeholder="Buscar por líder o nombre" autocomplete="off"
           aria-label="Buscar por líder o nombre">
    <div id="boletos-lista" class="boletos-lista"></div>
    <p id="mensaje" class="mensaje" role="status" aria-live="polite"></p>
    <p class="muted small mt">Cada boleto es personal: envíalo solo a la persona inscrita. Recarga la página para ver los inscritos más recientes.</p>
  </main>
  <script src="<?= Http::e($base) ?>/assets/vendor/qrcode.js"></script>
  <script src="<?= Http::e($base) ?>/assets/js/qr-util.js?v=<?= (int) @filemtime(APP_ROOT . '/public/assets/js/qr-util.js') ?>"></script>
  <script src="<?= Http::e($base) ?>/assets/js/api-util.js?v=<?= (int) @filemtime(APP_ROOT . '/public/assets/js/api-util.js') ?>"></script>
  <script src="<?= Http::e($base) ?>/assets/js/boletos.js?v=<?= (int) @filemtime(APP_ROOT . '/public/assets/js/boletos.js') ?>"></script>
</body>
</html>
