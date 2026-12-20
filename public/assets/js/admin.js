'use strict';
/* Panel de administración: gestión de líderes, QR y gráfica.
   Todo dato que viene del servidor se inserta con textContent (nunca innerHTML) -> sin XSS. */
(function () {
  const BASE = document.querySelector('meta[name="base-path"]').content;
  const CSRF = document.querySelector('meta[name="csrf-token"]').content;
  const $ = (id) => document.getElementById(id);

  async function api(path, opts = {}) {
    const res = await fetch(BASE + path, {
      method: opts.method || 'GET',
      headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF },
      body: opts.body ? JSON.stringify(opts.body) : undefined,
      credentials: 'same-origin',
    });
    if (res.status === 401) { window.location.href = BASE + '/admin'; throw new Error('Sesión expirada'); }
    const data = await res.json().catch(() => ({}));
    if (!res.ok) throw new Error(data.error || 'Error inesperado.');
    return data;
  }

  function el(tag, props = {}, children = []) {
    const n = document.createElement(tag);
    Object.entries(props).forEach(([k, v]) => {
      if (k === 'text') n.textContent = v;
      else if (k === 'class') n.className = v;
      else if (k.startsWith('on')) n.addEventListener(k.slice(2), v);
      else n.setAttribute(k, v);
    });
    children.forEach((c) => n.appendChild(c));
    return n;
  }

  function mensaje(texto, ok) {
    const m = $('msg-lider');
    m.textContent = texto;
    m.className = 'mensaje ' + (ok ? 'ok-msg' : 'error-msg');
  }

  // ------------------------------------------------------------------ QR
  // El QR se genera en el navegador a partir del enlace que entrega el servidor.
  // Generador compartido (assets/js/qr-util.js)
  const qrDataUrl = QrUtil.dataUrl;
  const slug = QrUtil.slug;

  function abrirQr(lider) {
    const url = qrDataUrl(lider.enlace);
    $('qr-titulo').textContent = 'QR de ' + lider.nombre;
    $('qr-img').src = url;
    $('qr-enlace').textContent = lider.enlace;
    $('qr-descargar').href = url;
    $('qr-descargar').setAttribute('download', `qr-${slug(lider.nombre) || 'lider'}-${lider.id}.png`);
    $('dlg-qr').showModal();
  }
  $('qr-cerrar').addEventListener('click', () => $('dlg-qr').close());

  // ------------------------------------------------------------- Líderes
  async function copiar(texto, boton) {
    try {
      await navigator.clipboard.writeText(texto);
      boton.textContent = 'Copiado';
      setTimeout(() => (boton.textContent = 'Copiar enlace'), 1500);
    } catch (e) {
      window.prompt('Copia el enlace:', texto);
    }
  }

  async function editar(lider) {
    const nombre = window.prompt('Nuevo nombre del líder:', lider.nombre);
    if (nombre === null) return;
    try {
      await api(`/api/admin/lideres/${lider.id}`, { method: 'POST', body: { nombre } });
      mensaje('Líder actualizado.', true);
      refrescar();
    } catch (e) { mensaje(e.message, false); }
  }

  async function alternar(lider) {
    try {
      await api(`/api/admin/lideres/${lider.id}`, { method: 'POST', body: { activo: !lider.activo } });
      mensaje(lider.activo ? 'Líder desactivado: su enlace deja de recibir registros.' : 'Líder activado.', true);
      refrescar();
    } catch (e) { mensaje(e.message, false); }
  }

  async function regenerar(lider) {
    if (!window.confirm(`¿Regenerar el enlace de ${lider.nombre}? El enlace y el QR actuales dejarán de funcionar.`)) return;
    try {
      await api(`/api/admin/lideres/${lider.id}/regenerar`, { method: 'POST', body: {} });
      mensaje('Enlace regenerado. Descarga y comparte el nuevo QR.', true);
      refrescar();
    } catch (e) { mensaje(e.message, false); }
  }

  async function eliminar(lider) {
    if (!window.confirm(`¿Eliminar a ${lider.nombre}? Su enlace y su QR dejarán de funcionar. Esta acción no se puede deshacer.`)) return;
    try {
      await api(`/api/admin/lideres/${lider.id}/eliminar`, { method: 'POST', body: {} });
      mensaje(`Líder ${lider.nombre} eliminado.`, true);
      refrescar();
    } catch (e) { mensaje(e.message, false); }
  }

  async function cambiarCupo(lider) {
    const v = window.prompt(`Cupo por evento para ${lider.nombre} (actual: ${lider.cupo}):`, String(lider.cupo));
    if (v === null) return;
    const cupo = Number(v.trim());
    if (!Number.isInteger(cupo) || cupo < 1 || cupo > 1000) {
      mensaje('El cupo debe ser un número entre 1 y 1000.', false);
      return;
    }
    try {
      await api(`/api/admin/lideres/${lider.id}`, { method: 'POST', body: { cupo } });
      mensaje(`Cupo de ${lider.nombre}: ${cupo} por evento.`, true);
      refrescar();
    } catch (e) { mensaje(e.message, false); }
  }

  // Mismo cupo por evento para todos los líderes
  $('btn-cupo-todos').addEventListener('click', async () => {
    const v = window.prompt('Nuevo cupo por evento para TODOS los líderes (1 a 1000):');
    if (v === null) return;
    const cupo = Number(v.trim());
    if (!Number.isInteger(cupo) || cupo < 1 || cupo > 1000) {
      mensaje('El cupo debe ser un número entre 1 y 1000.', false);
      return;
    }
    if (!window.confirm(`¿Poner el cupo de todos los líderes en ${cupo} por evento? Reemplaza el cupo que tenga cada uno.`)) return;
    try {
      const r = await api('/api/admin/lideres/cupo', { method: 'POST', body: { cupo } });
      mensaje(`Cupo actualizado: ${r.lideres} líderes con ${r.cupo} por evento.`, true);
      refrescar();
    } catch (e) { mensaje(e.message, false); }
  });

  // Ventana con las personas inscritas por el líder en el evento elegido en la gráfica
  async function verPersonas(lider) {
    try {
      const ev = $('sel-evento').value;
      const r = await api(`/api/admin/lideres/${lider.id}/personas${ev ? '?evento=' + encodeURIComponent(ev) : ''}`);
      $('personas-titulo').textContent = 'Personas de ' + r.lider;
      $('personas-evento').textContent = r.evento ? 'Evento: ' + r.evento : 'No hay evento seleccionado.';
      const tbody = $('tabla-personas');
      tbody.replaceChildren();
      if (!r.personas.length) {
        tbody.appendChild(el('tr', {}, [el('td', { colspan: '6', class: 'muted', text: 'Sin personas inscritas en este evento.' })]));
      }
      r.personas.forEach((p) => {
        const png = () => {
          const a = el('a', { href: qrDataUrl(p.qr), download: `qr-ingreso-${slug(p.nombre)}-${p.cedula}.png` });
          document.body.appendChild(a); a.click(); a.remove();
        };
        const estado = !p.activa
          ? { clase: 'badge-off', texto: 'Desactivada' }
          : p.ingreso_en ? { clase: 'badge-on', texto: '✓ ' + p.ingreso_en.slice(11, 16) } : { clase: 'badge-off', texto: 'Pendiente' };
        const acciones = [el('button', { class: 'btn btn-sm', type: 'button', text: 'QR', onclick: png })];
        if (!p.ingreso_en) {
          acciones.push(el('button', {
            class: 'btn btn-sm btn-ghost', type: 'button',
            text: p.activa ? 'Desactivar' : 'Reactivar',
            onclick: () => cambiarEstadoPersona(lider, p),
          }));
        }
        tbody.appendChild(el('tr', { class: p.activa ? '' : 'fila-inactiva' }, [
          el('td', { text: p.nombre }),
          el('td', { class: 'mono', text: p.cedula }),
          el('td', { class: 'mono', text: p.telefono }),
          el('td', { text: p.ubicacion }),
          el('td', {}, [el('span', { class: 'badge ' + estado.clase, text: estado.texto })]),
          el('td', { class: 'acciones' }, acciones),
        ]));
      });
      $('dlg-personas').showModal();
    } catch (e) { mensaje(e.message, false); }
  }
  $('personas-cerrar').addEventListener('click', () => $('dlg-personas').close());

  // Desactivar (no asistió / reemplazada: libera cupo y deja de contar) o reactivar una inscripción
  async function cambiarEstadoPersona(lider, p) {
    const desactivar = p.activa;
    const texto = desactivar
      ? `¿Desactivar a ${p.nombre} en este evento? Dejará de contar y se liberará un cupo de ${lider.nombre}.`
      : `¿Reactivar a ${p.nombre} en este evento? Ocupará un cupo de ${lider.nombre}.`;
    if (!window.confirm(texto)) return;
    try {
      await api(`/api/admin/inscripciones/${p.inscripcion_id}/estado`, { method: 'POST', body: { activa: !desactivar } });
      $('dlg-personas').close();
      await verPersonas(lider);
      refrescar();
    } catch (e) { window.alert(e.message); }
  }

  function pintarTabla(lideres) {
    const tbody = $('tabla-lideres');
    tbody.replaceChildren();
    if (!lideres.length) {
      tbody.appendChild(el('tr', {}, [el('td', { colspan: '6', class: 'muted', text: 'No hay líderes todavía.' })]));
      return;
    }
    lideres.forEach((l) => {
      const btnCopiar = el('button', { class: 'btn btn-sm btn-ghost', type: 'button', text: 'Copiar enlace' });
      btnCopiar.addEventListener('click', () => copiar(l.enlace, btnCopiar));
      const lleno = l.inscritos >= l.cupo;
      tbody.appendChild(el('tr', {}, [
        el('td', { text: l.nombre }),
        el('td', { class: 'num' + (lleno ? ' lleno' : ''), text: `${l.inscritos} / ${l.cupo}` }),
        el('td', { class: 'num', text: String(l.ingresados) }),
        el('td', {}, [el('span', { class: 'badge ' + (l.activo ? 'badge-on' : 'badge-off'), text: l.activo ? 'Activo' : 'Inactivo' })]),
        el('td', {}, [el('a', { href: l.enlace, class: 'mono small', text: l.enlace })]),
        el('td', { class: 'acciones' }, [
          el('button', { class: 'btn btn-sm', type: 'button', text: 'Personas', onclick: () => verPersonas(l) }),
          el('button', { class: 'btn btn-sm', type: 'button', text: 'Ver QR', onclick: () => abrirQr(l) }),
          el('button', { class: 'btn btn-sm btn-ghost', type: 'button', text: 'Cupo', onclick: () => cambiarCupo(l) }),
          btnCopiar,
          el('a', { class: 'btn btn-sm btn-ghost', href: l.panel_url, text: 'Panel del líder' }),
          el('button', { class: 'btn btn-sm btn-ghost', type: 'button', text: 'Editar', onclick: () => editar(l) }),
          el('button', { class: 'btn btn-sm btn-ghost', type: 'button', text: l.activo ? 'Desactivar' : 'Activar', onclick: () => alternar(l) }),
          el('button', { class: 'btn btn-sm btn-ghost', type: 'button', text: 'Regenerar enlace', onclick: () => regenerar(l) }),
          el('button', { class: 'btn btn-sm btn-danger', type: 'button', text: 'Eliminar', onclick: () => eliminar(l) }),
        ]),
      ]));
    });
  }

  $('form-lider').addEventListener('submit', async (ev) => {
    ev.preventDefault();
    const input = $('nuevo-nombre');
    const nombre = input.value.trim().replace(/\s+/g, ' ');
    if (nombre.length < 3 || nombre.length > 100) {
      mensaje('El nombre debe tener entre 3 y 100 caracteres.', false);
      return;
    }
    try {
      const lider = await api('/api/admin/lideres', { method: 'POST', body: { nombre } });
      input.value = '';
      mensaje(`Líder "${lider.nombre}" creado.`, true);
      refrescar();
    } catch (e) { mensaje(e.message, false); }
  });

  // -------------------------------------------------------------- Gráfica
  // Barras horizontales agrupadas por líder: Inscritos (tono claro) e Ingresados (tono fuerte)
  // del mismo azul, porque ingresados es parte de inscritos. Leyenda + valor al final de cada barra.
  let chart = null;
  const COLOR_INSCRITOS = '#a9c9f0';
  const COLOR_INGRESADOS = '#1b63b5';

  const etiquetasValor = {
    id: 'etiquetasValor',
    afterDatasetsDraw(c) {
      const { ctx } = c;
      ctx.save();
      ctx.fillStyle = '#191919';
      ctx.font = '600 11px system-ui, sans-serif';
      ctx.textBaseline = 'middle';
      c.data.datasets.forEach((ds, d) => {
        c.getDatasetMeta(d).data.forEach((bar, i) => { if (ds.data[i] > 0) ctx.fillText(String(ds.data[i]), bar.x + 5, bar.y); });
      });
      ctx.restore();
    },
  };

  function pintarGrafica(stats) {
    $('kpi-total').textContent = stats.inscritos.toLocaleString('es-CO');
    $('kpi-ingresados').textContent = stats.ingresados.toLocaleString('es-CO');
    const vacio = !stats.evento || stats.porLider.length === 0;
    $('chart-vacio').hidden = !vacio;
    $('chart-wrap').hidden = vacio;
    if (vacio) return;

    const labels = stats.porLider.map((l) => (l.activo ? l.nombre : l.nombre + ' (inactivo)'));
    const inscritos = stats.porLider.map((l) => l.inscritos);
    const ingresados = stats.porLider.map((l) => l.ingresados);
    $('chart-wrap').style.height = Math.max(180, stats.porLider.length * 52 + 70) + 'px';

    if (chart) {
      chart.data.labels = labels;
      chart.data.datasets[0].data = inscritos;
      chart.data.datasets[1].data = ingresados;
      chart.update();
      return;
    }
    const barra = { borderRadius: 4, borderSkipped: 'start', maxBarThickness: 16, categoryPercentage: 0.7, barPercentage: 0.9 };
    chart = new Chart($('grafica'), {
      type: 'bar',
      data: {
        labels,
        datasets: [
          { label: 'Inscritos', data: inscritos, backgroundColor: COLOR_INSCRITOS, ...barra },
          { label: 'Ingresados', data: ingresados, backgroundColor: COLOR_INGRESADOS, ...barra },
        ],
      },
      options: {
        indexAxis: 'y',
        responsive: true,
        maintainAspectRatio: false,
        layout: { padding: { right: 30 } },
        plugins: {
          legend: { position: 'top', align: 'start', labels: { boxWidth: 12, boxHeight: 12, color: '#191919' } },
          tooltip: { callbacks: { label: (ctx) => ` ${ctx.dataset.label}: ${ctx.parsed.x}` } },
        },
        scales: {
          x: { beginAtZero: true, ticks: { precision: 0, color: '#666666' }, grid: { color: '#ececec' }, border: { display: false } },
          y: { ticks: { color: '#191919' }, grid: { display: false } },
        },
      },
      plugins: [etiquetasValor],
    });
  }

  // -------------------------------------------------------------- Eventos
  function mensajeEvento(texto, ok) {
    $('msg-evento').textContent = texto;
    $('msg-evento').className = 'mensaje ' + (ok ? 'ok-msg' : 'error-msg');
  }

  async function activarEvento(ev) {
    if (!window.confirm(`¿Activar "${ev.nombre}"? Los registros nuevos y los ingresos se harán en este evento.`)) return;
    try {
      await api(`/api/admin/eventos/${ev.id}/activar`, { method: 'POST', body: {} });
      mensajeEvento(`"${ev.nombre}" es ahora el evento activo.`, true);
      $('sel-evento').value = '';
      refrescar();
    } catch (e) { mensajeEvento(e.message, false); }
  }

  // Abrir / cerrar el registro (formulario general + enlaces de los líderes) de un evento
  async function cambiarRegistro(ev) {
    const cerrar = ev.registro_abierto;
    const texto = cerrar
      ? `¿Cerrar el registro de "${ev.nombre}"? El formulario general y los enlaces de los líderes dejarán de recibir inscripciones.`
      : `¿Abrir de nuevo el registro de "${ev.nombre}"?`;
    if (!window.confirm(texto)) return;
    try {
      await api(`/api/admin/eventos/${ev.id}/registro`, { method: 'POST', body: { abierto: !cerrar } });
      mensajeEvento(cerrar ? 'Registro cerrado.' : 'Registro abierto.', true);
      refrescar();
    } catch (e) { mensajeEvento(e.message, false); }
  }

  function pintarEventos(eventos) {
    const tbody = $('tabla-eventos');
    tbody.replaceChildren();
    if (!eventos.length) {
      tbody.appendChild(el('tr', {}, [el('td', { colspan: '7', class: 'muted', text: 'Crea el primer evento para abrir los registros.' })]));
    }
    eventos.forEach((ev) => {
      tbody.appendChild(el('tr', {}, [
        el('td', { text: ev.nombre }),
        el('td', { text: ev.fecha || '—' }),
        el('td', { class: 'num', text: String(ev.inscritos) }),
        el('td', { class: 'num', text: String(ev.ingresados) }),
        el('td', {}, [el('span', { class: 'badge ' + (ev.activo ? 'badge-on' : 'badge-off'), text: ev.activo ? 'Activo' : 'Inactivo' })]),
        el('td', { class: 'acciones' }, [
          el('span', { class: 'badge ' + (ev.registro_abierto ? 'badge-on' : 'badge-off'), text: ev.registro_abierto ? 'Abierto' : 'Cerrado' }),
          el('button', {
            class: 'btn btn-sm btn-ghost', type: 'button',
            text: ev.registro_abierto ? 'Cerrar registro' : 'Abrir registro',
            onclick: () => cambiarRegistro(ev),
          }),
        ]),
        el('td', {}, ev.activo ? [] : [el('button', { class: 'btn btn-sm btn-ghost', type: 'button', text: 'Activar', onclick: () => activarEvento(ev) })]),
      ]));
    });

    // Selector de la gráfica: "Evento activo" + todos los eventos; conserva la elección
    const sel = $('sel-evento');
    const actual = sel.value;
    sel.replaceChildren(el('option', { value: '', text: 'Evento activo' }));
    eventos.forEach((ev) => sel.appendChild(el('option', { value: String(ev.id), text: ev.nombre + (ev.activo ? ' (activo)' : '') })));
    if ([...sel.options].some((o) => o.value === actual)) sel.value = actual;
  }

  $('form-evento').addEventListener('submit', async (ev) => {
    ev.preventDefault();
    const nombre = $('evento-nombre').value.trim().replace(/\s+/g, ' ');
    if (nombre.length < 3 || nombre.length > 120) {
      mensajeEvento('El nombre del evento debe tener entre 3 y 120 caracteres.', false);
      return;
    }
    try {
      const e = await api('/api/admin/eventos', { method: 'POST', body: { nombre, fecha: $('evento-fecha').value } });
      $('evento-nombre').value = '';
      $('evento-fecha').value = '';
      mensajeEvento(`Evento "${e.nombre}" creado. Actívalo cuando quieras abrir sus registros.`, true);
      refrescar();
    } catch (e) { mensajeEvento(e.message, false); }
  });

  $('sel-evento').addEventListener('change', refrescar);

  // ---------------------------------------------------------- Validadores
  function pintarValidadores(v) {
    $('validadores-info').textContent = `Celulares con sesión abierta: ${v.autorizados}.`;
  }

  // ------------------------------------------- Usuarios del personal de ingreso
  function mensajeUsuarios(texto, ok) {
    $('msg-usuarios').textContent = texto;
    $('msg-usuarios').className = 'mensaje ' + (ok ? 'ok-msg' : 'error-msg');
  }

  async function cargarUsuarios() {
    const tbody = $('tabla-usuarios');
    let usuarios;
    try {
      usuarios = await api('/api/admin/usuarios-ingreso');
    } catch (e) {
      tbody.replaceChildren(el('tr', {}, [el('td', { colspan: '6', class: 'error-msg', text: e.message })]));
      return;
    }
    tbody.replaceChildren();
    if (!usuarios.length) {
      tbody.appendChild(el('tr', {}, [el('td', { colspan: '6', class: 'muted', text: 'Aún no hay usuarios. Crea uno por cada persona del equipo de ingreso.' })]));
    }
    usuarios.forEach((u) => {
      tbody.appendChild(el('tr', { class: u.activo ? '' : 'fila-inactiva' }, [
        el('td', { text: u.nombre }),
        el('td', { class: 'mono', text: u.usuario }),
        el('td', {}, [el('span', { class: 'badge ' + (u.activo ? 'badge-on' : 'badge-off'), text: u.activo ? 'Activo' : 'Inactivo' })]),
        el('td', { class: 'num', text: String(u.ingresos) }),
        el('td', { class: 'num', text: String(u.sesiones) }),
        el('td', { class: 'acciones' }, [
          el('button', { class: 'btn btn-sm btn-ghost', type: 'button', text: 'Cambiar contraseña', onclick: () => cambiarPasswordUsuario(u) }),
          el('button', { class: 'btn btn-sm btn-ghost', type: 'button', text: u.activo ? 'Desactivar' : 'Activar', onclick: () => alternarUsuario(u) }),
        ]),
      ]));
    });
  }

  async function cambiarPasswordUsuario(u) {
    const password = window.prompt(`Nueva contraseña para ${u.nombre} (mínimo 6 caracteres). Se cerrarán sus sesiones abiertas:`);
    if (password === null) return;
    try {
      await api(`/api/admin/usuarios-ingreso/${u.id}`, { method: 'POST', body: { password } });
      mensajeUsuarios(`Contraseña de ${u.nombre} actualizada.`, true);
      cargarUsuarios();
    } catch (e) { mensajeUsuarios(e.message, false); }
  }

  async function alternarUsuario(u) {
    if (u.activo && !window.confirm(`¿Desactivar a ${u.nombre}? Ya no podrá registrar ingresos y se cerrarán sus sesiones.`)) return;
    try {
      await api(`/api/admin/usuarios-ingreso/${u.id}`, { method: 'POST', body: { activo: !u.activo } });
      mensajeUsuarios(u.activo ? `${u.nombre} desactivado.` : `${u.nombre} activado.`, true);
      cargarUsuarios();
    } catch (e) { mensajeUsuarios(e.message, false); }
  }

  $('form-usuario').addEventListener('submit', async (ev) => {
    ev.preventDefault();
    const body = {
      nombre: $('usuario-nombre').value.trim(),
      usuario: $('usuario-usuario').value.trim().toLowerCase(),
      password: $('usuario-password').value,
    };
    try {
      const u = await api('/api/admin/usuarios-ingreso', { method: 'POST', body });
      ev.target.reset();
      mensajeUsuarios(`Usuario "${u.usuario}" creado para ${u.nombre}.`, true);
      cargarUsuarios();
    } catch (e) { mensajeUsuarios(e.message, false); }
  });
  cargarUsuarios();

  $('btn-revocar').addEventListener('click', async () => {
    if (!window.confirm('¿Cerrar la sesión de TODOS los celulares del personal de ingreso? Cada uno tendrá que iniciar sesión de nuevo.')) return;
    try {
      const r = await api('/api/admin/validadores/revocar', { method: 'POST', body: {} });
      $('msg-validadores').textContent = `${r.revocados} celular(es) desautorizado(s).`;
      $('msg-validadores').className = 'mensaje ok-msg';
      refrescar();
    } catch (e) {
      $('msg-validadores').textContent = e.message;
      $('msg-validadores').className = 'mensaje error-msg';
    }
  });

  // ------------------------------------- Reporte Excel: líderes y sus personas
  // Usa el evento elegido en el selector de la gráfica (por defecto, el evento activo).
  async function descargarReporte() {
    const btn = $('btn-reporte');
    btn.disabled = true;
    try {
      const ev = $('sel-evento').value;
      const r = await api('/api/admin/reporte' + (ev ? '?evento=' + encodeURIComponent(ev) : ''));
      const wb = new ExcelJS.Workbook();
      const estiloEncabezado = (ws) => {
        const head = ws.getRow(1);
        head.font = { bold: true, color: { argb: 'FFFFFFFF' } };
        head.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FF257DE0' } };
        head.alignment = { vertical: 'middle', horizontal: 'center', wrapText: true };
        head.height = 30;
        ws.views = [{ state: 'frozen', ySplit: 1 }];
        ws.autoFilter = { from: { row: 1, column: 1 }, to: { row: 1, column: ws.columnCount } };
      };
      const fecha = (s) => (s ? s.slice(0, 16) : '');

      // Hoja 1: resumen por líder
      const res = wb.addWorksheet('Resumen por líder');
      res.columns = [
        { header: 'Líder', key: 'nombre', width: 32 },
        { header: 'Estado', key: 'estado', width: 11 },
        { header: 'Cupo', key: 'cupo', width: 8 },
        { header: 'Inscritos', key: 'inscritos', width: 11 },
        { header: 'Ingresados', key: 'ingresados', width: 11 },
        { header: 'Faltan por ingresar', key: 'faltan', width: 12 },
      ];
      r.lideres.forEach((l) => res.addRow({
        nombre: l.nombre, estado: l.activo ? 'Activo' : 'Inactivo', cupo: l.cupo,
        inscritos: l.inscritos, ingresados: l.ingresados, faltan: l.inscritos - l.ingresados,
      }));
      const tot = res.addRow({
        nombre: 'TOTAL',
        cupo: r.lideres.reduce((s, l) => s + l.cupo, 0),
        inscritos: r.lideres.reduce((s, l) => s + l.inscritos, 0),
        ingresados: r.lideres.reduce((s, l) => s + l.ingresados, 0),
      });
      tot.getCell('faltan').value = tot.getCell('inscritos').value - tot.getCell('ingresados').value;
      tot.font = { bold: true };
      estiloEncabezado(res);

      // Hoja 2: personas registradas por cada líder
      const ws = wb.addWorksheet('Personas por líder');
      ws.columns = [
        { header: 'Líder', key: 'lider', width: 28 },
        { header: 'Nombre completo', key: 'nombre', width: 32 },
        { header: 'Cédula', key: 'cedula', width: 14 },
        { header: 'Celular', key: 'telefono', width: 13 },
        { header: 'Dirección', key: 'direccion', width: 28 },
        { header: 'Comuna / corregimiento', key: 'ubicacion', width: 18 },
        { header: 'Correo', key: 'correo', width: 26 },
        { header: 'Estado', key: 'estado', width: 13 },
        { header: 'Fecha de registro', key: 'registro', width: 17 },
        { header: 'Ingreso', key: 'ingreso', width: 17 },
        { header: 'Registró el ingreso', key: 'por', width: 20 },
      ];
      r.personas.forEach((p) => ws.addRow({
        lider: p.lider, nombre: p.nombre, cedula: p.cedula, telefono: p.telefono, direccion: p.direccion,
        ubicacion: p.ubicacion, correo: p.correo || '', estado: p.activa ? 'Activa' : 'Desactivada',
        registro: fecha(p.registro), ingreso: p.ingreso ? fecha(p.ingreso) : 'Pendiente', por: p.registrado_por || '',
      }));
      estiloEncabezado(ws);

      const buffer = await wb.xlsx.writeBuffer();
      const url = URL.createObjectURL(new Blob([buffer], {
        type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
      }));
      const a = el('a', { href: url, download: `reporte-inscritos-${slug(r.evento.nombre) || 'evento'}-${new Date().toISOString().slice(0, 10)}.xlsx` });
      document.body.appendChild(a);
      a.click();
      a.remove();
      setTimeout(() => URL.revokeObjectURL(url), 1000);
      mensaje(`Reporte de "${r.evento.nombre}" descargado: ${r.personas.length} personas.`, true);
    } catch (e) {
      mensaje(e.message || 'No se pudo generar el reporte.', false);
    } finally {
      btn.disabled = false;
    }
  }
  $('btn-reporte').addEventListener('click', descargarReporte);

  // ------------------------------------------------------- Excel con QR
  // Se arma en el navegador: una fila por líder con el enlace de descarga de su QR.
  async function descargarExcel() {
    const btn = $('btn-excel');
    btn.disabled = true;
    try {
      const lideres = await api('/api/admin/lideres');
      const wb = new ExcelJS.Workbook();
      const ws = wb.addWorksheet('Líderes');
      ws.columns = [
        { header: 'Líder', key: 'nombre', width: 32 },
        { header: 'Estado', key: 'estado', width: 11 },
        { header: 'Cupo por evento', key: 'cupo', width: 10 },
        { header: 'Inscritos (evento activo)', key: 'inscritos', width: 13 },
        { header: 'Ingresados (evento activo)', key: 'ingresados', width: 13 },
        { header: 'Descargar QR', key: 'descarga', width: 16 },
        { header: 'Mi panel', key: 'panel', width: 14 },
      ];
      const head = ws.getRow(1);
      head.font = { bold: true, color: { argb: 'FFFFFFFF' } };
      head.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FF257DE0' } };
      head.alignment = { vertical: 'middle', horizontal: 'center', wrapText: true };
      head.height = 30;

      lideres.forEach((l) => {
        const fila = ws.addRow({
          nombre: l.nombre,
          estado: l.activo ? 'Activo' : 'Inactivo',
          cupo: l.cupo,
          inscritos: l.inscritos,
          ingresados: l.ingresados,
          descarga: { text: 'Descargar QR', hyperlink: l.qr_url },
          panel: { text: 'Mi panel', hyperlink: l.panel_url },
        });
        fila.alignment = { vertical: 'middle', wrapText: true };
        fila.getCell('descarga').font = { color: { argb: 'FF257DE0' }, underline: true, bold: true };
        fila.getCell('panel').font = { color: { argb: 'FF257DE0' }, underline: true, bold: true };
      });

      const buffer = await wb.xlsx.writeBuffer();
      const url = URL.createObjectURL(new Blob([buffer], {
        type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
      }));
      const a = el('a', { href: url, download: `lideres-qr-${new Date().toISOString().slice(0, 10)}.xlsx` });
      document.body.appendChild(a);
      a.click();
      a.remove();
      setTimeout(() => URL.revokeObjectURL(url), 1000);
    } catch (e) {
      mensaje(e.message || 'No se pudo generar el Excel.', false);
    } finally {
      btn.disabled = false;
    }
  }
  $('btn-excel').addEventListener('click', descargarExcel);

  // ------------------------------------------------- Cargar líderes desde Excel
  // Lee la primera hoja; la fila 1 debe tener un encabezado "nombre". El servidor valida,
  // genera el token de cada líder y omite los nombres que ya existen.
  const normalizar = (s) => s.normalize('NFD').replace(/[̀-ͯ]/g, '').trim().toLowerCase();

  async function leerNombres(archivo) {
    const wb = new ExcelJS.Workbook();
    await wb.xlsx.load(await archivo.arrayBuffer());
    const ws = wb.worksheets[0];
    if (!ws) throw new Error('El archivo no tiene hojas.');

    let col = null;
    ws.getRow(1).eachCell((celda, n) => {
      if (col === null && normalizar(celda.text || '') === 'nombre') col = n;
    });
    if (col === null) throw new Error('No encontré la columna "nombre" en la fila 1 de la primera hoja.');

    const filas = [];
    ws.eachRow((row, n) => {
      if (n === 1) return;
      const nombre = (row.getCell(col).text || '').trim();
      if (nombre) filas.push({ fila: n, nombre });
    });
    return filas;
  }

  $('btn-cargar').addEventListener('click', () => $('archivo-lideres').click());

  $('archivo-lideres').addEventListener('change', async (ev) => {
    const archivo = ev.target.files[0];
    ev.target.value = ''; // permite volver a cargar el mismo archivo
    if (!archivo) return;
    if (!/\.xlsx$/i.test(archivo.name)) {
      mensaje('Solo se aceptan archivos .xlsx (Excel). Si tienes .xls o .csv, guárdalo como .xlsx.', false);
      return;
    }
    const btn = $('btn-cargar');
    btn.disabled = true;
    try {
      const filas = await leerNombres(archivo);
      if (!filas.length) throw new Error('La columna "nombre" está vacía.');
      if (!window.confirm(`Se van a cargar ${filas.length} líderes desde "${archivo.name}". ¿Continuar?`)) return;

      const r = await api('/api/admin/lideres/importar', { method: 'POST', body: { filas } });
      let texto = `Carga terminada: ${r.creados} líder(es) creado(s).`;
      if (r.omitidos.length) {
        const detalle = r.omitidos.slice(0, 10)
          .map((o) => `fila ${o.fila ?? '?'} "${o.nombre}" (${o.motivo})`).join('; ');
        texto += ` Omitidos ${r.omitidos.length}: ${detalle}${r.omitidos.length > 10 ? '; …' : ''}.`;
      }
      mensaje(texto, true);
      refrescar();
    } catch (e) {
      mensaje(e.message || 'No se pudo leer el archivo.', false);
    } finally {
      btn.disabled = false;
    }
  });

  // Copiar los enlaces públicos (formulario general y boletos)
  document.querySelectorAll('.btn-copiar').forEach((b) => b.addEventListener('click', () => copiar(b.dataset.copiar, b)));

  // ------------------------------------------------------------- Carga
  async function refrescar() {
    try {
      const ev = $('sel-evento').value;
      const [eventos, lideres, stats, validadores] = await Promise.all([
        api('/api/admin/eventos'),
        api('/api/admin/lideres'),
        api('/api/admin/estadisticas' + (ev ? '?evento=' + encodeURIComponent(ev) : '')),
        api('/api/admin/validadores'),
      ]);
      pintarEventos(eventos);
      pintarTabla(lideres);
      pintarGrafica(stats);
      pintarValidadores(validadores);
    } catch (e) { mensaje(e.message, false); }
  }

  $('btn-actualizar').addEventListener('click', refrescar);
  refrescar();
  setInterval(refrescar, 30000); // la gráfica se actualiza sola cada 30 s
})();
