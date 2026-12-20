<?php $titulo = 'Lector de QR'; require APP_ROOT . '/app/views/partials/head.php'; ?>
  <main class="lector" id="lector"
        data-api="<?= Http::e($base . '/api/ingreso/') ?>"
        data-csrf="<?= Http::e($csrf) ?>"
        data-inicio="<?= Http::e($base . '/ingreso/escanear') ?>">
    <header class="lector-barra">
      <a href="<?= Http::e($base) ?>/ingreso" class="btn btn-sm btn-ghost">‹ Inicio</a>
      <span class="small muted"><?= Http::e($usuario) ?><?= $evento ? ' · ' . Http::e($evento['nombre']) : '' ?></span>
    </header>

    <?php if (!$evento): ?>
      <div class="card"><p class="estado-banner estado-error">No hay un evento activo. Avisa al coordinador.</p></div>
    <?php else: ?>
      <div class="lector-camara" id="camara">
        <video id="video" playsinline muted></video>
        <div class="lector-marco" aria-hidden="true"></div>
        <p id="estado-camara" class="lector-estado">Apunta la cámara al código QR del boleto</p>
      </div>
      <button id="btn-activar" class="btn btn-grande" type="button" hidden>Activar cámara</button>

      <section id="resultado" class="card lector-resultado" hidden aria-live="polite">
        <div id="res-banner" class="estado-banner"></div>
        <dl class="ficha" id="res-ficha">
          <dt>Nombre</dt><dd id="res-nombre"></dd>
          <dt>Cédula</dt><dd id="res-cedula" class="mono"></dd>
          <dt>Comuna / corregimiento</dt><dd id="res-ubicacion"></dd>
          <dt>Líder</dt><dd id="res-lider"></dd>
        </dl>
        <p id="res-ayuda" class="muted small"></p>
        <button id="btn-registrar" class="btn btn-grande" type="button" hidden>Registrar ingreso</button>
        <button id="btn-siguiente" class="btn btn-grande btn-ghost" type="button">Escanear siguiente</button>
      </section>
    <?php endif; ?>
  </main>
  <script src="<?= Http::e($base) ?>/assets/vendor/jsQR.js"></script>
  <script src="<?= Http::e($base) ?>/assets/js/api-util.js?v=<?= (int) @filemtime(APP_ROOT . '/public/assets/js/api-util.js') ?>"></script>
  <script src="<?= Http::e($base) ?>/assets/js/lector.js?v=<?= (int) @filemtime(APP_ROOT . '/public/assets/js/lector.js') ?>"></script>
</body>
</html>
