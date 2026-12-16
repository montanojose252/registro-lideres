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

  // Formulario general (/registro): lista desplegable de líderes con búsqueda (combobox).
  // El texto escrito filtra la lista; el id elegido va en el campo oculto lider_id.
  const selLider = form.elements.lider_id || null;
  const buscarLider = document.getElementById('lider_buscar');
  let quitarLider = () => {};
  if (selLider) {
    reglas.lider_id = { req: true, re: /^[0-9]+$/, msg: 'Selecciona tu líder de la lista.', vacio: 'Selecciona tu líder de la lista.' };
    const lista = document.getElementById('lider_lista');
    const sinTildes = (t) => t.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim();
    const items = () => Array.from(lista.querySelectorAll('li[data-id]'));
    const visibles = () => items().filter((li) => !li.hidden);
    let activo = -1;
    const vacio = document.createElement('li');
    vacio.className = 'combo-vacio';
    vacio.textContent = 'Ningún líder coincide con la búsqueda';
    lista.appendChild(vacio);

    function marcarActivo(i) {
      const v = visibles();
      v.forEach((li) => li.classList.remove('activo'));
      activo = v.length ? (i + v.length) % v.length : -1;
      if (activo >= 0) {
        v[activo].classList.add('activo');
        v[activo].scrollIntoView({ block: 'nearest' });
      }
    }
    function abrir() {
      const q = sinTildes(buscarLider.value);
      // Si el texto es el del líder ya elegido, se muestra toda la lista.
      const elegido = items().find((li) => li.dataset.id === selLider.value);
      const filtro = elegido && elegido.textContent === buscarLider.value ? '' : q;
      items().forEach((li) => { li.hidden = !!filtro && !sinTildes(li.textContent).includes(filtro); });
      vacio.hidden = visibles().length > 0;
      lista.hidden = false;
      buscarLider.setAttribute('aria-expanded', 'true');
      marcarActivo(filtro ? 0 : -1);
    }
    function cerrar() {
      lista.hidden = true;
      buscarLider.setAttribute('aria-expanded', 'false');
    }
    function elegir(li) {
      selLider.value = li.dataset.id;
      buscarLider.value = li.textContent;
      items().forEach((x) => x.setAttribute('aria-selected', x === li ? 'true' : 'false'));
      mostrarError('lider_id', '');
      cerrar();
    }

    buscarLider.addEventListener('input', () => { selLider.value = ''; abrir(); });
    buscarLider.addEventListener('focus', abrir);
    buscarLider.addEventListener('click', abrir);
    buscarLider.addEventListener('keydown', (e) => {
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
        e.preventDefault();
        if (lista.hidden) abrir();
        marcarActivo(activo + (e.key === 'ArrowDown' ? 1 : -1));
      } else if (e.key === 'Enter' && !lista.hidden) {
        e.preventDefault(); // Enter elige el líder, no envía el formulario
        const v = visibles();
        if (v[activo]) elegir(v[activo]);
        else if (v.length === 1) elegir(v[0]);
      } else if (e.key === 'Escape') {
        cerrar();
      }
    });
    // mousedown + preventDefault: el clic elige antes de que el campo pierda el foco.
    lista.addEventListener('mousedown', (e) => {
      const li = e.target.closest('li[data-id]');
      e.preventDefault();
      if (li) elegir(li);
    });
    buscarLider.addEventListener('blur', () => {
      if (!selLider.value) {
        // Si escribió el nombre completo exacto (sin importar tildes) o solo queda una coincidencia, se elige.
        const q = sinTildes(buscarLider.value);
        const v = q ? items().filter((li) => sinTildes(li.textContent).includes(q)) : [];
        const exacto = v.find((li) => sinTildes(li.textContent) === q);
        if (exacto || v.length === 1) elegir(exacto || v[0]);
      }
      cerrar();
    });

    quitarLider = (id) => {
      const li = items().find((x) => x.dataset.id === String(id));
      if (li) li.remove();
      selLider.value = '';
      buscarLider.value = '';
    };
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
    const input = campo === 'lider_id' ? buscarLider : form.elements[campo]; // el visible del combobox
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

  // "Registrar otra persona": oculta el boleto y vuelve a mostrar el formulario limpio.
  document.getElementById('qr-persona-otra').addEventListener('click', () => {
    document.getElementById('qr-persona').hidden = true;
    form.reset();
    if (selLider) selLider.value = '';
    form.querySelectorAll('.error').forEach((e) => { e.textContent = ''; });
    form.querySelectorAll('[aria-invalid]').forEach((e) => e.setAttribute('aria-invalid', 'false'));
    setMensaje('', '');
    form.hidden = false;
    form.scrollIntoView({ behavior: 'smooth', block: 'start' });
    form.elements.nombre_completo.focus();
  });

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
        QrUtil.mostrarQrPersona(body.nombre, body.qr, body.boleto);
        document.getElementById('qr-persona-otra').hidden = false;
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
