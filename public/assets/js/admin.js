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
    $('validadores-info').textContent = v.pin_configurado
      ? `Celulares autorizados: ${v.autorizados}.`
      : 'El PIN de validador no está configurado (validador_pin_hash en config.php). Sin PIN nadie puede validar ingresos.';
  }

  $('btn-revocar').addEventListener('click', async () => {
    if (!window.confirm('¿Desautorizar TODOS los celulares? Cada validador tendrá que escribir el PIN de nuevo.')) return;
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
