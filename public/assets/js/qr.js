'use strict';
// Página /qr/{token}: muestra el QR del líder y lo descarga como PNG.
(function () {
  const pagina = document.getElementById('qr-page');
  const { enlace, nombre, id } = pagina.dataset;
  const url = QrUtil.dataUrl(enlace);

  document.getElementById('qr-img').src = url;
  const a = document.getElementById('qr-descargar');
  a.href = url;
  a.download = `qr-${QrUtil.slug(nombre) || 'lider'}-${id}.png`;
  a.click(); // descarga automática al abrir la página
})();
