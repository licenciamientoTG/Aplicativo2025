// Icono del header con el número de solicitudes de alta de cuenta bancaria
// pendientes de Tesorería. Solo se incluye en el layout para usuarios con el
// permiso 109; el número baja solo cuando se aprueban o rechazan.
(() => {
  'use strict';

  const navItem = document.getElementById('navAlertaAltaCuenta');
  if (!navItem) return;

  fetch(routeUrl('bankaccounts.alertas'), { credentials: 'same-origin', headers: { Accept: 'application/json' } })
    .then((r) => (r.ok ? r.json() : null))
    .then((resp) => {
      const total = resp ? parseInt(resp.total, 10) || 0 : 0;
      if (!total) return;
      const texto = total > 99 ? '99+' : String(total);
      navItem.querySelectorAll('.js-alerta-alta-cuenta').forEach((b) => {
        b.textContent = texto;
        b.hidden = false;
      });
      navItem.hidden = false;
      navItem.querySelector('a')?.setAttribute('title', `${total} solicitud${total === 1 ? '' : 'es'} de alta de cuenta pendiente${total === 1 ? '' : 's'}`);
      if (window.feather) window.feather.replace();
    })
    .catch(() => {});
})();
