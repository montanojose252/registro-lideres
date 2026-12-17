'use strict';
// Recuperar el QR de ingreso con cédula + celular.
(function () {
  const form = document.getElementById('form-mi-qr');
  const msg = document.getElementById('mensaje');
  const btn = form.querySelector('button[type="submit"]');

  form.addEventListener('submit', async (ev) => {
    ev.preventDefault();
    msg.textContent = '';
    msg.className = 'mensaje';
    const cedula = form.elements.cedula.value.replace(/[.\s,]/g, '');
    const telefono = form.elements.telefono.value.replace(/[\s-]/g, '').replace(/^\+?57(?=3\d{9}$)/, '');
    if (!/^[0-9]{6,10}$/.test(cedula) || !/^3[0-9]{9}$/.test(telefono)) {
      msg.textContent = 'Revisa la cédula (6 a 10 números) y el celular (10 dígitos que empiezan por 3).';
      msg.className = 'mensaje error-msg';
      return;
    }
    btn.disabled = true;
    try {
      let r;
      try {
        r = await ApiUtil.pedir(form.dataset.endpoint, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
          body: JSON.stringify({ cedula, telefono }),
        });
      } catch (e) {
        console.error(e);
        throw new Error(ApiUtil.mensajeError(e).replace('el registro', 'la búsqueda'));
      }
      const { res, body } = r;
      if (!res.ok || !body.qr) throw new Error(body.error || 'No se pudo buscar el registro.');
      form.hidden = true;
      QrUtil.mostrarQrPersona(body.nombre, body.qr);
    } catch (e) {
      msg.textContent = e.message;
      msg.className = 'mensaje error-msg';
    } finally {
      btn.disabled = false;
    }
  });
})();
