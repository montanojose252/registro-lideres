<?php
// Menú de navegación para el administrador y el personal de ingreso (los asistentes no lo ven).
// Todo abre en la misma pestaña. $rolNav lo calcula Http::view() antes de imprimir la página.
$rutaActual = '/' . trim(substr((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), strlen($base)), '/');
// Las pantallas de escaneo (ficha /i/... y el lector) van sin menú para no mezclar el proceso de ingreso.
$pantallaEscaneo = strpos($rutaActual, '/i/') === 0 || $rutaActual === '/ingreso/escanear';
// $sinMenu: pantallas de inicio de sesión y de PIN (el menú aparece solo después de iniciar sesión).
if (!empty($rolNav) && !$pantallaEscaneo && empty($sinMenu)):
    $boletosToken = PublicController::boletosToken();
    $itemsNav = [];
    if ($rolNav === 'admin') {
        $itemsNav[] = ['/admin', 'Administración'];
    }
    $itemsNav[] = ['/ingreso', 'Ingreso'];
    $itemsNav[] = ['/registro', 'Formulario general'];
    if ($boletosToken) {
        $itemsNav[] = ['/boletos/' . $boletosToken, 'Boletos'];
    }
    $itemsNav[] = ['/mi-qr', 'Recuperar QR'];
?>
  <nav class="menu" aria-label="Menú">
    <ul>
      <?php foreach ($itemsNav as [$ruta, $texto]): ?>
        <li><a href="<?= Http::e($base . $ruta) ?>"<?= $rutaActual === $ruta ? ' aria-current="page"' : '' ?>><?= Http::e($texto) ?></a></li>
      <?php endforeach; ?>
    </ul>
    <?php if ($rolNav === 'admin'): ?>
      <form method="post" action="<?= Http::e($base) ?>/admin/salir">
        <input type="hidden" name="csrf" value="<?= Http::e(Auth::csrf()) ?>">
        <button class="btn btn-sm btn-ghost" type="submit">Salir</button>
      </form>
    <?php else: ?>
      <form method="post" action="<?= Http::e($base) ?>/ingreso/salir">
        <input type="hidden" name="csrf" value="<?= Http::e(Validador::csrf('salir')) ?>">
        <button class="btn btn-sm btn-ghost" type="submit">Salir</button>
      </form>
    <?php endif; ?>
  </nav>
<?php endif; ?>
