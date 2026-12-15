'use strict';
// Confirmación antes de desactivar/reactivar a una persona desde el panel del líder.
document.querySelectorAll('.form-estado').forEach((f) => {
  f.addEventListener('submit', (ev) => {
    const accion = f.elements.accion.value === 'desactivar' ? 'Desactivar' : 'Reactivar';
    const extra = accion === 'Desactivar' ? ' Dejará de contar y se liberará su cupo.' : '';
    if (!window.confirm(`¿${accion} a ${f.dataset.nombre} en este evento?${extra}`)) ev.preventDefault();
  });
});
