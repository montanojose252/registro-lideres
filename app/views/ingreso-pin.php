<?php $titulo = 'Validación de ingreso'; require APP_ROOT . '/app/views/partials/head.php'; ?>
  <main class="card form-card">
    <h1>Validación de ingreso</h1>
    <p class="muted">
      Si eres <strong>asistente</strong>, guarda este código QR y preséntalo en la entrada del evento.
    </p>
    <hr class="sep">
    <p class="muted small">Personal de ingreso: escribe el PIN de validador. Solo se pide la primera vez en este celular.</p>
    <form method="post" action="<?= Http::e($base . '/i/' . $tokenQr) ?>">
      <input type="hidden" name="accion" value="autorizar">
      <div class="field">
        <label for="pin">PIN de validador</label>
        <input id="pin" name="pin" type="password" inputmode="numeric" autocomplete="off" required>
      </div>
      <?php if ($error): ?>
        <p class="mensaje error-msg"><?= Http::e($error) ?></p>
      <?php endif; ?>
      <button class="btn" type="submit">Autorizar este celular</button>
    </form>
  </main>
</body>
</html>
