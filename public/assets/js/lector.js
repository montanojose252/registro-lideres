'use strict';
// Lector de QR del personal de ingreso: la cámara queda abierta; al leer un boleto muestra la ficha,
// se toca "Registrar ingreso" y el lector vuelve solo a escanear al siguiente.
// Requiere assets/vendor/jsQR.js y assets/js/api-util.js. Datos del servidor siempre con textContent.
(function () {
  const pagina = document.getElementById('lector');
  const video = document.getElementById('video');
  if (!video) return; // sin evento activo
  const $ = (id) => document.getElementById(id);
  const API = pagina.dataset.api;
  const CSRF = pagina.dataset.csrf;
  const canvas = document.createElement('canvas');
  const ctx = canvas.getContext('2d', { willReadFrequently: true });

  let leyendo = false;        // true mientras se buscan códigos en la imagen
  let tokenActual = null;     // boleto que se está mostrando
  let ultimo = { token: null, t: 0 };
  let temporizador = null;

  const TEXTOS = {
    pendiente:   ['', 'Compara la cédula con el documento. Si coincide, toca Registrar ingreso.'],
    ok:          ['estado-ok', '✓ Ingreso registrado'],
    repetido:    ['estado-alerta', '⚠ Ya había ingresado'],
    'no-inscrito': ['estado-error', '✕ No está inscrita en este evento'],
    desactivada: ['estado-error', '✕ Inscripción desactivada para este evento'],
    'no-existe': ['estado-error', '✕ QR no válido: no corresponde a ninguna persona registrada'],
    'sin-evento': ['estado-error', '✕ No hay un evento activo. Avisa al coordinador.'],
  };

  // ------------------------------------------------------------ Cámara
  async function abrirCamara() {
    $('btn-activar').hidden = true;
    try {
      const stream = await navigator.mediaDevices.getUserMedia({
        video: { facingMode: { ideal: 'environment' }, width: { ideal: 1280 }, height: { ideal: 720 } },
        audio: false,
      });
      video.srcObject = stream;
      await video.play();
      reanudar();
    } catch (e) {
      console.error(e);
      $('estado-camara').textContent = 'No se pudo abrir la cámara. Permite el acceso a la cámara para este sitio y toca "Activar cámara".';
      $('btn-activar').hidden = false;
    }
  }

  function reanudar() {
    clearTimeout(temporizador);
    tokenActual = null;
    $('resultado').hidden = true;
    $('camara').hidden = false;
    $('estado-camara').textContent = 'Apunta la cámara al código QR del boleto';
    leyendo = true;
    requestAnimationFrame(cuadro);
  }

  function cuadro() {
    if (!leyendo) return;
    if (video.readyState >= 2 && video.videoWidth) {
      // Se analiza una copia reducida (máx. 640 px): suficiente para el QR y liviano para el celular.
      const escala = Math.min(1, 640 / video.videoWidth);
      canvas.width = Math.round(video.videoWidth * escala);
      canvas.height = Math.round(video.videoHeight * escala);
      ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
      const img = ctx.getImageData(0, 0, canvas.width, canvas.height);
      const code = jsQR(img.data, img.width, img.height, { inversionAttempts: 'dontInvert' });
      if (code && code.data) {
        leido(code.data);
        return;
      }
    }
    requestAnimationFrame(cuadro);
  }

  function leido(texto) {
    const m = /\/i\/([a-f0-9]{32})(?:[?#/]|$)/.exec(texto);
    if (!m) {
      $('estado-camara').textContent = 'Ese código no es un boleto de ingreso. Intenta con otro.';
      requestAnimationFrame(cuadro);
      return;
    }
    // El mismo boleto que se acaba de mostrar: se ignora unos segundos para no repetirlo.
    if (m[1] === ultimo.token && Date.now() - ultimo.t < 3000) {
      requestAnimationFrame(cuadro);
      return;
    }
    leyendo = false;
    ultimo = { token: m[1], t: Date.now() };
    if (navigator.vibrate) navigator.vibrate(80);
    consultar(m[1]);
  }

  // ------------------------------------------------------------ Servidor
  async function pedir(token, registrar) {
    const opciones = registrar
      ? { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-Token': CSRF }, body: '{}' }
      : { headers: { Accept: 'application/json' } };
    const { res, body } = await ApiUtil.pedir(API + token, opciones);
    if (res.status === 401 && body.login) {
      window.location.href = pagina.dataset.inicio;
      throw new Error(body.error);
    }
    if (!res.ok) throw new Error(body.error || 'No se pudo consultar el boleto.');
    return body;
  }

  async function consultar(token) {
    $('estado-camara').textContent = 'Consultando…';
    try {
      mostrar(token, await pedir(token, false));
    } catch (e) {
      error(e);
    }
  }

  async function registrar() {
    const btn = $('btn-registrar');
    btn.disabled = true;
    try {
      const r = await pedir(tokenActual, true);
      mostrar(tokenActual, r);
      if (r.estado === 'ok') {
        if (navigator.vibrate) navigator.vibrate([60, 40, 60]);
        temporizador = setTimeout(reanudar, 2500); // vuelve solo a escanear al siguiente
      }
    } catch (e) {
      error(e);
    } finally {
      btn.disabled = false;
    }
  }

  function error(e) {
    console.error(e);
    mostrar(tokenActual, { estado: 'error', persona: null, mensaje: ApiUtil.mensajeError(e).replace('el registro', 'el boleto') });
  }

  // ------------------------------------------------------------ Pantalla
  function mostrar(token, r) {
    tokenActual = token;
    const [clase, texto] = TEXTOS[r.estado] || ['estado-error', r.mensaje || 'Ocurrió un error. Intenta de nuevo.'];
    const banner = $('res-banner');
    banner.className = 'estado-banner ' + clase;
    banner.hidden = r.estado === 'pendiente';
    banner.textContent = texto + (r.hora && (r.estado === 'ok' || r.estado === 'repetido') ? ' · ' + r.hora : '');
    const p = r.persona;
    $('res-ficha').hidden = !p;
    if (p) {
      $('res-nombre').textContent = p.nombre;
      $('res-cedula').textContent = p.cedula;
      $('res-ubicacion').textContent = p.ubicacion;
      $('res-lider').textContent = p.lider || '—';
    }
    $('res-ayuda').textContent = r.estado === 'pendiente' ? TEXTOS.pendiente[1]
      : r.estado === 'ok' ? 'Volviendo al lector…'
      : r.estado === 'repetido' ? 'Pide el documento: si es otra persona, no la dejes pasar y llama al coordinador.'
      : r.estado === 'error' ? ''
      : 'No la dejes pasar todavía. Llama al coordinador.';
    $('btn-registrar').hidden = r.estado !== 'pendiente';
    $('camara').hidden = true;
    $('resultado').hidden = false;
  }

  $('btn-registrar').addEventListener('click', registrar);
  $('btn-siguiente').addEventListener('click', reanudar);
  $('btn-activar').addEventListener('click', abrirCamara);

  if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
    $('estado-camara').textContent = 'Este navegador no permite usar la cámara aquí. Usa Safari o Chrome actualizados.';
    return;
  }
  abrirCamara();
})();
