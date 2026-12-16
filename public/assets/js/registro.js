'use strict';
// Validación en el cliente (usabilidad) + envío JSON. El servidor vuelve a validar todo.
(function () {
  const form = document.getElementById('form-registro');
  const msg = document.getElementById('mensaje');
  const btn = form.querySelector('button[type="submit"]');

  // Mismas reglas que app/Validator.php
  const reglas = {
    nombre_completo: { req: true,  re: /^\p{L}[\p{L} '.-]{2,119}$/u, msg: 'Escribe nombre y apellido: solo letras, espacios, apóstrofo, punto o guion.' },
    cedula:          { req: true,  re: /^[0-9]{6,10}$/, msg: 'La cédula debe tener entre 6 y 10 números.' },
    telefono:        { req: true,  re: /^3[0-9]{9}$/, msg: 'Escribe un celular de 10 dígitos que empiece por 3.' },
    direccion:       { req: true,  re: /^[\p{L}0-9][\p{L}0-9 #.,\/°º-]{4,149}$/u, msg: 'Dirección no válida (mín. 5 caracteres; letras, números, #, -, ., ,).' },
    ubicacion_id:    { req: true,  re: /^[0-9]+$/, msg: 'Selecciona tu comuna o corregimiento.', vacio: 'Selecciona tu comuna o corregimiento.' },
    correo:          { req: false, re: /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/, msg: 'Correo electrónico no válido.' },
  };

  // Formulario general (/registro): lista desplegable de líderes con buscador.
  const selLider = form.elements.lider_id || null;
  const buscarLider = document.getElementById('lider_buscar');
  let quitarLider = () => {};
  if (selLider) {
    reglas.lider_id = { req: true, re: /^[0-9]+$/, msg: 'Selecciona tu líder de la lista.', vacio: 'Selecciona tu líder de la lista.' };
    // Copia de las opciones originales para poder filtrarlas sin perderlas.
    const opciones = Array.from(selLider.options).filter((o) => o.value).map((o) => ({ value: o.value, text: o.textContent }));
    const sinTildes = (t) => t.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();

    function filtrarLideres() {
      const q = sinTildes(buscarLider.value.trim());
      const actual = selLider.value;
      const visibles = opciones.filter((o) => !q || sinTildes(o.text).includes(q));
      const vacia = new Option(visibles.length ? 'Selecciona tu líder' : 'Ningún líder coincide con la búsqueda', '');
      selLider.replaceChildren(vacia, ...visibles.map((o) => new Option(o.text, o.value)));
      if (visibles.some((o) => o.value === actual)) selLider.value = actual;
      else if (visibles.length === 1) selLider.value = visibles[0].value; // una sola coincidencia: se selecciona
    }
    quitarLider = (id) => {
      const i = opciones.findIndex((o) => o.value === String(id));
      if (i >= 0) opciones.splice(i, 1);
      selLider.value = '';
      filtrarLideres();
    };
    buscarLider.addEventListener('input', filtrarLideres);
  }

  function normalizar(campo, v) {
    v = v.trim().replace(/\s+/g, ' ');
    if (campo === 'cedula') v = v.replace(/[.\s,]/g, '');
    if (campo === 'telefono') v = v.replace(/[\s-]/g, '').replace(/^\+?57(?=3\d{9}$)/, '');
    if (campo === 'correo') v = v.toLowerCase();
    return v;
  }

  function mostrarError(campo, texto) {
    const el = form.querySelector(`.error[data-for="${campo}"]`);
    const input = form.elements[campo];
    el.textContent = texto || '';               // textContent: nunca se interpreta como HTML
    input.setAttribute('aria-invalid', texto ? 'true' : 'false');
  }

  function validar() {
    const datos = {};
    let ok = true;
    for (const [campo, r] of Object.entries(reglas)) {
      const v = normalizar(campo, form.elements[campo].value);
      datos[campo] = v;
      let error = '';
      if (!v && r.req) error = r.vacio || 'Campo obligatorio.';
      else if (v && !r.re.test(v)) error = r.msg;
      mostrarError(campo, error);
      if (error) ok = false;
    }
    datos.ubicacion_id = datos.ubicacion_id ? Number(datos.ubicacion_id) : null;
    if (selLider) datos.lider_id = datos.lider_id ? Number(datos.lider_id) : null;

    datos.acepta_tratamiento = form.elements.acepta_tratamiento.checked;
    const errAcepta = datos.acepta_tratamiento ? '' : 'Debes autorizar el tratamiento de tus datos para registrarte.';
    mostrarError('acepta_tratamiento', errAcepta);
    if (errAcepta) ok = false;

    return ok ? datos : null;
  }

  function setMensaje(texto, tipo) {
    msg.textContent = texto;
    msg.className = 'mensaje ' + (tipo === 'ok' ? 'ok-msg' : 'error-msg');
  }

  form.addEventListener('submit', async (ev) => {
    ev.preventDefault();
    setMensaje('', '');
    const datos = validar();
    if (!datos) {
      setMensaje('Revisa los campos marcados.', 'error');
      return;
    }
    btn.disabled = true;
    try {
      const res = await fetch(form.dataset.endpoint, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
        body: JSON.stringify(datos),
      });
      const body = await res.json().catch(() => ({}));
      if (res.ok) {
        form.reset();
        form.hidden = true; // el formulario se reemplaza por el QR de ingreso
        document.getElementById('qr-persona-titulo').textContent = body.mensaje || 'Registro guardado.';
        QrUtil.mostrarQrPersona(body.nombre, body.qr);
      } else {
        if (body.lider_lleno) quitarLider(body.lider_lleno); // ya no tiene cupo: sale de la lista
        if (body.campos) {
          Object.entries(body.campos).forEach(([c, t]) => form.elements[c] && mostrarError(c, t));
        }
        setMensaje(body.error || 'No se pudo guardar el registro.', 'error');
      }
    } catch (e) {
      setMensaje('No hay conexión con el servidor. Intenta de nuevo.', 'error');
    } finally {
      btn.disabled = false;
    }
  });
})();
