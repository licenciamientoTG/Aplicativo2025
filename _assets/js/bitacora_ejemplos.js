/* Demostración aislada: nunca envía datos ni crea registros de bitácora. */
(() => {
  'use strict';
  const prefix = 'bitacora-ejemplos-v1:';
  const activities = ['Revisión de extintores', 'Inspección de luminarias', 'Revisión de dispensarios'];
  function mount(container, stationSelect, options = {}) {
    if (!container || !stationSelect) throw new Error('Faltan el contenedor o el selector de estación.');
    const section = document.createElement('section');
    container.appendChild(section);
    const key = () => prefix + stationSelect.value;
    function read() {
      try { return JSON.parse(sessionStorage.getItem(key()) || '{}'); }
      catch (_) { return {}; }
    }
    function render() {
      section.replaceChildren();
      if (!stationSelect.value) return;
      const title = document.createElement('h3');
      title.textContent = 'PRUEBA — actividades simuladas';
      const note = document.createElement('p');
      note.textContent = 'Solo para esta sesión del navegador. No son firmas ni registros oficiales.';
      section.append(title, note);
      const saved = read();
      const list = document.createElement('ul');
      activities.forEach((activity, index) => {
        const item = document.createElement('li');
        const label = document.createElement('span');
        label.textContent = `[PRUEBA] ${activity} — ${saved[index] ? 'firma simulada' : 'pendiente de firma'} `;
        item.appendChild(label);
        if (!options.readOnly && !saved[index]) {
          const button = document.createElement('button');
          button.type = 'button'; button.textContent = 'Simular firma';
          button.addEventListener('click', () => {
            const state = read(); state[index] = true;
            try { sessionStorage.setItem(key(), JSON.stringify(state)); render(); }
            catch (_) { note.textContent = 'No se pudo guardar la simulación en esta sesión.'; }
          });
          item.appendChild(button);
        }
        list.appendChild(item);
      });
      section.appendChild(list);
      if (options.readOnly) return;
      const reset = document.createElement('button'); reset.type = 'button'; reset.textContent = 'Eliminar firmas simuladas';
      reset.addEventListener('click', () => { sessionStorage.removeItem(key()); render(); });
      section.appendChild(reset);
    }
    stationSelect.addEventListener('change', render);
    render();
    return () => { stationSelect.removeEventListener('change', render); section.remove(); };
  }
  window.BitacoraEjemplos = Object.freeze({ mount });
})();
