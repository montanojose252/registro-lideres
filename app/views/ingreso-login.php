<?php $titulo = 'Personal de ingreso'; $sinMenu = true; require APP_ROOT . '/app/views/partials/head.php'; ?>
  <main class="card form-card">
    <h1>Personal de ingreso</h1>
    <p class="muted small">Inicia sesión con tu usuario y contraseña para ver el menú con los demás módulos.
      Este celular queda con la sesión abierta hasta que toques <strong>Salir</strong>.</p>
    <form method="post" action="<?= Http::e($base) ?>/ingreso">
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
    <hr class="sep">
    <p class="muted small">¿Solo vas a escanear boletos? <a href="<?= Http::e($base) ?>/ingreso/escanear">Ir al lector de QR</a> (pide el PIN de ingreso).</p>
  </main>
</body>
</html>
