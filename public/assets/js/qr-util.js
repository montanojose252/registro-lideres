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

  /** Texto apto para nombre de archivo: sin tildes, minúsculas y guiones. */
  function slug(s) {
    return s.normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/[^a-zA-Z0-9]+/g, '-').replace(/^-|-$/g, '').toLowerCase();
  }

  /** Muestra el bloque #qr-persona (partials/qr-persona.php) con el QR de ingreso de la persona. */
  function mostrarQrPersona(nombre, url) {
    const png = dataUrl(url);
    document.getElementById('qr-persona-nombre').textContent = nombre;
    document.getElementById('qr-persona-img').src = png;
    const a = document.getElementById('qr-persona-descargar');
    a.href = png;
    a.download = `mi-qr-ingreso-${slug(nombre) || 'persona'}.png`;
    const sec = document.getElementById('qr-persona');
    sec.hidden = false;
    sec.scrollIntoView({ behavior: 'smooth', block: 'start' });
  }

  return { dataUrl, slug, mostrarQrPersona };
})();
