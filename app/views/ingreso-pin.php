<?php $titulo = 'Personal de ingreso'; $sinMenu = true; require APP_ROOT . '/app/views/partials/head.php'; ?>
  <main class="card form-card">
    <?php if (!empty($tokenQr)): ?>
      <h1>Código QR de ingreso</h1>
      <p class="muted">
        Si eres <strong>asistente</strong>, guarda este código QR y preséntalo en la entrada del evento.
      </p>
      <hr class="sep">
    <?php else: ?>
      <h1>Lector de QR</h1>
    <?php endif; ?>
    <p class="muted small">Personal de ingreso: escribe el PIN de ingreso para registrar entradas.
      Solo se pide una vez: este celular queda autorizado hasta que toques <strong>Salir</strong>.</p>
    <form method="post" action="<?= Http::e($base) ?>/ingreso/pin">
      <input type="hidden" name="volver" value="<?= Http::e($volver ?? '/ingreso/escanear') ?>">
      <div class="field">
        <label for="pin">PIN de ingreso</label>
        <input id="pin" name="pin" type="password" autocomplete="current-password" required maxlength="72">
      </div>
      <?php if (!empty($error)): ?>
        <p class="mensaje error-msg"><?= Http::e($error) ?></p>
      <?php endif; ?>
      <button class="btn" type="submit">Continuar</button>
    </form>
  </main>
</body>
</html>
