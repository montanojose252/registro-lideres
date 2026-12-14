<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex">
  <meta name="csrf-token" content="<?= Http::e($csrf) ?>">
  <meta name="base-path" content="<?= Http::e($base) ?>">
  <title>Administración · Registro por líderes</title>
  <link rel="stylesheet" href="<?= Http::e($base) ?>/assets/css/styles.css">
</head>
<body>
  <header class="topbar">
    <h1>Registro por líderes</h1>
    <form method="post" action="<?= Http::e($base) ?>/admin/salir">
      <input type="hidden" name="csrf" value="<?= Http::e($csrf) ?>">
      <button class="btn btn-ghost" type="submit">Salir</button>
    </form>
  </header>

  <main class="admin">
    <!-- Panel de visualización -->
    <section class="card">
      <div class="section-head">
        <h2>Personas registradas</h2>
        <button id="btn-actualizar" class="btn btn-ghost" type="button">Actualizar</button>
      </div>
      <div class="kpi">
        <span class="kpi-label">Total general</span>
        <span id="kpi-total" class="kpi-value">–</span>
      </div>
      <p class="muted small">Desglose por líder</p>
      <div id="chart-wrap" class="chart-wrap">
        <canvas id="grafica" role="img" aria-label="Personas registradas por líder"></canvas>
      </div>
      <p id="chart-vacio" class="muted" hidden>Aún no hay líderes creados.</p>
    </section>

    <!-- Gestión de líderes -->
    <section class="card">
      <div class="section-head">
        <h2>Líderes</h2>
        <div class="acciones">
          <button id="btn-cargar" class="btn btn-ghost" type="button">Cargar Excel</button>
          <input id="archivo-lideres" type="file" accept=".xlsx" hidden>
          <button id="btn-excel" class="btn btn-ghost" type="button">Descargar Excel con QR</button>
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
            <tr><th>Líder</th><th class="num">Personas</th><th>Estado</th><th>Enlace</th><th>Acciones</th></tr>
          </thead>
          <tbody id="tabla-lideres"></tbody>
        </table>
      </div>
    </section>
  </main>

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
  <script src="<?= Http::e($base) ?>/assets/js/qr-util.js"></script>
  <script src="<?= Http::e($base) ?>/assets/vendor/exceljs.min.js"></script>
  <script src="<?= Http::e($base) ?>/assets/js/admin.js"></script>
</body>
</html>
