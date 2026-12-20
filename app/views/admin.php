<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex">
  <meta name="csrf-token" content="<?= Http::e($csrf) ?>">
  <meta name="base-path" content="<?= Http::e($base) ?>">
  <title>Administración · Registro por líderes</title>
  <link rel="stylesheet" href="<?= Http::e($base) ?>/assets/css/styles.css?v=<?= (int) @filemtime(APP_ROOT . '/public/assets/css/styles.css') ?>">
</head>
<body>
<?php require APP_ROOT . '/app/views/partials/nav.php'; ?>

  <main class="admin">
    <!-- Eventos -->
    <section class="card">
      <h2>Eventos</h2>
      <p class="muted small">El evento <strong>activo</strong> es el que recibe registros y en el que se marcan los ingresos.
        Con <strong>Cerrar registro</strong> se cierran el formulario general y los enlaces de los líderes de ese evento.</p>
      <form id="form-evento" class="form-inline" novalidate>
        <input id="evento-nombre" placeholder="Nombre del evento" required minlength="3" maxlength="120">
        <input id="evento-fecha" type="date" aria-label="Fecha del evento">
        <button class="btn" type="submit">Crear evento</button>
      </form>
      <p id="msg-evento" class="mensaje" role="status" aria-live="polite"></p>
      <div class="table-wrap">
        <table>
          <thead><tr><th>Evento</th><th>Fecha</th><th class="num">Inscritos</th><th class="num">Ingresados</th><th>Estado</th><th>Registro</th><th></th></tr></thead>
          <tbody id="tabla-eventos"></tbody>
        </table>
      </div>
    </section>

    <!-- Panel de visualización -->
    <section class="card">
      <div class="section-head">
        <h2>Inscritos e ingresos por líder</h2>
        <div class="acciones">
          <select id="sel-evento" class="compacto" aria-label="Evento de la gráfica"></select>
          <button id="btn-actualizar" class="btn btn-ghost" type="button">Actualizar</button>
        </div>
      </div>
      <div class="kpis">
        <div class="kpi">
          <span class="kpi-label">Inscritos</span>
          <span id="kpi-total" class="kpi-value">–</span>
        </div>
        <div class="kpi">
          <span class="kpi-label">Ingresados</span>
          <span id="kpi-ingresados" class="kpi-value">–</span>
        </div>
      </div>
      <div id="chart-wrap" class="chart-wrap">
        <canvas id="grafica" role="img" aria-label="Inscritos e ingresados por líder"></canvas>
      </div>
      <p id="chart-vacio" class="muted" hidden>No hay datos: crea un evento y líderes.</p>
    </section>

    <!-- Gestión de líderes -->
    <section class="card">
      <div class="section-head">
        <h2>Líderes</h2>
        <div class="acciones">
          <button id="btn-cupo-todos" class="btn btn-ghost" type="button">Cambiar cupo de todos los líderes</button>
          <button id="btn-cargar" class="btn btn-ghost" type="button">Cargar Excel</button>
          <input id="archivo-lideres" type="file" accept=".xlsx" hidden>
          <button id="btn-excel" class="btn btn-ghost" type="button">Descargar Excel con QR</button>
          <button id="btn-reporte" class="btn" type="button">Reporte de inscritos por líder (Excel)</button>
        </div>
      </div>
      <form id="form-lider" class="inline-form" novalidate>
        <input id="nuevo-nombre" name="nombre" placeholder="Nombre del líder" required minlength="3" maxlength="100">
        <button class="btn" type="submit">Crear líder</button>
      </form>
      <p id="msg-lider" class="mensaje" role="status" aria-live="polite"></p>

      <div class="table-wrap">
        <table>
          <thead>
            <tr><th>Líder</th><th class="num">Inscritos / cupo</th><th class="num">Ingresados</th><th>Estado</th><th>Enlace</th><th>Acciones</th></tr>
          </thead>
          <tbody id="tabla-lideres"></tbody>
        </table>
      </div>
      <p class="muted small">Inscritos e ingresados corresponden al evento activo. El cupo aplica a cada evento.</p>
    </section>

    <!-- Enlaces públicos: formulario general y boletos por líder -->
    <section class="card">
      <h2>Formulario general y boletos</h2>
      <p class="muted small">Formulario general: la persona elige su líder en la lista; los líderes con el cupo completo no aparecen.</p>
      <p class="enlace-publico">
        <a class="mono small" href="<?= Http::e($formularioUrl) ?>"><?= Http::e($formularioUrl) ?></a>
        <button class="btn btn-sm btn-ghost btn-copiar" type="button" data-copiar="<?= Http::e($formularioUrl) ?>">Copiar enlace</button>
      </p>
      <p class="muted small">Boletos por líder (sin login): cualquiera con este enlace puede descargar los boletos, compártelo solo con quien los envía.</p>
      <?php if ($boletosUrl): ?>
        <p class="enlace-publico">
          <a class="mono small" href="<?= Http::e($boletosUrl) ?>"><?= Http::e($boletosUrl) ?></a>
          <button class="btn btn-sm btn-ghost btn-copiar" type="button" data-copiar="<?= Http::e($boletosUrl) ?>">Copiar enlace</button>
        </p>
      <?php else: ?>
        <p class="error-msg small">Enlace deshabilitado: falta configurar <code>boletos_token</code> en config/config.php.</p>
      <?php endif; ?>
    </section>

    <!-- Personal de ingreso: usuarios y sesiones -->
    <section class="card">
      <h2>Personal de ingreso</h2>
      <p class="muted small">Cada persona del equipo de ingreso entra en <strong>/ingreso</strong> con su usuario y contraseña
        para ver el menú. Para escanear y registrar ingresos el celular pide el <strong>PIN de ingreso</strong> una sola vez.
        Desactivar un usuario o cambiar su contraseña cierra sus sesiones.</p>
      <form id="form-usuario" class="form-inline" novalidate autocomplete="off">
        <input id="usuario-nombre" placeholder="Nombre" required maxlength="100">
        <input id="usuario-usuario" placeholder="Usuario (ej.: maria.p)" required maxlength="40" autocapitalize="none">
        <input id="usuario-password" type="password" placeholder="Contraseña (mín. 6)" required maxlength="72" autocomplete="new-password">
        <button class="btn" type="submit">Crear usuario</button>
      </form>
      <p id="msg-usuarios" class="mensaje" role="status" aria-live="polite"></p>
      <div class="table-wrap">
        <table>
          <thead><tr><th>Nombre</th><th>Usuario</th><th>Estado</th><th class="num">Ingresos registrados</th><th class="num">Celulares con sesión</th><th></th></tr></thead>
          <tbody id="tabla-usuarios"></tbody>
        </table>
      </div>
      <p id="validadores-info" class="muted small"></p>
      <button id="btn-revocar" class="btn btn-ghost" type="button">Cerrar sesión en todos los celulares</button>
      <p id="msg-validadores" class="mensaje" role="status" aria-live="polite"></p>
    </section>
  </main>

  <!-- Personas de un líder -->
  <dialog id="dlg-personas" class="dlg-ancho">
    <h3 id="personas-titulo"></h3>
    <p id="personas-evento" class="muted small"></p>
    <div class="table-wrap">
      <table>
        <thead><tr><th>Nombre</th><th>Cédula</th><th>Celular</th><th>Comuna</th><th>Ingreso</th><th></th></tr></thead>
        <tbody id="tabla-personas"></tbody>
      </table>
    </div>
    <div class="actions"><button id="personas-cerrar" class="btn btn-ghost" type="button">Cerrar</button></div>
  </dialog>

  <!-- Modal del QR -->
  <dialog id="dlg-qr">
    <h3 id="qr-titulo"></h3>
    <img id="qr-img" alt="Código QR del enlace de registro" width="280" height="280">
    <p id="qr-enlace" class="small mono"></p>
    <div class="actions">
      <a id="qr-descargar" class="btn" download>Descargar PNG</a>
      <button id="qr-cerrar" class="btn btn-ghost" type="button">Cerrar</button>
    </div>
  </dialog>

  <script src="<?= Http::e($base) ?>/assets/vendor/chart.umd.min.js"></script>
  <script src="<?= Http::e($base) ?>/assets/vendor/qrcode.js"></script>
  <script src="<?= Http::e($base) ?>/assets/js/qr-util.js?v=<?= (int) @filemtime(APP_ROOT . '/public/assets/js/qr-util.js') ?>"></script>
  <script src="<?= Http::e($base) ?>/assets/vendor/exceljs.min.js"></script>
  <script src="<?= Http::e($base) ?>/assets/js/admin.js?v=<?= (int) @filemtime(APP_ROOT . '/public/assets/js/admin.js') ?>"></script>
</body>
</html>
