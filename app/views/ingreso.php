<?php
$titulo = 'Ingreso';
require APP_ROOT . '/app/views/partials/head.php';

// Estado de la persona frente al evento activo
if (!$evento) {
    $estado = 'sin-evento';
} elseif (!$persona['inscripcion_id']) {
    $estado = 'no-inscrito';
} elseif (!(int) $persona['activa']) {
    $estado = 'desactivada';
} elseif ($persona['ingreso_en'] && $recien) {
    $estado = 'ok';
} elseif ($persona['ingreso_en']) {
    $estado = 'repetido';
} else {
    $estado = 'pendiente';
}
$hora = $persona && $persona['ingreso_en'] ? date('h:i a', strtotime($persona['ingreso_en'])) : '';
?>
  <main class="card form-card ingreso ingreso-<?= Http::e($estado) ?>">
    <?php if ($estado === 'sin-evento'): ?>
      <h1>Sin evento activo</h1>
      <p class="muted">No hay un evento activo. Pide al administrador que active el evento en el panel.</p>
    <?php else: ?>
      <p class="muted small">Evento: <strong><?= Http::e($evento['nombre']) ?></strong></p>

      <?php if ($estado === 'ok'): ?>
        <div class="estado-banner estado-ok">✓ Ingreso registrado · <?= Http::e($hora) ?></div>
      <?php elseif ($estado === 'repetido'): ?>
        <div class="estado-banner estado-alerta">⚠ Ya había ingresado a las <?= Http::e($hora) ?></div>
      <?php elseif ($estado === 'no-inscrito'): ?>
        <div class="estado-banner estado-error">✕ No está inscrita en este evento</div>
      <?php elseif ($estado === 'desactivada'): ?>
        <div class="estado-banner estado-error">✕ Inscripción desactivada para este evento</div>
      <?php endif; ?>

      <dl class="ficha">
        <dt>Nombre</dt><dd><?= Http::e($persona['nombre_completo']) ?></dd>
        <dt>Cédula</dt><dd class="mono"><?= Http::e($persona['cedula']) ?></dd>
        <dt>Comuna / corregimiento</dt><dd><?= Http::e($persona['ubicacion']) ?></dd>
        <?php if ($persona['lider']): ?>
          <dt>Líder</dt><dd><?= Http::e($persona['lider']) ?></dd>
        <?php endif; ?>
      </dl>

      <?php if ($error): ?>
        <p class="mensaje error-msg"><?= Http::e($error) ?></p>
      <?php endif; ?>

      <?php if ($estado === 'pendiente'): ?>
        <p class="muted small">Verifica la cédula con el documento antes de registrar.</p>
        <form method="post" action="<?= Http::e($base . '/i/' . $tokenQr) ?>">
          <input type="hidden" name="accion" value="ingreso">
          <input type="hidden" name="csrf" value="<?= Http::e($csrf) ?>">
          <button class="btn btn-grande" type="submit">Registrar ingreso</button>
        </form>
      <?php endif; ?>
    <?php endif; ?>
    <p class="small mt"><a href="<?= Http::e($base) ?>/ingreso/escanear">Abrir el lector de QR</a></p>
  </main>
</body>
</html>
