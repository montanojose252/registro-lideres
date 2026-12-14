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
  function qrDataUrl(texto) {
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

  function slug(s) {
    return s.normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/[^a-zA-Z0-9]+/g, '-').replace(/^-|-$/g, '').toLowerCase();
  }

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

  function pintarTabla(lideres) {
    const tbody = $('tabla-lideres');
    tbody.replaceChildren();
    if (!lideres.length) {
      tbody.appendChild(el('tr', {}, [el('td', { colspan: '5', class: 'muted', text: 'No hay líderes todavía.' })]));
      return;
    }
    lideres.forEach((l) => {
      const btnCopiar = el('button', { class: 'btn btn-sm btn-ghost', type: 'button', text: 'Copiar enlace' });
      btnCopiar.addEventListener('click', () => copiar(l.enlace, btnCopiar));
      tbody.appendChild(el('tr', {}, [
        el('td', { text: l.nombre }),
        el('td', { class: 'num', text: String(l.total_personas) }),
        el('td', {}, [el('span', { class: 'badge ' + (l.activo ? 'badge-on' : 'badge-off'), text: l.activo ? 'Activo' : 'Inactivo' })]),
        el('td', {}, [el('a', { href: l.enlace, target: '_blank', rel: 'noopener', class: 'mono small', text: l.enlace })]),
        el('td', { class: 'acciones' }, [
          el('button', { class: 'btn btn-sm', type: 'button', text: 'Ver QR', onclick: () => abrirQr(l) }),
          btnCopiar,
          el('button', { class: 'btn btn-sm btn-ghost', type: 'button', text: 'Editar', onclick: () => editar(l) }),
          el('button', { class: 'btn btn-sm btn-ghost', type: 'button', text: l.activo ? 'Desactivar' : 'Activar', onclick: () => alternar(l) }),
          el('button', { class: 'btn btn-sm btn-ghost', type: 'button', text: 'Regenerar enlace', onclick: () => regenerar(l) }),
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
  // Barras horizontales (un solo color: una sola serie, sin leyenda), etiqueta de valor al final
  // de cada barra y el total general como cifra destacada arriba.
  let chart = null;
  const COLOR = '#257de0';
  const COLOR_INACTIVO = '#9db8d9';

  const etiquetasValor = {
    id: 'etiquetasValor',
    afterDatasetsDraw(c) {
      const { ctx } = c;
      const meta = c.getDatasetMeta(0);
      ctx.save();
      ctx.fillStyle = '#191919';
      ctx.font = '600 12px system-ui, sans-serif';
      ctx.textBaseline = 'middle';
      meta.data.forEach((bar, i) => ctx.fillText(String(c.data.datasets[0].data[i]), bar.x + 6, bar.y));
      ctx.restore();
    },
  };

  function pintarGrafica(stats) {
    $('kpi-total').textContent = stats.total.toLocaleString('es-CO');
    const vacio = stats.porLider.length === 0;
    $('chart-vacio').hidden = !vacio;
    $('chart-wrap').hidden = vacio;
    if (vacio) return;

    const labels = stats.porLider.map((l) => (l.activo ? l.nombre : l.nombre + ' (inactivo)'));
    const data = stats.porLider.map((l) => l.total);
    const colores = stats.porLider.map((l) => (l.activo ? COLOR : COLOR_INACTIVO));
    $('chart-wrap').style.height = Math.max(160, stats.porLider.length * 36 + 40) + 'px';

    if (chart) {
      chart.data.labels = labels;
      chart.data.datasets[0].data = data;
      chart.data.datasets[0].backgroundColor = colores;
      chart.update();
      return;
    }
    chart = new Chart($('grafica'), {
      type: 'bar',
      data: { labels, datasets: [{ label: 'Personas registradas', data, backgroundColor: colores, borderRadius: 4, borderSkipped: 'start', maxBarThickness: 22 }] },
      options: {
        indexAxis: 'y',
        responsive: true,
        maintainAspectRatio: false,
        layout: { padding: { right: 36 } },
        plugins: {
          legend: { display: false },
          tooltip: { callbacks: { label: (ctx) => ` ${ctx.parsed.x} persona${ctx.parsed.x === 1 ? '' : 's'}` } },
        },
        scales: {
          x: { beginAtZero: true, ticks: { precision: 0, color: '#666666' }, grid: { color: '#ececec' }, border: { display: false } },
          y: { ticks: { color: '#191919' }, grid: { display: false } },
        },
      },
      plugins: [etiquetasValor],
    });
  }

  // ------------------------------------------------------- Excel con QR
  // Se arma en el navegador: una fila por líder con su QR incrustado como imagen.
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
        { header: 'Personas registradas', key: 'total', width: 13 },
        { header: 'Enlace de registro', key: 'enlace', width: 60 },
        { header: 'Código QR', key: 'qr', width: 22 },
      ];
      const head = ws.getRow(1);
      head.font = { bold: true, color: { argb: 'FFFFFFFF' } };
      head.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FF257DE0' } };
      head.alignment = { vertical: 'middle', horizontal: 'center', wrapText: true };
      head.height = 30;

      lideres.forEach((l, i) => {
        const fila = ws.addRow({
          nombre: l.nombre,
          estado: l.activo ? 'Activo' : 'Inactivo',
          total: l.total_personas,
          enlace: { text: l.enlace, hyperlink: l.enlace },
        });
        fila.height = 120; // ~160 px para el QR
        fila.alignment = { vertical: 'middle', wrapText: true };
        fila.getCell('enlace').font = { color: { argb: 'FF257DE0' }, underline: true };
        const imgId = wb.addImage({ base64: qrDataUrl(l.enlace), extension: 'png' });
        ws.addImage(imgId, { tl: { col: 4.1, row: i + 1.05 }, ext: { width: 150, height: 150 }, editAs: 'oneCell' });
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

  // ------------------------------------------------------------- Carga
  async function refrescar() {
    try {
      const [lideres, stats] = await Promise.all([api('/api/admin/lideres'), api('/api/admin/estadisticas')]);
      pintarTabla(lideres);
      pintarGrafica(stats);
    } catch (e) { mensaje(e.message, false); }
  }

  $('btn-actualizar').addEventListener('click', refrescar);
  refrescar();
  setInterval(refrescar, 30000); // la gráfica se actualiza sola cada 30 s
})();
