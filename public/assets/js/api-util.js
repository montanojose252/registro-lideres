'use strict';
// Peticiones JSON a la aplicación que toleran la verificación anti-bots del hosting.
//
// El hosting (LiteSpeed en GoDaddy) a veces responde con una página HTML de verificación
// ("One moment, please...") en lugar de la respuesta de la aplicación. Un navegador la supera solo
// al abrir una página (ejecuta su JavaScript y guarda una cookie), pero un fetch no puede.
// Aquí, si la respuesta no es el JSON de la aplicación, se carga una página estática en un iframe
// oculto para que el navegador pase la verificación y se reintenta la petición una vez.
window.ApiUtil = (function () {
  const script = document.currentScript;
  const URL_VERIFICAR = script ? script.src.replace(/\/js\/api-util\.js.*$/, '/verificar.html') : '/assets/verificar.html';

  /** Error que no es de red: el servidor respondió algo que no es la respuesta de la aplicación. */
  class RespuestaInesperada extends Error {}

  /** Carga verificar.html en un iframe oculto y espera a que la verificación termine (máx. ~12 s). */
  function verificarNavegador() {
    return new Promise((resolve) => {
      const f = document.createElement('iframe');
      f.hidden = true;
      f.setAttribute('aria-hidden', 'true');
      let fin = false;
      const terminar = () => { if (!fin) { fin = true; f.remove(); resolve(); } };
      f.addEventListener('load', () => {
        try {
          // Ya es nuestra página (no la de verificación): listo.
          if (f.contentDocument && f.contentDocument.title === 'ok') { terminar(); }
        } catch (e) { /* sigue esperando */ }
      });
      setTimeout(terminar, 12000);
      f.src = URL_VERIFICAR + '?t=' + Date.now();
      document.body.appendChild(f);
    });
  }

  /** Respuesta JSON de la aplicación, o null si no lo es (p. ej. la página de verificación). */
  async function leerJson(res) {
    const tipo = res.headers.get('Content-Type') || '';
    if (!tipo.includes('application/json')) return null;
    return res.json().catch(() => null);
  }

  /**
   * fetch que devuelve { res, body } con el JSON de la aplicación.
   * Lanza RespuestaInesperada si, aun tras verificar el navegador, no llega la respuesta de la aplicación.
   * Los fallos de red (sin internet) se propagan como TypeError.
   */
  async function pedir(url, opciones) {
    for (let intento = 0; intento < 2; intento++) {
      const res = await fetch(url, Object.assign({ credentials: 'same-origin' }, opciones));
      const body = await leerJson(res);
      if (body !== null) return { res, body };
      console.warn('Respuesta no válida del servidor (intento ' + (intento + 1) + '):', res.status, res.headers.get('Content-Type'));
      if (intento === 0) await verificarNavegador();
    }
    throw new RespuestaInesperada('No se pudo confirmar la respuesta del servidor.');
  }

  /** Mensaje para el usuario según el tipo de error. */
  function mensajeError(e) {
    return e instanceof RespuestaInesperada
      ? 'No se pudo confirmar el registro con el servidor. Recarga la página e intenta de nuevo.'
      : 'No hay conexión a internet o con el servidor. Revisa tu conexión e intenta de nuevo.';
  }

  return { pedir, mensajeError, RespuestaInesperada };
})();
