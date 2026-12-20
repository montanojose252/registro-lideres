<?php $titulo = 'Personal de ingreso'; require APP_ROOT . '/app/views/partials/head.php'; ?>
  <main class="card form-card">
    <?php if (!empty($tokenQr)): ?>
      <h1>Código QR de ingreso</h1>
      <p class="muted">
        Si eres <strong>asistente</strong>, guarda este código QR y preséntalo en la entrada del evento.
      </p>
      <hr class="sep">
    <?php else: ?>
      <h1>Personal de ingreso</h1>
    <?php endif; ?>
    <p class="muted small">Personal de ingreso: inicia sesión con tu usuario y contraseña.
      Solo se pide una vez: este celular queda con la sesión abierta hasta que toques <strong>Salir</strong>.</p>
    <form method="post" action="<?= Http::e($base) ?>/ingreso">
      <?php if (!empty($tokenQr)): ?>
        <input type="hidden" name="volver" value="<?= Http::e('/i/' . $tokenQr) ?>">
      <?php endif; ?>
      <div class="field">
        <label for="usuario">Usuario</label>
        <input id="usuario" name="usuario" autocomplete="username" autocapitalize="none" spellcheck="false" required maxlength="40">
      </div>
      <div class="field">
        <label for="password">Contraseña</label>
        <input id="password" name="password" type="password" autocomplete="current-password" required maxlength="72">
      </div>
      <?php if (!empty($error)): ?>
        <p class="mensaje error-msg"><?= Http::e($error) ?></p>
      <?php endif; ?>
      <button class="btn" type="submit">Iniciar sesión</button>
    </form>
  </main>
</body>
</html>
