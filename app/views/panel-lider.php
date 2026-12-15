<?php
$titulo = 'Mi panel · ' . $lider['nombre'];
require APP_ROOT . '/app/views/partials/head.php';
$inscritos = count($personas);
$ingresados = count(array_filter($personas, static fn ($p) => $p['ingreso_en'] !== null));
?>
  <main class="card form-card panel-lider">
    <h1><?= Http::e($lider['nombre']) ?></h1>

    <?php if (!$evento): ?>
      <p class="muted">No hay un evento activo en este momento.</p>
    <?php else: ?>
      <p class="muted small">Evento activo: <strong><?= Http::e($evento['nombre']) ?></strong></p>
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
          <thead><tr><th>Persona</th><th>Ingreso</th></tr></thead>
          <tbody>
            <?php foreach ($personas as $p): ?>
              <tr>
                <td><?= Http::e($p['nombre_completo']) ?></td>
                <td>
                  <?php if ($p['ingreso_en']): ?>
                    <span class="badge badge-on">✓ <?= Http::e(date('h:i a', strtotime($p['ingreso_en']))) ?></span>
                  <?php else: ?>
                    <span class="badge badge-off">Pendiente</span>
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
    <p class="muted small mt">Actualiza la página para ver los ingresos más recientes.</p>
  </main>
</body>
</html>
