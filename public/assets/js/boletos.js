'use strict';
// Página pública /boletos/{token}: inscritos del evento activo agrupados por líder, con buscador.
// Descarga el boleto (PNG) de una persona o todos los de un líder en un ZIP.
// Todo dato del servidor se inserta con textContent (nunca innerHTML).
(function () {
  const pagina = document.getElementById('boletos');
  const $ = (id) => document.getElementById(id);
  let datos = { evento: null, lideres: [] };

  const sinTildes = (t) => String(t).normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();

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
    $('mensaje').textContent = texto;
    $('mensaje').className = 'mensaje ' + (ok ? 'ok-msg' : 'error-msg');
  }

  function pngBoleto(grupo, p) {
    return QrUtil.boleto({
      evento: datos.evento.nombre, fecha: datos.evento.fecha,
      nombre: p.nombre, cedula: p.cedula, lider: grupo.lider, qr: p.qr,
    });
  }

  // Últimos 4 dígitos visibles de la cédula: diferencian homónimos en el nombre del archivo.
  const nombreArchivo = (p) => `boleto-${QrUtil.slug(p.nombre) || 'persona'}-${p.cedula.slice(-4)}.png`;

  // ---------------------------------------------------------------- ZIP
  // ZIP mínimo sin compresión (método "store"): los PNG ya vienen comprimidos.
  const CRC = (() => {
    const t = new Uint32Array(256);
    for (let n = 0; n < 256; n++) {
      let c = n;
      for (let k = 0; k < 8; k++) c = c & 1 ? 0xedb88320 ^ (c >>> 1) : c >>> 1;
      t[n] = c >>> 0;
    }
    return t;
  })();
  function crc32(bytes) {
    let c = 0xffffffff;
    for (let i = 0; i < bytes.length; i++) c = CRC[(c ^ bytes[i]) & 0xff] ^ (c >>> 8);
    return (c ^ 0xffffffff) >>> 0;
  }
  function dataUrlABytes(u) {
    const bin = atob(u.slice(u.indexOf(',') + 1));
    const b = new Uint8Array(bin.length);
    for (let i = 0; i < bin.length; i++) b[i] = bin.charCodeAt(i);
    return b;
  }
  /** @param {{nombre: string, bytes: Uint8Array}[]} archivos */
  function crearZip(archivos) {
    const enc = new TextEncoder();
    const partes = [];
    const central = [];
    let offset = 0;
    const d = new Date(); // fecha y hora de los archivos en formato MS-DOS
    const hora = (d.getHours() << 11) | (d.getMinutes() << 5) | (d.getSeconds() >> 1);
    const fecha = ((d.getFullYear() - 1980) << 9) | ((d.getMonth() + 1) << 5) | d.getDate();
    archivos.forEach((f) => {
      const nombre = enc.encode(f.nombre);
      const crc = crc32(f.bytes);
      const local = new DataView(new ArrayBuffer(30));
      local.setUint32(0, 0x04034b50, true);
      local.setUint16(4, 20, true);              // versión necesaria
      local.setUint16(6, 0x0800, true);          // nombres en UTF-8
      local.setUint16(10, hora, true);
      local.setUint16(12, fecha, true);
      local.setUint32(14, crc, true);
      local.setUint32(18, f.bytes.length, true);
      local.setUint32(22, f.bytes.length, true);
      local.setUint16(26, nombre.length, true);
      partes.push(local, nombre, f.bytes);

      const cd = new DataView(new ArrayBuffer(46));
      cd.setUint32(0, 0x02014b50, true);
      cd.setUint16(4, 20, true);
      cd.setUint16(6, 20, true);
      cd.setUint16(8, 0x0800, true);
      cd.setUint16(12, hora, true);
      cd.setUint16(14, fecha, true);
      cd.setUint32(16, crc, true);
      cd.setUint32(20, f.bytes.length, true);
      cd.setUint32(24, f.bytes.length, true);
      cd.setUint16(28, nombre.length, true);
      cd.setUint32(42, offset, true);
      central.push(cd, nombre);
      offset += 30 + nombre.length + f.bytes.length;
    });
    const tamCentral = central.reduce((s, p) => s + p.byteLength, 0);
    const fin = new DataView(new ArrayBuffer(22));
    fin.setUint32(0, 0x06054b50, true);
    fin.setUint16(8, archivos.length, true);
    fin.setUint16(10, archivos.length, true);
    fin.setUint32(12, tamCentral, true);
    fin.setUint32(16, offset, true);
    return new Blob([...partes, ...central, fin], { type: 'application/zip' });
  }

  function descargarZipLider(grupo, boton) {
    boton.disabled = true;
    // setTimeout: deja pintar el botón deshabilitado antes de generar las imágenes.
    setTimeout(() => {
      try {
        const usados = new Set();
        const archivos = grupo.personas.map((p) => {
          let n = nombreArchivo(p);
          for (let i = 2; usados.has(n); i++) n = nombreArchivo(p).replace(/\.png$/, `-${i}.png`);
          usados.add(n);
          return { nombre: n, bytes: dataUrlABytes(pngBoleto(grupo, p)) };
        });
        const url = URL.createObjectURL(crearZip(archivos));
        QrUtil.descargar(url, `boletos-${QrUtil.slug(grupo.lider) || 'lider'}.zip`);
        setTimeout(() => URL.revokeObjectURL(url), 10000);
      } catch (e) {
        mensaje('No se pudo generar el ZIP. Intenta de nuevo.', false);
      } finally {
        boton.disabled = false;
      }
    }, 30);
  }

  // ------------------------------------------------------------ Listado
  function pintar() {
    const cont = $('boletos-lista');
    const abiertos = new Set(Array.from(cont.querySelectorAll('details[open]')).map((d) => d.dataset.lider));
    cont.replaceChildren();
    if (!datos.evento) {
      cont.appendChild(el('p', { class: 'muted', text: 'No hay un evento activo.' }));
      return;
    }
    const q = sinTildes($('boletos-buscar').value.trim());
    let visibles = 0;
    datos.lideres.forEach((g) => {
      // Si la búsqueda coincide con el líder se muestran todas sus personas; si no, solo las que coinciden.
      const coincideLider = !q || sinTildes(g.lider).includes(q);
      const personas = coincideLider ? g.personas : g.personas.filter((p) => sinTildes(p.nombre).includes(q));
      if (!personas.length) return;
      visibles++;
      const btnZip = el('button', { class: 'btn btn-sm btn-ghost', type: 'button', text: `Descargar los ${g.personas.length} boletos (ZIP)` });
      btnZip.addEventListener('click', () => descargarZipLider(g, btnZip));
      const filas = personas.map((p) => el('tr', {}, [
        el('td', { text: p.nombre }),
        el('td', { class: 'mono', text: p.cedula }),
        el('td', { class: 'acciones' }, [
          el('button', {
            class: 'btn btn-sm', type: 'button', text: 'Compartir por WhatsApp',
            onclick: () => QrUtil.compartir(pngBoleto(g, p), nombreArchivo(p), `Boleto de entrada: ${datos.evento.nombre}`),
          }),
          el('button', {
            class: 'btn btn-sm btn-ghost', type: 'button', text: 'Descargar boleto',
            onclick: () => QrUtil.descargar(pngBoleto(g, p), nombreArchivo(p)),
          }),
        ]),
      ]));
      const det = el('details', { 'data-lider': String(g.lider_id) }, [
        el('summary', { text: `${g.lider} (${g.personas.length})` }),
        el('div', { class: 'acciones' }, [btnZip]),
        el('div', { class: 'table-wrap' }, [el('table', {}, [
          el('thead', {}, [el('tr', {}, ['Nombre', 'Cédula', ''].map((t) => el('th', { text: t })))]),
          el('tbody', {}, filas),
        ])]),
      ]);
      det.open = !!q || abiertos.has(String(g.lider_id));
      cont.appendChild(det);
    });
    if (!visibles) {
      cont.appendChild(el('p', { class: 'muted', text: q ? 'Ningún resultado para la búsqueda.' : 'Aún no hay personas inscritas en el evento activo.' }));
    }
  }

  async function cargar() {
    try {
      let r;
      try {
        r = await ApiUtil.pedir(pagina.dataset.endpoint, { headers: { Accept: 'application/json' } });
      } catch (e) {
        console.error(e);
        throw new Error('No se pudieron cargar los boletos. Recarga la página e intenta de nuevo.');
      }
      const { res, body } = r;
      if (!res.ok || !body.lideres) throw new Error(body.error || 'No se pudieron cargar los boletos.');
      datos = body;
      $('boletos-evento').textContent = datos.evento ? 'Evento: ' + datos.evento.nombre : '';
      pintar();
    } catch (e) {
      mensaje(e.message, false);
    }
  }

  $('boletos-buscar').addEventListener('input', pintar);
  cargar();
})();
