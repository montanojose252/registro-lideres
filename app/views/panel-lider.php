<?php
$titulo = 'Mi panel · ' . $lider['nombre'];
require APP_ROOT . '/app/views/partials/head.php';
$activas = array_filter($personas, static fn ($p) => (int) $p['activa'] === 1);
$inscritos = count($activas);
$ingresados = count(array_filter($activas, static fn ($p) => $p['ingreso_en'] !== null));
$textosAviso = [
    'ok-desactivar'            => ['ok', 'Persona desactivada: ya no cuenta y liberó un cupo para su reemplazo.'],
    'ok-reactivar'             => ['ok', 'Persona reactivada.'],
    'ya_ingreso-desactivar'    => ['error', 'Esa persona ya ingresó al evento; no se puede desactivar.'],
    'cupo_lleno-reactivar'     => ['error', 'No tienes cupo disponible para reactivarla. Desactiva a otra persona o pide ampliar tu cupo.'],
    'no_encontrada-desactivar' => ['error', 'No se encontró la inscripción en el evento activo.'],
    'no_encontrada-reactivar'  => ['error', 'No se encontró la inscripción en el evento activo.'],
];
$aviso = $textosAviso[$aviso ?? ''] ?? null;
?>
  <main class="card form-card panel-lider">
    <h1><?= Http::e($lider['nombre']) ?></h1>

    <?php if (!$evento): ?>
      <p class="muted">No hay un evento activo en este momento.</p>
    <?php else: ?>
      <p class="muted small">Evento activo: <strong><?= Http::e($evento['nombre']) ?></strong></p>
      <?php if ($aviso): ?>
        <p class="mensaje <?= $aviso[0] === 'ok' ? 'ok-msg' : 'error-msg' ?>"><?= Http::e($aviso[1]) ?></p>
      <?php endif; ?>
      <div class="kpis">
        <div class="kpi">
          <span class="kpi-label">Ingresados</span>
          <span class="kpi-value"><?= $ingresados ?> <small>de <?= $inscritos ?></small></span>
        </div>
        <div class="kpi">
          <span class="kpi-label">Inscritos / cupo</span>
          <span class="kpi-value"><?= $inscritos ?> <small>de <?= (int) $lider['cupo'] ?></small></span>
        </div>
      </div>

      <?php if ($personas): ?>
        <table>
          <thead><tr><th>Persona</th><th>Ingreso</th><th></th></tr></thead>
          <tbody>
            <?php foreach ($personas as $p): $activa = (int) $p['activa'] === 1; ?>
              <tr class="<?= $activa ? '' : 'fila-inactiva' ?>">
                <td><?= Http::e($p['nombre_completo']) ?></td>
                <td>
                  <?php if (!$activa): ?>
                    <span class="badge badge-off">Desactivada</span>
                  <?php elseif ($p['ingreso_en']): ?>
                    <span class="badge badge-on">✓ <?= Http::e(date('h:i a', strtotime($p['ingreso_en']))) ?></span>
                  <?php else: ?>
                    <span class="badge badge-off">Pendiente</span>
                  <?php endif; ?>
                </td>
                <td>
                  <?php if (!$p['ingreso_en']): ?>
                    <form method="post" class="form-estado"
                          action="<?= Http::e($base . '/lider/' . $token . '/inscripciones/' . (int) $p['inscripcion_id']) ?>"
                          data-nombre="<?= Http::e($p['nombre_completo']) ?>">
                      <input type="hidden" name="accion" value="<?= $activa ? 'desactivar' : 'reactivar' ?>">
                      <button class="btn btn-sm btn-ghost" type="submit"><?= $activa ? 'Desactivar' : 'Reactivar' ?></button>
                    </form>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      <?php else: ?>
        <p class="muted">Aún no tienes personas inscritas en este evento.</p>
      <?php endif; ?>
    <?php endif; ?>

    <?php $anteriores = array_filter($eventos, static fn ($e) => !(int) $e['activo']); ?>
    <?php if ($anteriores): ?>
      <h2 class="mt">Eventos anteriores</h2>
      <table>
        <thead><tr><th>Evento</th><th class="num">Ingresados</th><th class="num">Inscritos</th></tr></thead>
        <tbody>
          <?php foreach ($anteriores as $e): ?>
            <tr>
              <td><?= Http::e($e['nombre']) ?></td>
              <td class="num"><?= (int) $e['ingresados'] ?></td>
              <td class="num"><?= (int) $e['inscritos'] ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
    <p class="muted small mt">Si alguien no puede asistir, desactívalo para liberar su cupo e inscribir a quien lo reemplace con tu enlace.
      Actualiza la página para ver los ingresos más recientes.</p>
  </main>
  <script src="<?= Http::e($base) ?>/assets/js/panel-lider.js?v=<?= (int) @filemtime(APP_ROOT . '/public/assets/js/panel-lider.js') ?>"></script>
</body>
</html>
