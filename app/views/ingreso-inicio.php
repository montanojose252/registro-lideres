<?php $titulo = 'Ingreso'; require APP_ROOT . '/app/views/partials/head.php'; ?>
  <main class="card form-card">
    <h1>Personal de ingreso</h1>
    <?php if (!$evento): ?>
      <p class="muted">No hay un evento activo. Pide al administrador que active el evento del día.</p>
    <?php else: ?>
      <p class="muted small">Evento: <strong><?= Http::e($evento['nombre']) ?></strong> · Sesión: <strong><?= Http::e($usuario) ?></strong></p>
      <a class="btn btn-grande btn-escanear" href="<?= Http::e($base) ?>/ingreso/escanear">Escanear boletos</a>
      <div class="kpis">
        <div class="kpi">
          <span class="kpi-label">Ingresados</span>
          <span class="kpi-value"><?= (int) $resumen['ingresados'] ?> <small>de <?= (int) $resumen['inscritos'] ?></small></span>
        </div>
        <div class="kpi">
          <span class="kpi-label">Faltan por ingresar</span>
          <span class="kpi-value"><?= max(0, (int) $resumen['inscritos'] - (int) $resumen['ingresados']) ?></span>
        </div>
      </div>
      <h2>Cómo registrar un ingreso</h2>
      <ol class="pasos">
        <li>Toca <strong>Escanear boletos</strong> y permite el uso de la cámara (solo la primera vez).</li>
        <li>Apunta al QR del boleto. Aparece la ficha de la persona.</li>
        <li>Compara la <strong>cédula</strong> de la ficha con el documento.</li>
        <li>Si coincide, toca <strong>Registrar ingreso</strong>. El lector vuelve solo a la cámara para el siguiente.</li>
      </ol>
      <p class="muted small">Recarga esta página para ver los números actualizados.</p>
    <?php endif; ?>
  </main>
</body>
</html>
