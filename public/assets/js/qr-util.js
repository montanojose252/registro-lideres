'use strict';
// Utilidades de QR compartidas por el panel (/admin) y la página de descarga (/qr/{token}).
// Requiere assets/vendor/qrcode.js cargado antes.
window.QrUtil = (function () {
  /** PNG (data URL) de ~1024 px con margen blanco de 4 módulos. */
  function dataUrl(texto) {
    const qr = qrcode(0, 'M');
    qr.addData(texto);
    qr.make();
    const n = qr.getModuleCount();
    const margen = 4;
    const escala = Math.floor(1024 / (n + margen * 2));
    const lado = (n + margen * 2) * escala;
    const c = document.createElement('canvas');
    c.width = c.height = lado;
    const ctx = c.getContext('2d');
    ctx.fillStyle = '#ffffff';
    ctx.fillRect(0, 0, lado, lado);
    ctx.fillStyle = '#000000';
    for (let r = 0; r < n; r++) {
      for (let col = 0; col < n; col++) {
        if (qr.isDark(r, col)) ctx.fillRect((col + margen) * escala, (r + margen) * escala, escala, escala);
      }
    }
    return c.toDataURL('image/png');
  }

  /** Dibuja el QR de `texto` en ctx, en un cuadrado de `lado` px desde (x, y), sin margen. */
  function dibujarQr(ctx, texto, x, y, lado) {
    const qr = qrcode(0, 'M');
    qr.addData(texto);
    qr.make();
    const n = qr.getModuleCount();
    const escala = Math.floor(lado / n);
    const offset = Math.floor((lado - escala * n) / 2);
    ctx.fillStyle = '#000000';
    for (let r = 0; r < n; r++) {
      for (let col = 0; col < n; col++) {
        if (qr.isDark(r, col)) ctx.fillRect(x + offset + col * escala, y + offset + r * escala, escala, escala);
      }
    }
  }

  /** Parte `texto` en líneas que quepan en `ancho` px con la fuente actual de ctx (máx. `maxLineas`). */
  function lineas(ctx, texto, ancho, maxLineas) {
    const palabras = String(texto).split(/\s+/).filter(Boolean);
    const out = [];
    let linea = '';
    for (const p of palabras) {
      const prueba = linea ? linea + ' ' + p : p;
      if (ctx.measureText(prueba).width <= ancho || !linea) linea = prueba;
      else { out.push(linea); linea = p; }
    }
    if (linea) out.push(linea);
    if (out.length > maxLineas) {
      out.length = maxLineas;
      out[maxLineas - 1] = out[maxLineas - 1].replace(/\s*\S*$/, '') + '…';
    }
    return out;
  }

  /** Cédula con solo los últimos 4 dígitos visibles: ****5678 */
  function cedulaOculta(cedula) {
    const c = String(cedula || '');
    return c.length > 4 ? '*'.repeat(c.length - 4) + c.slice(-4) : c;
  }

  /** "2026-12-20" -> "20 de diciembre de 2026" (fecha sin hora: se interpreta en UTC para no correr el día). */
  function fechaLarga(iso) {
    if (!iso) return '';
    const d = new Date(iso + 'T00:00:00Z');
    return isNaN(d) ? '' : d.toLocaleDateString('es-CO', { day: 'numeric', month: 'long', year: 'numeric', timeZone: 'UTC' });
  }

  /**
   * Boleto de entrada (PNG, data URL) de 1080 × 1500 px:
   * evento y fecha, QR de ingreso, nombre, cédula parcialmente oculta y líder.
   * @param {{evento: string, fecha?: string, nombre: string, cedula: string, lider: string, qr: string}} b
   */
  function boleto(b) {
    const W = 1080, H = 1500, M = 70;
    const c = document.createElement('canvas');
    c.width = W; c.height = H;
    const ctx = c.getContext('2d');
    const fuente = 'system-ui, -apple-system, "Segoe UI", Roboto, sans-serif';

    ctx.fillStyle = '#ffffff';
    ctx.fillRect(0, 0, W, H);

    // Encabezado
    ctx.fillStyle = '#257de0';
    ctx.fillRect(0, 0, W, 300);
    ctx.fillStyle = '#ffffff';
    ctx.textAlign = 'center';
    ctx.textBaseline = 'alphabetic';
    ctx.font = `600 34px ${fuente}`;
    ctx.fillText('BOLETO DE ENTRADA', W / 2, 80);
    ctx.font = `700 58px ${fuente}`;
    const tit = lineas(ctx, b.evento || '', W - 2 * M, 2);
    tit.forEach((t, i) => ctx.fillText(t, W / 2, 160 + i * 66));
    const fecha = fechaLarga(b.fecha);
    if (fecha) {
      ctx.font = `500 32px ${fuente}`;
      ctx.fillText(fecha, W / 2, tit.length > 1 ? 280 : 225);
    }

    // QR
    const lado = 640;
    const qx = (W - lado) / 2, qy = 360;
    dibujarQr(ctx, b.qr, qx, qy, lado);

    // Datos de la persona
    ctx.fillStyle = '#191919';
    ctx.font = `700 52px ${fuente}`;
    const nom = lineas(ctx, b.nombre || '', W - 2 * M, 2);
    let y = qy + lado + 100;
    nom.forEach((t) => { ctx.fillText(t, W / 2, y); y += 62; });
    ctx.fillStyle = '#666666';
    ctx.font = `500 36px ${fuente}`;
    ctx.fillText('C.C. ' + cedulaOculta(b.cedula), W / 2, y + 6);
    ctx.fillText('Líder: ' + (lineas(ctx, b.lider || '', W - 2 * M - 120, 1)[0] || ''), W / 2, y + 60);

    // Pie
    ctx.strokeStyle = '#e2e4e8';
    ctx.lineWidth = 3;
    ctx.setLineDash([14, 10]);
    ctx.beginPath(); ctx.moveTo(M, H - 150); ctx.lineTo(W - M, H - 150); ctx.stroke();
    ctx.setLineDash([]);
    ctx.fillStyle = '#666666';
    ctx.font = `500 30px ${fuente}`;
    ctx.fillText('Boleto personal, preséntalo en la entrada.', W / 2, H - 80);

    return c.toDataURL('image/png');
  }

  /** Descarga un data URL como archivo. */
  function descargar(dataUrl, nombreArchivo) {
    const a = document.createElement('a');
    a.href = dataUrl;
    a.download = nombreArchivo;
    document.body.appendChild(a);
    a.click();
    a.remove();
  }

  /** Texto apto para nombre de archivo: sin tildes, minúsculas y guiones. */
  function slug(s) {
    return s.normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/[^a-zA-Z0-9]+/g, '-').replace(/^-|-$/g, '').toLowerCase();
  }

  /**
   * Comparte la imagen con la función de compartir del celular (WhatsApp la recibe como foto).
   * Donde no existe (muchos computadores), la descarga.
   */
  async function compartir(dataUrl, nombreArchivo, texto) {
    try {
      const bin = atob(dataUrl.slice(dataUrl.indexOf(',') + 1));
      const bytes = new Uint8Array(bin.length);
      for (let i = 0; i < bin.length; i++) bytes[i] = bin.charCodeAt(i);
      const archivo = new File([bytes], nombreArchivo, { type: 'image/png' });
      if (navigator.canShare && navigator.canShare({ files: [archivo] })) {
        await navigator.share({ files: [archivo], text: texto || '' });
        return;
      }
    } catch (e) {
      if (e && e.name === 'AbortError') return; // la persona cerró el menú de compartir
    }
    descargar(dataUrl, nombreArchivo);
  }

  /**
   * Muestra el bloque #qr-persona (partials/qr-persona.php).
   * Con `boleto` ({evento, fecha, lider, cedula}) muestra y comparte el boleto completo; sin él, solo el QR.
   */
  function mostrarQrPersona(nombre, url, boleto) {
    const png = boleto ? QrUtilBoleto(nombre, url, boleto) : dataUrl(url);
    const archivo = (boleto ? 'boleto-' : 'mi-qr-ingreso-') + (slug(nombre) || 'persona') + '.png';
    document.getElementById('qr-persona-nombre').textContent = nombre;
    const img = document.getElementById('qr-persona-img');
    img.src = png;
    img.classList.toggle('boleto-img', !!boleto);
    if (boleto) img.alt = 'Tu boleto de entrada con el código QR';
    const a = document.getElementById('qr-persona-descargar');
    a.href = png;
    a.download = archivo;
    if (boleto) a.textContent = 'Descargar boleto';
    document.getElementById('qr-persona-compartir').onclick = () =>
      compartir(png, archivo, boleto ? `Boleto de entrada: ${boleto.evento}` : 'Mi código QR de ingreso');
    const sec = document.getElementById('qr-persona');
    sec.hidden = false;
    sec.scrollIntoView({ behavior: 'smooth', block: 'start' });
  }

  function QrUtilBoleto(nombre, url, b) {
    return boleto({ evento: b.evento, fecha: b.fecha, nombre, cedula: b.cedula, lider: b.lider, qr: url });
  }

  return { dataUrl, slug, mostrarQrPersona, boleto, descargar, compartir };
})();
