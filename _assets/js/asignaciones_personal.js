(() => {
  const directory = document.getElementById('personnel-directory');
  const search = directory.querySelector('#directory-search');
  const zone = directory.querySelector('#zone-filter');
  const views = directory.querySelectorAll('[data-view]');
  const normalize = value => value.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').trim();

  function filter() {
    const list = directory.querySelector('[data-list]:not([hidden])');
    const rows = list.querySelectorAll('.manager-row');
    const term = normalize(search.value);
    let count = 0;
    rows.forEach(row => {
      const person = row.querySelector('.manager-person > div');
      const content = person ? Array.from(person.children, child => child.textContent).join(' ') : row.textContent;
      row.hidden = Boolean(zone && zone.value && row.dataset.zone !== zone.value) || !normalize(content).includes(term);
      if (!row.hidden) count++;
    });
    directory.querySelector('#directory-count').textContent = count + ' ' + (count === 1 ? list.dataset.one : list.dataset.many);
    directory.querySelector('#directory-empty').hidden = count > 0 || rows.length === 0;
  }

  search.addEventListener('input', filter);
  if (zone) zone.addEventListener('change', filter);
  directory.querySelector('#directory-clear').addEventListener('click', () => {
    search.value = '';
    if (zone) zone.value = '';
    filter();
    search.focus();
  });
  views.forEach(button => button.addEventListener('click', () => {
    views.forEach(view => {
      view.setAttribute('aria-pressed', String(view === button));
      document.getElementById(view.dataset.view).hidden = view !== button;
    });
    search.value = '';
    search.placeholder = button.dataset.view === 'history' ? 'Buscar persona, fecha o estación' : 'Buscar nombre o usuario';
    search.setAttribute('aria-label', search.placeholder);
    filter();
  }));
  filter();

  if (!zone) return;
  directory.querySelector('[data-open]').addEventListener('click', () => {
    const dialog = directory.querySelector('#assign-zone');
    dialog.querySelector('form').reset();
    dialog.querySelector('#zone').value = zone.value;
    dialog.showModal();
  });
  directory.querySelectorAll('[data-remove]').forEach(button => button.addEventListener('click', () => {
    const row = button.closest('.manager-row');
    const dialog = directory.querySelector('#remove-zone');
    dialog.querySelector('[name=user]').value = row.dataset.user;
    dialog.querySelector('[name=zone]').value = row.dataset.zone;
    dialog.querySelector('#remove-person').textContent = row.querySelector('.manager-person strong').textContent;
    dialog.querySelector('#remove-number').textContent = row.dataset.zone;
    dialog.showModal();
  }));
  directory.querySelectorAll('[data-close]').forEach(button => button.addEventListener('click', () => {
    button.closest('dialog').close();
  }));
})();
