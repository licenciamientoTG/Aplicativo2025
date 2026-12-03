(() => {
  'use strict';

  const setupAppLauncher = () => {
    const launcher = document.querySelector('.tableros-app-launcher');
    if (!launcher) return;

    const toggle = launcher.querySelector('[data-bs-toggle="dropdown"]');
    const menu = launcher.querySelector('.tableros-app-menu');
    const close = () => {
      if (!launcher.classList.contains('show') && !menu?.classList.contains('show')) return;
      const dropdown = window.bootstrap?.Dropdown;
      const instance = dropdown && toggle ? dropdown.getInstance(toggle) : null;
      if (instance) {
        instance.hide();
        return;
      }
      launcher.classList.remove('show');
      menu?.classList.remove('show');
      toggle?.setAttribute('aria-expanded', 'false');
    };

    // Normaliza el estado al entrar para que el menú nunca aparezca abierto.
    launcher.classList.remove('show');
    menu?.classList.remove('show');
    toggle?.setAttribute('aria-expanded', 'false');

    document.addEventListener('click', (event) => {
      if (!launcher.contains(event.target)) close();
    });
    document.addEventListener('keydown', (event) => {
      if (event.key === 'Escape') close();
    });
  };

  setupAppLauncher();

  document.addEventListener('click', (event) => {
    document.querySelectorAll('.boards-preview-emoji-picker[open]').forEach((emojiPicker) => {
      if (!emojiPicker.contains(event.target)) emojiPicker.open = false;
    });
    document.querySelectorAll('.boards-preview-sticker-wrap').forEach((stickerWrap) => {
      const stickerPicker = stickerWrap.querySelector('.boards-preview-sticker-picker');
      if (stickerPicker && !stickerPicker.hidden && !stickerWrap.contains(event.target)) {
        stickerPicker.hidden = true;
        stickerWrap.querySelector('.boards-preview-icon-button')?.setAttribute('aria-expanded', 'false');
      }
    });
  });

  const app = document.getElementById('tablerosApp');
  if (!app) return;

  function apiUrl(name, params) {
    return routeUrl(`tableros_api.${name}`, params);
  }

  const csrfToken = app.dataset.csrfToken || '';
  const currentUserId = String(app.dataset.userId || '');
  const canCreateBoard = app.dataset.canCreate === '1';
  const canAdmin = app.dataset.canAdmin === '1';
  const pageMode = app.dataset.pageMode || 'boards';
  const lastBoardStorageKey = 'tableros-last-board-id';
  let noticeTimer = 0;
  let filePreviewObjectUrl = '';
  let filePreviewRequest = 0;
  let filePreviewPanelRequest = 0;
  let activePreviewFile = null;
  let activePreviewItem = null;
  let imageStageObserver = null;
  let groupHeadingResizeObserver = null;
  const els = {
    boardSelect: document.getElementById('boardSelect'),
    workspaceSelect: document.getElementById('workspaceSelect'),
    boardLoading: document.getElementById('boardLoading'),
    boardNotice: document.getElementById('boardNotice'),
    boardVisibilityManager: document.getElementById('boardVisibilityManager'),
    workspaceManagement: document.getElementById('workspaceManagement'),
    workspaceManagementStatus: document.getElementById('workspaceManagementStatus'),
    workspaceManagementList: document.getElementById('workspaceManagementList'),
    workspaceManagementEmpty: document.getElementById('workspaceManagementEmpty'),
    boardVisibilityStatus: document.getElementById('boardVisibilityStatus'),
    boardVisibilityList: document.getElementById('boardVisibilityList'),
    boardVisibilityEmpty: document.getElementById('boardVisibilityEmpty'),
    manageBoardSelect: document.getElementById('manageBoardSelect'),
    openManageBoardShare: document.getElementById('openManageBoardShare'),
    manageBoardMembersList: document.getElementById('manageBoardMembersList'),
    manageBoardMembersStatus: document.getElementById('manageBoardMembersStatus'),
    boardsEmpty: document.getElementById('boardsEmpty'),
    boardsEmptyText: document.getElementById('boardsEmptyText'),
    boardWorkspace: document.getElementById('boardWorkspace'),
    boardName: document.getElementById('boardName'),
    boardDescription: document.getElementById('boardDescription'),
    boardRole: document.getElementById('boardRole'),
    duplicateBoardDialog: document.getElementById('duplicateBoardDialog'),
    duplicateBoardForm: document.getElementById('duplicateBoardForm'),
    boardSearch: document.getElementById('boardSearch'),
    boardSearchColumn: document.getElementById('boardSearchColumn'),
    boardItemCount: document.getElementById('boardItemCount'),
    boardTableContainer: document.getElementById('boardTableContainer'),
    boardTableStatus: document.getElementById('boardTableStatus'),
    boardTableFrame: document.getElementById('boardTableFrame'),
    boardRendererArea: document.getElementById('boardRendererArea'),
    boardViewOptions: document.getElementById('boardViewOptions'),
    savedViewSelect: document.getElementById('savedViewSelect'),
    boardFiltersPanel: document.getElementById('boardFiltersPanel'),
    boardFilterRows: document.getElementById('boardFilterRows'),
    boardFilterCount: document.getElementById('boardFilterCount'),
    createBoardDialog: document.getElementById('createBoardDialog'),
    createWorkspaceDialog: document.getElementById('createWorkspaceDialog'),
    createFolderDialog: document.getElementById('createFolderDialog'),
    createGroupDialog: document.getElementById('createGroupDialog'),
    createColumnDialog: document.getElementById('createColumnDialog'),
    manageLabelsDialog: document.getElementById('manageLabelsDialog'),
    createItemDialog: document.getElementById('createItemDialog'),
    shareBoardDialog: document.getElementById('shareBoardDialog'),
    workspaceMembersDialog: document.getElementById('workspaceMembersDialog'),
    workspaceMemberForm: document.getElementById('workspaceMemberForm'),
    workspaceMemberSearch: document.getElementById('workspaceMemberSearch'),
    workspaceMemberUserId: document.getElementById('workspaceMemberUserId'),
    workspaceMemberResults: document.getElementById('workspaceMemberResults'),
    workspaceMembersList: document.getElementById('workspaceMembersList'),
    workspaceMembersStatus: document.getElementById('workspaceMembersStatus'),
    workspaceMembersOwner: document.getElementById('workspaceMembersOwner'),
    confirmDialog: document.getElementById('boardsConfirmDialog'),
    confirmTitle: document.getElementById('boardsConfirmTitle'),
    confirmMessage: document.getElementById('boardsConfirmMessage'),
    confirmCancel: document.getElementById('boardsConfirmCancel'),
    confirmAccept: document.getElementById('boardsConfirmAccept'),
    saveViewDialog: document.getElementById('saveViewDialog'),
    itemDetailsDialog: document.getElementById('itemDetailsDialog'),
    filePreviewDialog: document.getElementById('filePreviewDialog'),
    filePreviewIcon: document.getElementById('filePreviewIcon'),
    filePreviewTitle: document.getElementById('filePreviewTitle'),
    filePreviewType: document.getElementById('filePreviewType'),
    filePreviewContent: document.getElementById('filePreviewContent'),
    filePreviewPanel: document.getElementById('filePreviewPanel'),
    createBoardForm: document.getElementById('createBoardForm'),
    createWorkspaceForm: document.getElementById('createWorkspaceForm'),
    createFolderForm: document.getElementById('createFolderForm'),
    createGroupForm: document.getElementById('createGroupForm'),
    createColumnForm: document.getElementById('createColumnForm'),
    manageLabelsForm: document.getElementById('manageLabelsForm'),
    managedLabelsList: document.getElementById('managedLabelsList'),
    createItemForm: document.getElementById('createItemForm'),
    shareBoardForm: document.getElementById('shareBoardForm'),
    boardMembersList: document.getElementById('boardMembersList'),
    boardMembersStatus: document.getElementById('boardMembersStatus'),
    saveViewForm: document.getElementById('saveViewForm'),
    newItemGroup: document.getElementById('newItemGroup'),
    shareUserSearch: document.getElementById('shareUserSearch'),
    shareUserSelect: document.getElementById('shareUserSelect'),
    shareUserResults: document.getElementById('shareUserResults'),
    clearShareUser: document.getElementById('clearShareUser'),
    newColumnName: document.getElementById('newColumnName'),
    newColumnType: document.getElementById('newColumnType'),
    columnOptionsField: document.getElementById('columnOptionsField'),
    newColumnOptions: document.getElementById('newColumnOptions'),
    columnControlsPanel: document.getElementById('columnControlsPanel'),
    columnControlsList: document.getElementById('columnControlsList'),
    columnTypeHelp: document.getElementById('columnTypeHelp'),
    itemCommentsList: document.getElementById('itemCommentsList'),
    itemCommentStatus: document.getElementById('itemCommentStatus'),
    itemCommentForm: document.getElementById('itemCommentForm'),
    itemFilesList: document.getElementById('itemFilesList'),
    itemFilesStatus: document.getElementById('itemFilesStatus'),
    itemFileTypes: document.getElementById('itemFileTypes'),
    itemRelationsList: document.getElementById('itemRelationsList'),
    itemRelationsStatus: document.getElementById('itemRelationsStatus'),
    itemRelationForm: document.getElementById('itemRelationForm'),
    relationTargetBoard: document.getElementById('relationTargetBoard'),
    relationTargetItem: document.getElementById('relationTargetItem'),
    itemDependenciesList: document.getElementById('itemDependenciesList'),
    itemDependencyForm: document.getElementById('itemDependencyForm'),
    dependencyTargetItem: document.getElementById('dependencyTargetItem'),
    itemParentSelect: document.getElementById('itemParentSelect'),
    itemSubtasksList: document.getElementById('itemSubtasksList'),
    itemActivityList: document.getElementById('itemActivityList'),
    itemActivityStatus: document.getElementById('itemActivityStatus'),
    automationList: document.getElementById('automationList'),
    automationListStatus: document.getElementById('automationListStatus'),
    automationPermissionsNote: document.getElementById('automationPermissionsNote'),
    automationRunsList: document.getElementById('automationRunsList'),
    automationRunsStatus: document.getElementById('automationRunsStatus'),
    automationForm: document.getElementById('automationForm'),
    automationEditorPanel: document.getElementById('automationEditorPanel'),
    automationFilterField: document.getElementById('automationFilterField'),
    automationFilterValueFields: document.getElementById('automationFilterValueFields'),
    automationActionType: document.getElementById('automationActionType'),
    automationActionFields: document.getElementById('automationActionFields'),
    automationTrigger: document.getElementById('automationTrigger'),
    automationScheduleField: document.getElementById('automationScheduleField')
  };

  const state = {
    boards: [],
    workspaces: [],
    folders: [],
    selectedWorkspaceId: '',
    collapsedFolderIds: new Set(),
    pendingFolderContext: null,
    board: null,
    groups: [],
    columns: [],
    items: [],
    views: [],
    viewsAvailable: true,
    activeViewType: 'table',
    activeSavedViewId: '',
    viewConfig: {},
    filters: [],
    filterDraft: [],
    calendarMonth: new Date(new Date().getFullYear(), new Date().getMonth(), 1),
    collapsedGroups: new Set(),
    columnMenuState: { filters: [], sort: null, groupBy: null, collapsedColumns: new Set() },
    columnDialogAction: null,
    draggedItemId: '',
    draggedItemIds: [],
    suppressItemClickUntil: 0,
    summaryFunctions: {},
    summaryPeople: new Map(),
    summaryPeopleRequested: new Set(),
    selectedItemIds: new Set(),
    bulkMoveInFlight: false,
    inlineAddGroupId: '',
    activeBoardRequest: 0,
    userSearchTimer: null,
    activeDetailRequest: 0,
    detailItemId: '',
    createParentId: '',
    itemComments: [],
    itemActivity: [],
    itemFileTypeFilter: 'all',
    itemRelations: [],
    itemDependencies: [],
    automations: [],
    automationRuns: [],
    automationRequest: 0,
    targetBoardItems: [],
    fileVersions: {},
    fileHistoryVisible: {},
    fileHistoryLoading: {},
    fileHistoryErrors: {},
    boardMembers: [],
    workspaceMembers: [],
    recycleMode: '',
    recycleEntries: []
  };
  const itemCommentSelectedStickers = [];
  const itemCommentSelectedFiles = [];
  const itemCommentPendingByItem = new Map();
  let groupSortable = null;
  let columnSortables = [];
  let columnOrderSaving = false;
  let navSortables = [];
  let itemSortables = [];
  let kanbanSortables = [];
  let navOrderSaving = false;
  let itemOrderSaving = false;
  let suppressNavClickUntil = 0;

  async function saveNavOrder(entityType, entityId, anchorId, placement, targetParentId) {
    if (navOrderSaving) return;
    navOrderSaving = true;
    navSortables.forEach((sortable) => sortable.option('disabled', true));
    try {
      const payload = { entity_type: entityType, entity_id: entityId, anchor_id: anchorId, placement };
      if (targetParentId !== undefined) payload.target_parent_id = targetParentId;
      const result = await post(apiUrl('reorder_structure'), payload);
      ['workspaces', 'folders', 'boards'].forEach((key) => { if (Array.isArray(result.data?.[key])) state[key] = result.data[key]; });
      setNotice('Orden guardado.', 'success');
    } catch (error) {
      setNotice(errorMessage(error, 'No se pudo guardar el orden.'), 'error');
    } finally {
      navOrderSaving = false;
      renderBoardOptions();
      const selector = entityType === 'board' ? '[data-nav-board]' : '[data-toggle-folder]';
      document.querySelector(`[data-nav-entity-id="${String(entityId)}"] ${selector}`)?.focus({ preventScroll: true });
    }
  }
  let shareUserSearchRequest = 0;
  let boardMembersRequest = 0;
  let selectedShareUser = null;

  function setNotice(message, type = 'error') {
    window.clearTimeout(noticeTimer);
    noticeTimer = 0;
    els.boardNotice.textContent = message;
    els.boardNotice.className = `boards-notice is-${type}`;
    els.boardNotice.hidden = !message;
    if (message) {
      const duration = type === 'error' ? 8000 : 4500;
      noticeTimer = window.setTimeout(() => {
        els.boardNotice.hidden = true;
        els.boardNotice.textContent = '';
        noticeTimer = 0;
      }, duration);
    }
  }

  function recycleAction(label, entityType, entityId, operation, boardId = state.board?.id) {
    const iconActions = ['trash', 'archive', 'permanent'];
    const button = makeElement('button', 'boards-text-button boards-recycle-action', iconActions.includes(operation) ? '' : label);
    button.type = 'button';
    button.dataset.recycleAction = operation;
    button.dataset.recycleType = entityType;
    button.dataset.recycleId = String(entityId);
    if (boardId != null) button.dataset.recycleBoard = String(boardId);
    button.setAttribute('aria-label', `${label}: ${entityType} ${entityId}`);
    button.title = label;
    if (operation === 'archive') button.innerHTML = '<i class="fa-solid fa-box-archive" aria-hidden="true"></i>';
    else if (iconActions.includes(operation)) button.innerHTML = '<i class="fa-solid fa-trash-can" aria-hidden="true"></i>';
    return button;
  }

  async function runRecycleAction(button) {
    const { recycleAction: action, recycleType: entityType, recycleId: entityId, recycleBoard: boardId } = button.dataset;
    const archive = action === 'archive';
    const label = action === 'trash' ? 'Mover a la papelera' : archive ? 'Archivar' : ['restore', 'restore_archive'].includes(action) ? 'Restaurar' : 'Eliminar definitivamente';
    const permanent = action === 'permanent';
    const folderNotice = entityType === 'folder'
      ? `\n\nTambién se ${archive ? 'archivarán' : 'moverán a la papelera'} todas las subcarpetas, los tableros y todo su contenido.`
      : '';
    if (!await confirmAction(`${label} este elemento?${folderNotice}`, { title: label, confirmLabel: label, danger: permanent || action === 'trash' })) return;
    button.disabled = true;
    try {
      if (action === 'restore' || action === 'permanent') {
        const endpoint = action === 'restore' ? 'restore_trash' : 'permanently_delete_trash';
        await post(apiUrl(endpoint), { entry_id: entityId });
      } else if (action === 'restore_archive') {
        await post(apiUrl('restore_archive'), { entry_id: button.dataset.recycleEntry || entityId });
      } else {
        const payload = { entity_type: entityType, entity_id: entityId, ...(boardId ? { board_id: boardId } : {}) };
        await post(archive ? apiUrl('archive') : apiUrl('trash'), payload);
      }
      if (entityType === 'file' && els.filePreviewDialog?.open) closeDialog(els.filePreviewDialog);
      if (action === 'trash' || archive) {
        if (entityType === 'board' && String(state.board?.id) === String(entityId)) {
          state.board = null;
          els.boardWorkspace.hidden = true;
          await loadBoards();
        } else if (entityType === 'folder') {
          await loadBoards();
        } else if (['item', 'subitem', 'group', 'column', 'file'].includes(entityType)) {
          await loadBoard(state.board?.id, true);
        }
      }
      if (state.recycleMode) await loadRecycleView(state.recycleMode);
      setNotice(`${label} correctamente.`, 'success');
    } catch (error) {
      setNotice(errorMessage(error), 'error');
    } finally { button.disabled = false; }
  }

  async function loadRecycleView(mode) {
    state.recycleMode = mode;
    els.boardWorkspace.hidden = true;
    els.boardsEmpty.hidden = true;
    const section = document.getElementById('trashArchiveView');
    const list = document.getElementById('trashArchiveList');
    const status = document.getElementById('trashArchiveStatus');
    const title = document.getElementById('trashArchiveTitle');
    const description = document.getElementById('trashArchiveDescription');
    document.getElementById('trashFilters').hidden = mode !== 'trash';
    title.textContent = mode === 'trash' ? 'Papelera' : 'Archivados';
    description.textContent = mode === 'trash' ? 'Los elementos eliminados se pueden restaurar o eliminar definitivamente.' : 'Los elementos archivados se pueden restaurar.';
    section.hidden = false;
    list.replaceChildren();
    status.textContent = 'Cargando elementos…';
    try {
      const workspaceId = mode === 'trash' && state.selectedWorkspaceId ? `?workspace_id=${encodeURIComponent(state.selectedWorkspaceId)}` : '';
      const result = await request(`${apiUrl(mode)}${workspaceId}`);
      const entries = Array.isArray(result.data) ? result.data : (Array.isArray(result.data?.entries) ? result.data.entries : []);
      state.recycleEntries = entries;
      if (mode === 'trash') populateTrashFilters(entries);
      renderRecycleEntries();
    } catch (error) { status.textContent = errorMessage(error, 'No se pudieron cargar los elementos.'); }
  }

  function recycleLocation(entry) {
    return String(entry.location || [entry.board_name, entry.workspace_name].filter(Boolean).join(' · ') || entry.workspace_name || 'Ubicación no disponible');
  }

  function formatRecycleDate(value) {
    if (!value) return 'No disponible';
    const date = new Date(value);
    return Number.isNaN(date.getTime()) ? String(value) : new Intl.DateTimeFormat('es-MX', { dateStyle: 'medium', timeStyle: 'short' }).format(date);
  }

  function recycleEntityTypeLabel(type) {
    const labels = { group: 'Grupo', item: 'Elemento' };
    return labels[String(type || '').toLowerCase()] || String(type || 'Elemento');
  }

  function populateTrashFilters(entries) {
    const typeSelect = document.getElementById('trashTypeFilter');
    const locationSelect = document.getElementById('trashLocationFilter');
    const previousType = typeSelect.value;
    const previousLocation = locationSelect.value;
    const types = [...new Set(entries.map((entry) => String(entry.entity_type || entry.type || 'elemento')))].sort();
    const locations = [...new Set(entries.map(recycleLocation))].sort((a, b) => a.localeCompare(b, 'es-MX'));
    typeSelect.replaceChildren(new Option('Todos los tipos', ''), ...types.map((type) => new Option(recycleEntityTypeLabel(type), type)));
    locationSelect.replaceChildren(new Option('Todas las ubicaciones', ''), ...locations.map((location) => new Option(location, location)));
    if (types.includes(previousType)) typeSelect.value = previousType;
    if (locations.includes(previousLocation)) locationSelect.value = previousLocation;
  }

  function renderRecycleEntries() {
    const list = document.getElementById('trashArchiveList');
    const status = document.getElementById('trashArchiveStatus');
    const isTrash = state.recycleMode === 'trash';
    const typeFilter = isTrash ? document.getElementById('trashTypeFilter').value : '';
    const locationFilter = isTrash ? document.getElementById('trashLocationFilter').value : '';
    const dateFilter = isTrash ? document.getElementById('trashDateFilter').value : '';
    const entries = state.recycleEntries.filter((entry) => {
      const type = String(entry.entity_type || entry.type || 'elemento');
      if (typeFilter && type !== typeFilter) return false;
      if (locationFilter && recycleLocation(entry) !== locationFilter) return false;
      if (dateFilter) {
        const deletedAt = new Date(entry.deleted_at);
        if (Number.isNaN(deletedAt.getTime())) return false;
        const deletedDate = `${deletedAt.getFullYear()}-${String(deletedAt.getMonth() + 1).padStart(2, '0')}-${String(deletedAt.getDate()).padStart(2, '0')}`;
        if (deletedDate !== dateFilter) return false;
      }
      return true;
    });
    list.replaceChildren();
    entries.forEach((entry) => {
      const row = makeElement('article', 'boards-recycle-entry');
      row.setAttribute('role', 'listitem');
      const type = entry.entity_type || entry.type || 'elemento';
      const id = state.recycleMode === 'trash' ? (entry.entry_id ?? entry.id) : (entry.entity_id ?? entry.id);
      const titleText = entry.name || entry.entity_name || `${recycleEntityTypeLabel(type)} ${entry.entity_id ?? id}`;
      row.append(makeElement('div', 'boards-recycle-entry-copy', titleText));
      row.append(makeElement('small', 'boards-recycle-entry-type', recycleEntityTypeLabel(type)));
      if (isTrash) {
        const metadata = makeElement('div', 'boards-recycle-entry-metadata');
        metadata.append(
          makeElement('span', '', `Ubicación: ${recycleLocation(entry)}`),
          makeElement('span', '', `Eliminado por: ${entry.deleted_by_name || 'No disponible'}`),
          makeElement('span', '', `Eliminado: ${formatRecycleDate(entry.deleted_at)}`),
          makeElement('span', '', `Expira: ${formatRecycleDate(entry.expires_at)}`)
        );
        row.append(metadata);
      } else if (entry.board_name || entry.workspace_name) {
        row.append(makeElement('small', 'boards-recycle-entry-location', recycleLocation(entry)));
      }
      const actions = makeElement('div', 'boards-recycle-entry-actions');
      const restore = recycleAction('Restaurar', type, id, isTrash ? 'restore' : 'restore_archive', entry.board_id);
      restore.dataset.recycleEntry = String(entry.entry_id ?? entry.id);
      actions.append(restore);
      if (isTrash) actions.append(recycleAction('Eliminar definitivamente', type, id, 'permanent'));
      row.append(actions);
      list.append(row);
    });
    status.textContent = entries.length ? `${entries.length} de ${state.recycleEntries.length} elemento${state.recycleEntries.length === 1 ? '' : 's'}.` : 'No hay elementos que coincidan con estos filtros.';
  }

  function clearNotice() {
    window.clearTimeout(noticeTimer);
    noticeTimer = 0;
    els.boardNotice.hidden = true;
    els.boardNotice.textContent = '';
  }

  function errorMessage(error, fallback = 'No se pudo completar la solicitud.') {
    return error && error.message ? error.message : fallback;
  }

  async function request(path, options = {}) {
    const response = await fetch(path, {
      cache: 'no-store',
      credentials: 'same-origin',
      headers: {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        ...(options.body ? { 'Content-Type': 'application/json' } : {}),
        ...(options.headers || {})
      },
      ...options
    });
    let result;
    try {
      result = await response.json();
    } catch (error) {
      throw new Error(response.ok ? 'El servidor devolvió una respuesta inesperada.' : `Error del servidor (HTTP ${response.status}).`);
    }
    if (!response.ok || result.success === false) {
      const requestError = new Error(result.error?.message || result.message || `Error del servidor (HTTP ${response.status}).`);
      requestError.status = response.status;
      requestError.code = result.error?.code || result.code || '';
      throw requestError;
    }
    return result;
  }

  function post(path, payload) {
    return request(path, {
      method: 'POST',
      body: JSON.stringify({ csrf_token: csrfToken, ...payload })
    });
  }

  function showLoading(show, message = 'Cargando tus tableros…') {
    els.boardLoading.hidden = !show;
    els.boardLoading.lastElementChild.textContent = message;
  }

  function openDialog(dialog, preferredFocus = null) {
    if (!dialog) return;
    if (typeof dialog.showModal === 'function' && !dialog.open) dialog.showModal();
    else dialog.setAttribute('open', '');
    const field = preferredFocus || dialog.querySelector('input:not([type="hidden"]), select, textarea');
    if (field) window.setTimeout(() => field.focus(), 0);
  }

  function closeDialog(dialog) {
    if (!dialog) return;
    if (typeof dialog.close === 'function') dialog.close();
    else dialog.removeAttribute('open');
  }

  function confirmAction(message, { title = 'Confirmar acción', confirmLabel = 'Continuar', danger = false } = {}) {
    const dialog = els.confirmDialog;
    if (!dialog || dialog.open) return Promise.resolve(false);
    els.confirmTitle.textContent = title;
    els.confirmAccept.textContent = confirmLabel;
    els.confirmAccept.classList.toggle('boards-confirm-danger', danger);
    const paragraphs = String(message).split(/\n{2,}/).map((paragraph) => paragraph.trim()).filter(Boolean);
    els.confirmMessage.replaceChildren(...paragraphs.map((paragraph) => makeElement('p', '', paragraph)));
    dialog.returnValue = '';
    return new Promise((resolve) => {
      const cancel = () => dialog.close('cancel');
      const accept = () => dialog.close('confirm');
      dialog.addEventListener('close', () => {
        els.confirmCancel.removeEventListener('click', cancel);
        els.confirmAccept.removeEventListener('click', accept);
        resolve(dialog.returnValue === 'confirm');
      }, { once: true });
      els.confirmCancel.addEventListener('click', cancel);
      els.confirmAccept.addEventListener('click', accept);
      if (typeof dialog.showModal === 'function') dialog.showModal();
      else dialog.setAttribute('open', '');
      els.confirmCancel.focus();
    });
  }

  function dialogSubmit(form, callback) {
    form.addEventListener('submit', async (event) => {
      event.preventDefault();
      if (!form.reportValidity()) return;
      const button = form.querySelector('[type="submit"]');
      const label = button.textContent;
      button.disabled = true;
      button.textContent = 'Guardando…';
      try {
        await callback(new FormData(form));
        form.reset();
      } catch (error) {
        setNotice(errorMessage(error), 'error');
      } finally {
        button.disabled = false;
        button.textContent = label;
      }
    });
  }

  function getRouteBoardId() {
    const match = window.location.pathname.match(/\/tableros\/board\/([^/]+)/);
    if (!match) return '';
    try {
      return decodeURIComponent(match[1]);
    } catch (error) {
      return match[1];
    }
  }

  function updateBoardRoute(id, replace = false) {
    const path = id ? routeUrl('tableros.board', { id: id }) : routeUrl('tableros.index');
    if (window.location.pathname === path) return;
    window.history[replace ? 'replaceState' : 'pushState']({ boardId: id }, '', path);
  }

  function renderBoardOptions() {
    const previous = els.boardSelect.value;
    els.boardSelect.replaceChildren();
    const prompt = document.createElement('option');
    prompt.value = '';
    prompt.textContent = state.boards.length ? 'Selecciona un tablero' : 'No hay tableros';
    els.boardSelect.append(prompt);
    state.boards.forEach((board) => {
      const option = document.createElement('option');
      option.value = String(board.id);
      option.textContent = board.name || 'Tablero sin nombre';
      els.boardSelect.append(option);
    });
    els.boardSelect.disabled = state.boards.length === 0;
    if (state.boards.some((board) => String(board.id) === String(previous))) {
      els.boardSelect.value = String(previous);
    }
    renderBoardNav();
  }

  function folderPath(folderId, workspaceId) {
    const byId = new Map(state.folders.filter((folder) => String(folder.workspace_id) === String(workspaceId)).map((folder) => [String(folder.id), folder]));
    const parts = [];
    let current = byId.get(String(folderId));
    while (current) {
      parts.unshift(current.name || 'Carpeta sin nombre');
      current = current.parent_folder_id == null ? null : byId.get(String(current.parent_folder_id));
    }
    return parts.join(' / ');
  }

  function folderDepth(folderId, workspaceId) {
    const path = folderPath(folderId, workspaceId);
    return path ? path.split(' / ').length : 0;
  }

  function populateWorkspaceSelectors() {
    const workspaceSelect = document.getElementById('newBoardWorkspace');
    const folderSelect = document.getElementById('newBoardFolder');
    const folderWorkspace = document.getElementById('newFolderWorkspace');
    const parentSelect = document.getElementById('newFolderParent');
    [workspaceSelect, folderWorkspace].forEach((select) => {
      if (!select) return;
      const previous = state.selectedWorkspaceId || select.value;
      select.replaceChildren();
      state.workspaces.filter((workspace) => canCreateInWorkspace(workspace)).forEach((workspace) => {
        const option = makeElement('option', '', workspace.name || 'Espacio sin nombre');
        option.value = String(workspace.id);
        select.append(option);
      });
      if (Array.from(select.options).some((option) => option.value === String(previous))) select.value = String(previous);
    });
    const updateFolders = (select, workspaceId, includeRoot) => {
      if (!select) return;
      const previous = select.value;
      select.replaceChildren();
      if (includeRoot) {
        const root = makeElement('option', '', 'Sin carpeta · raíz del espacio');
        root.value = '';
        select.append(root);
      }
      state.folders.filter((folder) => String(folder.workspace_id) === String(workspaceId)
        && (select.id !== 'newFolderParent' || folderDepth(folder.id, workspaceId) < 3)).forEach((folder) => {
        const option = makeElement('option', '', folderPath(folder.id, workspaceId));
        option.value = String(folder.id);
        select.append(option);
      });
      if (Array.from(select.options).some((option) => option.value === previous)) select.value = previous;
    };
    updateFolders(folderSelect, workspaceSelect?.value || state.selectedWorkspaceId, true);
    updateFolders(parentSelect, folderWorkspace?.value || state.selectedWorkspaceId, true);
  }

  function refreshFolderChoices(workspaceId, preserveParent = true) {
    const folderSelect = document.getElementById('newBoardFolder');
    const parentSelect = document.getElementById('newFolderParent');
    const fill = (select, includeRoot) => {
      if (!select) return;
      const previous = preserveParent ? select.value : '';
      select.replaceChildren();
      if (includeRoot) {
        const root = makeElement('option', '', 'Sin carpeta · raíz del espacio');
        root.value = '';
        select.append(root);
      }
      state.folders.filter((folder) => String(folder.workspace_id) === String(workspaceId)
        && (select.id !== 'newFolderParent' || folderDepth(folder.id, workspaceId) < 3)).forEach((folder) => {
        const option = makeElement('option', '', folderPath(folder.id, workspaceId));
        option.value = String(folder.id);
        select.append(option);
      });
      if (Array.from(select.options).some((option) => option.value === previous)) select.value = previous;
    };
    fill(folderSelect, true);
    fill(parentSelect, true);
  }

  function openCreateFolder(workspaceId = state.selectedWorkspaceId, parentFolderId = '') {
    const workspace = state.workspaces.find((entry) => String(entry.id) === String(workspaceId));
    if (!canCreateInWorkspace(workspace)) {
      setNotice('No tienes permiso para crear carpetas en este espacio de trabajo.', 'error');
      return;
    }
    populateWorkspaceSelectors();
    const workspaceSelect = document.getElementById('newFolderWorkspace');
    if (workspaceSelect && workspaceId) workspaceSelect.value = String(workspaceId);
    refreshFolderChoices(workspaceSelect?.value, false);
    const parentSelect = document.getElementById('newFolderParent');
    if (parentSelect && parentFolderId) parentSelect.value = String(parentFolderId);
    const parentLabel = document.querySelector('label[for="newFolderParent"]');
    const parentDepth = parentFolderId ? folderDepth(parentFolderId, workspaceSelect?.value) : 0;
    document.getElementById('createFolderTitle').textContent = parentFolderId ? 'Crear subcarpeta' : 'Crear carpeta';
    if (parentLabel) parentLabel.hidden = parentDepth >= 3;
    if (parentSelect) parentSelect.hidden = parentDepth >= 3;
    if (parentDepth >= 3 && parentSelect) parentSelect.value = String(parentFolderId);
    openDialog(els.createFolderDialog);
  }

  function openCreateBoard(workspaceId = state.selectedWorkspaceId, folderId = '') {
    const eligible = state.workspaces.filter((workspace) => canCreateInWorkspace(workspace));
    if (!eligible.length) {
      openDialog(els.createWorkspaceDialog);
      setNotice('Crea un espacio de trabajo antes de crear tableros.', 'info');
      return;
    }
    if (!eligible.some((workspace) => String(workspace.id) === String(workspaceId))) workspaceId = eligible[0].id;
    populateWorkspaceSelectors();
    const workspaceSelect = document.getElementById('newBoardWorkspace');
    if (workspaceSelect && workspaceId) workspaceSelect.value = String(workspaceId);
    refreshFolderChoices(workspaceSelect?.value, false);
    const folderSelect = document.getElementById('newBoardFolder');
    if (folderSelect && folderId) folderSelect.value = String(folderId);
    openDialog(els.createBoardDialog);
  }

  function renderBoardNav() {
    navSortables.forEach((sortable) => sortable.destroy());
    navSortables = [];
    const list = document.getElementById('boardNavList');
    const search = document.getElementById('boardNavSearch');
    if (!list || !search) return;
    const query = search.value.trim().toLocaleLowerCase('es-MX');
    const activeWorkspace = state.selectedWorkspaceId || state.board?.workspace_id;
    if (!state.workspaces.some((workspace) => String(workspace.id) === String(activeWorkspace))) {
      state.selectedWorkspaceId = String(state.workspaces[0]?.id || '');
    } else {
      state.selectedWorkspaceId = String(activeWorkspace || '');
    }
    const selector = document.getElementById('workspaceSelect');
    if (selector) {
      selector.replaceChildren();
      state.workspaces.forEach((workspace) => {
        const option = makeElement('option', '', workspace.name || 'Espacio sin nombre');
        option.value = String(workspace.id);
        selector.append(option);
      });
      selector.value = state.selectedWorkspaceId;
      if (selector.value) state.selectedWorkspaceId = selector.value;
      renderWorkspacePicker();
    }
    list.replaceChildren();
    const workspaceId = String(state.selectedWorkspaceId || '');
    const workspace = state.workspaces.find((entry) => String(entry.id) === workspaceId);
    const rootFolderButton = document.getElementById('navCreateFolder');
    const rootBoardButton = document.getElementById('navCreateBoard');
    if (rootFolderButton) rootFolderButton.hidden = !canCreateInWorkspace(workspace);
    if (rootBoardButton) rootBoardButton.hidden = !canCreateInWorkspace(workspace);
    if (!workspace) {
      list.append(makeElement('p', 'boards-nav-empty', state.workspaces.length ? 'No hay contenido en este espacio.' : 'Crea un espacio de trabajo para empezar.'));
      return;
    }
    const workspaceFolders = state.folders.filter((folder) => String(folder.workspace_id) === workspaceId);
    const restricted = !canCreateInWorkspace(workspace);
    const folderNodes = new Map(workspaceFolders.map((folder) => [String(folder.id), { ...folder, children: [], boards: [] }]));
    const roots = [];
    folderNodes.forEach((folder) => {
      const parent = folder.parent_folder_id == null ? null : folderNodes.get(String(folder.parent_folder_id));
      (parent ? parent.children : roots).push(folder);
    });
    const workspaceBoards = state.boards.filter((board) => String(board.workspace_id) === workspaceId);
    const rootBoards = [];
    workspaceBoards.forEach((board) => {
      const parent = board.folder_id == null ? null : folderNodes.get(String(board.folder_id));
      (parent ? parent.boards : rootBoards).push(board);
    });
    const matchesText = (label) => !query || String(label || '').toLocaleLowerCase('es-MX').includes(query);
    const attachNavHandle = (node, entity, entityType, container) => {
      node.dataset.navEntityId = String(entity.id);
      node.dataset.canReorder = entity.can_reorder ? '1' : '0';
      if (!entity.can_reorder || query || navOrderSaving) return;
      node.addEventListener('keydown', (event) => {
        if (node.dataset.canReorder !== '1' || !['ArrowUp', 'ArrowDown'].includes(event.key)
          || event.target.closest('.boards-nav-folder-actions')) return;
        event.preventDefault();
        const siblings = [...container.children];
        const index = siblings.indexOf(node);
        const direction = event.key === 'ArrowUp' ? -1 : 1;
        const anchor = siblings[index + direction];
        if (anchor) void saveNavOrder(entityType, entity.id, anchor.dataset.navEntityId, direction < 0 ? 'before' : 'after');
      });
    };
    const makeNavList = (parent, entityType, parentFolderId = null) => {
      const container = makeElement('div', 'boards-nav-siblings');
      container.dataset.navParentId = parentFolderId == null ? '' : String(parentFolderId);
      if (parentFolderId == null) container.dataset.navRoot = '1';
      parent.append(container);
      if (window.Sortable && !query && !navOrderSaving) {
        navSortables.push(window.Sortable.create(container, {
          draggable: '[data-nav-entity-id]',
          group: { name: `tableros-${entityType}`, pull: true, put: true },
          handle: entityType === 'board' ? '.boards-nav-board' : '.boards-nav-folder-row',
          filter: '.boards-nav-folder-actions, .boards-nav-folder-actions *',
          preventOnFilter: false,
          animation: 180, forceFallback: true, fallbackOnBody: true, fallbackTolerance: 4,
          ghostClass: 'boards-sortable-ghost',
          onStart: () => { suppressNavClickUntil = Date.now() + 1000; app.dataset.navDraggingType = entityType; app.classList.add('is-nav-dragging'); },
          onMove: (event) => {
            navSortables.forEach((sortable) => sortable.el.classList.toggle('is-nav-drop-target', sortable.el === event.to));
            if (entityType !== 'folder') return true;
            const movingId = String(event.dragged?.dataset.navEntityId || '');
            const targetParentId = String(event.to?.dataset.navParentId || '');
            if (!movingId || !targetParentId) return true;
            let parent = folderNodes.get(targetParentId);
            while (parent) {
              if (String(parent.id) === movingId) return false;
              parent = parent.parent_folder_id == null ? null : folderNodes.get(String(parent.parent_folder_id));
            }
            return true;
          },
          onEnd: (event) => {
            suppressNavClickUntil = Date.now() + 800;
            app.classList.remove('is-nav-dragging');
            delete app.dataset.navDraggingType;
            navSortables.forEach((sortable) => sortable.el.classList.remove('is-nav-drop-target'));
            const previousParentId = String(event.from?.dataset.navParentId || '');
            const targetParentId = String(event.to?.dataset.navParentId || '');
            const changedParent = previousParentId !== targetParentId;
            if (!changedParent && event.to?.dataset.navDropOnly === '1') {
              renderBoardOptions();
              return;
            }
            if (!changedParent && event.oldIndex === event.newIndex) return;
            const before = event.item.nextElementSibling;
            const anchor = before || event.item.previousElementSibling;
            if (changedParent) {
              void saveNavOrder(entityType, event.item.dataset.navEntityId, anchor?.dataset.navEntityId, before ? 'before' : 'after', targetParentId || null);
            } else if (anchor) {
              void saveNavOrder(entityType, event.item.dataset.navEntityId, anchor.dataset.navEntityId, before ? 'before' : 'after');
            }
          }
        }));
      }
      return container;
    };
    const byPosition = (a, b) => Number(a.sort_order || 0) - Number(b.sort_order || 0) || Number(a.id) - Number(b.id);
    const renderBoard = (board, depth, container) => {
      if (!matchesText(board.name)) return;
      const link = makeElement('button', 'boards-nav-board');
      link.type = 'button';
      link.dataset.navBoard = String(board.id);
      link.style.setProperty('--nav-depth', String(depth));
      link.title = board.name || 'Tablero sin nombre';
      if (state.board && String(state.board.id) === String(board.id)) {
        link.classList.add('is-active');
        link.setAttribute('aria-current', 'page');
      }
      const icon = makeElement('i', 'fa-solid fa-table-cells');
      icon.setAttribute('aria-hidden', 'true');
      link.append(icon, makeElement('span', '', board.name || 'Tablero sin nombre'));
      const node = makeElement('div', 'boards-nav-board-node');
      node.append(link);
      attachNavHandle(node, board, 'board', container);
      container.append(node);
    };
    const renderFolder = (folder, depth = 0, container) => {
      const subtreeMatches = (node) => matchesText(node.name)
        || node.boards.some((board) => matchesText(board.name))
        || node.children.some(subtreeMatches);
      if (query && !subtreeMatches(folder)) return;
      const row = makeElement('div', 'boards-nav-folder-row');
      row.style.setProperty('--nav-depth', String(depth));
      const toggle = makeElement('button', 'boards-nav-folder');
      toggle.type = 'button';
      toggle.dataset.toggleFolder = String(folder.id);
      const folderColor = /^#[\da-f]{3,8}$/i.test(String(folder.color || '')) ? String(folder.color) : '#61d5a8';
      toggle.style.setProperty('--folder-color', folderColor);
      const collapsed = state.collapsedFolderIds.has(String(folder.id)) && !query;
      toggle.setAttribute('aria-expanded', String(!collapsed));
      toggle.append(makeElement('i', `fa-solid ${collapsed ? 'fa-chevron-right' : 'fa-chevron-down'}`, ''));
      toggle.append(makeElement('i', 'fa-regular fa-folder', ''));
      toggle.append(makeElement('span', '', folder.name || 'Carpeta sin nombre'));
      row.append(toggle);
      if (canCreateInWorkspace(workspace)) {
        const actions = makeElement('span', 'boards-nav-folder-actions');
        if (depth < 2) {
          const addFolder = makeElement('button', '', '');
          addFolder.type = 'button'; addFolder.dataset.createChildFolder = String(folder.id);
          addFolder.title = 'Crear subcarpeta'; addFolder.setAttribute('aria-label', `Crear subcarpeta en ${folder.name}`);
          addFolder.append(makeElement('i', 'fa-regular fa-folder-plus', ''));
          actions.append(addFolder);
        }
        const addBoard = makeElement('button', '', '');
        addBoard.type = 'button'; addBoard.dataset.createBoardFolder = String(folder.id);
        addBoard.title = 'Crear tablero en esta carpeta'; addBoard.setAttribute('aria-label', `Crear tablero en ${folder.name}`);
        addBoard.append(makeElement('i', 'fa-solid fa-plus', ''));
        actions.append(addBoard); row.append(actions);
      }
      if (folder.can_trash || folder.can_archive) {
        let actions = row.querySelector('.boards-nav-folder-actions');
        if (!actions) {
          actions = makeElement('span', 'boards-nav-folder-actions');
          row.append(actions);
        }
        if (folder.can_trash) {
        const trashFolder = recycleAction('Mover carpeta a la papelera', 'folder', folder.id, 'trash');
        trashFolder.title = 'Mover carpeta y contenido a la papelera';
        trashFolder.setAttribute('aria-label', `Mover carpeta ${folder.name} y todo su contenido a la papelera`);
        actions.append(trashFolder);
        }
        if (folder.can_archive) {
        const archiveFolder = recycleAction('Archivar carpeta', 'folder', folder.id, 'archive');
        archiveFolder.title = 'Archivar carpeta y contenido';
        archiveFolder.setAttribute('aria-label', `Archivar carpeta ${folder.name} y todo su contenido`);
        actions.append(archiveFolder);
        }
      }
      const dropTargets = makeElement('span', 'boards-nav-folder-drop-targets');
      if (folder.can_reorder) {
        ['board', 'folder'].forEach((entityType) => {
          const dropTarget = makeElement('span', 'boards-nav-folder-drop-target', entityType === 'board' ? 'Mover tablero aquí' : 'Anidar carpeta aquí');
          dropTarget.dataset.navParentId = String(folder.id);
          dropTarget.dataset.navDropType = entityType;
          dropTargets.append(dropTarget);
        });
        row.append(dropTargets);
      }
      const node = makeElement('div', 'boards-nav-folder-node');
      node.append(row);
      attachNavHandle(node, folder, 'folder', container);
      container.append(node);
      if (folder.can_reorder && window.Sortable && !query && !navOrderSaving) {
        dropTargets.querySelectorAll('[data-nav-drop-type]').forEach((dropTarget) => {
          const targetType = dropTarget.dataset.navDropType;
          dropTarget.dataset.navDropOnly = '1';
          navSortables.push(window.Sortable.create(dropTarget, {
            group: { name: `tableros-${targetType}`, pull: false, put: true },
            draggable: '.nav-drop-target-never-match',
            onMove: (event) => {
              if (targetType !== 'folder') return true;
              let parent = folderNodes.get(String(dropTarget.dataset.navParentId));
              const movingId = String(event.dragged?.dataset.navEntityId || '');
              while (parent) {
                if (String(parent.id) === movingId) return false;
                parent = parent.parent_folder_id == null ? null : folderNodes.get(String(parent.parent_folder_id));
              }
              return true;
            }
          }));
        });
      }
      if (collapsed) return;
      const boardsList = makeNavList(node, 'board', folder.id);
      const foldersList = makeNavList(node, 'folder', folder.id);
      folder.boards.filter((board) => matchesText(board.name)).sort(byPosition).forEach((board) => renderBoard(board, depth + 1, boardsList));
      folder.children.sort(byPosition).forEach((child) => renderFolder(child, depth + 1, foldersList));
    };
    const rootBoardList = makeNavList(list, 'board');
    const rootFolderList = makeNavList(list, 'folder');
    rootBoards.sort(byPosition).forEach((board) => renderBoard(board, 0, rootBoardList));
    roots.sort(byPosition).forEach((folder) => renderFolder(folder, 0, rootFolderList));
    navSortables.forEach((sortable) => {
      if (sortable.el.dataset.navDropOnly === '1') return;
      const siblings = [...sortable.el.children].filter((node) => node.dataset.navEntityId);
      if (siblings.length > 0 && siblings.some((node) => node.dataset.canReorder !== '1')) {
        sortable.option('disabled', true);
        siblings.forEach((node) => { node.dataset.canReorder = '0'; });
      }
    });
    if (!list.querySelector('[data-nav-entity-id]')) list.append(makeElement('p', 'boards-nav-empty', query ? 'No hay coincidencias en este espacio.' : 'Crea una carpeta o un tablero para empezar.'));
    populateWorkspaceSelectors();
  }

  function renderWorkspacePicker() {
    const selector = document.getElementById('workspaceSelect');
    const label = document.getElementById('workspacePickerLabel');
    const options = document.getElementById('workspacePickerOptions');
    if (!selector || !label || !options) return;
    const selected = selector.selectedOptions[0];
    label.textContent = selected?.textContent || 'Sin espacios de trabajo';
    selector.closest('.boards-workspace-picker')?.classList.toggle('is-empty', state.workspaces.length === 0);
    const workspace = state.workspaces.find((entry) => String(entry.id) === String(selector.value));
    const access = document.getElementById('workspaceAccessLabel');
    const workspaceRoleLabels = { owner: 'Propietario', editor: 'Editor', viewer: 'Lector' };
    if (access) {
      access.hidden = !workspace;
      access.replaceChildren();
      if (workspace) {
        const isOpen = String(workspace.visibility || '').toLowerCase() === 'open';
        const visibilityLabel = isOpen ? 'Espacio abierto' : 'Espacio cerrado';
        const accessIcon = document.createElement('span');
        accessIcon.className = 'boards-workspace-access-icon';
        accessIcon.title = visibilityLabel;
        accessIcon.setAttribute('role', 'img');
        accessIcon.setAttribute('aria-label', visibilityLabel);
        accessIcon.innerHTML = `<i class="fa-solid ${isOpen ? 'fa-lock-open' : 'fa-lock'}" aria-hidden="true"></i>`;
        access.append(accessIcon);
        const role = String(workspace.user_role || '').toLowerCase();
        const roleLabel = workspaceRoleLabels[role];
        if (roleLabel) {
          const roleIcons = { owner: 'fa-crown', editor: 'fa-pen-to-square', viewer: 'fa-eye' };
          const roleIcon = document.createElement('span');
          roleIcon.className = 'boards-workspace-access-icon';
          roleIcon.title = roleLabel;
          roleIcon.setAttribute('role', 'img');
          roleIcon.setAttribute('aria-label', roleLabel);
          roleIcon.innerHTML = `<i class="fa-solid ${roleIcons[role]}" aria-hidden="true"></i>`;
          access.append(roleIcon);
        }
      }
    }
    const manageMembers = document.getElementById('manageWorkspaceMembers');
    if (manageMembers) manageMembers.hidden = !(workspace && workspace.can_manage_members);
    options.replaceChildren();
    state.workspaces.forEach((workspace) => {
      const option = document.createElement('button');
      option.type = 'button';
      option.className = 'boards-workspace-option';
      option.setAttribute('role', 'option');
      option.setAttribute('aria-selected', String(String(workspace.id) === String(selector.value)));
      option.dataset.workspaceId = String(workspace.id);
      option.title = workspace.name || 'Espacio sin nombre';
      option.innerHTML = '<i class="fa-solid fa-layer-group" aria-hidden="true"></i>';
      const name = document.createElement('span');
      name.textContent = workspace.name || 'Espacio sin nombre';
      option.append(name);
      options.append(option);
    });
    const button = document.getElementById('workspacePickerButton');
    if (button) button.disabled = state.workspaces.length === 0;
  }

  function closeWorkspacePicker() {
    const button = document.getElementById('workspacePickerButton');
    const options = document.getElementById('workspacePickerOptions');
    const menu = button?.closest('.boards-workspace-menu');
    if (!button || !options || !menu) return;
    options.hidden = true;
    button.setAttribute('aria-expanded', 'false');
    menu.classList.remove('is-open');
  }

  async function loadBoards() {
    showLoading(true);
    els.boardWorkspace.hidden = true;
    els.boardsEmpty.hidden = true;
    if (els.boardVisibilityManager) els.boardVisibilityManager.hidden = pageMode !== 'manage';
    try {
      const structureResult = await request(apiUrl('structure'));
      const structure = structureResult.data || {};
      state.boards = Array.isArray(structure.boards) ? structure.boards : [];
      state.workspaces = Array.isArray(structure.workspaces) ? structure.workspaces : [];
      state.folders = Array.isArray(structure.folders) ? structure.folders : [];
      state.selectedWorkspaceId = String(state.boards[0]?.workspace_id || state.workspaces[0]?.id || '');
      renderBoardOptions();
      if (pageMode === 'manage_workspaces') {
        els.workspaceManagement.hidden = false;
        renderWorkspaceManagement();
        showLoading(false);
        return;
      }
      if (pageMode === 'manage') {
        renderBoardVisibilityManager();
        const manageable = getManageableBoards();
        const requestedManageId = els.manageBoardSelect?.value;
        const selected = manageable.find((board) => String(board.id) === String(requestedManageId)) || manageable[0];
        if (selected) {
          els.manageBoardSelect.value = String(selected.id);
          await selectManageBoard(selected.id);
        } else {
          state.board = null;
          state.boardMembers = [];
          if (els.openManageBoardShare) els.openManageBoardShare.disabled = true;
          if (els.manageBoardMembersStatus) els.manageBoardMembersStatus.textContent = 'No hay tableros que puedas administrar.';
          els.manageBoardMembersList?.replaceChildren();
        }
        showLoading(false);
        return;
      }
      const routeId = getRouteBoardId();
      let lastBoardId = '';
      if (pageMode === 'boards') {
        try { lastBoardId = localStorage.getItem(lastBoardStorageKey) || ''; } catch (_) {}
      }
      const requestedId = app.dataset.initialBoardId || routeId || lastBoardId;
      const target = state.boards.find((board) => String(board.id) === String(requestedId)) || state.boards[0];
      if (target) {
        els.boardSelect.value = String(target.id);
        await loadBoard(target.id, true);
        openNotificationFileTarget(target.id);
      } else {
        showLoading(false);
        showEmptyState();
      }
    } catch (error) {
      showLoading(false);
      if (pageMode === 'manage_workspaces') {
        els.workspaceManagement.hidden = false;
        els.workspaceManagementStatus.textContent = errorMessage(error, 'No se pudieron cargar los espacios de trabajo.');
        els.workspaceManagementList.replaceChildren();
        els.workspaceManagementEmpty.hidden = true;
        return;
      }
      if (pageMode === 'manage') {
        els.boardVisibilityStatus.textContent = errorMessage(error, 'No se pudieron cargar los tableros que puedes administrar.');
        els.boardVisibilityList.replaceChildren();
        els.boardVisibilityEmpty.hidden = true;
        return;
      }
      els.boardSelect.disabled = true;
      setNotice(errorMessage(error, 'No se pudieron cargar los tableros.'), 'error');
      showEmptyState();
    }
  }

  function getManageableWorkspaces() {
    return state.workspaces.filter((workspace) => {
      if (canAdmin) return true;
      const sharedOnly = workspace.shared_only === true || ['1', 'true'].includes(String(workspace.shared_only || '').toLowerCase());
      if (sharedOnly) return false;
      return String(workspace.user_role || '').toLowerCase() === 'owner';
    });
  }

  function renderWorkspaceManagement() {
    if (!els.workspaceManagementList) return;
    const workspaces = getManageableWorkspaces();
    const list = els.workspaceManagementList;
    list.replaceChildren();
    els.workspaceManagementEmpty.hidden = workspaces.length > 0;
    if (!workspaces.length) {
      els.workspaceManagementStatus.textContent = 'No hay espacios de trabajo que puedas administrar.';
      return;
    }
    els.workspaceManagementStatus.textContent = `${workspaces.length} espacio${workspaces.length === 1 ? '' : 's'} de trabajo que puedes administrar.`;
    workspaces.forEach((workspace) => {
      const row = document.createElement('article');
      row.className = 'boards-visibility-row boards-workspace-management-row';
      row.setAttribute('role', 'listitem');
      const identity = document.createElement('div');
      identity.className = 'boards-visibility-identity';
      const title = document.createElement('h4');
      title.textContent = workspace.name || 'Espacio sin nombre';
      const details = document.createElement('p');
      const visibility = String(workspace.visibility || '').toLowerCase() === 'open' ? 'Abierto' : 'Cerrado';
      details.textContent = [workspace.description, visibility].filter(Boolean).join(' · ');
      identity.append(title, details);

      const actions = document.createElement('div');
      actions.className = 'boards-workspace-management-actions';
      const archive = document.createElement('button');
      archive.type = 'button';
      archive.className = 'btn boards-button-light';
      archive.dataset.workspaceAction = 'archive';
      archive.dataset.workspaceId = String(workspace.id);
      archive.textContent = 'Archivar';
      archive.setAttribute('aria-label', `Archivar ${workspace.name || 'espacio de trabajo'}`);
      const remove = document.createElement('button');
      remove.type = 'button';
      remove.className = 'btn boards-button-light boards-workspace-delete';
      remove.dataset.workspaceAction = 'trash';
      remove.dataset.workspaceId = String(workspace.id);
      remove.textContent = 'Eliminar';
      remove.setAttribute('aria-label', `Eliminar ${workspace.name || 'espacio de trabajo'}`);
      actions.append(archive, remove);
      row.append(identity, actions);
      list.append(row);
    });
  }

  async function runWorkspaceManagementAction(button) {
    const workspace = state.workspaces.find((entry) => String(entry.id) === button.dataset.workspaceId);
    const action = button.dataset.workspaceAction;
    if (!workspace || !['archive', 'trash'].includes(action)) return;
    const name = workspace.name || 'este espacio de trabajo';
    const archive = action === 'archive';
    const confirmed = await confirmAction(archive
      ? `¿Archivar «${name}»?\n\nEl espacio y su contenido dejarán de aparecer en tus espacios activos. Podrás restaurarlo desde Archivados.`
      : `¿Eliminar «${name}»?\n\nEl espacio, sus carpetas, tableros y contenido se moverán a la papelera. Podrás recuperarlos durante 30 días; después se eliminarán definitivamente.`,
    { title: archive ? 'Archivar espacio' : 'Eliminar espacio', confirmLabel: archive ? 'Archivar' : 'Eliminar espacio', danger: !archive });
    if (!confirmed) return;

    button.disabled = true;
    els.workspaceManagementStatus.textContent = `${archive ? 'Archivando' : 'Eliminando'} ${name}…`;
    try {
      await post(archive ? apiUrl('archive') : apiUrl('trash'), { entity_type: 'workspace', entity_id: workspace.id });
      state.workspaces = state.workspaces.filter((entry) => String(entry.id) !== String(workspace.id));
      renderWorkspaceManagement();
      try {
        const result = await request(apiUrl('structure'));
        const structure = result.data || {};
        state.workspaces = Array.isArray(structure.workspaces) ? structure.workspaces : [];
        state.boards = Array.isArray(structure.boards) ? structure.boards : [];
        state.folders = Array.isArray(structure.folders) ? structure.folders : [];
        renderWorkspaceManagement();
        els.workspaceManagementStatus.textContent = archive
          ? `«${name}» se archivó correctamente. Puedes restaurarlo desde Archivados en Tableros.`
          : `«${name}» se movió a la papelera. Puedes recuperarlo durante 30 días.`;
      } catch (refreshError) {
        els.workspaceManagementStatus.textContent = `${archive ? 'El espacio se archivó' : 'El espacio se movió a la papelera'}, pero no se pudo actualizar la lista. ${errorMessage(refreshError)}`;
      }
    } catch (error) {
      button.disabled = false;
      els.workspaceManagementStatus.textContent = errorMessage(error, 'No se pudo completar la acción.');
    }
  }

  const boardVisibilityOptions = [
    ['private', 'Privado · solo personas invitadas'],
    ['workspace', 'Espacio de trabajo · personas con acceso al espacio'],
    ['organization', 'Organización · usuarios internos con acceso a Tableros']
  ];

  function getManageableBoards() {
    return state.boards.filter((board) => ['owner', 'designer', 'editor'].includes(String(board.role || board.user_role || '').toLowerCase()));
  }

  function renderBoardVisibilityManager() {
    const manageableBoards = getManageableBoards();
    if (els.manageBoardSelect) {
      const previous = els.manageBoardSelect.value;
      els.manageBoardSelect.replaceChildren(new Option(manageableBoards.length ? 'Selecciona un tablero' : 'No hay tableros', ''));
      manageableBoards.forEach((board) => els.manageBoardSelect.add(new Option(board.name || 'Tablero sin nombre', String(board.id))));
      els.manageBoardSelect.disabled = manageableBoards.length === 0;
      if (manageableBoards.some((board) => String(board.id) === previous)) els.manageBoardSelect.value = previous;
    }
    const list = els.boardVisibilityList;
    list.replaceChildren();
    els.boardVisibilityEmpty.hidden = manageableBoards.length > 0;
    if (!manageableBoards.length) {
      els.boardVisibilityStatus.textContent = '';
      return;
    }
    els.boardVisibilityStatus.textContent = `${manageableBoards.length} tablero${manageableBoards.length === 1 ? '' : 's'} que puedes administrar.`;
    manageableBoards.forEach((board) => {
      const row = document.createElement('article');
      row.className = 'boards-visibility-row';
      row.setAttribute('role', 'listitem');
      const identity = document.createElement('div');
      identity.className = 'boards-visibility-identity';
      const title = document.createElement('h4');
      title.textContent = board.name || 'Tablero sin nombre';
      const workspace = document.createElement('p');
      workspace.textContent = board.workspace_name || 'Espacio de trabajo';
      identity.append(title, workspace);

      const control = document.createElement('div');
      control.className = 'boards-visibility-control';
      const label = document.createElement('label');
      label.className = 'boards-field-label';
      const selectId = `boardVisibility-${String(board.id).replace(/[^a-zA-Z0-9_-]/g, '-')}`;
      label.htmlFor = selectId;
      label.textContent = 'Visibilidad';
      const select = document.createElement('select');
      select.id = selectId;
      select.className = 'form-select';
      select.dataset.boardVisibilitySelect = String(board.id);
      boardVisibilityOptions.forEach(([value, text]) => select.add(new Option(text, value)));
      select.value = boardVisibilityOptions.some(([value]) => value === board.visibility) ? board.visibility : 'private';
      const save = document.createElement('button');
      save.type = 'button';
      save.className = 'btn boards-button-primary';
      save.dataset.saveBoardVisibility = String(board.id);
      save.disabled = select.value === board.visibility;
      save.textContent = 'Guardar';
      control.append(label, select, save);
      row.append(identity, control);
      list.append(row);
    });
  }

  function boardVisibilityImpact(visibility) {
    if (visibility === 'workspace') return 'Las personas con acceso al espacio de trabajo podrán acceder al tablero con el nivel que les corresponda.';
    if (visibility === 'organization') return 'Los usuarios internos con acceso al módulo Tableros podrán consultar el tablero. Las invitaciones directas conservarán el rol asignado.';
    return 'Se quitará el acceso heredado del espacio o de la organización. Las invitaciones directas permanecerán.';
  }

  async function saveBoardVisibility(boardId, button) {
    const select = [...els.boardVisibilityList.querySelectorAll('[data-board-visibility-select]')].find((entry) => entry.dataset.boardVisibilitySelect === String(boardId));
    const board = state.boards.find((entry) => String(entry.id) === String(boardId));
    if (!select || !board || select.value === board.visibility) return;
    const visibility = select.value;
    const visibilityLabel = boardVisibilityOptions.find(([value]) => value === visibility)?.[1] || visibility;
    const confirmed = await confirmAction(`¿Cambiar la visibilidad de «${board.name || 'Tablero'}» a «${visibilityLabel}»?\n\n${boardVisibilityImpact(visibility)}\n\nLas invitaciones directas se conservan.`, { title: 'Cambiar visibilidad', confirmLabel: 'Guardar cambio' });
    if (!confirmed) {
      select.value = board.visibility;
      button.disabled = true;
      return;
    }
    select.disabled = true;
    button.disabled = true;
    button.textContent = 'Guardando…';
    els.boardVisibilityStatus.textContent = `Guardando la visibilidad de ${board.name || 'el tablero'}…`;
    try {
      await post(apiUrl('update_board_visibility'), { board_id: board.id, visibility });
      board.visibility = visibility;
      if (state.board && String(state.board.id) === String(boardId)) state.board.visibility = visibility;
      renderBoardNav();
      let refreshError = null;
      try {
        const result = await request(apiUrl('structure'));
        const structure = result.data || {};
        state.boards = Array.isArray(structure.boards) ? structure.boards : [];
        state.workspaces = Array.isArray(structure.workspaces) ? structure.workspaces : [];
        state.folders = Array.isArray(structure.folders) ? structure.folders : [];
        state.selectedWorkspaceId = String(state.selectedWorkspaceId || state.boards[0]?.workspace_id || '');
      } catch (error) { refreshError = error; }
      renderBoardOptions();
      renderBoardNav();
      renderBoardVisibilityManager();
      els.boardVisibilityStatus.textContent = refreshError
        ? `Visibilidad actualizada para ${board.name || 'el tablero'}, pero no se pudo recargar la lista: ${errorMessage(refreshError)}`
        : `Visibilidad actualizada para ${board.name || 'el tablero'}.`;
    } catch (error) {
      select.disabled = false;
      select.value = board.visibility;
      button.disabled = true;
      button.textContent = 'Guardar';
      els.boardVisibilityStatus.textContent = errorMessage(error, 'No se pudo actualizar la visibilidad del tablero.');
    }
  }

  function showEmptyState() {
    state.board = null;
    state.selectedItemIds.clear();
    state.inlineAddGroupId = '';
    els.boardWorkspace.hidden = true;
    els.boardsEmpty.hidden = false;
    renderBoardNav();
    if (state.boards.length === 0 && !canCreateBoard) {
      els.boardsEmptyText.textContent = 'No tienes tableros disponibles. Pide acceso a una persona administradora.';
    } else if (state.boards.length === 0) {
      els.boardsEmptyText.textContent = 'Crea un tablero para reunir el trabajo de tu equipo en un solo lugar.';
    }
  }

  async function loadBoard(id, skipRoute = false) {
    const preservedSearch = skipRoute && state.board && String(state.board.id) === String(id)
      ? { value: els.boardSearch?.value || '', column: els.boardSearchColumn?.value || '' }
      : null;
    resetColumnMenuState();
    document.getElementById('trashArchiveView').hidden = true;
    state.recycleMode = '';
    if (!id) {
      state.board = null;
      showLoading(false);
      showEmptyState();
      return;
    }
    const requestId = ++state.activeBoardRequest;
    clearNotice();
    showLoading(true, 'Cargando el tablero…');
    els.boardWorkspace.hidden = true;
    els.boardsEmpty.hidden = true;
    try {
      const result = await request(apiUrl('board', { id: id }));
      if (requestId !== state.activeBoardRequest) return;
      const data = result.data || {};
      state.board = data.board || null;
      state.selectedWorkspaceId = String(state.board?.workspace_id || state.selectedWorkspaceId || '');
      state.groups = Array.isArray(data.groups) ? data.groups : [];
      state.columns = Array.isArray(data.columns) ? data.columns : [];
      renderBoardSearchColumns();
      state.items = Array.isArray(data.items) ? data.items : [];
      state.viewsAvailable = Array.isArray(data.views);
      state.views = state.viewsAvailable ? data.views : [];
      state.groups.sort((a, b) => Number(a.sort_order || 0) - Number(b.sort_order || 0));
      state.columns.sort((a, b) => Number(a.sort_order || 0) - Number(b.sort_order || 0));
      state.items.sort((a, b) => Number(a.sort_order || 0) - Number(b.sort_order || 0));
      if (!state.board) throw new Error('El servidor no devolvió los datos del tablero.');
      if (pageMode === 'boards') {
        try { localStorage.setItem(lastBoardStorageKey, String(state.board.id)); } catch (_) {}
      }
      state.activeViewType = 'table';
      state.activeSavedViewId = '';
      state.viewConfig = {};
      state.viewConfig.item_size = getLocalBoardItemSize(state.board.id) || 'double';
      state.filters = [];
      state.filterDraft = [];
      state.calendarMonth = new Date(new Date().getFullYear(), new Date().getMonth(), 1);
      if (!skipRoute) updateBoardRoute(state.board.id);
      els.boardSelect.value = String(state.board.id);
      renderBoardNav();
      state.collapsedGroups.clear();
      state.selectedItemIds.clear();
      state.inlineAddGroupId = '';
      if (preservedSearch && els.boardSearchColumn) {
        els.boardSearchColumn.value = Array.from(els.boardSearchColumn.options)
          .some((option) => option.value === preservedSearch.column) ? preservedSearch.column : '';
        renderBoardSearchControl();
        els.boardSearch.value = preservedSearch.value;
      } else {
        els.boardSearch.value = '';
        if (els.boardSearchColumn) els.boardSearchColumn.value = '';
      }
      renderWorkspace();
      showLoading(false);
      els.boardWorkspace.hidden = false;
    } catch (error) {
      if (requestId !== state.activeBoardRequest) return;
      showLoading(false);
      setNotice(errorMessage(error, 'No se pudo cargar el tablero.'), 'error');
      els.boardsEmpty.hidden = true;
      els.boardWorkspace.hidden = true;
    }
  }

  function canEditBoard() {
    const role = String(state.board?.role || '').toLowerCase();
    if (!role) return canAdmin;
    return !['viewer', 'read', 'readonly', 'read-only'].includes(role);
  }

  function canManageStructure() {
    const role = String(state.board?.role || '').toLowerCase();
    if (!role) return canAdmin;
    return ['owner', 'designer', 'editor', 'admin', 'administrator'].includes(role);
  }

  function canCreateInWorkspace(workspace) {
    if (!workspace) return false;
    return Boolean(workspace.can_manage_content || (canCreateBoard && !workspace.shared_only));
  }

  function canDeleteBoard() {
    const role = String(state.board?.role || '').toLowerCase();
    const directInvitation = ['board_invitation', 'direct_invitation', 'board_member'].includes(String(state.board?.access_source || '').toLowerCase());
    const workspace = state.workspaces.find((entry) => String(entry.id) === String(state.board?.workspace_id || ''));
    return !role ? canAdmin : ['owner', 'designer', 'admin', 'administrator'].includes(role)
      || (role === 'editor' && (!directInvitation || String(workspace?.user_role || '').toLowerCase() === 'owner'));
  }

  function canShareBoard() {
    const role = String(state.board?.role || '').toLowerCase();
    return !role ? canAdmin : ['owner', 'designer', 'editor', 'admin', 'administrator'].includes(role);
  }

  function accessSourceLabel(source) {
    const labels = { direct: 'Invitación directa', direct_invitation: 'Invitación directa', board_member: 'Invitación directa', board_invitation: 'Invitación directa', workspace: 'Espacio de trabajo', workspace_member: 'Espacio de trabajo', workspace_membership: 'Espacio de trabajo', workspace_open: 'Espacio abierto', open_workspace: 'Espacio abierto', organization: 'Organización', admin: 'Administración', owner: 'Tablero creado por ti' };
    return labels[String(source || '').toLowerCase()] || (source ? String(source) : 'Acceso');
  }

  function renderWorkspace() {
    const board = state.board;
    els.boardName.textContent = board.name || 'Tablero sin nombre';
    els.boardDescription.textContent = board.description || '';
    els.boardDescription.hidden = !board.description;
    const role = String(board.role || '').toLowerCase();
    const roleLabels = { owner: 'Propietario', designer: 'Diseñador', admin: 'Administrador', administrator: 'Administrador', editor: 'Editor', contributor: 'Colaborador', viewer: 'Lector' };
    const roleIcons = { owner: 'fa-crown', designer: 'fa-pen-ruler', admin: 'fa-user-shield', administrator: 'fa-user-shield', editor: 'fa-pen-to-square', contributor: 'fa-user-pen', viewer: 'fa-eye' };
    const roleLabel = roleLabels[role] || (board.role ? String(board.role) : 'Tablero');
    const roleIcon = document.createElement('i');
    roleIcon.className = `fa-solid ${roleIcons[role] || 'fa-user'}`;
    roleIcon.setAttribute('aria-hidden', 'true');
    els.boardRole.replaceChildren(roleIcon);
    els.boardRole.title = `Rol en el tablero: ${roleLabel}`;
    els.boardRole.setAttribute('aria-label', `Rol en el tablero: ${roleLabel}`);
    const sourceBadge = document.getElementById('boardAccessSource');
    if (sourceBadge) {
      const sourceLabel = accessSourceLabel(board.access_source);
      const source = String(board.access_source || '').toLowerCase();
      const sourceIcons = {
        direct: 'fa-user-check', direct_invitation: 'fa-user-check', board_member: 'fa-user-check', board_invitation: 'fa-user-check',
        workspace: 'fa-layer-group', workspace_member: 'fa-layer-group', workspace_membership: 'fa-layer-group',
        workspace_open: 'fa-lock-open', open_workspace: 'fa-lock-open', organization: 'fa-building', admin: 'fa-shield-halved', owner: 'fa-key'
      };
      const sourceIcon = document.createElement('i');
      sourceIcon.className = `fa-solid ${sourceIcons[source] || 'fa-circle-info'}`;
      sourceIcon.setAttribute('aria-hidden', 'true');
      sourceBadge.replaceChildren(sourceIcon);
      sourceBadge.title = `Origen del acceso: ${sourceLabel}`;
      sourceBadge.setAttribute('aria-label', `Origen del acceso: ${sourceLabel}`);
      sourceBadge.hidden = !board.access_source;
    }
    els.boardRole.hidden = !board.role;
    const edit = canEditBoard();
    const manage = canManageStructure();
    document.getElementById('openCreateItem').hidden = !edit;
    document.getElementById('openCreateGroup').hidden = !manage;
    document.getElementById('openCreateColumn').hidden = !manage;
    document.getElementById('trashBoard').hidden = !canDeleteBoard();
    document.getElementById('archiveBoard').hidden = !canShareBoard();
    const duplicateButton = document.getElementById('openDuplicateBoard');
    if (duplicateButton) duplicateButton.hidden = !['owner', 'designer', 'editor'].includes(role);
    const shareButton = document.getElementById('openShareBoard');
    if (shareButton) shareButton.hidden = !canShareBoard();
    const sharedViewOption = document.getElementById('sharedViewOption');
    if (sharedViewOption) sharedViewOption.classList.toggle('d-none', !canShareBoard());
    renderColumnControls();
    renderSavedViews();
    renderFilterPanel();
    renderActiveView();
  }

  function stringifyValue(value) {
    if (value === null || value === undefined) return '';
    if (typeof value === 'object') {
      try { return JSON.stringify(value); } catch (error) { return '[Valor estructurado]'; }
    }
    if (typeof value === 'boolean') return value ? 'Sí' : 'No';
    return String(value);
  }

  function safeGroupColor(color) {
    const value = String(color || '').trim();
    return /^#[\da-f]{3,8}$/i.test(value) ? value : '#0f766e';
  }

  function statusLabelColor(label, index = 0) {
    const normalized = String(label || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase('es-MX');
    if (/(estancad|bloquead|rechazad|mal estado|atrasad|cancelad|error)/.test(normalized)) return '#e2445c';
    if (/(listo|hecho|completad|terminad|finalizad|aprobado|publicad|colocad|entregad)/.test(normalized)) return '#00c875';
    if (/(proceso|progreso|curso|trabajando|ejecucion)/.test(normalized)) return '#fdab3d';
    if (/(revision|aprobacion)/.test(normalized)) return '#579bfc';
    if (/(diseno|creativ|boceto)/.test(normalized)) return '#a25ddc';
    if (/(pendiente|por hacer|nuevo|sin iniciar)/.test(normalized)) return '#c4c4c4';
    return ['#579bfc', '#00c875', '#fdab3d', '#a25ddc', '#ff5ac4', '#00c875', '#9aadbd'][index % 7];
  }

  function kanbanStatusColor(label, fallbackColor, index = 0) {
    const normalized = String(label || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase('es-MX');
    if (/(listo|hecho|completad|terminad|finalizad|aprobado|publicad|colocado|entregado)/.test(normalized)) return '#00c875';
    if (/(proceso|progreso|curso|trabajando|ejecucion)/.test(normalized)) return '#f5c451';
    if (/(pendiente|por hacer|nuevo|sin iniciar)/.test(normalized)) return '#8b91a7';
    return safeGroupColor(fallbackColor || statusLabelColor(label, index));
  }

  function statusTone(column, value) {
    const stored = String(value ?? '').trim();
    const option = parseOptions(column.options).find((entry) => entry.value === stored);
    const label = String(option?.label ?? stored).trim().toLocaleLowerCase('es-MX');
    if (!label) return 'empty';
    if (/\b(no|sin|pendiente de)\s+(aproba|completa|termina|publica|entrega)/.test(label) || /(bloquead|rechazad|cancelad|atrasad|vencid|error)/.test(label)) return 'blocked';
    if (/(listo|hecho|completad|terminad|finalizad|aprobad|publicad|colocad|entregad)/.test(label)) return 'done';
    if (/(proceso|progreso|curso|revisi[oó]n|aprobaci[oó]n|trabajando|ejecuci[oó]n)/.test(label)) return 'working';
    return 'neutral';
  }

  function parseOptions(options) {
    let source = options;
    if (typeof source === 'string') {
      try { source = JSON.parse(source); } catch (error) { source = source.split(/\r?\n/); }
    }
    if (source && !Array.isArray(source) && Array.isArray(source.values)) source = source.values;
    if (source && !Array.isArray(source) && Array.isArray(source.options)) source = source.options;
    if (source && !Array.isArray(source) && Array.isArray(source.statuses)) source = source.statuses;
    if (source && !Array.isArray(source) && Array.isArray(source.choices)) source = source.choices;
    if (source && !Array.isArray(source) && Array.isArray(source.labels)) source = source.labels;
    if (!Array.isArray(source)) return [];
    return source.map((option, index) => {
      if (option && typeof option === 'object') {
        const value = option.value ?? option.id ?? option.name ?? option.label ?? '';
        const label = option.label ?? option.name ?? option.value ?? option.id ?? '';
        return { value: String(value), label: String(label), color: safeGroupColor(option.color || option.bg_color || statusLabelColor(label, index)) };
      }
      return { value: String(option), label: String(option), color: statusLabelColor(option, index) };
    }).filter((option) => option.value !== '');
  }

  function normalizeColumnViewConfig() {
    const validIds = new Set(state.columns.map((column) => String(column.id)));
    const order = Array.isArray(state.viewConfig.column_order) ? state.viewConfig.column_order.map(String).filter((id, index, list) => validIds.has(id) && list.indexOf(id) === index) : [];
    state.columns.forEach((column) => {
      const id = String(column.id);
      if (!order.includes(id)) order.push(id);
    });
    state.viewConfig.column_order = order;
    state.viewConfig.hidden_column_ids = Array.isArray(state.viewConfig.hidden_column_ids)
      ? state.viewConfig.hidden_column_ids.map(String).filter((id, index, list) => validIds.has(id) && list.indexOf(id) === index)
      : [];
  }

  function orderedColumns(includeHidden = false) {
    normalizeColumnViewConfig();
    const rank = new Map(state.viewConfig.column_order.map((id, index) => [String(id), index]));
    const hidden = new Set(state.viewConfig.hidden_column_ids);
    return state.columns.slice().sort((a, b) => (rank.get(String(a.id)) ?? Number.MAX_SAFE_INTEGER) - (rank.get(String(b.id)) ?? Number.MAX_SAFE_INTEGER))
      .filter((column) => includeHidden || !hidden.has(String(column.id)));
  }

  function renderColumnControls() {
    const list = document.getElementById('columnControlsList');
    if (!list) return;
    normalizeColumnViewConfig();
    list.replaceChildren();
    const columns = orderedColumns(true);
    if (!columns.length) {
      list.append(makeElement('p', 'boards-filter-empty', 'Este tablero todavía no tiene columnas configuradas.'));
      return;
    }
    const hidden = new Set(state.viewConfig.hidden_column_ids);
    columns.forEach((column, index) => {
      const row = makeElement('div', 'boards-column-control-row');
      const label = makeElement('label', 'boards-column-control-label');
      const checkbox = document.createElement('input');
      checkbox.type = 'checkbox';
      checkbox.checked = !hidden.has(String(column.id));
      checkbox.dataset.columnVisibility = String(column.id);
      checkbox.setAttribute('aria-label', `Mostrar columna ${column.name || 'sin nombre'}`);
      label.append(checkbox, makeElement('span', '', column.name || 'Columna sin nombre'), makeElement('small', '', String(column.type || 'text')));
      const actions = makeElement('div', 'boards-column-order-actions');
      [-1, 1].forEach((direction) => {
        const button = makeElement('button', 'boards-column-order-button', direction < 0 ? '↑' : '↓');
        button.type = 'button';
        button.dataset.moveColumn = String(column.id);
        button.dataset.direction = String(direction);
        button.disabled = (direction < 0 && index === 0) || (direction > 0 && index === columns.length - 1);
        button.setAttribute('aria-label', `${direction < 0 ? 'Subir' : 'Bajar'} columna ${column.name || ''}`);
        actions.append(button);
      });
      if (canManageStructure() && ['status', 'dropdown', 'tags'].includes(String(column.type || '').toLowerCase())) {
        const labelsButton = makeElement('button', 'boards-column-labels-button', 'Etiquetas');
        labelsButton.type = 'button';
        labelsButton.dataset.manageColumnLabels = String(column.id);
        labelsButton.setAttribute('aria-label', `Editar etiquetas y colores de ${column.name || 'columna'}`);
        actions.append(labelsButton);
      }
      if (canManageStructure()) actions.append(recycleAction('Eliminar columna', 'column', column.id, 'trash', state.board?.id));
      row.append(label, actions);
      list.append(row);
    });
  }

  function normalizedLabelColor(value, fallback = '#579bfc') {
    const color = String(value || '').trim();
    if (/^#[0-9a-f]{6}$/i.test(color)) return color.toLowerCase();
    if (/^#[0-9a-f]{3}$/i.test(color)) return `#${color.slice(1).split('').map((part) => part + part).join('').toLowerCase()}`;
    return fallback;
  }

  function managedLabelRow(option, index) {
    const row = makeElement('div', 'boards-managed-label-row');
    row.dataset.optionValue = String(option.value || '');
    const swatch = document.createElement('input');
    swatch.type = 'color';
    swatch.className = 'boards-label-color-picker';
    swatch.value = normalizedLabelColor(option.color, statusLabelColor(option.label, index));
    swatch.setAttribute('aria-label', `Color para ${option.label || 'etiqueta'}`);
    const name = document.createElement('input');
    name.type = 'text';
    name.className = 'form-control boards-label-name';
    name.value = String(option.label || '');
    name.maxLength = 120;
    name.required = true;
    name.placeholder = 'Nombre de etiqueta';
    name.setAttribute('aria-label', 'Nombre de etiqueta');
    const preview = makeElement('span', 'boards-label-preview', name.value || 'Etiqueta');
    preview.style.setProperty('--status-color', swatch.value);
    const sync = () => {
      preview.textContent = name.value.trim() || 'Etiqueta';
      preview.style.setProperty('--status-color', swatch.value);
      swatch.setAttribute('aria-label', `Color para ${name.value.trim() || 'etiqueta'}`);
    };
    name.addEventListener('input', sync);
    swatch.addEventListener('input', sync);
    row.append(swatch, name, preview);
    return row;
  }

  function newColumnOptionRow(label = '', index = 0) {
    const row = makeElement('div', 'boards-new-option-row');
    const preview = makeElement('span', 'boards-new-option-preview', label || 'Vista previa');
    preview.style.setProperty('--status-color', statusLabelColor(label, index));
    const input = document.createElement('input');
    input.type = 'text';
    input.className = 'form-control boards-new-option-name';
    input.value = label;
    input.maxLength = 120;
    input.required = true;
    input.autocomplete = 'off';
    input.placeholder = 'Nombre de la opción';
    input.setAttribute('aria-label', `Nombre de la opción ${index + 1}`);
    const actions = makeElement('div', 'boards-new-option-actions');
    [['up', 'Subir opción', 'fa-arrow-up'], ['down', 'Bajar opción', 'fa-arrow-down'], ['remove', 'Eliminar opción', 'fa-xmark']].forEach(([action, labelText, icon]) => {
      const button = document.createElement('button');
      button.type = 'button';
      button.className = `boards-new-option-action is-${action}`;
      button.dataset.columnOptionAction = action;
      button.setAttribute('aria-label', labelText);
      button.title = labelText;
      button.append(makeElement('i', `fa-solid ${icon}`, ''));
      actions.append(button);
    });
    row.append(preview, input, actions);
    return row;
  }

  function syncNewColumnOptions() {
    const rows = Array.from(document.querySelectorAll('#newColumnOptionsList .boards-new-option-row'));
    const values = rows.map((row) => row.querySelector('.boards-new-option-name')?.value.trim() || '');
    const seen = new Set();
    els.newColumnOptions.value = values.join('\n');
    document.getElementById('newColumnOptionsCount').textContent = `${values.length} ${values.length === 1 ? 'opción' : 'opciones'}`;
    rows.forEach((row, index) => {
      const input = row.querySelector('.boards-new-option-name');
      const preview = row.querySelector('.boards-new-option-preview');
      const normalized = values[index].normalize('NFC').toLocaleLowerCase('es-MX');
      let validationMessage = '';
      if (!normalized) validationMessage = 'Escribe un nombre para esta opción.';
      else if (seen.has(normalized)) validationMessage = 'Esta opción ya está en la lista.';
      else seen.add(normalized);
      input.setCustomValidity(validationMessage);
      input.classList.toggle('is-invalid', Boolean(validationMessage));
      input.setAttribute('aria-invalid', validationMessage ? 'true' : 'false');
      preview.textContent = input.value.trim() || 'Vista previa';
      preview.style.setProperty('--status-color', statusLabelColor(input.value, index));
      input.setAttribute('aria-label', `Nombre de la opción ${index + 1}`);
      row.querySelector('[data-column-option-action="up"]').disabled = index === 0;
      row.querySelector('[data-column-option-action="down"]').disabled = index === rows.length - 1;
    });
  }

  function renderNewColumnOptions(values = null) {
    const labels = values || els.newColumnOptions.value.split(/\r?\n/).map((value) => value.trim()).filter(Boolean);
    const rows = labels.map((label, index) => newColumnOptionRow(label, index));
    if (!rows.length) rows.push(makeElement('p', 'boards-new-options-empty', 'Aún no hay opciones. Agrégalas en el orden en que quieres que aparezcan.'));
    document.getElementById('newColumnOptionsList').replaceChildren(...rows);
    syncNewColumnOptions();
  }

  function addNewColumnOption(index = null) {
    const list = document.getElementById('newColumnOptionsList');
    list.querySelector('.boards-new-options-empty')?.remove();
    const rows = Array.from(list.querySelectorAll('.boards-new-option-row'));
    const insertAt = index == null ? rows.length : Math.max(0, Math.min(rows.length, index));
    const row = newColumnOptionRow('', insertAt);
    list.insertBefore(row, rows[insertAt] || null);
    syncNewColumnOptions();
    row.querySelector('.boards-new-option-name')?.focus();
  }

  function handleNewColumnOptionAction(event) {
    const button = event.target.closest('[data-column-option-action]');
    if (!button) return;
    const row = button.closest('.boards-new-option-row');
    const list = document.getElementById('newColumnOptionsList');
    const rows = Array.from(list.querySelectorAll('.boards-new-option-row'));
    const index = rows.indexOf(row);
    if (button.dataset.columnOptionAction === 'remove') {
      row.remove();
      syncNewColumnOptions();
      renderNewColumnOptions();
      const remainingRows = Array.from(list.querySelectorAll('.boards-new-option-row'));
      const focusIndex = Math.min(index, remainingRows.length - 1);
      (remainingRows[focusIndex]?.querySelector('.boards-new-option-name') || document.getElementById('addColumnOption')).focus();
      return;
    }
    const nextIndex = index + (button.dataset.columnOptionAction === 'up' ? -1 : 1);
    if (nextIndex < 0 || nextIndex >= rows.length) return;
    if (nextIndex < index) list.insertBefore(row, rows[nextIndex]);
    else list.insertBefore(rows[nextIndex], row);
    syncNewColumnOptions();
    row.querySelector('.boards-new-option-name')?.focus();
  }

  function openLabelsEditor(column) {
    if (!canManageStructure()) throw new Error('Se requiere permiso de diseño para editar etiquetas.');
    if (!column || !['status', 'dropdown', 'tags'].includes(String(column.type || '').toLowerCase())) {
      throw new Error('Esta columna no admite etiquetas configurables.');
    }
    els.manageLabelsForm.dataset.columnId = String(column.id);
    document.getElementById('manageLabelsTitle').textContent = `Etiquetas de ${column.name || 'columna'}`;
    document.getElementById('manageLabelsDescription').textContent = 'Elige el nombre y el color que verá el equipo.';
    els.managedLabelsList.replaceChildren(...parseOptions(column.options).map(managedLabelRow));
    openDialog(els.manageLabelsDialog);
  }

  function addManagedLabel() {
    const label = 'Etiqueta nueva';
    const value = `label_${Date.now()}_${Math.random().toString(36).slice(2, 8)}`;
    els.managedLabelsList.append(managedLabelRow({ value, label, color: statusLabelColor(label, els.managedLabelsList.children.length) }, els.managedLabelsList.children.length));
    els.managedLabelsList.lastElementChild?.querySelector('.boards-label-name')?.focus();
  }

  function moveColumnInView(columnId, direction) {
    const order = orderedColumns(true).map((column) => String(column.id));
    const index = order.indexOf(String(columnId));
    const nextIndex = index + direction;
    if (index < 0 || nextIndex < 0 || nextIndex >= order.length) return;
    [order[index], order[nextIndex]] = [order[nextIndex], order[index]];
    state.viewConfig.column_order = order;
    markViewModified();
    renderColumnControls();
    renderActiveView();
  }

  function selectedIds(value) {
    if (Array.isArray(value)) return value.map((entry) => Number(entry?.id ?? entry?.user_id ?? entry)).filter(Number.isInteger);
    if (value && typeof value === 'object') return [Number(value.id ?? value.user_id)].filter(Number.isInteger);
    if (value === null || value === undefined || value === '') return [];
    const parsed = Number(value);
    return Number.isInteger(parsed) ? [parsed] : [];
  }

  function personInitials(name) {
    const words = String(name || '?').trim().split(/\s+/).filter(Boolean);
    if (!words.length) return '?';
    return (words.length > 1 ? `${words[0][0]}${words[words.length - 1][0]}` : words[0].slice(0, 2)).toLocaleUpperCase('es-MX');
  }

  function setStructuredEditorValue(textarea, requireJson = false) {
    if (!textarea.value.trim()) return null;
    try {
      const parsed = JSON.parse(textarea.value);
      if (parsed === null || typeof parsed === 'object' || typeof parsed === 'string') return parsed;
      if (requireJson) throw new Error('Este campo requiere una lista u objeto JSON.');
      return textarea.value;
    } catch (error) {
      if (error.message === 'Este campo requiere una lista u objeto JSON.') throw error;
      if (requireJson) throw new Error('Este campo requiere JSON válido (una lista u objeto).');
      return textarea.value;
    }
  }

  function createPeopleEditor(item, column, value, multiple) {
    const wrapper = document.createElement('div');
    wrapper.className = 'boards-people-editor';
    markEditor(wrapper, item, column, 'people');
    wrapper.dataset.multiple = multiple ? '1' : '0';
    const control = document.createElement('div');
    control.className = 'boards-people-control';
    const search = document.createElement('input');
    search.type = 'search';
    search.className = 'boards-people-search';
    search.placeholder = 'Buscar persona…';
    search.setAttribute('aria-label', `Buscar persona para ${column.name || 'columna'}`);
    search.setAttribute('role', 'combobox');
    search.setAttribute('aria-autocomplete', 'list');
    search.setAttribute('aria-expanded', 'false');
    search.setAttribute('aria-haspopup', 'listbox');
    const selected = document.createElement('div');
    selected.className = 'boards-people-selected';
    const results = document.createElement('div');
    results.className = 'boards-people-results';
    results.hidden = true;
    const options = document.createElement('div');
    options.className = 'boards-people-options';
    options.setAttribute('role', 'listbox');
    const addButton = makeElement('button', 'boards-people-add', '+');
    addButton.type = 'button';
    addButton.setAttribute('aria-label', multiple ? 'Agregar personas responsables' : 'Cambiar persona responsable');
    addButton.hidden = !canEditBoard();
    control.tabIndex = canEditBoard() ? 0 : -1;
    control.setAttribute('role', canEditBoard() ? 'button' : 'group');
    control.setAttribute('aria-label', `Responsables de ${item.name || 'elemento'}`);
    const select = document.createElement('select');
    select.multiple = true;
    select.hidden = true;
    select.setAttribute('aria-label', `${item.name || 'Elemento'}, ${column.name || 'personas'}`);
    const ids = selectedIds(value);
    const people = new Map();
    ids.forEach((id) => people.set(String(id), { id, name: 'Consultando acceso…', username: '' }));
    control.append(selected, addButton);
    results.append(search, options);
    wrapper.append(control, results, select);
    let requestNumber = 0;

    const initialsFor = (person) => personInitials(person.name || person.username);
    const personColor = (person) => {
      const palette = ['#6677d8', '#168f85', '#c07835', '#9564c7', '#d05e78', '#398db1'];
      const key = String(person.id || person.username || person.name || '');
      const index = Array.from(key).reduce((sum, char) => sum + char.charCodeAt(0), 0) % palette.length;
      return palette[index];
    };
    const avatar = (person, className = '') => {
      const badge = makeElement('span', `boards-person-avatar ${className}`.trim(), initialsFor(person));
      badge.style.setProperty('--person-color', personColor(person));
      badge.title = person.name || person.username || 'Persona';
      return badge;
    };
    const syncSelection = () => {
      select.replaceChildren();
      people.forEach((person, id) => {
        const option = document.createElement('option');
        option.value = id;
        option.textContent = person.name || person.username || '';
        option.selected = true;
        select.append(option);
      });
      selected.replaceChildren();
      selected.hidden = !people.size;
      people.forEach((person) => {
        const chip = document.createElement('span');
        chip.className = 'boards-people-chip';
        chip.append(avatar(person));
        chip.title = person.name || person.username || 'Sin acceso';
        selected.append(chip);
      });
      addButton.textContent = people.size && !multiple ? '↻' : '+';
      addButton.setAttribute('aria-label', people.size && !multiple ? 'Cambiar persona responsable' : 'Agregar responsable');
      addButton.hidden = !canEditBoard() || (!multiple && people.size > 0);
    };

    const closeResults = () => {
      results.hidden = true;
      search.setAttribute('aria-expanded', 'false');
      search.value = '';
      window.removeEventListener('scroll', positionResults, true);
      window.removeEventListener('resize', positionResults);
      document.removeEventListener('pointerdown', closeOnOutside, true);
      ['position', 'z-index', 'left', 'top', 'bottom', 'width', 'max-height'].forEach((property) => results.style.removeProperty(property));
      if (results.parentElement !== wrapper) wrapper.append(results);
    };
    const closeOnOutside = (event) => {
      if (!wrapper.contains(event.target) && !results.contains(event.target)) closeResults();
    };
    const positionResults = () => {
      const rect = control.getBoundingClientRect();
      const width = Math.min(Math.max(280, rect.width), window.innerWidth - 16);
      const below = Math.max(0, window.innerHeight - rect.bottom - 8);
      const above = Math.max(0, rect.top - 8);
      const desiredHeight = Math.min(360, results.scrollHeight);
      const placeAbove = below < desiredHeight && above > below;
      const availableHeight = placeAbove ? above : below;
      const maxHeight = Math.min(360, Math.max(100, availableHeight));
      const popupHeight = Math.min(desiredHeight, maxHeight);
      results.style.position = 'fixed';
      results.style.zIndex = '10000';
      results.style.width = `${width}px`;
      results.style.left = `${Math.max(8, Math.min(rect.left, window.innerWidth - width - 8))}px`;
      results.style.maxHeight = `${maxHeight}px`;
      if (placeAbove) results.style.top = `${Math.max(8, rect.top - popupHeight - 5)}px`;
      else results.style.top = `${Math.min(rect.bottom + 5, window.innerHeight - popupHeight - 8)}px`;
    };
    const openResults = (message = 'Buscando personas…') => {
      options.replaceChildren(makeElement('div', 'boards-people-results-heading', 'Personas sugeridas'));
      options.append(makeElement('div', 'boards-people-empty', message));
      if (results.parentElement !== document.body) document.body.append(results);
      results.hidden = false;
      search.setAttribute('aria-expanded', 'true');
      positionResults();
      window.addEventListener('scroll', positionResults, true);
      window.addEventListener('resize', positionResults);
      // pointerdown runs before the opening click, so the opening gesture
      // cannot immediately be treated as an outside click.
      document.addEventListener('pointerdown', closeOnOutside, true);
    };
    const searchUsers = async (term = search.value.trim(), reveal = true) => {
      const currentRequest = ++requestNumber;
      const params = new URLSearchParams({ q: term, board_id: String(state.board?.id || '') });
      if (reveal) openResults('Buscando personas…');
      try {
        const response = await request(`${apiUrl('users')}?${params.toString()}`);
        if (!document.contains(wrapper) || currentRequest !== requestNumber) return;
        const users = Array.isArray(response.data) ? response.data : [];
        users.forEach((user) => { if (people.has(String(user.id))) people.set(String(user.id), user); });
        people.forEach((person, id) => {
          if (person.name === 'Consultando acceso…') people.set(id, { ...person, name: 'Sin acceso en este espacio' });
        });
        syncSelection();
        options.replaceChildren();
        const heading = makeElement('div', 'boards-people-results-heading', term ? 'Resultados' : 'Personas sugeridas');
        options.append(heading);
        if (!reveal) { closeResults(); return; }
        if (!users.length) {
          options.append(makeElement('div', 'boards-people-empty', term ? 'No hay personas con acceso que coincidan.' : 'No hay personas con acceso a este espacio.'));
          options.append(makeElement('div', 'boards-people-empty', 'Solo aparecen usuarios activos con acceso al espacio o tablero. Usa Compartir para dar acceso a otra persona.'));
          positionResults();
          return;
        }
        users.forEach((user) => {
          const id = String(user.id);
          const option = makeElement('button', 'boards-people-option');
          option.type = 'button';
          option.setAttribute('role', 'option');
          option.setAttribute('aria-selected', people.has(id) ? 'true' : 'false');
          const copy = makeElement('span', 'boards-people-option-copy');
          copy.append(makeElement('strong', '', user.name || user.username || 'Persona'));
          if (user.username && user.username !== user.name) copy.append(makeElement('small', '', user.username));
          option.append(avatar(user), copy);
          option.addEventListener('click', () => {
            if (multiple) {
              if (people.has(id)) people.delete(id); else people.set(id, user);
            } else {
              people.clear();
              people.set(id, user);
              closeResults();
            }
            syncSelection();
            if (multiple) { search.value = ''; search.focus(); searchUsers(''); }
            else { search.value = ''; closeResults(); }
            select.dispatchEvent(new Event('change', { bubbles: true }));
          });
          options.append(option);
        });
        positionResults();
      } catch (error) {
        if (!reveal || currentRequest !== requestNumber) return;
        options.replaceChildren(makeElement('div', 'boards-people-results-heading', 'Personas sugeridas'));
        options.append(makeElement('div', 'boards-people-empty', errorMessage(error, 'No se pudo buscar personas.')));
        positionResults();
      }
    };
    let timer = null;
    search.addEventListener('focus', () => searchUsers());
    const showPicker = () => {
      if (!canEditBoard()) return;
      if (results.hidden) {
        search.value = '';
        openResults();
        search.focus({ preventScroll: true });
      } else search.focus({ preventScroll: true });
    };
    control.addEventListener('click', showPicker);
    addButton.addEventListener('click', (event) => { event.stopPropagation(); showPicker(); });
    control.addEventListener('keydown', (event) => {
      if ((event.key === 'Enter' || event.key === ' ') && event.target === control) {
        event.preventDefault();
        showPicker();
      }
    });
    search.addEventListener('input', () => {
      window.clearTimeout(timer);
      timer = window.setTimeout(() => searchUsers(), 220);
    });
    search.addEventListener('keydown', (event) => {
      if (event.key === 'Escape') { closeResults(); search.blur(); }
      if (event.key === 'ArrowDown') options.querySelector('button')?.focus();
      if (event.key === 'Enter' && options.querySelector('button')) { event.preventDefault(); options.querySelector('button').click(); }
    });
    results.addEventListener('keydown', (event) => {
      if (event.key === 'Escape') { closeResults(); search.focus(); }
    });
    search.addEventListener('blur', () => window.setTimeout(() => {
      if (!wrapper.contains(document.activeElement) && !results.contains(document.activeElement)) closeResults();
    }, 140));
    syncSelection();
    if (ids.length) searchUsers('', false);
    return wrapper;
  }

  function createStatusEditor(item, column, value) {
    const options = parseOptions(column.options);
    const wrapper = document.createElement('div');
    wrapper.className = 'boards-status-editor';
    markEditor(wrapper, item, column, 'status');
    const select = document.createElement('select');
    select.hidden = true;
    const blank = document.createElement('option');
    blank.value = '';
    blank.textContent = 'Sin valor';
    select.append(blank);
    options.forEach((entry) => {
      const option = document.createElement('option');
      option.value = entry.value;
      option.textContent = entry.label;
      select.append(option);
    });
    const currentValue = value == null ? '' : String(value);
    if (currentValue && !options.some((entry) => entry.value === currentValue)) {
      const legacy = document.createElement('option');
      legacy.value = currentValue;
      legacy.textContent = currentValue;
      select.append(legacy);
    }
    select.value = currentValue;

    const trigger = document.createElement('button');
    trigger.type = 'button';
    trigger.className = 'boards-status-pill';
    trigger.setAttribute('aria-haspopup', 'listbox');
    trigger.setAttribute('aria-expanded', 'false');
    trigger.setAttribute('aria-label', `${column.name || 'Estado'}: ${currentValue || 'Sin valor'}`);
    const caret = document.createElement('span');
    caret.className = 'boards-status-caret';
    caret.setAttribute('aria-hidden', 'true');
    const menu = document.createElement('div');
    menu.className = 'boards-status-menu';
    menu.setAttribute('role', 'listbox');
    menu.hidden = true;

    const updatePill = () => {
      const selected = options.find((entry) => entry.value === select.value);
      trigger.textContent = selected?.label || (select.value ? select.value : 'Sin valor');
      trigger.append(caret);
      const color = selected?.color || (select.value ? statusLabelColor(select.value) : '#8b91a7');
      trigger.style.setProperty('--status-color', color);
      trigger.dataset.statusTone = statusTone(column, select.value);
      trigger.setAttribute('aria-label', `${column.name || 'Estado'}: ${selected?.label || select.value || 'Sin valor'}`);
    };
    const closeMenu = () => {
      menu.hidden = true;
      trigger.setAttribute('aria-expanded', 'false');
      wrapper.closest('.boards-item-row')?.classList.remove('is-status-menu-open');
      menu.classList.remove('opens-up');
      ['position', 'z-index', 'left', 'top', 'bottom', 'width', 'max-height'].forEach((property) => menu.style.removeProperty(property));
      window.removeEventListener('scroll', closeMenu, true);
      window.removeEventListener('resize', closeMenu);
      document.removeEventListener('pointerdown', closeOnOutside);
      if (menu.parentElement !== wrapper) wrapper.append(menu);
    };
    const closeOnOutside = (event) => {
      if (!wrapper.contains(event.target) && !menu.contains(event.target)) closeMenu();
    };
    const openMenu = () => {
      menu.replaceChildren();
      const clear = makeElement('button', 'boards-status-choice is-empty', 'Sin valor');
      clear.type = 'button';
      clear.setAttribute('role', 'option');
      clear.setAttribute('aria-selected', select.value === '' ? 'true' : 'false');
      clear.addEventListener('click', () => {
        select.value = '';
        updatePill();
        closeMenu();
        wrapper.dispatchEvent(new Event('change', { bubbles: true }));
      });
      menu.append(clear);
      options.forEach((entry) => {
        const option = makeElement('button', 'boards-status-choice', entry.label);
        option.type = 'button';
        option.setAttribute('role', 'option');
        option.setAttribute('aria-selected', select.value === entry.value ? 'true' : 'false');
        option.style.setProperty('--status-color', entry.color);
        option.addEventListener('click', () => {
          select.value = entry.value;
          updatePill();
          closeMenu();
          wrapper.dispatchEvent(new Event('change', { bubbles: true }));
        });
        menu.append(option);
      });
      if (canManageStructure()) {
        const manage = makeElement('button', 'boards-status-manage-labels', 'Editar etiquetas y colores');
        manage.type = 'button';
        manage.addEventListener('click', () => {
          closeMenu();
          openLabelsEditor(column);
        });
        menu.append(manage);
      }
      document.body.append(menu);
      menu.hidden = false;
      trigger.setAttribute('aria-expanded', 'true');
      wrapper.closest('.boards-item-row')?.classList.add('is-status-menu-open');
      const triggerRect = trigger.getBoundingClientRect();
      const menuWidth = Math.min(Math.max(190, triggerRect.width), window.innerWidth - 16);
      const availableBelow = window.innerHeight - triggerRect.bottom - 12;
      const availableAbove = triggerRect.top - 12;
      const desiredHeight = Math.min(360, options.length * 35 + (canManageStructure() ? 96 : 52));
      menu.style.position = 'fixed';
      menu.style.zIndex = '10000';
      menu.style.width = `${menuWidth}px`;
      menu.style.left = `${Math.max(8, Math.min(triggerRect.left, window.innerWidth - menuWidth - 8))}px`;
      if (availableBelow < desiredHeight && availableAbove > availableBelow) {
        menu.classList.add('opens-up');
        const menuHeight = Math.min(desiredHeight, availableAbove);
        menu.style.maxHeight = `${menuHeight}px`;
        menu.style.top = `${Math.max(8, triggerRect.top - menuHeight - 5)}px`;
      } else {
        menu.style.maxHeight = `${Math.max(90, Math.min(desiredHeight, availableBelow))}px`;
        menu.style.top = `${triggerRect.bottom + 5}px`;
      }
      window.addEventListener('scroll', closeMenu, true);
      window.addEventListener('resize', closeMenu);
      document.addEventListener('pointerdown', closeOnOutside);
      menu.querySelector('[aria-selected="true"]')?.focus();
    };

    trigger.addEventListener('click', () => menu.hidden ? openMenu() : closeMenu());
    trigger.addEventListener('keydown', (event) => {
      if (event.key === 'Escape') closeMenu();
      if (event.key === 'ArrowDown' || event.key === 'Enter' || event.key === ' ') { event.preventDefault(); openMenu(); }
    });
    menu.addEventListener('keydown', (event) => {
      if (event.key === 'Escape') { closeMenu(); trigger.focus(); }
    });
    menu.addEventListener('focusout', () => window.setTimeout(() => {
      if (!wrapper.contains(document.activeElement) && !menu.contains(document.activeElement)) closeMenu();
    }, 100));
    wrapper.append(select, trigger, menu);
    updatePill();
    return wrapper;
  }

  function createStructuredEditor(item, column, value, type) {
    const wrapper = document.createElement('div');
    wrapper.className = 'boards-structured-editor';
    markEditor(wrapper, item, column, 'structured');
    wrapper.dataset.columnType = type;
    const textarea = document.createElement('textarea');
    textarea.className = 'boards-cell-input boards-json-input';
    textarea.rows = 2;
    textarea.value = value == null ? '' : (typeof value === 'string' ? value : stringifyValue(value));
    textarea.setAttribute('aria-label', `${item.name || 'Elemento'}, ${column.name || 'dato estructurado'}`);
    const help = document.createElement('small');
    help.className = 'boards-editor-help';
    help.textContent = 'Acepta JSON o texto; las relaciones requieren una lista u objeto JSON válido.';
    wrapper.append(textarea, help);
    return wrapper;
  }

  function createFileCellEditor(item, column) {
    const wrapper = makeElement('div', 'boards-file-cell');
    const files = filesForItem(item).filter((file) => String(file.column_id || '') === String(column.id));
    const list = makeElement('div', 'boards-file-cell-list');
    files.forEach((file) => {
      const entry = makeElement('div', 'boards-file-cell-entry');
      const typeInfo = fileTypeInfo(file);
      const icon = makeElement('button', `boards-file-cell-icon is-${typeInfo.previewKind}`);
      icon.type = 'button';
      icon.setAttribute('aria-label', `Previsualizar ${file.name || 'archivo'}`);
      icon.title = `Abrir ${file.name || 'archivo'}`;
      const status = String(file.scan_status || 'unscanned').toLowerCase();
      const downloadable = ['clean', 'unscanned'].includes(status);
      icon.disabled = !downloadable;
      if (typeInfo.previewKind === 'image' && downloadable) {
        icon.classList.add('has-thumbnail');
        const thumbnail = document.createElement('img');
        thumbnail.src = thumbnailFileEndpoint(file);
        thumbnail.alt = `Vista previa de ${file.name || 'imagen'}`;
        thumbnail.addEventListener('error', () => {
          thumbnail.remove();
          icon.classList.remove('has-thumbnail');
          icon.append(makeElement('i', `fa-solid ${typeInfo.icon}`));
        }, { once: true });
        icon.append(thumbnail);
      } else {
        icon.append(makeElement('i', `fa-solid ${typeInfo.icon}`));
      }
      if (downloadable) icon.addEventListener('click', () => openFilePreview(file, item));
      else icon.title = status === 'pending' ? 'Archivo pendiente de habilitar.' : 'Archivo bloqueado.';
      entry.append(icon);
      list.append(entry);
    });
    if (!canEditBoard()) {
      wrapper.append(list);
      if (!files.length) wrapper.append(makeElement('span', 'boards-file-cell-empty', '—'));
      return wrapper;
    }
    const input = document.createElement('input');
    input.type = 'file';
    input.multiple = true;
    input.className = 'boards-file-cell-input';
    input.accept = '.pdf,.png,.jpg,.jpeg,.gif,.webp,.mp4,.webm,.txt,.csv,.doc,.docx,.xls,.xlsx,.ppt,.pptx';
    input.setAttribute('aria-label', `Seleccionar archivo para ${item.name || 'elemento'}`);
    const button = makeElement('button', 'boards-file-cell-add');
    button.type = 'button';
    button.innerHTML = '<i class="fa-solid fa-plus" aria-hidden="true"></i>';
    button.title = files.length ? 'Adjuntar archivo' : 'Subir archivo';
    button.setAttribute('aria-label', button.title);
    button.addEventListener('click', () => input.click());
    input.addEventListener('change', async () => {
      const files = Array.from(input.files || []);
      if (!files.length) return;
      const invalidFile = files.find((file) => fileUploadValidationMessage(file));
      if (invalidFile) {
        setNotice(`${invalidFile.name}: ${fileUploadValidationMessage(invalidFile)}`, 'error');
        input.value = '';
        return;
      }
      button.disabled = true;
      let uploadedCount = 0;
      let uploadError = null;
      try {
        for (const [index, file] of files.entries()) {
          button.innerHTML = '<i class="fa-solid fa-spinner fa-spin" aria-hidden="true"></i>';
          button.title = `Subiendo ${index + 1} de ${files.length}…`;
          button.setAttribute('aria-label', button.title);
          await uploadFileToItem(item, column, file);
          uploadedCount += 1;
        }
        renderActiveView();
      } catch (error) {
        uploadError = error;
        renderActiveView();
      } finally {
        input.value = '';
        button.disabled = false;
        button.innerHTML = '<i class="fa-solid fa-plus" aria-hidden="true"></i>';
        button.title = uploadedCount ? 'Adjuntar más archivos' : 'Subir archivos';
        button.setAttribute('aria-label', button.title);
      }
      if (uploadError) {
        const detail = errorMessage(uploadError, 'No se pudo subir el archivo.');
        setNotice(uploadedCount ? `Se subieron ${uploadedCount} de ${files.length} archivos. ${detail}` : detail, 'error');
      } else {
        setNotice(`${uploadedCount} ${uploadedCount === 1 ? 'archivo subido y vinculado' : 'archivos subidos y vinculados'} al elemento.`, 'success');
      }
    });
    wrapper.append(input, button, list);
    return wrapper;
  }

  function displayColumnValue(column, value) {
    if (value == null || value === '') return '';
    if (columnType(column) === 'numbers') return formatGroupedNumber(value);
    if (columnType(column) === 'rating') {
      if (column.options?.display === 'percentage') return `${value} %`;
      return `${value} ★`;
    }
    return stringifyValue(value);
  }

  function formatGroupedNumber(value) {
    const number = Number(value);
    if (!Number.isFinite(number)) return stringifyValue(value);
    return new Intl.NumberFormat('en-US', { useGrouping: true, maximumFractionDigits: 20 }).format(number);
  }

  function createCellEditor(item, column, value) {
    const type = String(column.type || 'text').toLowerCase();
    if (type === 'file') return createFileCellEditor(item, column);
    if (type === 'formula' && typeof column.options?.formula === 'string' && column.options.formula.trim()) {
      const result = document.createElement('span');
      result.className = 'boards-readonly-value boards-formula-result';
      result.textContent = displayColumnValue(column, value) || '—';
      result.setAttribute('aria-label', `${column.name || 'Fórmula'}: ${result.textContent}`);
      return result;
    }
    if (!canEditBoard()) {
      if (type === 'tags') {
        const chips = makeElement('div', 'boards-tags-chips boards-tags-readonly');
        const values = Array.isArray(value) ? value.map(String) : [];
        const options = parseOptions(column.options);
        values.forEach((tag) => {
          const entry = options.find((option) => String(option.value) === tag);
          const chip = makeElement('span', 'boards-tags-chip', entry?.label || tag);
          chip.style.setProperty('--tag-color', entry?.color || '#8792a2');
          chips.append(chip);
        });
        if (!values.length) chips.append(makeElement('span', 'boards-tags-placeholder', '—'));
        return chips;
      }
      const readonly = document.createElement('span');
      readonly.className = ['status', 'dropdown'].includes(type) ? 'boards-status-readonly' : 'boards-readonly-value';
      const option = ['status', 'dropdown'].includes(type)
        ? parseOptions(column.options).find((entry) => entry.value === String(value ?? ''))
        : null;
      readonly.textContent = option?.label || displayColumnValue(column, value) || '—';
      if (['status', 'dropdown', 'tags'].includes(type) && option) readonly.style.setProperty('--status-color', option.color);
      return readonly;
    }

    if (['status', 'dropdown'].includes(type) && parseOptions(column.options).length) {
      return createStatusEditor(item, column, value);
    }

    const input = document.createElement('input');
    input.className = 'boards-cell-input';
    input.value = value == null ? '' : String(value);
    if (['name', 'text', 'long_text', 'formula'].includes(type)) {
      if (type === 'long_text' || type === 'formula') {
        const textarea = document.createElement('textarea');
        textarea.className = `boards-cell-input boards-json-input${type === 'long_text' ? ' is-long-text' : ''}`;
        textarea.rows = 1;
        textarea.value = value == null ? '' : String(value);
        if (type === 'formula') textarea.title = 'El servidor valida la sintaxis permitida para fórmulas.';
        return markEditor(textarea, item, column, 'string');
      }
      return markEditor(input, item, column, 'string');
    }
    if (['numbers', 'progress', 'rating', 'item_id'].includes(type)) {
      if (type === 'rating' && column.options?.display !== 'percentage') {
        const select = document.createElement('select');
        select.className = 'boards-status-select';
        const maximum = Math.max(1, Math.min(10, Number(column.options?.max) || 5));
        const blank = document.createElement('option');
        blank.value = '';
        blank.textContent = 'Sin calificar';
        select.append(blank);
        for (let score = 0; score <= maximum; score += 1) {
          const option = document.createElement('option');
          option.value = String(score);
          option.textContent = `${'★'.repeat(score)}${'☆'.repeat(maximum - score)} (${score}/${maximum})`;
          select.append(option);
        }
        select.value = value == null ? '' : String(value);
        return markEditor(select, item, column, 'number');
      }
      if (type === 'numbers') {
        input.type = 'text';
        input.inputMode = 'decimal';
        input.value = value == null ? '' : formatGroupedNumber(value);
        input.addEventListener('focus', () => { input.value = input.value.replace(/,/g, ''); });
        input.addEventListener('blur', () => {
          if (input.value.trim() === '') return;
          const number = Number(input.value.replace(/,/g, ''));
          if (Number.isFinite(number)) input.value = formatGroupedNumber(number);
        });
      } else {
        input.type = 'number';
        input.step = 'any';
      }
      if (type === 'progress') { input.min = '0'; input.max = '100'; input.placeholder = '0–100'; }
      if (type === 'rating') {
        input.min = '0'; input.max = '100'; input.placeholder = '0–100 %';
        input.setAttribute('aria-label', `${column.name || 'Calificación'} en porcentaje (0–100)`);
        const wrapper = makeElement('div', 'boards-rating-percentage');
        wrapper.append(markEditor(input, item, column, 'number'), makeElement('span', '', '%'));
        return wrapper;
      }
      if (type === 'item_id') { input.step = '1'; input.min = '1'; input.placeholder = 'ID del elemento'; }
      input.classList.add('is-number');
      return markEditor(input, item, column, 'number');
    }
    if (type === 'date') {
      input.type = 'date';
      input.value = dateOnly(value);
      input.className = 'boards-cell-input is-date';
      input.setAttribute('aria-label', `Fecha para ${item.name || 'elemento'}`);
      const wrapper = makeElement('div', 'boards-date-editor');
      const picker = makeElement('button', 'boards-date-picker');
      picker.type = 'button';
      picker.title = 'Abrir calendario';
      picker.setAttribute('aria-label', `Abrir calendario para ${item.name || 'elemento'}`);
      picker.setAttribute('aria-haspopup', 'dialog');
      picker.innerHTML = '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect x="3.5" y="5" width="17" height="16" rx="2.5"></rect><path d="M8 3.5v3M16 3.5v3M3.5 9.5h17M8 13h.01M12 13h.01M16 13h.01M8 16.5h.01M12 16.5h.01"></path></svg>';
      markEditor(wrapper, item, column, 'date');
      picker.addEventListener('click', () => {
        wrapper._datePickerOpen = true;
        picker.setAttribute('aria-expanded', 'true');
        try { input.showPicker(); } catch (_) { input.focus(); }
      });
      input.addEventListener('change', () => {
        if (!wrapper._datePickerOpen) return;
        wrapper._datePickerOpen = false;
        picker.setAttribute('aria-expanded', 'false');
        saveCell(wrapper);
      });
      wrapper.append(input, picker);
      return wrapper;
    }
    if (type === 'hour') {
      input.type = 'time';
      input.value = value == null ? '' : String(value).slice(0, 5);
      return markEditor(input, item, column, 'string');
    }
    if (type === 'timeline') {
      const range = dateRange(value);
      const wrapper = document.createElement('div');
      wrapper.className = 'boards-timeline-editor';
      markEditor(wrapper, item, column, 'timeline');
      const start = document.createElement('input');
      start.type = 'date';
      start.value = range.start;
      start.dataset.timelinePart = 'start';
      start.setAttribute('aria-label', `${column.name || 'Cronograma'} inicio`);
      const end = document.createElement('input');
      end.type = 'date';
      end.value = range.end;
      end.dataset.timelinePart = 'end';
      end.setAttribute('aria-label', `${column.name || 'Cronograma'} término`);
      const save = document.createElement('button');
      save.type = 'button';
      save.className = 'boards-cell-save';
      save.dataset.saveCell = '1';
      save.textContent = 'Guardar';
      wrapper.append(start, end, save);
      return wrapper;
    }
    if (type === 'dropdown') {
      const options = parseOptions(column.options);
      if (!options.length) {
        input.type = 'text';
        input.placeholder = type === 'status' ? 'Escribe un estado' : 'Escribe un valor';
        input.dataset.statusTone = statusTone(column, value);
        return markEditor(input, item, column, 'string');
      }
      const currentValue = value == null ? '' : String(value);
      const hasCurrentValue = options.some((option) => option.value === currentValue);
      const select = document.createElement('select');
      select.className = 'boards-status-select';
      const blank = document.createElement('option');
      blank.value = '';
      blank.textContent = 'Sin valor';
      select.append(blank);
      if (currentValue && !hasCurrentValue) {
        const unavailable = document.createElement('option');
        unavailable.value = currentValue;
        unavailable.textContent = `${currentValue} · opción no disponible`;
        unavailable.selected = true;
        unavailable.disabled = true;
        select.append(unavailable);
      }
      options.forEach((optionData) => {
        const option = document.createElement('option');
        option.value = optionData.value;
        option.textContent = optionData.label;
        select.append(option);
      });
      select.value = currentValue;
      select.dataset.statusTone = statusTone(column, currentValue);
      return markEditor(select, item, column, 'string');
    }
    if (type === 'tags') {
      const options = parseOptions(column.options);
      if (options.length) {
        const selected = new Set(Array.isArray(value) ? value.map(String) : []);
        if (Array.from(selected).some((tag) => !options.some((option) => option.value === tag))) {
          const readonly = makeElement('span', 'boards-readonly-value', stringifyValue(value));
          readonly.title = 'Hay etiquetas que ya no están en las opciones de la columna; ajústalas para poder editarlas.';
          return readonly;
        }
        const select = document.createElement('select');
        select.className = 'boards-tags-native-select';
        select.multiple = true;
        select.hidden = true;
        select.setAttribute('aria-hidden', 'true');
        options.forEach((entry) => {
          const option = document.createElement('option');
          option.value = entry.value;
          option.textContent = entry.label;
          option.selected = selected.has(entry.value);
          select.append(option);
        });
        const wrapper = makeElement('div', 'boards-tags-editor');
        markEditor(wrapper, item, column, 'tags');
        const trigger = document.createElement('button');
        trigger.type = 'button';
        trigger.className = 'boards-tags-trigger';
        trigger.setAttribute('aria-haspopup', 'dialog');
        trigger.setAttribute('aria-expanded', 'false');
        const chips = makeElement('span', 'boards-tags-chips');
        const add = makeElement('span', 'boards-tags-add', '+');
        add.setAttribute('aria-hidden', 'true');
        trigger.append(chips, add);

        const menu = makeElement('div', 'boards-tags-menu');
        menu.setAttribute('role', 'dialog');
        menu.setAttribute('aria-label', `Etiquetas de ${column.name || 'la columna'}`);
        menu.hidden = true;
        const search = document.createElement('input');
        search.type = 'search';
        search.className = 'boards-tags-search';
        search.placeholder = 'Buscar etiquetas…';
        search.setAttribute('aria-label', 'Buscar etiquetas');
        const list = makeElement('div', 'boards-tags-options');
        list.setAttribute('role', 'group');
        list.setAttribute('aria-label', 'Opciones de etiqueta');
        const rows = options.map((entry) => {
          const option = document.createElement('button');
          option.type = 'button';
          option.className = 'boards-tags-option';
          option.dataset.tagSearch = String(entry.label || entry.value).toLocaleLowerCase();
          option.dataset.tagValue = String(entry.value);
          option.style.setProperty('--tag-color', entry.color || '#8792a2');
          const swatch = makeElement('span', 'boards-tags-swatch');
          swatch.setAttribute('aria-hidden', 'true');
          const label = makeElement('span', 'boards-tags-option-label', entry.label || entry.value);
          const check = makeElement('span', 'boards-tags-check', '✓');
          check.setAttribute('aria-hidden', 'true');
          option.append(swatch, label, check);
          option.setAttribute('aria-pressed', selected.has(String(entry.value)) ? 'true' : 'false');
          option.addEventListener('click', () => {
            option.setAttribute('aria-pressed', option.getAttribute('aria-pressed') === 'true' ? 'false' : 'true');
          });
          list.append(option);
          return option;
        });
        search.addEventListener('input', () => {
          const query = search.value.trim().toLocaleLowerCase();
          rows.forEach((row) => { row.hidden = query !== '' && !row.dataset.tagSearch.includes(query); });
        });
        const footer = makeElement('div', 'boards-tags-footer');
        if (canManageStructure()) {
          const manage = makeElement('button', 'boards-tags-manage', 'Editar etiquetas');
          manage.type = 'button';
          manage.addEventListener('click', () => { closeMenu(); openLabelsEditor(column); });
          footer.append(manage);
        }
        const actions = makeElement('div', 'boards-tags-actions');
        const cancel = makeElement('button', 'boards-tags-cancel', 'Cancelar');
        cancel.type = 'button';
        cancel.addEventListener('click', () => closeMenu());
        const apply = makeElement('button', 'boards-tags-apply', 'Aplicar');
        apply.type = 'button';
        apply.addEventListener('click', () => {
          const draft = new Set(rows.filter((row) => row.getAttribute('aria-pressed') === 'true').map((row) => row.dataset.tagValue));
          Array.from(select.options).forEach((option) => { option.selected = draft.has(option.value); });
          updateChips();
          closeMenu();
          wrapper.dispatchEvent(new Event('change', { bubbles: true }));
        });
        actions.append(cancel, apply);
        footer.append(actions);
        menu.append(search, list, footer);

        const updateChips = () => {
          chips.replaceChildren();
          const selectedValues = new Set(Array.from(select.selectedOptions, (option) => option.value));
          const chosen = options.filter((entry) => selectedValues.has(String(entry.value)));
          chosen.slice(0, 3).forEach((entry) => {
            const chip = makeElement('span', 'boards-tags-chip', entry.label || entry.value);
            chip.style.setProperty('--tag-color', entry.color || '#8792a2');
            chips.append(chip);
          });
          if (chosen.length > 3) chips.append(makeElement('span', 'boards-tags-overflow', `+${chosen.length - 3}`));
          if (!chosen.length) chips.append(makeElement('span', 'boards-tags-placeholder', 'Agregar etiquetas'));
          trigger.setAttribute('aria-label', `${column.name || 'Etiquetas'}: ${chosen.map((entry) => entry.label || entry.value).join(', ') || 'Sin etiquetas'}`);
        };
        let pointerHandler = null;
        const closeMenu = () => {
          if (menu.hidden) return;
          menu.hidden = true;
          trigger.setAttribute('aria-expanded', 'false');
          menu.classList.remove('opens-up');
          ['position', 'z-index', 'left', 'top', 'bottom', 'width', 'max-height'].forEach((property) => menu.style.removeProperty(property));
          window.removeEventListener('scroll', closeMenu, true);
          window.removeEventListener('resize', closeMenu);
          if (pointerHandler) document.removeEventListener('pointerdown', pointerHandler);
          pointerHandler = null;
          if (menu.parentElement !== wrapper) wrapper.append(menu);
        };
        const openMenu = () => {
          rows.forEach((row) => {
            row.setAttribute('aria-pressed', select.options[Array.from(select.options).findIndex((option) => option.value === row.dataset.tagValue)]?.selected ? 'true' : 'false');
            row.hidden = false;
          });
          search.value = '';
          document.body.append(menu);
          menu.hidden = false;
          trigger.setAttribute('aria-expanded', 'true');
          const rect = trigger.getBoundingClientRect();
          const width = Math.min(248, window.innerWidth - 16);
          const below = window.innerHeight - rect.bottom - 12;
          const above = rect.top - 12;
          const height = Math.min(390, options.length * 38 + 132 + (canManageStructure() ? 36 : 0));
          menu.style.position = 'fixed';
          menu.style.zIndex = '10000';
          menu.style.width = `${width}px`;
          menu.style.left = `${Math.max(8, Math.min(rect.left, window.innerWidth - width - 8))}px`;
          if (below < height && above > below) {
            menu.classList.add('opens-up');
            const menuHeight = Math.min(height, above);
            menu.style.maxHeight = `${menuHeight}px`;
            menu.style.top = `${Math.max(8, rect.top - menuHeight - 5)}px`;
          } else {
            menu.style.maxHeight = `${Math.max(120, Math.min(height, below))}px`;
            menu.style.top = `${rect.bottom + 5}px`;
          }
          pointerHandler = (event) => { if (!wrapper.contains(event.target) && !menu.contains(event.target)) closeMenu(); };
          document.addEventListener('pointerdown', pointerHandler);
          window.addEventListener('scroll', closeMenu, true);
          window.addEventListener('resize', closeMenu);
          search.focus({ preventScroll: true });
        };
        trigger.addEventListener('click', () => menu.hidden ? openMenu() : closeMenu());
        trigger.addEventListener('keydown', (event) => {
          if (event.key === 'Escape') closeMenu();
          if (event.key === 'ArrowDown' || event.key === 'Enter' || event.key === ' ') { event.preventDefault(); openMenu(); }
        });
        menu.addEventListener('keydown', (event) => {
          if (event.key === 'Escape') { closeMenu(); trigger.focus(); }
        });
        wrapper.append(select, trigger);
        updateChips();
        return wrapper;
      }
      input.type = 'text';
      input.value = Array.isArray(value) ? value.join(', ') : (value == null ? '' : String(value));
      input.placeholder = 'Separar etiquetas con comas';
      return markEditor(input, item, column, 'tags-text');
    }
    if (type === 'people' || type === 'person') return createPeopleEditor(item, column, value, type === 'people');
    if (type === 'email') { input.type = 'email'; return markEditor(input, item, column, 'string'); }
    if (type === 'phone') { input.type = 'tel'; return markEditor(input, item, column, 'string'); }
    if (type === 'link') {
      input.type = 'url';
      input.value = value && typeof value === 'object' ? String(value.url || value.value || '') : (value == null ? '' : String(value));
      input.placeholder = 'https://…';
      return markEditor(input, item, column, 'string');
    }
    if (['team', 'country', 'location', 'board_relation', 'subtasks', 'dependency'].includes(type)) {
      return createStructuredEditor(item, column, value, type);
    }

    const readonly = document.createElement('span');
    readonly.className = 'boards-readonly-value';
    readonly.textContent = stringifyValue(value) || '—';
    readonly.title = `El tipo «${String(column.type || 'desconocido')}» es de solo lectura en esta versión.`;
    return readonly;
  }

  function markEditor(element, item, column, kind) {
    element.dataset.cellEditor = '1';
    element.dataset.valueKind = kind;
    element.dataset.itemId = String(item.id);
    element.dataset.columnId = String(column.id);
    element.setAttribute('aria-label', `${item.name || 'Elemento'}, ${column.name || 'columna'}`);
    if (['input', 'textarea'].includes(element.tagName) && ['string', 'structured'].includes(kind)) {
      element.addEventListener('blur', () => {
        element.scrollLeft = 0;
        element.scrollTop = 0;
      });
    }
    if (element.matches('textarea.is-long-text')) {
      const resize = () => {
        if (!element.matches(':focus')) return;
        element.style.height = 'auto';
        element.style.height = `${Math.min(element.scrollHeight, Math.round(window.innerHeight * 0.7))}px`;
      };
      element.addEventListener('focus', () => {
        element.closest('td')?.classList.add('is-long-text-editing');
        resize();
      });
      element.addEventListener('input', resize);
      element.addEventListener('blur', () => {
        element.closest('td')?.classList.remove('is-long-text-editing');
        element.style.height = '';
      });
    }
    return element;
  }

  function getCellValue(item, column) {
    if (!item.cells || typeof item.cells !== 'object') return null;
    return item.cells[String(column.id)] ?? null;
  }

  function createItemNameControl(item, className = 'boards-item-name-link') {
    if (!canEditBoard()) return makeElement('span', className, item.name || 'Elemento sin nombre');
    const button = makeElement('button', className, item.name || 'Elemento sin nombre');
    button.type = 'button';
    button.dataset.itemNameButton = String(item.id);
    button.title = 'Editar nombre del elemento';
    button.setAttribute('aria-label', `Editar nombre: ${item.name || 'Elemento sin nombre'}`);
    return button;
  }

  function createTableItemName(item) {
    const isChild = item.parent_item_id != null;
    const wrap = makeElement('div', `boards-table-item-name-wrap${isChild ? ' is-child' : ''}`);
    if (isChild) {
      const parent = state.items.find((candidate) => String(candidate.id) === String(item.parent_item_id));
      wrap.setAttribute('aria-label', `Subelemento de ${parent?.name || 'elemento principal'}`);
      wrap.title = `Subelemento de ${parent?.name || 'elemento principal'}`;
    }
    const name = createItemNameControl(item);
    name.classList.add('boards-table-item-name-control');
    wrap.append(name);
    wrap.append(createDetailsButton(item));
    if (canEditBoard()) {
      const addSubitem = makeElement('button', 'boards-item-subtask-add', '');
      addSubitem.type = 'button';
      addSubitem.dataset.addSubitem = String(item.id);
      addSubitem.setAttribute('aria-label', `Agregar subelemento a ${item.name || 'elemento'}`);
      addSubitem.title = 'Agregar subelemento';
      const addIcon = makeElement('i', 'fa-solid fa-plus');
      addIcon.setAttribute('aria-hidden', 'true');
      addSubitem.append(addIcon);
      wrap.append(addSubitem);
      const itemType = isChild ? 'subitem' : 'item';
      wrap.append(recycleAction(isChild ? 'Eliminar subelemento' : 'Eliminar elemento', itemType, item.id, 'trash', state.board?.id));
      wrap.append(recycleAction(isChild ? 'Archivar subelemento' : 'Archivar elemento', itemType, item.id, 'archive', state.board?.id));
    }
    return wrap;
  }

  function beginItemNameEdit(button) {
    const item = state.items.find((candidate) => String(candidate.id) === button.dataset.itemNameButton);
    if (!item || !canEditBoard()) return;
    const form = document.createElement('form');
    form.className = 'boards-item-name-form';
    form.dataset.itemNameForm = '1';
    form.dataset.itemId = String(item.id);
    form.dataset.controlClass = button.className;
    const input = document.createElement('input');
    input.type = 'text';
    input.className = 'boards-item-name-input';
    input.value = item.name || '';
    input.maxLength = 500;
    input.setAttribute('aria-label', 'Nuevo nombre del elemento');
    form.append(input);
    const saveName = async () => {
      if (form.dataset.saving === '1') return;
      const name = input.value.trim();
      if (!name || name === item.name) { renderActiveView(); return; }
      form.dataset.saving = '1';
      input.disabled = true;
      try {
        const result = await post(apiUrl('update_item_name'), {
          board_id: state.board.id,
          item_id: item.id,
          name,
          version: item.version
        });
        item.name = result.data?.name ?? name;
        item.version = result.data?.version ?? item.version;
        renderActiveView();
        setNotice('Nombre del elemento actualizado.', 'success');
      } catch (error) {
        setNotice(errorMessage(error, 'No se pudo actualizar el nombre.'), 'error');
        if (error.status === 409 || error.code === 'conflict' || /409|actualiz|conflict/i.test(error.message)) await loadBoard(state.board.id, true);
        else {
          delete form.dataset.saving;
          input.disabled = false;
          input.focus();
          input.select();
        }
      }
    };
    form.addEventListener('submit', (event) => {
      event.preventDefault();
      input.blur();
    });
    input.addEventListener('blur', saveName);
    button.replaceWith(form);
    input.focus();
    input.select();
  }

  function canManageAutomation() {
    const role = String(state.board?.role || '').toLowerCase();
    return !role ? canAdmin : ['owner', 'designer', 'editor', 'admin', 'administrator'].includes(role);
  }

  function displayDateTime(value) {
    if (!value) return 'Sin fecha';
    const date = new Date(String(value).replace(' ', 'T'));
    return Number.isNaN(date.getTime()) ? String(value) : new Intl.DateTimeFormat('es-MX', { dateStyle: 'medium', timeStyle: 'short' }).format(date);
  }

  function parseStoredValue(value) {
    if (typeof value !== 'string') return value;
    try { return JSON.parse(value); } catch (error) { return value; }
  }

  function storedFilesForItem(item) {
    const files = [];
    state.columns.filter((column) => columnType(column) === 'file').forEach((column) => {
      const value = parseStoredValue(getCellValue(item, column));
      const entries = Array.isArray(value) ? value : (Array.isArray(value?.files) ? value.files : (value && typeof value === 'object' && (value.file_id || value.id) ? [value] : []));
      entries.forEach((entry) => {
        if (!entry || typeof entry !== 'object') return;
        const fileId = Number(entry.file_id ?? entry.id);
        if (!Number.isInteger(fileId) || fileId <= 0) return;
        files.push({ ...entry, file_id: fileId, column_id: entry.column_id ?? column.id });
      });
    });
    return files;
  }

  function filesForItem(item) {
    return storedFilesForItem(item);
  }

  function fileTypeInfo(file) {
    const mime = String(file.content_type || '').toLowerCase().split(';')[0].trim();
    const name = String(file.name || file.original_name || '');
    const extension = name.includes('.') ? name.split('.').pop().toLowerCase() : '';
    const inferredMime = ({
      jpg: 'image/jpeg', jpeg: 'image/jpeg', png: 'image/png', gif: 'image/gif', webp: 'image/webp',
      pdf: 'application/pdf', mp4: 'video/mp4', webm: 'video/webm', txt: 'text/plain', csv: 'text/csv'
    })[extension] || '';
    // Monday exports often label binary attachments as application/octet-stream.
    // Prefer the filename's known type in that case so images and PDFs preview correctly.
    const genericMime = ['', 'application/octet-stream', 'binary/octet-stream'].includes(mime);
    const effectiveMime = genericMime ? (inferredMime || mime) : mime;
    const imageMime = ['image/webp', 'image/jpeg', 'image/png', 'image/gif'].includes(effectiveMime);
    const videoMime = ['video/mp4', 'video/webm'].includes(effectiveMime);
    const videoExtension = ['mp4', 'webm'].includes(extension);
    const spreadsheetExtension = ['xls', 'xlsx', 'xlsm'].includes(extension);
    const previewKind = imageMime ? 'image'
      : (videoMime || (genericMime && videoExtension) ? 'video'
        : (effectiveMime === 'application/pdf' ? 'pdf'
          : (['text/plain', 'text/csv'].includes(effectiveMime) ? 'text'
            : (spreadsheetExtension ? 'spreadsheet' : (['doc', 'docx'].includes(extension) ? 'document' : 'unsupported')))));
    const icon = previewKind === 'pdf' ? 'fa-file-pdf'
      : (previewKind === 'video' ? 'fa-file-video'
        : (imageMime || ['png', 'jpg', 'jpeg', 'gif', 'webp'].includes(extension) ? 'fa-file-image'
          : (['doc', 'docx', 'odt'].includes(extension) ? 'fa-file-word'
            : (['xls', 'xlsx', 'csv'].includes(extension) ? 'fa-file-excel'
              : (['ppt', 'pptx'].includes(extension) ? 'fa-file-powerpoint' : 'fa-file')))));
    return { extension, mime: effectiveMime, previewKind, icon };
  }

  function inferStoredFileBlobType(file, blob, responseType) {
    const declaredType = String(responseType || '').toLowerCase().split(';')[0].trim();
    if (!['', 'application/octet-stream', 'binary/octet-stream'].includes(declaredType)) return blob;
    const inferredType = fileTypeInfo(file).mime;
    if (!inferredType || ['application/octet-stream', 'binary/octet-stream'].includes(inferredType)) return blob;
    return blob.slice(0, blob.size, inferredType);
  }

  async function fetchStoredFileBlob(file, preview = false) {
    const response = await fetch(fileEndpoint(file, preview), {
      credentials: 'same-origin',
      headers: { Accept: 'application/json, */*' }
    });
    const blob = await response.blob();
    const responseType = String(response.headers.get('content-type') || '').toLowerCase();
    if (!response.ok || /(?:application\/json|\+json|text\/html)/i.test(responseType)) {
      let message = `Error del servidor (HTTP ${response.status}).`;
      try {
        const payload = JSON.parse(await blob.text());
        message = payload.error?.message || payload.message || message;
      } catch (error) {
        // Keep the HTTP fallback when the server did not return JSON.
      }
      throw new Error(message);
    }
    if (!blob.size) throw new Error('El servidor devolvió un archivo vacío.');
    return inferStoredFileBlobType(file, blob, responseType);
  }

  async function downloadStoredFile(file) {
    const blob = await fetchStoredFileBlob(file);
    const objectUrl = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = objectUrl;
    link.download = String(file.name || file.original_name || 'archivo');
    link.hidden = true;
    document.body.append(link);
    link.click();
    link.remove();
    window.setTimeout(() => URL.revokeObjectURL(objectUrl), 60_000);
  }

  function startFileDownload(file) {
    downloadStoredFile(file).catch((error) => {
      const message = errorMessage(error, 'No se pudo descargar el archivo.');
      setNotice(message, 'error');
      if (els.filePreviewDialog?.open) showFilePreviewError(message);
    });
  }

  function openNotificationFileTarget(boardId) {
    const params = new URLSearchParams(window.location.search);
    const fileId = params.get('notification_file_id');
    if (!fileId || !/^[0-9]+$/.test(fileId) || !state.board || String(state.board.id) !== String(boardId)) return;

    const requestedItemId = params.get('notification_item_id');
    const items = requestedItemId
      ? state.items.filter((item) => String(item.id) === requestedItemId)
      : state.items;
    let match = null;
    for (const item of items) {
      const file = filesForItem(item).find((entry) => String(entry.file_id) === fileId);
      if (file) { match = { item, file }; break; }
    }

    if (match && fileTypeInfo(match.file).previewKind === 'image') {
      openFilePreview(match.file, match.item).then(() => {
        const commentsButton = [...document.querySelectorAll('[data-preview-panel]')]
          .find((button) => button.dataset.previewPanel === 'comments');
        if (commentsButton && !commentsButton.disabled) commentsButton.click();
      });
    }

    // Treat notification parameters as a one-time handoff without dropping other URL state.
    ['notification_file_id', 'notification_item_id', 'notification_comment_id'].forEach((key) => params.delete(key));
    const remainingQuery = params.toString();
    window.history.replaceState(window.history.state, '', `${window.location.pathname}${remainingQuery ? `?${remainingQuery}` : ''}${window.location.hash}`);
  }

  function fileEndpoint(file, preview = false) {
    const query = new URLSearchParams();
    if (file.version_id) query.set('version_id', String(file.version_id));
    if (preview) query.set('preview', '1');
    const suffix = query.toString();
    return `${apiUrl('download_file', { id: file.file_id })}${suffix ? `?${suffix}` : ''}`;
  }

  function thumbnailFileEndpoint(file) {
    const query = new URLSearchParams();
    if (file.version_id) query.set('version_id', String(file.version_id));
    const suffix = query.toString();
    return `${apiUrl('thumbnail_file', { id: file.file_id })}${suffix ? `?${suffix}` : ''}`;
  }

  function imagePreviewEndpoint(file) {
    const query = new URLSearchParams();
    if (file.version_id) query.set('version_id', String(file.version_id));
    const suffix = query.toString();
    return `${apiUrl('preview_image_file', { id: file.file_id })}${suffix ? `?${suffix}` : ''}`;
  }

  async function fetchImagePreviewBlob(file) {
    const response = await fetch(imagePreviewEndpoint(file), {
      credentials: 'same-origin',
      headers: { Accept: 'image/webp, image/*, application/json, */*' }
    });
    const blob = await response.blob();
    const responseType = String(response.headers.get('content-type') || '').toLowerCase();
    if (!response.ok || /(?:application\/json|\+json|text\/html)/i.test(responseType)) {
      let message = `Error del servidor (HTTP ${response.status}).`;
      try {
        const payload = JSON.parse(await blob.text());
        message = payload.error?.message || payload.message || message;
      } catch (error) {
        // Keep the HTTP fallback when the server did not return JSON.
      }
      throw new Error(message);
    }
    if (!blob.size) throw new Error('El servidor devolvió un archivo vacío.');
    if (['', 'application/octet-stream', 'binary/octet-stream'].includes(responseType)) {
      return blob.slice(0, blob.size, 'image/webp');
    }
    return blob;
  }

  function spreadsheetPreviewEndpoint(file) {
    const query = new URLSearchParams();
    if (file.version_id) query.set('version_id', String(file.version_id));
    const suffix = query.toString();
    return `${apiUrl('preview_file', { id: file.file_id })}${suffix ? `?${suffix}` : ''}`;
  }

  function clearFilePreviewObjectUrl() {
    filePreviewRequest += 1;
    const video = els.filePreviewContent?.querySelector('video');
    if (video) {
      video.pause();
      video.removeAttribute('src');
      video.load();
    }
    if (filePreviewObjectUrl) URL.revokeObjectURL(filePreviewObjectUrl);
    filePreviewObjectUrl = '';
  }

  function showFilePreviewError(message) {
    const error = makeElement('div', 'boards-preview-unavailable');
    error.setAttribute('role', 'alert');
    error.append(makeElement('h4', '', 'No se pudo cargar la vista previa'));
    error.append(makeElement('p', '', message));
    els.filePreviewContent.replaceChildren(error);
  }

  function previewMeta(label, value) {
    const row = makeElement('div', 'boards-preview-meta-row');
    row.append(makeElement('span', '', label), makeElement('strong', '', value || '—'));
    return row;
  }

  async function renderFilePreviewPanel(panelName) {
    if (!els.filePreviewPanel || !activePreviewFile) return;
    const panelRequest = ++filePreviewPanelRequest;
    const file = activePreviewFile;
    const panel = els.filePreviewPanel;
    panel.replaceChildren();
    panel.hidden = false;
    const headings = { comments: 'Comentarios', versions: 'Versiones', gallery: 'Galería', information: 'Información' };
    panel.append(makeElement('h4', '', headings[panelName] || 'Detalles'));
    if (panelName === 'comments') {
      const status = makeElement('p', 'boards-preview-panel-status', 'Cargando comentarios…');
      status.setAttribute('role', 'status');
      panel.append(status);
      try {
        const result = await request(apiUrl('file_comments', { id: file.file_id }));
        if (panelRequest !== filePreviewPanelRequest || String(activePreviewFile?.file_id) !== String(file.file_id)) return;
        const comments = Array.isArray(result.data) ? result.data : [];
        status.textContent = comments.length ? '' : 'Todavía no hay comentarios.';
        comments.forEach((comment) => {
          const article = makeElement('article', 'boards-preview-comment');
          const author = comment.created_by_display_name || comment.author_name || comment.user_name || comment.username || 'Usuario desconocido';
          const heading = makeElement('div', 'boards-preview-comment-heading');
          heading.append(commentAvatar(author, comment.created_by_id || comment.user_id));
          const authorDetails = makeElement('div', 'boards-preview-comment-author');
          authorDetails.append(makeElement('strong', '', author));
          if (comment.created_at) authorDetails.append(makeElement('time', '', displayDateTime(comment.created_at)));
          heading.append(authorDetails);
          article.append(heading);
          const commentBody = makeElement('p');
          appendCommentText(commentBody, comment.body || comment.comment || '');
          article.append(commentBody);
          if (Array.isArray(comment.stickers) && comment.stickers.length) {
            const stickers = makeElement('div', 'boards-preview-comment-stickers');
            comment.stickers.forEach((sticker) => {
              const stickerId = sticker?.id ?? sticker;
              if (stickerId == null) return;
              const image = document.createElement('img');
              image.src = apiUrl('sticker_file', { id: stickerId });
              image.alt = sticker?.name || 'Sticker';
              image.loading = 'lazy'; image.decoding = 'async';
              stickers.append(image);
            });
            if (stickers.childElementCount) article.append(stickers);
          }
          if (Array.isArray(comment.attachments) && comment.attachments.length) {
            const attachments = makeElement('div', 'boards-preview-comment-attachments');
            comment.attachments.forEach((attachment) => {
              const attachedFile = { file_id: attachment.file_id, name: attachment.name || `Archivo ${attachment.file_id}` };
              const link = makeElement('a', '', attachedFile.name);
              link.href = fileEndpoint(attachedFile);
              link.addEventListener('click', (event) => { event.preventDefault(); startFileDownload(attachedFile); });
              attachments.append(link);
            });
            article.append(attachments);
          }
          panel.append(article);
        });
      } catch (error) {
        if (panelRequest !== filePreviewPanelRequest || String(activePreviewFile?.file_id) !== String(file.file_id)) return;
        status.textContent = errorMessage(error, 'No se pudieron cargar los comentarios.');
        status.classList.add('is-error');
      }
      const form = document.createElement('form');
      form.className = 'boards-preview-comment-form';
      const textarea = document.createElement('textarea');
      textarea.rows = 3; textarea.maxLength = 10000;
      textarea.setAttribute('aria-label', 'Nuevo comentario'); textarea.placeholder = 'Escribe un comentario… Usa @ para mencionar a alguien.';
      const mentionList = makeElement('div', 'boards-preview-mention-list');
      mentionList.hidden = true;
      mentionList.setAttribute('role', 'listbox');
      mentionList.setAttribute('aria-label', 'Usuarios para mencionar');
      const selectedFiles = [];
      const selectedStickers = [];
      let stickerCatalog = null;
      let stickerCatalogPromise = null;
      const fileInput = document.createElement('input');
      fileInput.type = 'file'; fileInput.multiple = true; fileInput.hidden = true;
      fileInput.setAttribute('aria-label', 'Archivos para adjuntar al comentario');
      const fileList = makeElement('div', 'boards-preview-comment-files');
      const stickerList = makeElement('div', 'boards-preview-comment-stickers boards-preview-comment-sticker-pending');
      const stickerPicker = makeElement('div', 'boards-preview-sticker-picker');
      stickerPicker.hidden = true;
      stickerPicker.setAttribute('role', 'listbox'); stickerPicker.setAttribute('aria-label', 'Stickers disponibles');
      const stickerStatus = makeElement('span', 'boards-preview-sticker-status');
      stickerStatus.setAttribute('role', 'status'); stickerStatus.setAttribute('aria-live', 'polite');
      const actions = makeElement('div', 'boards-preview-comment-actions');
      const emojiWrap = document.createElement('details');
      emojiWrap.className = 'boards-preview-emoji-picker';
      const emojiToggle = makeElement('summary', 'boards-preview-icon-button');
      emojiToggle.innerHTML = '<i class="fa-regular fa-face-smile" aria-hidden="true"></i>';
      emojiToggle.setAttribute('aria-label', 'Insertar emoji'); emojiToggle.title = 'Insertar emoji';
      const emojiOptions = makeElement('div', 'boards-preview-emoji-options');
      ['😀', '👍', '🎉', '❤️', '😂', '🙏', '🚀', '✅'].forEach((emoji) => {
        const button = makeElement('button', '', emoji); button.type = 'button';
        button.setAttribute('aria-label', `Insertar ${emoji}`);
        button.addEventListener('click', () => {
          const start = textarea.selectionStart ?? textarea.value.length;
          const end = textarea.selectionEnd ?? start;
          textarea.setRangeText(emoji, start, end, 'end');
          textarea.focus();
          emojiWrap.open = false;
        });
        emojiOptions.append(button);
      });
      emojiWrap.append(emojiToggle, emojiOptions);
      const stickerWrap = document.createElement('div'); stickerWrap.className = 'boards-preview-sticker-wrap';
      const stickerButton = makeElement('button', 'boards-preview-icon-button');
      stickerButton.innerHTML = '<i class="fa-solid fa-sticky-note" aria-hidden="true"></i>';
      stickerButton.type = 'button'; stickerButton.title = 'Agregar sticker'; stickerButton.setAttribute('aria-label', 'Agregar sticker');
      const stickerInput = document.createElement('input'); stickerInput.type = 'file'; stickerInput.accept = 'image/png,image/jpeg,image/webp'; stickerInput.hidden = true;
      stickerInput.setAttribute('aria-label', 'Subir un sticker');
      const defaultStickerButton = makeElement('button', 'boards-preview-sticker-option'); defaultStickerButton.type = 'button';
      // Agujita is shown as a local fallback only when it is not already in
      // the shared catalog. Otherwise the picker would render it twice.
      defaultStickerButton.hidden = true;
      defaultStickerButton.setAttribute('aria-label', 'Agregar sticker predeterminado');
      const defaultStickerImage = document.createElement('img');
      defaultStickerImage.dataset.src = '/_assets/images/mascota-agujita.webp';
      defaultStickerImage.alt = ''; defaultStickerImage.loading = 'lazy'; defaultStickerImage.decoding = 'async';
      defaultStickerButton.append(defaultStickerImage);
      const stickerUploadButton = makeElement('button', 'boards-preview-sticker-upload');
      stickerUploadButton.innerHTML = '<i class="fa-solid fa-arrow-up-from-bracket" aria-hidden="true"></i> Subir sticker';
      stickerUploadButton.type = 'button'; stickerUploadButton.addEventListener('click', () => { stickerInput.value = ''; stickerInput.click(); });
      stickerPicker.append(stickerStatus, defaultStickerButton, stickerUploadButton);
      stickerWrap.append(stickerButton, stickerPicker, stickerInput);
      const attachButton = makeElement('button', 'boards-preview-icon-button');
      attachButton.innerHTML = '<i class="fa-solid fa-paperclip" aria-hidden="true"></i>'; attachButton.type = 'button';
      attachButton.title = 'Adjuntar archivo'; attachButton.setAttribute('aria-label', 'Adjuntar archivo');
      attachButton.addEventListener('click', () => { fileInput.value = ''; fileInput.click(); });
      const submit = makeElement('button', 'boards-preview-submit', 'Comentar'); submit.type = 'submit';
      const renderSelectedStickers = () => {
        stickerList.replaceChildren();
        selectedStickers.forEach((entry, index) => {
          const chip = makeElement('span', 'boards-preview-pending-sticker');
          const image = document.createElement('img'); image.src = entry.localUrl || apiUrl('sticker_file', { id: entry.id });
          image.alt = entry.name; image.loading = 'lazy'; image.decoding = 'async';
          const remove = makeElement('button');
          remove.innerHTML = '<i class="fa-solid fa-xmark" aria-hidden="true"></i>';
          remove.type = 'button'; remove.title = `Quitar ${entry.name}`; remove.setAttribute('aria-label', `Quitar ${entry.name}`);
          remove.addEventListener('click', () => { selectedStickers.splice(index, 1); renderSelectedStickers(); });
          chip.append(image, remove); stickerList.append(chip);
        });
        stickerList.hidden = !selectedStickers.length;
      };
      const uploadSticker = async (selectedFile, name = selectedFile.name) => {
        if (!['image/png', 'image/jpeg', 'image/webp'].includes(selectedFile.type)) throw new Error('Selecciona una imagen PNG, JPEG o WebP.');
        if (selectedFile.size > 2 * 1024 * 1024) throw new Error('La imagen debe pesar máximo 2 MB.');
        stickerStatus.textContent = 'Subiendo sticker…';
        stickerUploadButton.disabled = true;
        try {
          const payload = new FormData(); payload.set('file', selectedFile); payload.set('csrf_token', csrfToken); payload.set('name', name);
          const uploaded = await multipartPost(apiUrl('upload_sticker'), payload);
          const sticker = uploaded.data || {};
          const id = sticker?.id ?? sticker?.sticker_id;
          if (id == null) throw new Error('El servidor no devolvió el identificador del sticker.');
          const savedSticker = { ...sticker, id, name: sticker.name || name };
          if (!stickerCatalog) stickerCatalog = [];
          if (!stickerCatalog.some((entry) => String(entry.id) === String(id))) stickerCatalog.unshift(savedSticker);
          renderStickerOption(savedSticker);
          if (savedSticker.name === 'Sticker predeterminado') defaultStickerButton.hidden = true;
          selectSticker(savedSticker);
          stickerStatus.textContent = 'Sticker agregado al comentario.';
        } finally { stickerUploadButton.disabled = false; }
      };
      const selectSticker = (sticker) => {
        if (sticker?.id == null || selectedStickers.some((entry) => String(entry.id) === String(sticker.id))) return;
        selectedStickers.push({ id: sticker.id, name: sticker.name || 'Sticker' });
        renderSelectedStickers();
      };
      const renderStickerOption = (sticker) => {
        const existingOption = Array.from(stickerPicker.querySelectorAll('[data-sticker-id]'))
          .some((option) => option.dataset.stickerId === String(sticker?.id));
        if (sticker?.id == null || existingOption) return;
        const option = makeElement('button', 'boards-preview-sticker-option'); option.type = 'button';
        option.dataset.stickerId = String(sticker.id);
        option.setAttribute('role', 'option'); option.setAttribute('aria-label', `Agregar ${sticker.name || 'sticker'}`);
        const image = document.createElement('img'); image.src = apiUrl('sticker_file', { id: sticker.id });
        image.alt = sticker.name || 'Sticker'; image.loading = 'lazy'; image.decoding = 'async';
        option.append(image);
        option.addEventListener('click', () => selectSticker(sticker));
        stickerPicker.insertBefore(option, stickerUploadButton);
      };
      const loadStickerCatalog = () => {
        if (stickerCatalog) return Promise.resolve(stickerCatalog);
        if (stickerCatalogPromise) return stickerCatalogPromise;
        stickerStatus.textContent = 'Cargando stickers…';
        stickerCatalogPromise = request(apiUrl('stickers')).then((result) => {
          stickerCatalog = Array.isArray(result.data) ? result.data : [];
          stickerCatalog.forEach(renderStickerOption);
          defaultStickerButton.hidden = stickerCatalog.some((sticker) => sticker.name === 'Sticker predeterminado');
          stickerStatus.textContent = stickerCatalog.length ? '' : 'Aún no hay stickers compartidos.';
          return stickerCatalog;
        }).catch((error) => {
          stickerStatus.textContent = errorMessage(error, 'No se pudieron cargar los stickers.');
          return null;
        }).finally(() => { stickerCatalogPromise = null; });
        return stickerCatalogPromise;
      };
      stickerButton.addEventListener('click', () => {
        stickerPicker.hidden = !stickerPicker.hidden;
        stickerButton.setAttribute('aria-expanded', String(!stickerPicker.hidden));
        if (!stickerPicker.hidden) {
          if (!defaultStickerImage.hasAttribute('src')) defaultStickerImage.src = defaultStickerImage.dataset.src;
          loadStickerCatalog();
        }
      });
      defaultStickerButton.addEventListener('click', async () => {
        if (defaultStickerButton.disabled) return;
        defaultStickerButton.disabled = true;
        try {
          const catalog = await loadStickerCatalog();
          if (!catalog) return;
          const existing = catalog?.find((sticker) => sticker.name === 'Sticker predeterminado');
          if (existing) {
            selectSticker(existing);
            stickerStatus.textContent = 'Sticker agregado al comentario.';
            return;
          }
          const response = await fetch('/_assets/images/mascota-agujita.png');
          if (!response.ok) throw new Error('No se pudo leer el sticker predeterminado.');
          await uploadSticker(new File([await response.blob()], 'sticker-predeterminado.png', { type: 'image/png' }), 'Sticker predeterminado');
        } catch (error) { stickerStatus.textContent = errorMessage(error, 'No se pudo agregar el sticker.'); }
        finally { defaultStickerButton.disabled = false; }
      });
      stickerInput.addEventListener('change', async () => {
        const selectedFile = stickerInput.files?.[0]; if (!selectedFile) return;
        try { await uploadSticker(selectedFile, selectedFile.name); } catch (error) { stickerStatus.textContent = errorMessage(error, 'No se pudo subir el sticker.'); }
      });
      actions.append(emojiWrap, stickerWrap, attachButton, submit);
      form.append(textarea, mentionList, fileInput, fileList, stickerList, actions);
      let mentionSearchTimer = 0;
      let mentionRequestId = 0;
      let mentionStart = -1;
      let pendingCommentId = null;
      const selectedMentions = new Map();
      const renderSelectedFiles = () => {
        fileList.replaceChildren();
        selectedFiles.forEach((entry, index) => {
          const row = makeElement('span', 'boards-preview-comment-file', entry.name);
          const remove = makeElement('button', '', 'Quitar'); remove.type = 'button';
          remove.addEventListener('click', () => { selectedFiles.splice(index, 1); renderSelectedFiles(); });
          row.append(remove); fileList.append(row);
        });
      };
      fileInput.addEventListener('change', () => {
        Array.from(fileInput.files || []).forEach((selectedFile) => {
          const validationMessage = fileUploadValidationMessage(selectedFile);
          if (validationMessage) { setNotice(validationMessage, 'error'); return; }
          if (!selectedFiles.some((entry) => entry.file === selectedFile)) selectedFiles.push({ file: selectedFile, name: selectedFile.name });
        });
        renderSelectedFiles();
      });
      const findMentionTrigger = () => {
        const caret = textarea.selectionStart ?? textarea.value.length;
        const beforeCaret = textarea.value.slice(0, caret);
        const match = beforeCaret.match(/(^|\s)@([^\s@]*)$/u);
        if (!match) return null;
        return { start: caret - match[0].length + match[1].length, query: match[2] };
      };
      const searchMentions = async () => {
        const trigger = findMentionTrigger();
        if (!trigger || !state.board?.id) {
          mentionRequestId += 1;
          mentionList.hidden = true; mentionList.replaceChildren(); return;
        }
        mentionStart = trigger.start;
        const requestId = ++mentionRequestId;
        const params = new URLSearchParams({ board_id: String(state.board.id), q: trigger.query });
        try {
          const result = await request(`${apiUrl('users')}?${params.toString()}`);
          if (requestId !== mentionRequestId || !textarea.isConnected) return;
          const users = Array.isArray(result.data) ? result.data : [];
          mentionList.replaceChildren();
          users.slice(0, 8).forEach((user) => {
            const userId = user.id ?? user.user_id;
            const name = user.display_name || user.Usuario || user.name || user.username || user.email || 'Usuario';
            const username = String(user.username || user.Usuario || '').trim();
            if (userId == null) return;
            const option = makeElement('button', 'boards-preview-mention-option', username ? `${name} (@${username})` : name); option.type = 'button';
            option.setAttribute('role', 'option');
            option.addEventListener('click', () => {
              const caret = textarea.selectionStart ?? textarea.value.length;
              const triggerStart = mentionStart;
              if (triggerStart < 0) return;
              const token = `@${username || userId}`;
              textarea.setRangeText(`${token} `, triggerStart, caret, 'end');
              selectedMentions.set(String(userId), token);
              mentionList.hidden = true; mentionList.replaceChildren(); textarea.focus();
            });
            mentionList.append(option);
          });
          mentionList.hidden = mentionList.childElementCount === 0;
        } catch (_) {
          if (requestId === mentionRequestId) { mentionList.hidden = true; mentionList.replaceChildren(); }
        }
      };
      textarea.addEventListener('input', () => {
        window.clearTimeout(mentionSearchTimer);
        mentionSearchTimer = window.setTimeout(searchMentions, 180);
      });
      textarea.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !mentionList.hidden) { mentionList.hidden = true; mentionList.replaceChildren(); }
        if (mentionList.hidden) return;
        const options = Array.from(mentionList.querySelectorAll('[role="option"]'));
        if (!options.length) return;
        const activeIndex = options.findIndex((option) => option.getAttribute('aria-selected') === 'true');
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
          event.preventDefault();
          const next = event.key === 'ArrowDown'
            ? (activeIndex + 1) % options.length
            : (activeIndex <= 0 ? options.length - 1 : activeIndex - 1);
          options.forEach((option, index) => option.setAttribute('aria-selected', index === next ? 'true' : 'false'));
        } else if (event.key === 'Enter' && activeIndex >= 0) {
          event.preventDefault();
          options[activeIndex].click();
        }
      });
      form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const body = textarea.value.trim(); if (!body && !selectedStickers.length && pendingCommentId == null) return;
        submit.disabled = true;
        try {
          if (pendingCommentId == null) {
            const mentions = Array.from(selectedMentions.entries())
              .filter(([, token]) => body.toLocaleLowerCase().includes(token.toLocaleLowerCase()))
              .map(([userId]) => userId);
            const commentResult = await post(apiUrl('add_file_comment'), {
              file_id: file.file_id, body, mentions,
              stickers: selectedStickers.map((sticker) => String(sticker.id))
            });
            pendingCommentId = commentResult.data?.id ?? commentResult.data?.file_comment_id;
          }
          const commentId = pendingCommentId;
          if (selectedFiles.length) {
            if (!commentId) throw new Error('El servidor no devolvió el identificador del comentario para adjuntar archivos.');
            const item = activePreviewItem;
            if (!item || !state.board?.id) throw new Error('No se encontró el elemento del tablero para subir los archivos.');
            for (const entry of selectedFiles) {
              let uploadedFileId = entry.uploadedFileId;
              if (!uploadedFileId) {
                const payload = new FormData();
                payload.set('csrf_token', csrfToken);
                payload.set('board_id', String(state.board.id));
                payload.set('item_id', String(item.id));
                payload.set('file', entry.file);
                const uploaded = await multipartPost(apiUrl('upload_file'), payload);
                uploadedFileId = uploaded.data?.id ?? uploaded.data?.file_id;
                entry.uploadedFileId = uploadedFileId;
              }
              if (!uploadedFileId) throw new Error('El servidor no devolvió el identificador del archivo adjunto.');
              await post(apiUrl('attach_comment_file'), { file_comment_id: commentId, file_id: uploadedFileId });
            }
          }
          if (panelRequest !== filePreviewPanelRequest || String(activePreviewFile?.file_id) !== String(file.file_id)) return;
          selectedFiles.splice(0, selectedFiles.length);
          selectedStickers.splice(0, selectedStickers.length);
          renderSelectedStickers();
          selectedMentions.clear();
          pendingCommentId = null;
          await renderFilePreviewPanel('comments');
        } catch (error) { setNotice(errorMessage(error, 'No se pudo publicar el comentario.'), 'error'); submit.disabled = false; }
      });
      panel.append(form);
    } else if (panelName === 'versions') {
      const status = makeElement('p', 'boards-preview-panel-status', 'Cargando versiones…'); panel.append(status);
      const addVersion = makeElement('button', 'boards-preview-version-add', 'Agregar versión');
      addVersion.type = 'button';
      addVersion.disabled = !canEditBoard();
      const versionInput = document.createElement('input');
      versionInput.type = 'file';
      versionInput.hidden = true;
      versionInput.tabIndex = -1;
      versionInput.setAttribute('aria-label', 'Seleccionar archivo para agregar una versión');
      addVersion.addEventListener('click', () => { versionInput.value = ''; versionInput.click(); });
      versionInput.addEventListener('change', async () => {
        const selectedFile = versionInput.files?.[0];
        const item = activePreviewItem;
        const column = state.columns.find((candidate) => String(candidate.id) === String(file.column_id) && columnType(candidate) === 'file');
        if (!selectedFile || !item || !column) {
          if (selectedFile) setNotice('No se encontró la columna de archivo para agregar esta versión.', 'error');
          return;
        }
        addVersion.disabled = true;
        addVersion.textContent = 'Subiendo…';
        try {
          const reference = await uploadFileToItem(item, column, selectedFile, String(file.file_id));
          openFilePreview(reference, item);
          setNotice('Nueva versión agregada.', 'success');
          await renderFilePreviewPanel('versions');
        } catch (error) {
          setNotice(errorMessage(error, 'No se pudo agregar la versión.'), 'error');
          addVersion.disabled = false;
          addVersion.textContent = 'Agregar versión';
        }
      });
      panel.append(addVersion, versionInput);
      try {
        const result = await request(apiUrl('file_versions', { id: file.file_id }));
        if (panelRequest !== filePreviewPanelRequest || String(activePreviewFile?.file_id) !== String(file.file_id)) return;
        const versions = Array.isArray(result.data) ? result.data : [];
        state.fileVersions[String(file.file_id)] = versions;
        status.textContent = versions.length ? '' : 'No hay versiones registradas.';
        versions.forEach((version) => {
          const button = makeElement('button', 'boards-preview-version', `v${version.version_number || '?'} · ${version.original_name || file.name || 'Archivo'}`);
          button.type = 'button';
          button.setAttribute('aria-current', String(version.id) === String(file.version_id || '') || Boolean(Number(version.is_current)) ? 'true' : 'false');
          button.append(makeElement('small', '', `${formatBytes(version.byte_size)} · ${version.scan_status || 'sin estado'}`));
          button.addEventListener('click', () => {
            const status = String(version.scan_status || '').toLowerCase();
            if (!['clean', 'unscanned'].includes(status)) return;
            openFilePreview({ ...file, version_id: version.id, name: version.original_name || file.name, content_type: version.content_type || file.content_type }, activePreviewItem);
            renderFilePreviewPanel('versions');
          });
          button.disabled = !['clean', 'unscanned'].includes(String(version.scan_status || '').toLowerCase());
          panel.append(button);
        });
      } catch (error) { status.textContent = errorMessage(error, 'No se pudieron cargar las versiones.'); status.classList.add('is-error'); }
    } else if (panelName === 'gallery') {
      const images = (activePreviewItem ? filesForItem(activePreviewItem) : []).filter((candidate) => fileTypeInfo(candidate).previewKind === 'image' && ['clean', 'unscanned'].includes(String(candidate.scan_status || 'unscanned').toLowerCase()));
      if (!images.length) panel.append(makeElement('p', 'boards-preview-panel-status', 'No hay otras imágenes en este elemento.'));
      images.forEach((imageFile) => {
        const button = makeElement('button', 'boards-preview-gallery-item'); button.type = 'button';
        const thumbnail = document.createElement('img'); thumbnail.src = thumbnailFileEndpoint(imageFile); thumbnail.alt = '';
        button.append(thumbnail, makeElement('span', '', imageFile.name || imageFile.original_name || 'Imagen'));
        button.setAttribute('aria-current', String(imageFile.file_id) === String(file.file_id) ? 'true' : 'false');
        button.addEventListener('click', () => openFilePreview(imageFile, activePreviewItem));
        panel.append(button);
      });
    } else if (panelName === 'information') {
      if (!Array.isArray(state.fileVersions[String(file.file_id)])) {
        try {
          const result = await request(apiUrl('file_versions', { id: file.file_id }));
          if (panelRequest !== filePreviewPanelRequest || String(activePreviewFile?.file_id) !== String(file.file_id)) return;
          state.fileVersions[String(file.file_id)] = Array.isArray(result.data) ? result.data : [];
        } catch (error) { /* The file reference still supplies basic metadata. */ }
      }
      if (panelRequest !== filePreviewPanelRequest || String(activePreviewFile?.file_id) !== String(file.file_id)) return;
      const version = (state.fileVersions[String(file.file_id)] || []).find((entry) => String(entry.id) === String(file.version_id))
        || (state.fileVersions[String(file.file_id)] || []).find((entry) => Boolean(Number(entry.is_current)));
      const info = { ...file, ...(version || {}) };
      panel.append(previewMeta('Nombre', info.original_name || info.name), previewMeta('Tipo', info.content_type || 'Desconocido'), previewMeta('Tamaño', formatBytes(info.byte_size)), previewMeta('Versión', info.version_number ? `v${info.version_number}` : 'Actual'), previewMeta('Subido por', info.created_by_display_name || info.uploader_name || info.uploaded_by_name || info.user_name || 'Usuario desconocido'), previewMeta('Fecha', info.created_at ? displayDateTime(info.created_at) : ''));
      if (fileTypeInfo(file).previewKind === 'image') {
        const image = els.filePreviewContent.querySelector('img');
        const dimensions = makeElement('p', 'boards-preview-panel-status', image?.naturalWidth ? `${image.naturalWidth} × ${image.naturalHeight} px` : 'Dimensiones disponibles al cargar la imagen.');
        if (image) image.addEventListener('load', () => { dimensions.textContent = `${image.naturalWidth} × ${image.naturalHeight} px`; }, { once: true });
        panel.append(dimensions);
      }
    }
  }

  function setupFilePreviewRail() {
    document.querySelectorAll('[data-preview-panel]').forEach((button) => button.addEventListener('click', async () => {
      const name = button.dataset.previewPanel;
      const wasOpen = button.getAttribute('aria-expanded') === 'true';
      document.querySelectorAll('[data-preview-panel]').forEach((candidate) => candidate.setAttribute('aria-expanded', 'false'));
      if (wasOpen) { filePreviewPanelRequest += 1; els.filePreviewPanel.hidden = true; return; }
      button.setAttribute('aria-expanded', 'true');
      await renderFilePreviewPanel(name);
    }));
    document.querySelector('[data-preview-download]')?.addEventListener('click', () => {
      if (activePreviewFile) startFileDownload(activePreviewFile);
    });
  }

  async function openFilePreview(file, item = null) {
    if (!file?.file_id || !els.filePreviewDialog) return;
    if (imageStageObserver) {
      imageStageObserver.disconnect();
      imageStageObserver = null;
    }
    activePreviewFile = { ...file };
    activePreviewItem = item || null;
    filePreviewPanelRequest += 1;
    clearFilePreviewObjectUrl();
    const previewRequest = filePreviewRequest;
    const type = fileTypeInfo(file);
    const name = file.name || file.original_name || 'Archivo';
    els.filePreviewTitle.textContent = name;
    els.filePreviewType.textContent = type.extension ? type.extension.toUpperCase() : (type.mime || 'Archivo');
    els.filePreviewIcon.replaceChildren(makeElement('i', `fa-solid ${type.icon}`));
    els.filePreviewDialog.querySelectorAll('[data-preview-action]').forEach((button) => {
      button.hidden = !canEditBoard();
      button.disabled = false;
    });
    els.filePreviewContent.replaceChildren();
    if (els.filePreviewPanel) els.filePreviewPanel.hidden = true;
    document.querySelectorAll('[data-preview-panel]').forEach((button) => button.setAttribute('aria-expanded', 'false'));
    if (type.previewKind === 'image') {
      const stage = makeElement('div', 'boards-preview-image-stage');
      const image = makeElement('img', 'boards-preview-image');
      image.alt = name;
      // Prevent the browser's native image drag (which shows a copy ghost)
      // so pointer gestures can pan the zoomed preview instead.
      image.draggable = false;
      image.addEventListener('dragstart', (event) => event.preventDefault());
      image.tabIndex = 0;
      image.style.setProperty('--preview-zoom', '1');
      image.style.setProperty('--preview-rotation', '0deg');
      image.style.setProperty('--preview-pan-x', '0px');
      image.style.setProperty('--preview-pan-y', '0px');
      const toolbar = makeElement('div', 'boards-preview-image-toolbar');
      toolbar.setAttribute('role', 'toolbar');
      toolbar.setAttribute('aria-label', 'Acciones de imagen');
      const addImageAction = (icon, label, action) => {
        const button = makeElement('button', '', '');
        button.type = 'button';
        button.setAttribute('aria-label', label);
        button.title = label;
        const glyph = makeElement('i', `fa-solid ${icon}`);
        glyph.setAttribute('aria-hidden', 'true');
        button.append(glyph);
        button.addEventListener('click', action);
        toolbar.append(button);
        return button;
      };
      let zoom = 1;
      let rotation = 0;
      let panX = 0;
      let panY = 0;
      let dragOrigin = null;
      const updatePan = () => {
        const sideways = rotation % 180 !== 0;
        const renderedWidth = sideways ? image.offsetHeight : image.offsetWidth;
        const renderedHeight = sideways ? image.offsetWidth : image.offsetHeight;
        const limitX = Math.max(0, (renderedWidth * zoom - stage.clientWidth) / 2);
        const limitY = Math.max(0, (renderedHeight * zoom - stage.clientHeight) / 2);
        panX = Math.max(-limitX, Math.min(limitX, panX));
        panY = Math.max(-limitY, Math.min(limitY, panY));
        image.style.setProperty('--preview-pan-x', `${panX}px`);
        image.style.setProperty('--preview-pan-y', `${panY}px`);
      };
      const updateImageTransform = () => {
        image.style.setProperty('--preview-zoom', String(zoom));
        image.style.setProperty('--preview-rotation', `${rotation}deg`);
        image.classList.toggle('is-zoomed', zoom > 1);
        const rotatedSideways = rotation % 180 !== 0;
        if (image.naturalWidth && image.naturalHeight && stage.clientWidth && stage.clientHeight) {
          const fitWidth = rotatedSideways ? stage.clientHeight : stage.clientWidth;
          const fitHeight = rotatedSideways ? stage.clientWidth : stage.clientHeight;
          const fitScale = Math.min(1, fitWidth / image.naturalWidth, fitHeight / image.naturalHeight);
          image.style.width = `${Math.floor(image.naturalWidth * fitScale)}px`;
          image.style.height = `${Math.floor(image.naturalHeight * fitScale)}px`;
        }
        updatePan();
      };
      image.addEventListener('load', updateImageTransform);
      fetchImagePreviewBlob(file).then((blob) => {
        if (previewRequest !== filePreviewRequest) return;
        filePreviewObjectUrl = URL.createObjectURL(blob);
        image.src = filePreviewObjectUrl;
      }).catch((error) => {
        if (previewRequest === filePreviewRequest) showFilePreviewError(errorMessage(error, 'No se pudo cargar la imagen.'));
      });
      addImageAction('fa-magnifying-glass-plus', 'Acercar imagen', () => { zoom = Math.min(zoom + 0.25, 3); updateImageTransform(); });
      addImageAction('fa-magnifying-glass-minus', 'Alejar imagen', () => { zoom = Math.max(zoom - 0.25, 0.5); if (zoom <= 1) { panX = 0; panY = 0; } updateImageTransform(); });
      addImageAction('fa-rotate-right', 'Girar 90 grados', () => { rotation = (rotation + 90) % 360; panX = 0; panY = 0; updateImageTransform(); });
      addImageAction('fa-expand', 'Pantalla completa', () => {
        if (stage.requestFullscreen) stage.requestFullscreen().catch(() => {});
      });
      addImageAction('fa-print', 'Imprimir imagen', () => {
        const printWindow = window.open('', '_blank');
        if (!printWindow) return;
        const printImage = printWindow.document.createElement('img');
        printImage.src = fileEndpoint(file, true);
        printImage.alt = name;
        printImage.style.cssText = 'display:block;max-width:100%;max-height:100vh;margin:auto;object-fit:contain;';
        printWindow.document.title = name;
        printWindow.document.body.style.cssText = 'margin:0;display:grid;min-height:100vh;place-items:center;';
        printWindow.document.body.append(printImage);
        printImage.addEventListener('load', () => { printWindow.focus(); printWindow.print(); }, { once: true });
      });
      image.addEventListener('pointerdown', (event) => {
        if (zoom <= 1 || event.button !== 0) return;
        dragOrigin = { x: event.clientX, y: event.clientY, panX, panY };
        image.setPointerCapture(event.pointerId);
        event.preventDefault();
      });
      image.addEventListener('pointermove', (event) => {
        if (!dragOrigin) return;
        panX = dragOrigin.panX + event.clientX - dragOrigin.x;
        panY = dragOrigin.panY + event.clientY - dragOrigin.y;
        updatePan();
      });
      const finishPan = () => { dragOrigin = null; };
      image.addEventListener('pointerup', finishPan);
      image.addEventListener('pointercancel', finishPan);
      stage.append(image, toolbar);
      els.filePreviewContent.append(stage);
      if (window.ResizeObserver) {
        imageStageObserver = new ResizeObserver(() => updateImageTransform());
        imageStageObserver.observe(stage);
      }
      updateImageTransform();
    } else if (type.previewKind === 'video') {
      const stage = makeElement('div', 'boards-preview-video-stage');
      const video = makeElement('video', 'boards-preview-video');
      let blobPlaybackAttempted = false;
      video.controls = true;
      video.playsInline = true;
      video.preload = 'metadata';
      video.setAttribute('aria-label', `Vista previa de ${name}`);
      video.addEventListener('error', async () => {
        if (previewRequest !== filePreviewRequest) return;
        if (blobPlaybackAttempted) {
          showFilePreviewError('No se pudo reproducir este video en el navegador. Descárgalo para abrirlo con otra aplicación.');
          return;
        }
        blobPlaybackAttempted = true;
        const status = makeElement('p', 'boards-preview-unavailable', 'Preparando el video para reproducirlo…');
        status.setAttribute('role', 'status');
        stage.append(status);
        try {
          const blob = await fetchStoredFileBlob(file);
          if (previewRequest !== filePreviewRequest) return;
          status.remove();
          filePreviewObjectUrl = URL.createObjectURL(blob);
          video.src = filePreviewObjectUrl;
          video.load();
        } catch (error) {
          if (previewRequest === filePreviewRequest) {
            showFilePreviewError(errorMessage(error, 'No se pudo cargar el video. Descárgalo para abrirlo con otra aplicación.'));
          }
        }
      });
      video.src = fileEndpoint(file, true);
      stage.append(video);
      els.filePreviewContent.append(stage);
    } else if (['pdf', 'text', 'spreadsheet', 'document'].includes(type.previewKind)) {
      const loading = makeElement('div', 'boards-preview-unavailable', 'Cargando vista previa…');
      els.filePreviewContent.append(loading);
      openDialog(els.filePreviewDialog);
      try {
        const officePreview = ['spreadsheet', 'document'].includes(type.previewKind);
        const response = await fetch(officePreview ? spreadsheetPreviewEndpoint(file) : fileEndpoint(file, true), {
          credentials: 'same-origin',
          headers: { Accept: type.previewKind === 'pdf' ? 'application/pdf, application/json' : (officePreview ? 'application/pdf, text/html, application/json' : 'text/plain, text/csv, application/json') }
        });
        let blob = await response.blob();
        if (!response.ok || /(?:application\/json|\+json)/i.test(response.headers.get('content-type') || '')) {
          let message = `Error del servidor (HTTP ${response.status}).`;
          try {
            const payload = JSON.parse(await blob.text());
            message = payload.error?.message || payload.message || message;
          } catch (error) {
            // Keep the readable HTTP fallback when the response is not JSON.
          }
          throw new Error(message);
        }
        blob = inferStoredFileBlobType(file, blob, response.headers.get('content-type') || '');
        if (previewRequest !== filePreviewRequest) return;
        const responseType = (response.headers.get('content-type') || '').split(';')[0].trim().toLowerCase();
        if (officePreview && !['application/pdf', 'text/html'].includes(responseType)) throw new Error('El servidor no devolvió una vista de impresión compatible.');
        if (officePreview && responseType === 'text/html') {
          filePreviewObjectUrl = URL.createObjectURL(blob);
          const frame = makeElement('iframe', 'boards-preview-frame boards-preview-spreadsheet-frame');
          frame.src = filePreviewObjectUrl;
          frame.title = `Vista previa de ${name}`;
          frame.style.colorScheme = document.documentElement.dataset.theme === 'dark' ? 'dark' : 'light';
          frame.referrerPolicy = 'no-referrer';
          frame.setAttribute('sandbox', '');
          els.filePreviewContent.replaceChildren(frame);
        } else if (type.previewKind === 'pdf' || (officePreview && responseType === 'application/pdf')) {
          filePreviewObjectUrl = URL.createObjectURL(blob);
          const frame = makeElement('iframe', 'boards-preview-frame');
          frame.src = filePreviewObjectUrl;
          frame.title = `Vista previa de ${name}`;
          frame.style.colorScheme = document.documentElement.dataset.theme === 'dark' ? 'dark' : 'light';
          frame.referrerPolicy = 'no-referrer';
          els.filePreviewContent.replaceChildren(frame);
        } else {
          const text = await blob.text();
          if (previewRequest !== filePreviewRequest) return;
          const pre = makeElement('pre', 'boards-preview-text');
          pre.textContent = text;
          els.filePreviewContent.replaceChildren(pre);
        }
      } catch (error) {
        if (previewRequest === filePreviewRequest) showFilePreviewError(errorMessage(error, 'No se pudo conectar con el servidor.'));
      }
      return;
    } else {
      const fallback = makeElement('div', 'boards-preview-unavailable');
      const icon = makeElement('i', `fa-solid ${type.icon} boards-preview-unavailable-icon`);
      icon.setAttribute('aria-hidden', 'true');
      fallback.append(icon, makeElement('h4', '', 'Este formato no se puede previsualizar aquí'));
      fallback.append(makeElement('p', '', 'Descarga el archivo para abrirlo con una aplicación compatible.'));
      const download = makeElement('a', 'boards-button-primary boards-preview-download', 'Descargar archivo');
      download.href = fileEndpoint(file);
      download.setAttribute('download', '');
      download.addEventListener('click', (event) => { event.preventDefault(); startFileDownload(file); });
      fallback.append(download);
      els.filePreviewContent.append(fallback);
    }
    openDialog(els.filePreviewDialog);
  }

  function setDetailStatus(id, message, error = false) {
    const status = document.getElementById(id);
    if (!status) return;
    status.textContent = message;
    status.classList.toggle('is-error', error);
    status.hidden = !message;
  }

  function renderComments() {
    els.itemCommentsList.replaceChildren();
    if (!state.itemComments.length) {
      els.itemCommentsList.append(makeElement('p', 'boards-detail-empty', 'Todavía no hay comentarios.'));
    } else {
      state.itemComments.forEach((comment) => {
        const article = makeElement('article', 'boards-comment-entry');
        const author = comment.created_by_display_name || 'Usuario desconocido';
        const meta = makeElement('div', 'boards-comment-author-line');
        meta.append(commentAvatar(author, comment.created_by_id || comment.user_id));
        meta.append(makeElement('div', 'boards-detail-meta', `${author} · ${displayDateTime(comment.created_at)}`));
        const body = makeElement('div', 'boards-comment-body');
        appendSafeCommentHtml(body, comment.body || '');
        article.append(meta, body);
        if (currentUserId && String(comment.created_by) === currentUserId) {
          const actions = makeElement('div', 'boards-comment-actions');
          const edit = makeElement('button', 'boards-comment-action', 'Editar');
          edit.type = 'button'; edit.addEventListener('click', () => {
            body.contentEditable = 'true'; body.classList.add('is-editing'); body.focus();
            actions.replaceChildren();
            const save = makeElement('button', 'boards-comment-action is-primary', 'Guardar'); save.type = 'button';
            const cancel = makeElement('button', 'boards-comment-action', 'Cancelar'); cancel.type = 'button';
            save.addEventListener('click', async () => {
              save.disabled = true;
              try {
                await post(apiUrl('edit_comment'), { comment_id: comment.id, body: body.innerHTML });
                await refreshItemComments();
                setNotice('Comentario actualizado.', 'success');
              } catch (error) { setNotice(errorMessage(error, 'No se pudo actualizar el comentario.'), 'error'); save.disabled = false; }
            });
            cancel.addEventListener('click', () => renderComments());
            actions.append(save, cancel);
          });
          const remove = makeElement('button', 'boards-comment-action is-danger', 'Eliminar');
          remove.type = 'button'; remove.addEventListener('click', async () => {
            if (!window.confirm('¿Eliminar este comentario?')) return;
            remove.disabled = true;
            try {
              await post(apiUrl('delete_comment'), { comment_id: comment.id });
              await refreshItemComments();
              setNotice('Comentario eliminado.', 'success');
            } catch (error) { setNotice(errorMessage(error, 'No se pudo eliminar el comentario.'), 'error'); remove.disabled = false; }
          });
          actions.append(edit, remove); article.append(actions);
        }
        if (Array.isArray(comment.stickers) && comment.stickers.length) {
          const stickers = makeElement('div', 'boards-comment-stickers');
          comment.stickers.forEach((sticker) => {
            const id = sticker?.id ?? sticker;
            if (id == null) return;
            const image = document.createElement('img');
            image.src = apiUrl('sticker_file', { id: id });
            image.alt = sticker?.name || 'Sticker'; image.loading = 'lazy'; image.decoding = 'async';
            stickers.append(image);
          });
          if (stickers.childElementCount) article.append(stickers);
        }
        if (Array.isArray(comment.attachments) && comment.attachments.length) {
          const attachments = makeElement('div', 'boards-comment-attachments');
          comment.attachments.forEach((attachment) => {
            if (attachment?.file_id == null) return;
            const file = { file_id: attachment.file_id, name: attachment.name || `Archivo ${attachment.file_id}` };
            const link = makeElement('a', '', file.name); link.href = fileEndpoint(file);
            link.addEventListener('click', (event) => { event.preventDefault(); startFileDownload(file); });
            attachments.append(link);
          });
          if (attachments.childElementCount) article.append(attachments);
        }
        els.itemCommentsList.append(article);
      });
    }
    const form = els.itemCommentForm;
    form.hidden = !canEditBoard();
    form.querySelectorAll('button, input').forEach((control) => { control.disabled = !canEditBoard(); });
    const editor = document.getElementById('itemCommentBody');
    if (editor) editor.contentEditable = String(canEditBoard());
    setItemCommentPendingUi(itemCommentPendingByItem.has(String(state.detailItemId)));
    setDetailStatus('itemCommentStatus', `${state.itemComments.length} ${state.itemComments.length === 1 ? 'comentario' : 'comentarios'}`);
  }

  async function refreshItemComments() {
    const params = new URLSearchParams({ board_id: String(state.board.id), item_id: String(state.detailItemId) });
    const result = await request(`${apiUrl('comments')}?${params.toString()}`);
    state.itemComments = Array.isArray(result.data) ? result.data : [];
    renderComments();
  }

  function renderActivity() {
    els.itemActivityList.replaceChildren();
    if (!state.itemActivity.length) {
      els.itemActivityList.append(makeElement('p', 'boards-detail-empty', 'Todavía no hay actividad para este elemento.'));
    } else {
      state.itemActivity.forEach((event) => {
        const entry = makeElement('article', 'boards-activity-entry');
        const payload = event.payload && typeof event.payload === 'object' ? event.payload : {};
        const activity = activityDescription(event, payload);
        entry.append(makeElement('strong', '', activity.title));
        if (activity.details.length) {
          const details = makeElement('dl', 'boards-activity-details');
          activity.details.forEach(([label, value]) => {
            const line = makeElement('div', 'boards-activity-detail');
            line.append(makeElement('dt', '', label), makeElement('dd', '', value));
            details.append(line);
          });
          entry.append(details);
        }
        const actorName = event.actor_display_name || (event.actor_user_id ? 'Usuario desconocido' : 'Sistema');
        entry.append(makeElement('div', 'boards-detail-meta', `${actorName} · ${displayDateTime(event.created_at)}`));
        els.itemActivityList.append(entry);
      });
    }
    setDetailStatus('itemActivityStatus', `${state.itemActivity.length} ${state.itemActivity.length === 1 ? 'evento' : 'eventos'}`);
  }

  function activityDescription(event, payload) {
    const item = state.items.find((candidate) => String(candidate.id) === state.detailItemId);
    const column = state.columns.find((candidate) => String(candidate.id) === String(payload.column_id));
    const target = (id) => state.items.find((candidate) => String(candidate.id) === String(id))?.name || (id ? `Elemento #${id}` : 'Sin elemento');
    const details = [];
    const add = (label, value) => { if (value !== '' && value !== null && value !== undefined) details.push([label, String(value)]); };
    const type = String(event.event_type || '');
    const labels = {
      'comment.created': 'Agregó un comentario', 'item.name_changed': 'Cambió el nombre del elemento', 'item.moved': 'Movió el elemento',
      'file.uploaded': 'Subió una versión de archivo', 'relation.created': 'Agregó una relación', 'relation.deleted': 'Quitó una relación',
      'dependency.created': 'Agregó una dependencia', 'dependency.deleted': 'Quitó una dependencia',
      'subtask.parent_changed': 'Cambió el elemento principal', 'cell.updated': 'Actualizó un campo'
    };
    if (type === 'cell.updated') {
      add('Campo', column?.name || `Columna #${payload.column_id || '?'}`);
      if (item && column) {
        let value = getCellValue(item, column);
        if (columnType(column) === 'file') {
          const attached = filesForItem(item).filter((file) => String(file.column_id || '') === String(column.id));
          value = attached.length ? attached.map((file) => file.name || 'Archivo sin nombre').join(', ') : 'Sin archivos';
        } else if (['status', 'dropdown'].includes(columnType(column)) && value !== null && value !== undefined) {
          const option = parseOptions(column.options).find((entry) => String(entry.value) === String(value));
          if (option) value = option.label || option.value;
        } else if (Array.isArray(value)) value = value.map((entry) => entry?.name || entry?.label || entry).join(', ');
        add('Valor actual', value === null || value === undefined || value === '' ? 'Vacío' : displayColumnValue(column, value));
      }
    } else if (type === 'item.name_changed') add('Nombre', payload.name || item?.name);
    else if (type === 'item.moved') {
      const group = state.groups.find((candidate) => String(candidate.id) === String(payload.group_id));
      add('Grupo', group?.name || (payload.group_id ? `Grupo #${payload.group_id}` : ''));
    } else if (type === 'file.uploaded') {
      add('Archivo', payload.name);
      if (payload.version_number) add('Versión', `v${payload.version_number}`);
      if (payload.byte_size !== undefined) add('Tamaño', formatBytes(payload.byte_size));
    } else if (type === 'comment.created') {
      const comment = state.itemComments.find((candidate) => String(candidate.id) === String(payload.comment_id));
      if (comment?.body) add('Comentario', comment.body);
    } else if (type.startsWith('relation.')) {
      if (payload.relation_type) add('Tipo', payload.relation_type);
      if (payload.target_item_id) add('Elemento relacionado', target(payload.target_item_id));
    } else if (type.startsWith('dependency.')) {
      if (payload.dependency_type) add('Tipo', payload.dependency_type.replaceAll('_', ' '));
      if (payload.successor_item_id) add('Depende de', target(payload.successor_item_id));
    } else if (type === 'subtask.parent_changed') add('Elemento principal', target(payload.parent_item_id));
    else {
      const humanKeys = { column_id: 'Columna', group_id: 'Grupo', sort_order: 'Posición', parent_item_id: 'Elemento principal', dependency_type: 'Tipo', name: 'Nombre' };
      Object.entries(payload).forEach(([key, value]) => {
        if (value !== null && value !== '' && typeof value !== 'object') add(humanKeys[key] || key.replaceAll('_', ' '), value);
      });
    }
    const title = labels[type] || String(type || 'Actualización').replace(/[._]/g, ' ');
    return { title, details };
  }

  function fileCategory(file) {
    const mime = String(file.content_type || '').toLowerCase();
    const extension = String(file.name || '').split('.').pop().toLowerCase();
    if (mime.startsWith('video/') || ['mp4', 'webm'].includes(extension)) return 'Videos';
    if (mime.startsWith('image/') || ['png', 'jpg', 'jpeg', 'gif', 'webp'].includes(extension)) return 'Imágenes';
    if (mime === 'application/pdf' || extension === 'pdf') return 'PDF';
    if (/word|document/.test(mime) || ['doc', 'docx', 'odt'].includes(extension)) return 'Documentos';
    if (/spreadsheet|excel/.test(mime) || ['xls', 'xlsx', 'csv'].includes(extension)) return 'Hojas de cálculo';
    if (/presentation|powerpoint/.test(mime) || ['ppt', 'pptx'].includes(extension)) return 'Presentaciones';
    if (mime.startsWith('text/') || ['txt', 'md', 'json', 'xml'].includes(extension)) return 'Texto y datos';
    return 'Otros archivos';
  }

  function renderItemFiles() {
    const item = state.items.find((candidate) => String(candidate.id) === state.detailItemId);
    els.itemFilesList.replaceChildren();
    els.itemFileTypes.replaceChildren();
    if (!item) return;
    const files = filesForItem(item);
    if (!files.length) {
      els.itemFilesList.append(makeElement('p', 'boards-detail-empty', 'No hay archivos vinculados a este elemento.'));
      setDetailStatus('itemFilesStatus', '0 archivos');
      return;
    }
    const categories = ['PDF', 'Imágenes', 'Videos', 'Documentos', 'Hojas de cálculo', 'Presentaciones', 'Texto y datos', 'Otros archivos'];
    const grouped = new Map(categories.map((category) => [category, files.filter((file) => fileCategory(file) === category)]));
    const visibleCategories = categories.filter((category) => grouped.get(category).length);
    const allFilter = makeElement('button', 'boards-file-type-filter', 'Todos');
    allFilter.type = 'button';
    allFilter.dataset.fileType = 'all';
    allFilter.classList.toggle('is-active', state.itemFileTypeFilter === 'all');
    allFilter.append(makeElement('span', '', String(files.length)));
    els.itemFileTypes.append(allFilter);
    visibleCategories.forEach((category) => {
      const filter = makeElement('button', 'boards-file-type-filter', category);
      filter.type = 'button';
      filter.dataset.fileType = category;
      filter.classList.toggle('is-active', state.itemFileTypeFilter === category);
      filter.append(makeElement('span', '', String(grouped.get(category).length)));
      els.itemFileTypes.append(filter);
    });
    const selectedCategory = visibleCategories.includes(state.itemFileTypeFilter) ? state.itemFileTypeFilter : 'all';
    state.itemFileTypeFilter = selectedCategory;
    els.itemFileTypes.querySelectorAll('[data-file-type]').forEach((filter) => filter.classList.toggle('is-active', filter.dataset.fileType === selectedCategory));
    const categoriesToShow = selectedCategory === 'all' ? visibleCategories : [selectedCategory];
    categoriesToShow.forEach((category) => {
      const section = makeElement('section', 'boards-file-category');
      const heading = makeElement('h5', 'boards-file-category-heading', category);
      heading.append(makeElement('span', '', String(grouped.get(category).length)));
      section.append(heading);
      const list = makeElement('div', 'boards-file-category-list');
      grouped.get(category).forEach((file) => {
      const row = makeElement('article', 'boards-file-entry');
      const heading = makeElement('div', 'boards-file-entry-heading');
      heading.append(makeElement('strong', '', file.name || 'Archivo sin nombre'));
      const versions = state.fileVersions[String(file.file_id)];
      const currentVersion = Array.isArray(versions) ? versions.find((version) => Boolean(Number(version.is_current))) : null;
      const versionLabel = currentVersion?.version_number ? `v${currentVersion.version_number}` : (file.version_number ? `v${file.version_number}` : 'Versión actual');
      heading.append(makeElement('span', 'boards-file-version-label', versionLabel));
      const actions = makeElement('div', 'boards-detail-actions');
      if (canEditBoard()) {
        actions.append(recycleAction('Eliminar archivo', 'file', file.file_id, 'trash', state.board?.id));
      }
      const referenceScanStatus = String(file.scan_status || '').toLowerCase();
      const provisionalStatus = ['pending', 'quarantined', 'failed', 'unscanned', 'clean'].includes(referenceScanStatus) ? referenceScanStatus : 'unknown';
      const scanStatus = String(currentVersion?.scan_status || provisionalStatus || 'unknown').toLowerCase();
      const scanLabels = { clean: 'Disponible', pending: 'Analizando', quarantined: 'Amenaza detectada', failed: 'No se pudo analizar', unknown: 'Estado sin verificar' };
      if (scanStatus !== 'unscanned') {
        heading.append(makeElement('span', `boards-file-scan-status is-${scanStatus}`, scanLabels[scanStatus] || scanStatus));
      }
      if (['clean', 'unscanned'].includes(scanStatus)) {
        const preview = makeElement('button', 'boards-text-button', 'Vista previa');
        preview.type = 'button';
        preview.addEventListener('click', () => openFilePreview({ ...file, version_id: currentVersion?.id || file.version_id }, item));
        actions.append(preview);
        const download = makeElement('a', 'boards-text-button', 'Descargar');
        download.href = fileEndpoint(file);
        download.setAttribute('download', '');
        download.addEventListener('click', (event) => { event.preventDefault(); startFileDownload(file); });
        actions.append(download);
      } else {
        const blocked = makeElement('span', 'boards-file-download-blocked', 'Descarga bloqueada');
        blocked.title = 'La descarga se bloquea cuando el análisis detecta una amenaza o no puede completarse.';
        actions.append(blocked);
      }
      const history = makeElement('button', 'boards-text-button', state.fileHistoryVisible[String(file.file_id)] ? 'Ocultar versiones' : 'Historial');
      history.type = 'button';
      history.dataset.fileHistory = String(file.file_id);
      actions.append(history);
      row.append(heading, makeElement('div', 'boards-detail-meta', `${file.content_type || 'Tipo desconocido'} · ${formatBytes(file.byte_size)}`), actions);
      if (state.fileHistoryVisible[String(file.file_id)]) {
        const versionList = makeElement('div', 'boards-file-history');
        if (state.fileHistoryLoading[String(file.file_id)]) {
          versionList.append(makeElement('p', 'boards-detail-empty', 'Cargando versiones…'));
        } else if (!Array.isArray(versions)) {
          versionList.append(makeElement('p', 'boards-detail-empty', state.fileHistoryErrors[String(file.file_id)] || 'No se pudo cargar el historial. Vuelve a abrirlo para intentar de nuevo.'));
        } else if (!versions.length) {
          versionList.append(makeElement('p', 'boards-detail-empty', 'No hay versiones registradas.'));
        } else {
          versions.forEach((entry) => {
            const line = makeElement('div', 'boards-file-history-row');
            line.append(makeElement('span', '', `v${entry.version_number} · ${entry.original_name || file.name || 'Archivo'} · ${formatBytes(entry.byte_size)} · ${entry.scan_status || 'sin estado'}`));
            let versionDownload;
            if (['clean', 'unscanned'].includes(String(entry.scan_status || '').toLowerCase())) {
              versionDownload = makeElement('button', 'boards-text-button', 'Vista previa');
              versionDownload.type = 'button';
              versionDownload.addEventListener('click', () => openFilePreview({
                ...file,
                version_id: entry.id,
                name: entry.original_name || file.name,
                content_type: entry.content_type || file.content_type
              }, item));
              line.append(versionDownload);
              versionDownload = makeElement('a', 'boards-text-button', 'Descargar');
              const query = new URLSearchParams({ version_id: String(entry.id) });
              versionDownload.href = `${apiUrl('download_file', { id: file.file_id })}?${query.toString()}`;
              versionDownload.setAttribute('download', '');
              versionDownload.addEventListener('click', (event) => {
                event.preventDefault();
                startFileDownload({ ...file, version_id: entry.id, name: entry.original_name || file.name });
              });
            } else {
              versionDownload = makeElement('span', 'boards-file-download-blocked', 'Descarga bloqueada');
            }
            line.append(versionDownload);
            versionList.append(line);
          });
        }
        row.append(versionList);
      }
      list.append(row);
      });
      section.append(list);
      els.itemFilesList.append(section);
    });
    setDetailStatus('itemFilesStatus', `${files.length} ${files.length === 1 ? 'archivo' : 'archivos'}`);
  }

  function formatBytes(bytes) {
    const size = Number(bytes);
    if (!Number.isFinite(size) || size < 0) return 'Tamaño desconocido';
    if (size < 1024) return `${size} B`;
    if (size < 1024 * 1024) return `${(size / 1024).toFixed(1)} KB`;
    return `${(size / (1024 * 1024)).toFixed(1)} MB`;
  }

  function renderRelationTargetBoards() {
    const previous = els.relationTargetBoard.value || String(state.board.id);
    els.relationTargetBoard.replaceChildren();
    state.boards.forEach((board) => {
      const option = makeElement('option', '', board.name || 'Tablero');
      option.value = String(board.id);
      els.relationTargetBoard.append(option);
    });
    if (!state.boards.some((board) => String(board.id) === String(state.board.id))) {
      const option = makeElement('option', '', state.board.name || 'Tablero actual');
      option.value = String(state.board.id);
      els.relationTargetBoard.append(option);
    }
    els.relationTargetBoard.value = state.boards.some((board) => String(board.id) === previous) || String(state.board.id) === previous ? previous : String(state.board.id);
    els.relationTargetBoard.disabled = !canEditBoard();
  }

  async function loadRelationTargetItems(boardId) {
    els.relationTargetItem.replaceChildren();
    els.relationTargetItem.disabled = true;
    let items = [];
    try {
      if (String(boardId) === String(state.board.id)) items = state.items;
      else {
        const result = await request(apiUrl('board', { id: boardId }));
        items = Array.isArray(result.data?.items) ? result.data.items : [];
      }
      state.targetBoardItems = items;
      const sourceId = state.detailItemId;
      const placeholder = makeElement('option', '', items.length ? 'Selecciona un elemento' : 'No hay elementos disponibles');
      placeholder.value = '';
      els.relationTargetItem.append(placeholder);
      items.forEach((item) => {
        if (String(boardId) === String(state.board.id) && String(item.id) === sourceId) return;
        const option = makeElement('option', '', item.name || `Elemento #${item.id}`);
        option.value = String(item.id);
        els.relationTargetItem.append(option);
      });
      els.relationTargetItem.disabled = !canEditBoard() || els.relationTargetItem.options.length < 2;
    } catch (error) {
      const message = errorMessage(error, 'No se pudieron cargar los elementos del tablero relacionado.');
      els.relationTargetItem.append(makeElement('option', '', message));
      setNotice(message, 'error');
    }
  }

  function renderItemRelations() {
    const item = state.items.find((candidate) => String(candidate.id) === state.detailItemId);
    els.itemRelationsList.replaceChildren();
    els.itemDependenciesList.replaceChildren();
    if (!item) return;
    if (!state.itemRelations.length) els.itemRelationsList.append(makeElement('p', 'boards-detail-empty', 'No hay relaciones todavía.'));
    state.itemRelations.forEach((relation) => {
      const row = makeElement('article', 'boards-relation-entry');
      const targetBoard = state.boards.find((board) => String(board.id) === String(relation.target_board_id));
      const targetItem = String(relation.target_board_id) === String(state.board.id)
        ? state.items.find((candidate) => String(candidate.id) === String(relation.target_item_id))
        : null;
      row.append(makeElement('span', '', `${relation.relation_type || 'Relacionado'} · ${targetBoard?.name || `Tablero #${relation.target_board_id}`} · ${targetItem?.name || `Elemento #${relation.target_item_id}`}`));
      if (canEditBoard()) {
        const remove = makeElement('button', 'boards-text-button is-danger', 'Quitar');
        remove.type = 'button';
        remove.dataset.removeRelation = String(relation.id);
        row.append(remove);
      }
      els.itemRelationsList.append(row);
    });
    if (!state.itemDependencies.length) els.itemDependenciesList.append(makeElement('p', 'boards-detail-empty', 'No hay dependencias todavía.'));
    state.itemDependencies.forEach((dependency) => {
      const predecessor = state.items.find((candidate) => String(candidate.id) === String(dependency.predecessor_item_id));
      const successor = state.items.find((candidate) => String(candidate.id) === String(dependency.successor_item_id));
      const row = makeElement('article', 'boards-relation-entry');
      row.append(makeElement('span', '', `${predecessor?.name || `#${dependency.predecessor_item_id}`} → ${successor?.name || `#${dependency.successor_item_id}`} · ${dependency.dependency_type || 'fin a inicio'}`));
      if (canEditBoard()) {
        const remove = makeElement('button', 'boards-text-button is-danger', 'Quitar');
        remove.type = 'button';
        remove.dataset.removeDependency = String(dependency.id);
        row.append(remove);
      }
      els.itemDependenciesList.append(row);
    });
    const editable = canEditBoard();
    els.itemRelationForm.hidden = !editable;
    els.itemRelationForm.querySelectorAll('select, button').forEach((control) => { control.disabled = !editable; });
    els.itemDependencyForm.hidden = !editable;
    els.itemDependencyForm.querySelectorAll('select, input, button').forEach((control) => { control.disabled = !editable; });
    renderRelationTargetBoards();
    const previousTarget = els.dependencyTargetItem.value;
    els.dependencyTargetItem.replaceChildren(makeElement('option', '', state.items.length > 1 ? 'Selecciona un elemento' : 'No hay otros elementos'));
    els.dependencyTargetItem.firstElementChild.value = '';
    state.items.forEach((candidate) => {
      if (String(candidate.id) === state.detailItemId) return;
      const option = makeElement('option', '', candidate.name || `Elemento #${candidate.id}`);
      option.value = String(candidate.id);
      els.dependencyTargetItem.append(option);
    });
    if (state.items.some((candidate) => String(candidate.id) === previousTarget)) els.dependencyTargetItem.value = previousTarget;
    els.dependencyTargetItem.disabled = !editable || els.dependencyTargetItem.options.length < 2;
    const parentId = item.parent_item_id == null ? '' : String(item.parent_item_id);
    els.itemParentSelect.replaceChildren(makeElement('option', '', 'Sin elemento principal'));
    els.itemParentSelect.firstElementChild.value = '';
    const mismatchedParent = state.items.find((candidate) => String(candidate.id) === parentId && String(candidate.group_id) !== String(item.group_id));
    state.items.forEach((candidate) => {
      if (String(candidate.id) === state.detailItemId) return;
      if (String(candidate.group_id) !== String(item.group_id) && String(candidate.id) !== parentId) return;
      const option = makeElement('option', '', candidate.name || `Elemento #${candidate.id}`);
      option.value = String(candidate.id);
      if (String(candidate.group_id) !== String(item.group_id)) option.textContent += ' · otro grupo (relación existente)';
      els.itemParentSelect.append(option);
    });
    els.itemParentSelect.value = parentId;
    els.itemParentSelect.disabled = !editable;
    document.getElementById('saveItemParent').hidden = !editable;
    const parentWarning = document.getElementById('itemParentWarning');
    if (parentWarning) {
      parentWarning.hidden = !mismatchedParent;
      parentWarning.textContent = mismatchedParent ? 'El elemento principal actual pertenece a otro grupo. Selecciona “Sin elemento principal” para quitar esta relación.' : '';
    }
    const children = state.items.filter((candidate) => String(candidate.parent_item_id ?? '') === state.detailItemId);
    if (!children.length) els.itemSubtasksList.append(makeElement('p', 'boards-detail-empty', 'No hay subelementos todavía.'));
    else children.forEach((child) => els.itemSubtasksList.append(makeElement('div', 'boards-relation-entry', child.name || `Elemento #${child.id}`)));
    setDetailStatus('itemRelationsStatus', `${state.itemRelations.length} relaciones · ${state.itemDependencies.length} dependencias`);
  }

  function renderItemDetails() {
    renderComments();
    renderItemFiles();
    renderItemRelations();
    renderActivity();
  }

  async function openItemDetails(itemId) {
    const item = state.items.find((candidate) => String(candidate.id) === String(itemId));
    if (!item || !state.board) return;
    const requestId = ++state.activeDetailRequest;
    const pendingComment = itemCommentPendingByItem.get(String(item.id));
    itemCommentSelectedFiles.splice(0, itemCommentSelectedFiles.length, ...(pendingComment?.files || []));
    itemCommentSelectedStickers.splice(0, itemCommentSelectedStickers.length, ...(pendingComment?.stickers || []));
    renderItemCommentPendingAttachments(); renderItemCommentPendingStickers();
    const commentEditor = document.getElementById('itemCommentBody');
    if (commentEditor) {
      commentEditor.replaceChildren();
      if (pendingComment?.body) appendSafeCommentHtml(commentEditor, pendingComment.body);
    }
    setItemCommentPendingUi(Boolean(pendingComment));
    state.detailItemId = String(item.id);
    state.itemComments = [];
    state.itemActivity = [];
    state.itemRelations = [];
    state.itemDependencies = [];
    document.getElementById('itemDetailsTitle').textContent = item.name || 'Elemento sin nombre';
    document.getElementById('itemDetailsSubtitle').textContent = 'Comentarios, archivos, relaciones y actividad.';
    els.itemCommentsList.replaceChildren();
    els.itemFilesList.replaceChildren();
    els.itemRelationsList.replaceChildren();
    els.itemDependenciesList.replaceChildren();
    els.itemActivityList.replaceChildren();
    setDetailStatus('itemCommentStatus', 'Cargando comentarios…');
    setDetailStatus('itemFilesStatus', 'Leyendo referencias de archivo…');
    setDetailStatus('itemRelationsStatus', 'Cargando relaciones y dependencias…');
    setDetailStatus('itemActivityStatus', 'Cargando actividad…');
    renderRelationTargetBoards();
    els.relationTargetBoard.value = String(state.board.id);
    loadRelationTargetItems(String(state.board.id));
    openDialog(els.itemDetailsDialog);
    const params = new URLSearchParams({ board_id: String(state.board.id), item_id: String(item.id) });
    const [comments, activity, relations, dependencies] = await Promise.allSettled([
      request(`${apiUrl('comments')}?${params.toString()}`),
      request(`${apiUrl('activity')}?${params.toString()}`),
      request(`${apiUrl('relations')}?${params.toString()}`),
      request(`${apiUrl('dependencies')}?${params.toString()}`)
    ]);
    if (requestId !== state.activeDetailRequest) return;
    if (comments.status === 'fulfilled') {
      state.itemComments = Array.isArray(comments.value.data) ? comments.value.data : [];
      renderComments();
    } else setDetailStatus('itemCommentStatus', errorMessage(comments.reason, 'No se pudieron cargar los comentarios.'), true);
    if (activity.status === 'fulfilled') {
      state.itemActivity = Array.isArray(activity.value.data) ? activity.value.data : [];
      renderActivity();
    } else setDetailStatus('itemActivityStatus', errorMessage(activity.reason, 'No se pudo cargar la actividad.'), true);
    if (relations.status === 'fulfilled') state.itemRelations = Array.isArray(relations.value.data) ? relations.value.data : [];
    if (dependencies.status === 'fulfilled') state.itemDependencies = Array.isArray(dependencies.value.data) ? dependencies.value.data : [];
    renderItemRelations();
    if (relations.status === 'rejected') setDetailStatus('itemRelationsStatus', errorMessage(relations.reason, 'No se pudieron cargar las relaciones.'), true);
    else if (dependencies.status === 'rejected') setDetailStatus('itemRelationsStatus', errorMessage(dependencies.reason, 'No se pudieron cargar las dependencias.'), true);
    renderItemFiles();
    await loadAllFileHistory(item);
  }

  async function refreshItemDetails() {
    if (state.detailItemId) await openItemDetails(state.detailItemId);
  }

  async function loadFileHistory(fileId) {
    const key = String(fileId);
    state.fileHistoryLoading[key] = true;
    delete state.fileHistoryErrors[key];
    renderItemFiles();
    try {
      const result = await request(apiUrl('file_versions', { id: fileId }));
      state.fileVersions[key] = Array.isArray(result.data) ? result.data : [];
    } catch (error) {
      state.fileHistoryErrors[key] = errorMessage(error, 'No se pudo cargar el historial del archivo.');
      setNotice(errorMessage(error, 'No se pudo cargar el historial del archivo.'), 'error');
    } finally {
      state.fileHistoryLoading[key] = false;
      renderItemFiles();
    }
  }

  async function loadAllFileHistory(item) {
    const files = filesForItem(item);
    files.forEach((file) => { state.fileHistoryLoading[String(file.file_id)] = true; });
    renderItemFiles();
    await Promise.allSettled(files.map(async (file) => {
      const key = String(file.file_id);
      delete state.fileHistoryErrors[key];
      try {
        const result = await request(apiUrl('file_versions', { id: file.file_id }));
        state.fileVersions[key] = Array.isArray(result.data) ? result.data : [];
      } catch (error) {
        state.fileHistoryErrors[key] = errorMessage(error, 'No se pudo verificar el archivo.');
      } finally {
        state.fileHistoryLoading[key] = false;
      }
    }));
    if (String(item.id) === state.detailItemId) renderItemFiles();
  }

  async function multipartPost(path, body) {
    const response = await fetch(path, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
      body
    });
    let result;
    try { result = await response.json(); }
    catch (error) { throw new Error(response.ok ? 'El servidor devolvió una respuesta inesperada.' : `Error del servidor (HTTP ${response.status}).`); }
    if (!response.ok || result.success === false) {
      const requestError = new Error(result.error?.message || result.message || `Error del servidor (HTTP ${response.status}).`);
      requestError.status = response.status;
      requestError.code = result.error?.code || result.code || '';
      throw requestError;
    }
    return result;
  }

  async function submitItemComment(event) {
    event.preventDefault();
    if (!canEditBoard()) return;
    const item = state.items.find((candidate) => String(candidate.id) === state.detailItemId);
    const editor = document.getElementById('itemCommentBody');
    const activePending = itemCommentPendingByItem.get(String(item?.id));
    const body = activePending?.body ?? editor.innerHTML.trim();
    const text = editor.innerText.trim();
    const stickers = activePending?.stickers || itemCommentSelectedStickers;
    const files = activePending?.files || itemCommentSelectedFiles;
    if (!item || (!text && !stickers.length && !files.length)) return;
    const button = els.itemCommentForm.querySelector('[type="submit"]');
    button.disabled = true;
    button.textContent = 'Publicando…';
    try {
      let pending = activePending;
      if (!pending) {
        const fileIds = [];
        for (const entry of files) {
          let uploadedFileId = entry.uploadedFileId;
          if (!uploadedFileId) {
            const payload = new FormData(); payload.set('csrf_token', csrfToken);
            payload.set('board_id', String(state.board.id)); payload.set('item_id', String(item.id)); payload.set('file', entry.file);
            const uploaded = await multipartPost(apiUrl('upload_file'), payload);
            uploadedFileId = uploaded.data?.id ?? uploaded.data?.file_id;
            entry.uploadedFileId = uploadedFileId;
          }
          if (!uploadedFileId) throw new Error('El servidor no devolvió el identificador del archivo adjunto.');
          fileIds.push(String(uploadedFileId));
        }
        const stickerIds = stickers.map((sticker) => String(sticker.id));
        const result = await post(apiUrl('add_comment'), { board_id: state.board.id, item_id: item.id, body, stickers: stickerIds, file_ids: fileIds });
        const comment = result.data || {};
        const commentId = comment.id ?? comment.comment_id;
        if (commentId == null) throw new Error('El servidor no devolvió el identificador del comentario.');
        pending = { commentId, body, stickerIds, stickers: [...stickers], files, fileIds, itemId: String(item.id) };
        itemCommentPendingByItem.set(String(item.id), pending);
        setItemCommentPendingUi(true);
      }
      {
        const params = new URLSearchParams({ board_id: String(state.board.id), item_id: String(item.id) });
        const refreshed = await request(`${apiUrl('comments')}?${params.toString()}`);
        state.itemComments = Array.isArray(refreshed.data) ? refreshed.data : [...state.itemComments];
      }
      itemCommentPendingByItem.delete(String(item.id));
      item.comment_count = Number(item.comment_count || 0) + 1;
      renderActiveView();
      editor.replaceChildren(); itemCommentSelectedFiles.splice(0); itemCommentSelectedStickers.splice(0);
      renderItemCommentPendingAttachments(); renderItemCommentPendingStickers();
      renderComments();
      const params = new URLSearchParams({ board_id: String(state.board.id), item_id: String(item.id) });
      try {
        const activity = await request(`${apiUrl('activity')}?${params.toString()}`);
        state.itemActivity = Array.isArray(activity.data) ? activity.data : [];
        renderActivity();
      } catch (_) {
        setDetailStatus('itemActivityStatus', 'No se pudo actualizar la actividad. Vuelve a abrir la pestaña para intentar de nuevo.', true);
      }
      setNotice('Comentario agregado.', 'success');
    } catch (error) {
      setNotice(errorMessage(error, 'No se pudo agregar el comentario.'), 'error');
    } finally {
      button.disabled = !canEditBoard();
      button.textContent = 'Publicar actualización';
      setItemCommentPendingUi(itemCommentPendingByItem.has(String(item?.id)));
    }
  }

  function setItemCommentPendingUi(pending) {
    const form = els.itemCommentForm;
    if (!form) return;
    form.querySelectorAll('button:not([type="submit"]), input').forEach((control) => { control.disabled = pending || !canEditBoard(); });
    const editor = document.getElementById('itemCommentBody');
    if (editor) editor.contentEditable = String(!pending && canEditBoard());
  }

  function renderItemCommentPendingStickers() {
    const host = document.getElementById('itemCommentStickers');
    if (!host) return;
    host.replaceChildren();
    itemCommentSelectedStickers.forEach((sticker, index) => {
      const image = document.createElement('img');
      image.src = apiUrl('sticker_file', { id: sticker.id });
      image.alt = sticker.name || 'Sticker'; image.loading = 'lazy'; image.decoding = 'async';
      const remove = makeElement('button', '', '×'); remove.type = 'button';
      remove.setAttribute('aria-label', `Quitar ${sticker.name || 'sticker'}`);
      remove.addEventListener('click', () => { itemCommentSelectedStickers.splice(index, 1); renderItemCommentPendingStickers(); });
      const chip = makeElement('span', 'boards-item-pending-sticker'); chip.append(image, remove); host.append(chip);
    });
    host.hidden = !itemCommentSelectedStickers.length;
  }

  function renderItemCommentPendingAttachments() {
    const host = document.getElementById('itemCommentFiles');
    if (!host) return;
    host.replaceChildren();
    itemCommentSelectedFiles.forEach((entry, index) => {
      const chip = makeElement('span', 'boards-item-pending-file', entry.name);
      const remove = makeElement('button', '', 'Quitar'); remove.type = 'button';
      remove.addEventListener('click', () => { itemCommentSelectedFiles.splice(index, 1); renderItemCommentPendingAttachments(); });
      chip.append(remove); host.append(chip);
    });
    host.hidden = !itemCommentSelectedFiles.length;
  }

  function setupItemCommentComposer() {
    const form = els.itemCommentForm;
    if (!form) return;
    const editor = document.getElementById('itemCommentBody');
    const fileInput = document.getElementById('itemCommentFileInput');
    const picker = document.getElementById('itemCommentStickerPicker');
    const emojiPicker = form.querySelector('.boards-item-emoji-picker');
    const emojiOptions = emojiPicker?.querySelector('.boards-item-emoji-options');
    ['😀', '👍', '🎉', '❤️', '😂', '🙏', '🚀', '✅'].forEach((emoji) => {
      const option = makeElement('button', '', emoji); option.type = 'button'; option.dataset.emoji = emoji;
      option.setAttribute('aria-label', `Insertar ${emoji}`); emojiOptions?.append(option);
    });
    form.querySelectorAll('[data-comment-command]').forEach((button) => button.addEventListener('click', () => {
      editor.focus(); document.execCommand(button.dataset.commentCommand, false, null);
    }));
    document.getElementById('itemCommentColor')?.addEventListener('input', (event) => {
      editor.focus(); document.execCommand('styleWithCSS', false, true);
      document.execCommand('foreColor', false, event.target.value);
    });
    let savedEditorRange = null;
    const saveEditorRange = () => {
      const selection = window.getSelection();
      if (selection?.rangeCount && editor.contains(selection.anchorNode)) savedEditorRange = selection.getRangeAt(0).cloneRange();
    };
    ['keyup', 'mouseup', 'input'].forEach((eventName) => editor.addEventListener(eventName, saveEditorRange));
    emojiPicker?.querySelector('summary')?.addEventListener('mousedown', saveEditorRange);
    emojiPicker?.querySelectorAll('button[data-emoji]').forEach((button) => {
      button.addEventListener('mousedown', (event) => { saveEditorRange(); event.preventDefault(); });
      button.addEventListener('click', () => {
        editor.focus();
        if (savedEditorRange) {
          const selection = window.getSelection();
          selection.removeAllRanges(); selection.addRange(savedEditorRange);
        }
        document.execCommand('insertText', false, button.dataset.emoji);
        saveEditorRange(); emojiPicker.open = false;
      });
    });
    document.getElementById('itemCommentAttach')?.addEventListener('click', () => { fileInput.value = ''; fileInput.click(); });
    fileInput?.addEventListener('change', () => {
      Array.from(fileInput.files || []).forEach((file) => {
        const error = fileUploadValidationMessage(file);
        if (error) { setNotice(`${file.name}: ${error}`, 'error'); return; }
        if (!itemCommentSelectedFiles.some((entry) => entry.file === file)) itemCommentSelectedFiles.push({ file, name: file.name });
      });
      renderItemCommentPendingAttachments();
    });
    document.getElementById('itemCommentSticker')?.addEventListener('click', async () => {
      picker.hidden = !picker.hidden;
      if (picker.hidden || picker.dataset.loaded === '1') return;
      picker.textContent = 'Cargando stickers…';
      try {
        const result = await request(apiUrl('stickers'));
        picker.replaceChildren();
        (Array.isArray(result.data) ? result.data : []).forEach((sticker) => {
          if (sticker?.id == null) return;
          const button = makeElement('button', 'boards-item-sticker-option'); button.type = 'button';
          button.setAttribute('aria-label', `Agregar ${sticker.name || 'sticker'}`);
          const image = document.createElement('img'); image.src = apiUrl('sticker_file', { id: sticker.id });
          image.alt = sticker.name || 'Sticker'; image.loading = 'lazy'; button.append(image);
          button.addEventListener('click', () => {
            if (!itemCommentSelectedStickers.some((entry) => String(entry.id) === String(sticker.id))) itemCommentSelectedStickers.push({ id: sticker.id, name: sticker.name || 'Sticker' });
            renderItemCommentPendingStickers(); picker.hidden = true;
          });
          picker.append(button);
        });
        if (!picker.childElementCount) picker.textContent = 'No hay stickers disponibles.';
        picker.dataset.loaded = '1';
      } catch (error) { picker.textContent = errorMessage(error, 'No se pudieron cargar los stickers.'); }
    });
  }

  function fileUploadValidationMessage(file) {
    if (!(file instanceof File)) return 'Selecciona un archivo válido.';
    if (file.size <= 0) return 'El archivo está vacío.';
    if (file.size > 500 * 1024 * 1024) return 'El archivo supera el límite de 500 MB.';
    const extension = String(file.name.split('.').pop() || '').toLowerCase();
    const allowedExtensions = new Set(['pdf', 'png', 'jpg', 'jpeg', 'gif', 'webp', 'mp4', 'webm', 'txt', 'csv', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx']);
    if (!allowedExtensions.has(extension)) return 'Tipo de archivo no permitido. Usa PDF, imágenes, MP4, WebM, texto, CSV u Office.';
    return '';
  }

  async function uploadFileToItem(item, column, file, targetFileId = '') {
    if (!canEditBoard()) throw new Error('No tienes permiso para adjuntar archivos.');
    if (!item || !column || columnType(column) !== 'file' || !file) throw new Error('Selecciona un archivo y una columna válida.');
    const validationMessage = fileUploadValidationMessage(file);
    if (validationMessage) throw new Error(validationMessage);
    const payload = new FormData();
    payload.set('csrf_token', csrfToken);
    payload.set('board_id', String(state.board.id));
    payload.set('item_id', String(item.id));
    payload.set('column_id', String(column.id));
    payload.set('file', file);
    if (targetFileId) payload.set('file_id', targetFileId);
    const result = await multipartPost(apiUrl('upload_file'), payload);
    const uploaded = result.data || {};
    if (!uploaded.id) throw new Error('El servidor no devolvió el identificador del archivo.');
    const reference = {
      file_id: Number(uploaded.id), column_id: Number(column.id), name: uploaded.name || file.name,
      version_id: Number(uploaded.version_id), version_number: Number(uploaded.version_number),
      content_type: uploaded.content_type || file.type, byte_size: Number(uploaded.byte_size || file.size),
      scan_status: uploaded.scan_status || 'unscanned'
    };
    const cellValue = parseStoredValue(getCellValue(item, column));
    const existing = storedFilesForItem(item).filter((entry) => String(entry.column_id) === String(column.id));
    const byId = new Map(existing.map((entry) => [String(entry.file_id), entry]));
    byId.set(String(reference.file_id), reference);
    const storedValue = { ...(cellValue && typeof cellValue === 'object' && !Array.isArray(cellValue) ? cellValue : {}), files: Array.from(byId.values()) };
    try {
      const linked = await post(apiUrl('update_cell'), {
        board_id: state.board.id, item_id: item.id, column_id: column.id, value: storedValue, version: item.version
      });
      item.version = linked.data?.version ?? item.version;
      if (!item.cells) item.cells = {};
      item.cells[String(column.id)] = storedValue;
    } catch (linkError) {
      throw new Error(`El archivo se cargó, pero no se confirmó su vínculo con la celda: ${errorMessage(linkError)}. Recarga el tablero antes de volver a intentarlo.`);
    }
    state.fileVersions[String(reference.file_id)] = undefined;
    return reference;
  }

  async function addItemRelation(event) {
    event.preventDefault();
    if (!canEditBoard()) return;
    const item = state.items.find((candidate) => String(candidate.id) === state.detailItemId);
    const targetItemId = els.relationTargetItem.value;
    if (!item || !targetItemId) return;
    try {
      await post(apiUrl('add_relation'), {
        board_id: state.board.id, source_item_id: item.id,
        target_board_id: els.relationTargetBoard.value, target_item_id: targetItemId,
        relation_type: document.getElementById('relationType').value
      });
      await refreshItemDetails();
      setNotice('Relación agregada.', 'success');
    } catch (error) { setNotice(errorMessage(error, 'No se pudo agregar la relación.'), 'error'); }
  }

  async function addItemDependency(event) {
    event.preventDefault();
    if (!canEditBoard()) return;
    const item = state.items.find((candidate) => String(candidate.id) === state.detailItemId);
    const otherId = els.dependencyTargetItem.value;
    if (!item || !otherId) return;
    const depends = document.getElementById('dependencyDirection').value === 'depends';
    const payload = {
      board_id: state.board.id,
      predecessor_item_id: depends ? otherId : item.id,
      successor_item_id: depends ? item.id : otherId,
      dependency_type: document.getElementById('dependencyType').value,
      lag_minutes: Number(document.getElementById('dependencyLag').value || 0)
    };
    try {
      await post(apiUrl('add_dependency'), payload);
      await refreshItemDetails();
      setNotice('Dependencia agregada.', 'success');
    } catch (error) { setNotice(errorMessage(error, 'No se pudo agregar la dependencia.'), 'error'); }
  }

  async function saveItemParent() {
    if (!canEditBoard()) return;
    const item = state.items.find((candidate) => String(candidate.id) === state.detailItemId);
    if (!item) return;
    const parentId = els.itemParentSelect.value || null;
    if (String(item.parent_item_id ?? '') === String(parentId ?? '')) return;
    const button = document.getElementById('saveItemParent');
    button.disabled = true;
    try {
      const result = await post(apiUrl('set_subtask'), {
        board_id: state.board.id, item_id: item.id, parent_item_id: parentId, version: item.version
      });
      item.parent_item_id = result.data?.parent_item_id ?? null;
      item.version = result.data?.version ?? item.version;
      renderActiveView();
      await refreshItemDetails();
      setNotice('Jerarquía de subelementos actualizada.', 'success');
    } catch (error) {
      setNotice(errorMessage(error, 'No se pudo cambiar el elemento principal.'), 'error');
      if (error.status === 409 || error.code === 'conflict') await loadBoard(state.board.id, true);
    } finally { button.disabled = !canEditBoard(); }
  }

  async function removeRelation(relationId) {
    try {
      await post(apiUrl('remove_relation'), { board_id: state.board.id, relation_id: relationId });
      await refreshItemDetails();
      setNotice('Relación eliminada.', 'success');
    } catch (error) { setNotice(errorMessage(error, 'No se pudo eliminar la relación.'), 'error'); }
  }

  async function removeDependency(dependencyId) {
    try {
      await post(apiUrl('remove_dependency'), { board_id: state.board.id, dependency_id: dependencyId });
      await refreshItemDetails();
      setNotice('Dependencia eliminada.', 'success');
    } catch (error) { setNotice(errorMessage(error, 'No se pudo eliminar la dependencia.'), 'error'); }
  }

  function makeField(labelText, control, id) {
    const label = makeElement('label', 'boards-automation-field', labelText);
    if (id) label.htmlFor = id;
    label.append(control);
    return label;
  }

  function addSelectOptions(select, values, selectedValue = '') {
    values.forEach((entry) => {
      const option = makeElement('option', '', entry.label);
      option.value = String(entry.value);
      select.append(option);
    });
    if (selectedValue && Array.from(select.options).some((option) => option.value === String(selectedValue))) select.value = String(selectedValue);
  }

  function renderAutomationFilterFields() {
    const select = els.automationFilterField;
    const previous = select.value;
    select.replaceChildren();
    const groupOption = makeElement('option', '', 'Grupo');
    groupOption.value = 'group_id';
    select.append(groupOption);
    state.columns.forEach((column) => {
      const option = makeElement('option', '', column.name || 'Columna');
      option.value = String(column.id);
      select.append(option);
    });
    if (Array.from(select.options).some((option) => option.value === previous)) select.value = previous;
    const container = els.automationFilterValueFields;
    container.replaceChildren();
    if (select.value === 'group_id') {
      const group = document.createElement('select');
      group.className = 'form-select';
      group.id = 'automationFilterGroup';
      addSelectOptions(group, state.groups.map((entry) => ({ value: entry.id, label: entry.name || 'Grupo' })));
      container.append(makeField('Es igual a', group, group.id));
      return;
    }
    const column = state.columns.find((entry) => String(entry.id) === select.value);
    if (!column) {
      container.append(makeElement('p', 'boards-detail-empty', 'Agrega una columna o un grupo para definir una condición.'));
      return;
    }
    const operator = document.createElement('select');
    operator.className = 'form-select';
    operator.id = 'automationFilterOperator';
    addSelectOptions(operator, [
      ['equals', 'Es igual a'], ['not_equals', 'No es igual a'], ['contains', 'Contiene'],
      ['is_empty', 'Está vacío'], ['not_empty', 'No está vacío'], ['before', 'Es anterior a'],
      ['after', 'Es posterior a'], ['greater_than', 'Es mayor que'], ['less_than', 'Es menor que']
    ].map(([value, label]) => ({ value, label })));
    const valueField = document.createElement('div');
    valueField.id = 'automationFilterValue';
    const renderValue = () => {
      valueField.replaceChildren();
      if (['is_empty', 'not_empty'].includes(operator.value)) return;
      const inputType = ['date'].includes(columnType(column)) ? 'date' : (['numbers', 'progress', 'rating', 'item_id'].includes(columnType(column)) ? 'number' : 'text');
      let control;
      const choices = ['status', 'dropdown'].includes(columnType(column)) ? parseOptions(column.options) : [];
      if (choices.length) {
        control = document.createElement('select');
        control.className = 'form-select';
        addSelectOptions(control, choices);
      } else {
        control = document.createElement('input');
        control.type = inputType;
        control.className = 'form-control';
        if (inputType === 'number') control.step = 'any';
      }
      control.id = 'automationFilterValueInput';
      valueField.append(makeField('Valor', control, control.id));
    };
    operator.addEventListener('change', renderValue);
    renderValue();
    container.append(makeField('Condición', operator, operator.id), valueField);
  }

  function renderAutomationActionFields() {
    const type = els.automationActionType.value;
    const container = els.automationActionFields;
    container.replaceChildren();
    if (type === 'reminder') {
      const message = document.createElement('textarea');
      message.className = 'form-control';
      message.id = 'automationReminderMessage';
      message.rows = 2;
      message.maxLength = 500;
      message.required = true;
      message.placeholder = 'Mensaje para el recordatorio';
      container.append(makeField('Mensaje', message, message.id));
      return;
    }
    const allowed = type === 'set_status'
      ? state.columns.filter((column) => ['status', 'dropdown'].includes(columnType(column)))
      : state.columns.filter((column) => columnType(column) === 'date');
    if (!allowed.length) {
      container.append(makeElement('p', 'boards-detail-empty', type === 'set_status'
        ? 'Agrega una columna Estado o Lista desplegable para usar esta acción.'
        : 'Agrega una columna Fecha para usar esta acción.'));
      return;
    }
    const columnSelect = document.createElement('select');
    columnSelect.className = 'form-select';
    columnSelect.id = 'automationActionColumn';
    addSelectOptions(columnSelect, allowed.map((column) => ({ value: column.id, label: column.name || 'Columna' })));
    container.append(makeField('Columna', columnSelect, columnSelect.id));
    if (type === 'set_status') {
      const valueWrap = makeElement('div', '');
      const renderValues = () => {
        valueWrap.replaceChildren();
        const column = allowed.find((entry) => String(entry.id) === columnSelect.value) || allowed[0];
        const options = parseOptions(column.options);
        if (!options.length) {
          const input = document.createElement('input');
          input.className = 'form-control';
          input.id = 'automationActionValue';
          input.required = true;
          input.placeholder = 'Nuevo estado';
          valueWrap.append(makeField('Nuevo estado', input, input.id));
          return;
        }
        const select = document.createElement('select');
        select.className = 'form-select';
        select.id = 'automationActionValue';
        select.required = true;
        addSelectOptions(select, options);
        valueWrap.append(makeField('Nuevo estado', select, select.id));
      };
      columnSelect.addEventListener('change', renderValues);
      renderValues();
      container.append(valueWrap);
    } else {
      const mode = document.createElement('select');
      mode.className = 'form-select';
      mode.id = 'automationDateMode';
      addSelectOptions(mode, [{ value: 'value', label: 'Fecha fija' }, { value: 'offset', label: 'Días desde hoy' }]);
      const valueWrap = makeElement('div', '');
      const renderDateValue = () => {
        valueWrap.replaceChildren();
        const control = document.createElement('input');
        control.className = 'form-control';
        control.id = 'automationActionDateValue';
        if (mode.value === 'offset') {
          control.type = 'number';
          control.min = '-3650';
          control.max = '3650';
          control.step = '1';
          control.value = '0';
          valueWrap.append(makeField('Desfase en días', control, control.id));
        } else {
          control.type = 'date';
          control.required = true;
          valueWrap.append(makeField('Fecha', control, control.id));
        }
      };
      mode.addEventListener('change', renderDateValue);
      renderDateValue();
      container.append(makeField('Asignar', mode, mode.id), valueWrap);
    }
  }

  function buildAutomationDefinition() {
    const triggerType = els.automationTrigger.value;
    const trigger = triggerType === 'schedule'
      ? { type: 'schedule', every_minutes: Number(document.getElementById('automationInterval').value) }
      : { type: 'manual' };
    let filter;
    if (els.automationFilterField.value === 'group_id') {
      const groupId = document.getElementById('automationFilterGroup')?.value;
      if (!groupId) throw new Error('Selecciona un grupo para la condición.');
      filter = { group_id: Number(groupId) };
    } else {
      const columnId = els.automationFilterField.value;
      const operator = document.getElementById('automationFilterOperator')?.value;
      if (!columnId || !operator) throw new Error('Selecciona una columna y una condición.');
      filter = { column_id: Number(columnId), operator };
      if (!['is_empty', 'not_empty'].includes(operator)) {
        const valueControl = document.getElementById('automationFilterValueInput');
        const rawValue = valueControl?.value ?? '';
        if (!rawValue) throw new Error('Completa el valor de la condición.');
        filter.value = valueControl.type === 'number' ? Number(rawValue) : rawValue;
      }
    }
    const actionType = els.automationActionType.value;
    let action;
    if (actionType === 'reminder') {
      const message = document.getElementById('automationReminderMessage')?.value.trim();
      if (!message) throw new Error('Escribe el mensaje del recordatorio.');
      action = { type: 'reminder', message };
    } else {
      const columnId = document.getElementById('automationActionColumn')?.value;
      if (!columnId) throw new Error('Selecciona una columna para la acción.');
      if (actionType === 'set_status') {
        const control = document.getElementById('automationActionValue');
        if (!control || !control.value) throw new Error('Selecciona el valor de estado.');
        action = { type: 'set_status', column_id: Number(columnId), value: control.value };
      } else if (document.getElementById('automationDateMode')?.value === 'offset') {
        action = { type: 'set_date', column_id: Number(columnId), offset_days: Number(document.getElementById('automationActionDateValue')?.value || 0) };
      } else {
        const value = document.getElementById('automationActionDateValue')?.value;
        if (!value) throw new Error('Selecciona una fecha para la acción.');
        action = { type: 'set_date', column_id: Number(columnId), value };
      }
    }
    return { trigger, filters: [filter], actions: [action] };
  }

  function automationSummary(automation) {
    const definition = automation.definition && typeof automation.definition === 'object' ? automation.definition : {};
    const trigger = definition.trigger?.type === 'schedule' ? `Programada cada ${definition.trigger.every_minutes} min` : 'Ejecución manual';
    const filter = definition.filters?.[0] || {};
    const filterColumn = state.columns.find((column) => String(column.id) === String(filter.column_id));
    const filterLabel = filter.group_id
      ? `Grupo: ${state.groups.find((group) => String(group.id) === String(filter.group_id))?.name || `#${filter.group_id}`}`
      : `${filterColumn?.name || 'Condición'} ${filter.operator || ''}${filter.value !== undefined ? ` ${stringifyValue(filter.value)}` : ''}`;
    const action = definition.actions?.[0] || {};
    const actionColumn = state.columns.find((column) => String(column.id) === String(action.column_id));
    const actionLabel = action.type === 'reminder' ? `Recordatorio: ${action.message || ''}`
      : action.type === 'set_date' ? `Establece ${actionColumn?.name || 'fecha'}${action.offset_days !== undefined ? ` (${action.offset_days} días)` : ''}`
        : `Cambia ${actionColumn?.name || 'estado'} a ${stringifyValue(action.value)}`;
    return `${trigger} · Si ${filterLabel} · entonces ${actionLabel}`;
  }

  function renderAutomations() {
    els.automationList.replaceChildren();
    if (!state.automations.length) els.automationList.append(makeElement('p', 'boards-detail-empty', 'Este tablero todavía no tiene automatizaciones.'));
    state.automations.forEach((automation) => {
      const card = makeElement('article', 'boards-automation-card');
      const heading = makeElement('div', 'boards-automation-card-heading');
      heading.append(makeElement('strong', '', automation.name || 'Automatización'));
      const status = String(automation.status || 'draft');
      const statusLabels = { draft: 'Borrador', active: 'Activa', paused: 'Pausada', disabled: 'Deshabilitada' };
      heading.append(makeElement('span', `boards-automation-status is-${status}`, statusLabels[status] || status));
      card.append(heading, makeElement('p', 'boards-automation-summary', automationSummary(automation)));
      if (canManageAutomation()) {
        const actions = makeElement('div', 'boards-detail-actions');
        const toggle = makeElement('button', 'boards-text-button', status === 'active' ? 'Pausar' : 'Activar');
        toggle.type = 'button';
        toggle.dataset.automationStatus = String(automation.id);
        toggle.dataset.statusAction = status === 'active' ? 'pause' : 'activate';
        toggle.dataset.version = String(automation.version || '');
        const run = makeElement('button', 'boards-text-button', 'Ejecutar ahora');
        run.type = 'button';
        run.dataset.runAutomation = String(automation.id);
        run.disabled = status !== 'active';
        actions.append(toggle, run);
        card.append(actions);
      }
      els.automationList.append(card);
    });
    setDetailStatus('automationListStatus', `${state.automations.length} ${state.automations.length === 1 ? 'automatización' : 'automatizaciones'}`);
    els.automationEditorPanel.hidden = !canManageAutomation();
    els.automationPermissionsNote.hidden = canManageAutomation();
    els.automationPermissionsNote.textContent = canManageAutomation() ? '' : 'Solo el propietario o una persona diseñadora puede crear, activar o ejecutar automatizaciones.';
  }

  function renderAutomationRuns() {
    els.automationRunsList.replaceChildren();
    if (!state.automationRuns.length) els.automationRunsList.append(makeElement('p', 'boards-detail-empty', 'No hay ejecuciones registradas.'));
    const names = new Map(state.automations.map((automation) => [String(automation.id), automation.name || `Automatización #${automation.id}`]));
    state.automationRuns.forEach((run) => {
      const row = makeElement('article', 'boards-automation-run');
      row.append(makeElement('strong', '', names.get(String(run.automation_id)) || `Automatización #${run.automation_id}`));
      row.append(makeElement('span', `boards-automation-status is-${run.status || 'pending'}`, String(run.status || 'Pendiente')));
      row.append(makeElement('span', 'boards-detail-meta', `${displayDateTime(run.created_at)}${run.finished_at ? ` · finalizó ${displayDateTime(run.finished_at)}` : ''}`));
      if (run.error_message) row.append(makeElement('p', 'boards-automation-summary is-error', run.error_message));
      if (run.result) row.append(makeElement('p', 'boards-automation-summary', stringifyValue(run.result)));
      els.automationRunsList.append(row);
    });
    setDetailStatus('automationRunsStatus', `${state.automationRuns.length} ${state.automationRuns.length === 1 ? 'ejecución' : 'ejecuciones'}`);
  }

  async function loadAutomationData() {
    const requestId = ++state.automationRequest;
    setDetailStatus('automationListStatus', 'Cargando automatizaciones…');
    setDetailStatus('automationRunsStatus', 'Cargando historial…');
    const params = new URLSearchParams({ board_id: String(state.board.id) });
    const [automations, runs] = await Promise.allSettled([
      request(`${apiUrl('automations')}?${params.toString()}`), request(`${apiUrl('automation_runs')}?${params.toString()}`)
    ]);
    if (requestId !== state.automationRequest) return;
    if (automations.status === 'fulfilled') state.automations = Array.isArray(automations.value.data) ? automations.value.data : [];
    if (runs.status === 'fulfilled') state.automationRuns = Array.isArray(runs.value.data) ? runs.value.data : [];
    renderAutomations();
    renderAutomationRuns();
    if (automations.status === 'rejected') setDetailStatus('automationListStatus', errorMessage(automations.reason, 'No se pudieron cargar las automatizaciones.'), true);
    if (runs.status === 'rejected') setDetailStatus('automationRunsStatus', errorMessage(runs.reason, 'No se pudo cargar el historial.'), true);
  }

  async function updateAutomationStatus(automationId, action, version) {
    if (!canManageAutomation()) return;
    const endpoint = action === 'pause' ? 'pause_automation' : 'activate_automation';
    try {
      const result = await post(apiUrl(endpoint), { board_id: state.board.id, automation_id: automationId, version });
      const automation = state.automations.find((candidate) => String(candidate.id) === String(automationId));
      if (automation) {
        automation.status = result.data?.status || (action === 'pause' ? 'paused' : 'active');
        automation.version = result.data?.version ?? automation.version;
      }
      renderAutomations();
      setNotice(action === 'pause' ? 'Automatización pausada.' : 'Automatización activada.', 'success');
      await loadAutomationData();
    } catch (error) {
      setNotice(errorMessage(error, 'No se pudo cambiar el estado de la automatización.'), 'error');
      if (error.status === 409 || error.code === 'conflict') await loadAutomationData();
    }
  }

  async function runAutomation(automationId) {
    if (!canManageAutomation()) return;
    try {
      await post(apiUrl('run_automation'), { board_id: state.board.id, automation_id: automationId });
      setNotice('Ejecución agregada a la cola.', 'success');
      await loadAutomationData();
    } catch (error) { setNotice(errorMessage(error, 'No se pudo ejecutar la automatización.'), 'error'); }
  }

  async function createAutomation(event) {
    event.preventDefault();
    if (!canManageAutomation()) return;
    const form = els.automationForm;
    const button = form.querySelector('[type="submit"]');
    try {
      const definition = buildAutomationDefinition();
      button.disabled = true;
      button.textContent = 'Creando…';
      const result = await post(apiUrl('create_automation'), {
        board_id: state.board.id,
        name: document.getElementById('automationName').value.trim(),
        definition
      });
      form.reset();
      els.automationTrigger.dispatchEvent(new Event('change'));
      els.automationActionType.dispatchEvent(new Event('change'));
      renderAutomationFilterFields();
      renderAutomationActionFields();
      await loadAutomationData();
      setNotice(`Automatización creada como borrador${result.data?.id ? ` (#${result.data.id})` : ''}.`, 'success');
    } catch (error) { setNotice(errorMessage(error, 'No se pudo crear la automatización.'), 'error'); }
    finally {
      button.disabled = false;
      button.textContent = 'Crear automatización';
    }
  }

  function renderBoardSearchColumns() {
    if (!els.boardSearchColumn) return;
    const previous = els.boardSearchColumn.value;
    const options = [new Option('Todas las columnas', ''), new Option('Elemento', 'name')];
    state.columns.forEach((column) => options.push(new Option(column.name || 'Columna', String(column.id))));
    els.boardSearchColumn.replaceChildren(...options);
    els.boardSearchColumn.value = options.some((option) => option.value === previous) ? previous : '';
    els.boardSearchColumn.setAttribute('aria-label', els.boardSearchColumn.value
      ? `Buscar en ${els.boardSearchColumn.selectedOptions[0]?.textContent || 'columna'}`
      : 'Buscar en todas las columnas');
    renderBoardSearchControl();
    const selectedColumn = state.columns.find((column) => String(column.id) === els.boardSearchColumn.value);
    if (selectedColumn && ['person', 'people'].includes(columnType(selectedColumn))) loadSummaryPeople();
  }

  function boardSearchControlKind(column) {
    if (!column) return 'text';
    const type = columnType(column);
    if (['status', 'dropdown', 'person', 'people', 'tags', 'country', 'team'].includes(type)) return 'choice';
    if (['date', 'timeline'].includes(type)) return 'date';
    if (['numbers', 'progress', 'rating', 'item_id'].includes(type)) return 'number';
    if (type === 'hour') return 'time';
    return 'text';
  }

  function boardSearchChoices(column) {
    const type = columnType(column);
    if (['status', 'dropdown'].includes(type)) {
      const choices = parseOptions(column.options);
      const known = new Set(choices.map((option) => option.value));
      state.items.forEach((item) => {
        const value = stringifyValue(getCellValue(item, column));
        if (value && !known.has(value)) { choices.push({ value, label: value }); known.add(value); }
      });
      return choices;
    }
    if (['person', 'people'].includes(type)) {
      const ids = Array.from(new Set(state.items.flatMap((item) => selectedIds(getCellValue(item, column)).map(String))));
      return ids.map((id) => ({ value: id, label: state.summaryPeople.get(id)?.name || state.summaryPeople.get(id)?.username || `Persona ${id}` }));
    }
    const values = state.items.flatMap((item) => {
      const value = getCellValue(item, column);
      return Array.isArray(value) ? value : value === null || value === undefined || value === '' ? [] : [value];
    });
    const unique = new Map();
    values.forEach((value) => {
      const option = boardSearchOption(value);
      if (option.value && !unique.has(option.value)) unique.set(option.value, option.label);
    });
    return Array.from(unique, ([value, label]) => ({ value, label }));
  }

  function boardSearchOption(value) {
    if (value && typeof value === 'object' && !Array.isArray(value)) {
      const rawValue = value.value ?? value.id ?? value.user_id ?? value.name ?? value.label ?? stringifyValue(value);
      const label = value.label ?? value.name ?? value.value ?? value.id ?? stringifyValue(value);
      return { value: String(rawValue), label: String(label) };
    }
    const text = stringifyValue(value);
    return { value: text, label: text };
  }

  function boardSearchAnyLabel(column) {
    const type = columnType(column);
    if (type === 'person' || type === 'people') return 'Cualquier persona';
    if (type === 'tags') return 'Cualquier etiqueta';
    if (type === 'country') return 'Cualquier país';
    if (type === 'team') return 'Cualquier equipo';
    return 'Cualquier estado';
  }

  function renderBoardSearchControl() {
    const current = els.boardSearch;
    const shell = current?.closest('.boards-search');
    if (!shell) return;
    const selectedColumn = els.boardSearchColumn?.value || '';
    const column = state.columns.find((candidate) => String(candidate.id) === selectedColumn);
    const kind = boardSearchControlKind(column);
    const currentValue = current.value || '';
    const chevron = shell.querySelector('#boardSearchChevron');
    if (chevron) chevron.hidden = kind !== 'choice';
    if (current.dataset.searchControlKind === kind) {
      if (kind === 'choice') {
        const choices = boardSearchChoices(column);
        current.replaceChildren(new Option(boardSearchAnyLabel(column), ''));
        choices.forEach((choice) => current.append(new Option(choice.label, choice.value)));
        current.value = choices.some((choice) => choice.value === currentValue) ? currentValue : '';
      }
      return;
    }
    let control;
    if (kind === 'choice') {
      control = document.createElement('select');
      control.className = 'form-select';
      control.append(new Option(boardSearchAnyLabel(column), ''));
      boardSearchChoices(column).forEach((choice) => control.append(new Option(choice.label, choice.value)));
    } else {
      control = document.createElement('input');
      control.type = kind === 'date' ? 'date' : kind === 'number' ? 'number' : kind === 'time' ? 'time' : 'search';
      if (kind === 'number') {
        control.step = columnType(column) === 'item_id' ? '1' : 'any';
        if (columnType(column) === 'progress' || (columnType(column) === 'rating' && column.options?.display === 'percentage')) {
          control.min = '0';
          control.max = '100';
        } else if (columnType(column) === 'rating') {
          control.min = '0';
          control.max = String(column.options?.max ?? 5);
        }
      }
    }
    control.id = 'boardSearch';
    control.classList.add('boards-search-value');
    control.dataset.searchControlKind = kind;
    control.setAttribute('aria-label', column ? `Buscar en ${column.name || 'columna'}` : 'Buscar en el tablero');
    if (kind === 'text') control.placeholder = column ? `Buscar en ${column.name || 'columna'}` : 'Buscar en el tablero';
    if (kind === 'choice') {
      const options = [...control.options].map((option) => option.value);
      control.value = options.includes(currentValue) ? currentValue : '';
    } else if (kind === 'date') {
      control.value = /^\d{4}-\d{2}-\d{2}$/.test(currentValue) ? currentValue : '';
    } else if (kind === 'number') {
      control.value = /^-?\d+(?:\.\d+)?$/.test(currentValue) ? currentValue : '';
    } else if (kind === 'time') {
      control.value = /^\d{2}:\d{2}/.test(currentValue) ? currentValue.slice(0, 5) : '';
    } else {
      control.value = currentValue;
    }
    current.replaceWith(control);
    els.boardSearch = control;
  }

  function itemMatchesSearch(item, query) {
    if (!query) return true;
    const selectedColumn = els.boardSearchColumn?.value || '';
    const column = state.columns.find((candidate) => String(candidate.id) === selectedColumn);
    if (selectedColumn === 'name') return String(item.name || '').toLocaleLowerCase().includes(query);
    if (column) {
      const type = columnType(column);
      const value = getCellValue(item, column);
      if (['status', 'dropdown', 'person', 'people', 'tags', 'country', 'team'].includes(type)) {
        if (['person', 'people'].includes(type)) return selectedIds(value).some((id) => String(id) === query);
        const values = Array.isArray(value) ? value.map((entry) => boardSearchOption(entry).value) : [boardSearchOption(value).value];
        return values.some((entry) => entry.toLocaleLowerCase() === query);
      }
      if (type === 'date') return dateMatchesSearch(value, query);
      if (type === 'timeline') {
        const range = dateRange(value);
        const end = range.end || range.start;
        return Boolean(range.start && end && query >= range.start && query <= end);
      }
      if (type === 'file') return filesForItem(item)
        .filter((file) => String(file.column_id || '') === String(column.id))
        .some((file) => String(file.name || '').toLocaleLowerCase().includes(query));
      if (['numbers', 'progress', 'rating', 'item_id'].includes(type)) return value !== null && value !== '' && Number(value) === Number(query.replace(/,/g, ''));
      if (type === 'hour') return stringifyValue(value).slice(0, 5) === query;
      return stringifyValue(value).toLocaleLowerCase().includes(query);
    }
    if (String(item.name || '').toLocaleLowerCase().includes(query)) return true;
    return state.columns.some((entry) => {
      const value = getCellValue(item, entry);
      if (columnType(entry) === 'date') return dateMatchesSearch(value, query);
      if (columnType(entry) === 'timeline') {
        const range = dateRange(value);
        return dateMatchesSearch(range.start, query) || dateMatchesSearch(range.end, query);
      }
      return stringifyValue(value).toLocaleLowerCase().includes(query);
    });
  }

  function dateMatchesSearch(value, query) {
    const date = dateOnly(value);
    const needle = String(query || '').trim().toLocaleLowerCase('es-MX');
    if (!date || !needle) return false;
    const parsed = localDate(date);
    if (!parsed || Number.isNaN(parsed.getTime())) return false;
    const year = String(parsed.getFullYear());
    const month = String(parsed.getMonth() + 1);
    const day = String(parsed.getDate());
    const monthPadded = month.padStart(2, '0');
    const dayPadded = day.padStart(2, '0');
    const candidates = [
      date, `${monthPadded}/${dayPadded}/${year}`, `${month}/${day}/${year}`,
      `${dayPadded}/${monthPadded}/${year}`, `${day}/${month}/${year}`,
      `${monthPadded}/${dayPadded}`, `${month}/${day}`,
      `${dayPadded}/${monthPadded}`, `${day}/${month}`,
      formatDate(date, { day: 'numeric', month: 'short', year: 'numeric' }),
      formatDate(date, { day: 'numeric', month: 'long', year: 'numeric' }),
      new Intl.DateTimeFormat('en-US', { day: 'numeric', month: 'short', year: 'numeric' }).format(parsed),
      new Intl.DateTimeFormat('en-US', { day: 'numeric', month: 'long', year: 'numeric' }).format(parsed)
    ];
    const normalize = (text) => String(text).normalize('NFD').replace(/[\u0300-\u036f]/g, '')
      .toLocaleLowerCase('es-MX').replace(/[.\-]/g, '/').replace(/\s+/g, ' ').trim();
    const normalizedNeedle = normalize(needle);
    return candidates.some((candidate) => normalize(candidate).includes(normalizedNeedle));
  }

  function boardSearchValue() { return els.boardSearch?.value || ''; }

  function compareFilter(item, filter) {
    const column = state.columns.find((candidate) => String(candidate.id) === String(filter.column_id));
    if (!column) return true;
    const value = getCellValue(item, column);
    const empty = value === null || value === undefined || value === '';
    if (filter.operator === 'is_empty') return empty;
    if (filter.operator === 'not_empty') return !empty;
    const expected = String(filter.value ?? '').trim();
    const actual = stringifyValue(value);
    const type = String(column.type || '').toLowerCase();
    if (['date', 'timeline'].includes(type) && filter.operator === 'equals') return dateOnly(value) === expected;
    if (filter.operator === 'contains') return actual.toLocaleLowerCase().includes(expected.toLocaleLowerCase());
    if (filter.operator === 'equals') return actual.toLocaleLowerCase() === expected.toLocaleLowerCase();
    if (filter.operator === 'not_equals') return actual.toLocaleLowerCase() !== expected.toLocaleLowerCase();
    if (filter.operator === 'greater_than' || filter.operator === 'less_than') {
      const actualNumber = Number(value);
      const expectedNumber = Number(expected);
      if (!Number.isFinite(actualNumber) || !Number.isFinite(expectedNumber)) return false;
      return filter.operator === 'greater_than' ? actualNumber > expectedNumber : actualNumber < expectedNumber;
    }
    if (filter.operator === 'before' || filter.operator === 'after') {
      const actualDate = dateOnly(value);
      if (!actualDate || !expected) return false;
      return filter.operator === 'before' ? actualDate < expected : actualDate > expected;
    }
    return true;
  }

  function getFilteredItems() {
    const query = boardSearchValue().trim().toLocaleLowerCase();
    const temporaryFilters = state.columnMenuState.filters;
    return state.items.filter((item) => itemMatchesSearch(item, query)
      && state.filters.every((filter) => compareFilter(item, filter))
      && temporaryFilters.every((filter) => compareFilter(item, filter)));
  }

  function compareColumnMenuItems(a, b) {
    const sort = state.columnMenuState.sort;
    if (!sort) return Number(a.sort_order || 0) - Number(b.sort_order || 0) || Number(a.id) - Number(b.id);
    const column = state.columns.find((candidate) => String(candidate.id) === String(sort.columnId));
    const left = column ? getCellValue(a, column) : '';
    const right = column ? getCellValue(b, column) : '';
    const direction = sort.direction === 'desc' ? -1 : 1;
    const result = stringifyValue(left).localeCompare(stringifyValue(right), 'es-MX', { numeric: true, sensitivity: 'base' });
    return result * direction || Number(a.sort_order || 0) - Number(b.sort_order || 0) || Number(a.id) - Number(b.id);
  }

  function orderItemsByHierarchy(items, compareItems = compareColumnMenuItems) {
    const childrenByParent = new Map();
    const visibleIds = new Set(items.map((item) => String(item.id)));
    items.forEach((item) => {
      if (item.parent_item_id == null) return;
      const parentId = String(item.parent_item_id);
      if (!childrenByParent.has(parentId)) childrenByParent.set(parentId, []);
      childrenByParent.get(parentId).push(item);
    });

    const ordered = [];
    const visited = new Set();
    const appendWithChildren = (item) => {
      const id = String(item.id);
      if (visited.has(id)) return;
      visited.add(id);
      ordered.push(item);
      (childrenByParent.get(id) || []).slice().sort(compareItems).forEach(appendWithChildren);
    };

    items.filter((item) => item.parent_item_id == null || !visibleIds.has(String(item.parent_item_id)))
      .slice().sort(compareItems)
      .forEach(appendWithChildren);
    items.forEach(appendWithChildren);
    return ordered;
  }

  function createGroupRow(group, itemCount, columnCount) {
    const row = document.createElement('tr');
    row.className = 'boards-group-row';
    const titleCell = document.createElement('td');
    titleCell.className = 'boards-group-title-cell';
    titleCell.colSpan = 2;
    const groupWrap = document.createElement('div');
    groupWrap.className = 'boards-group-heading';
    groupWrap.style.setProperty('--group-color', safeGroupColor(group.color));

    const toggle = document.createElement('button');
    toggle.type = 'button';
    toggle.className = 'boards-group-toggle';
    toggle.dataset.toggleGroup = String(group.id);
    const expanded = !state.collapsedGroups.has(String(group.id));
    toggle.setAttribute('aria-expanded', expanded ? 'true' : 'false');
    toggle.setAttribute('aria-label', `${expanded ? 'Contraer' : 'Expandir'} grupo ${group.name || ''}`);
    const chevron = document.createElement('i');
    chevron.className = `fa-solid ${expanded ? 'fa-chevron-down' : 'fa-chevron-right'}`;
    chevron.setAttribute('aria-hidden', 'true');
    const marker = document.createElement('span');
    marker.className = 'boards-group-marker';
    marker.setAttribute('aria-hidden', 'true');
    const name = document.createElement('strong');
    name.textContent = group.name || 'Grupo sin nombre';
    toggle.append(chevron, marker, name);
    groupWrap.append(toggle);
    const meta = document.createElement('div');
    meta.className = 'boards-group-meta';
    const count = document.createElement('span');
    count.className = 'boards-group-count';
    count.textContent = `${itemCount} ${itemCount === 1 ? 'elemento' : 'elementos'}`;
    meta.append(count);
    if (canEditBoard()) {
      const add = document.createElement('button');
      add.type = 'button';
      add.className = 'boards-add-in-group';
      add.dataset.addItemGroup = String(group.id);
      add.setAttribute('aria-label', `Agregar elemento al grupo ${group.name || ''}`);
      const icon = document.createElement('i');
      icon.className = 'fa-solid fa-plus';
      icon.setAttribute('aria-hidden', 'true');
      const label = document.createElement('span');
      label.textContent = 'Agregar';
      add.append(icon, label);
      meta.append(add);
      meta.append(recycleAction('Eliminar grupo', 'group', group.id, 'trash', state.board?.id));
      meta.append(recycleAction('Archivar grupo', 'group', group.id, 'archive', state.board?.id));
    }
    groupWrap.append(meta);
    titleCell.append(groupWrap);

    const metaCell = document.createElement('td');
    metaCell.className = 'boards-group-meta-cell';
    metaCell.colSpan = Math.max(1, columnCount);
    row.append(titleCell, metaCell);
    return row;
  }

  function syncGroupHeadingWidths() {
    const width = els.boardTableContainer?.clientWidth || 0;
    if (!width) return;
    els.boardTableContainer.querySelectorAll('.boards-group-heading').forEach((heading) => {
      heading.style.width = `${width}px`;
    });
  }

  async function saveGroupOrder(groupIds, previousGroups) {
    try {
      const result = await post(apiUrl('reorder_groups'), { board_id: state.board.id, group_ids: groupIds });
      const orderMap = new Map((result.data?.groups || []).map((group) => [String(group.id), Number(group.sort_order)]));
      state.groups = [...state.groups].sort((a, b) => (orderMap.get(String(a.id)) ?? 0) - (orderMap.get(String(b.id)) ?? 0));
      state.groups.forEach((group, index) => { group.sort_order = orderMap.get(String(group.id)) ?? index * 10; });
      renderTable();
      setNotice('Se actualizó el orden de los grupos.', 'success');
    } catch (error) {
      state.groups = previousGroups;
      renderTable();
      setNotice(errorMessage(error, 'No se pudo guardar el orden de los grupos.'), 'error');
    }
  }

  async function saveColumnOrder(columnIds, previousOrder) {
    if (columnOrderSaving || !state.board?.id) return;
    columnOrderSaving = true;
    const boardId = String(state.board.id);
    const viewId = state.activeSavedViewId ? String(state.activeSavedViewId) : '';
    columnSortables.forEach((sortable) => sortable.option('disabled', true));
    try {
      const payload = { board_id: boardId, column_ids: columnIds.map(Number) };
      if (viewId) payload.view_id = viewId;
      const result = await post(apiUrl('reorder_columns'), payload);
      if (String(state.board?.id || '') !== boardId) return;
      const orderMap = new Map((result.data?.columns || []).map((column) => [String(column.id), Number(column.sort_order)]));
      state.columns.forEach((column) => {
        const position = orderMap.get(String(column.id));
        if (position !== undefined) column.sort_order = position;
      });
      state.columns.sort((a, b) => Number(a.sort_order || 0) - Number(b.sort_order || 0));
      if (viewId) {
        const savedView = state.views.find((view) => String(view.id) === viewId);
        if (savedView) savedView.config = { ...(savedView.config || {}), column_order: columnIds.map(String) };
      }
      setNotice('El orden de las columnas quedó guardado.', 'success');
    } catch (error) {
      if (String(state.board?.id || '') === boardId) {
        if (String(state.activeSavedViewId || '') === viewId) {
          state.viewConfig.column_order = previousOrder;
          renderColumnControls();
          renderActiveView();
        }
        setNotice(errorMessage(error, 'No se pudo guardar el orden de las columnas.'), 'error');
      }
    } finally {
      columnOrderSaving = false;
      if (String(state.board?.id || '') !== boardId && state.board?.id) {
        renderActiveView();
      } else {
        columnSortables.forEach((sortable) => sortable.option('disabled', false));
      }
    }
  }

  function createMoveEditor(item) {
    const select = document.createElement('select');
    select.className = 'boards-move-select';
    select.dataset.moveEditor = '1';
    select.dataset.itemId = String(item.id);
    select.dataset.currentGroup = String(item.group_id ?? '');
    const isChild = item.parent_item_id != null;
    const parentItem = isChild ? state.items.find((candidate) => String(candidate.id) === String(item.parent_item_id)) : null;
    const hasGroupMismatch = Boolean(parentItem && String(parentItem.group_id) !== String(item.group_id));
    select.setAttribute('aria-label', isChild
      ? (hasGroupMismatch ? `Reparar el grupo de ${item.name || 'el subelemento'} para igualarlo con su elemento principal` : `No se puede mover ${item.name || 'el subelemento'} a otro grupo mientras tenga un elemento principal`)
      : `Mover ${item.name || 'elemento'} y sus subelementos a otro grupo`);
    if (!isChild) select.title = 'Mover este elemento también mueve sus subelementos.';
    if (isChild) select.title = hasGroupMismatch
      ? 'Esta relación heredada usa grupos distintos. Repara moviendo el subelemento al grupo de su elemento principal.'
      : 'Quita primero la relación con el elemento principal para moverlo a otro grupo.';
    const current = document.createElement('option');
    current.value = String(item.group_id ?? '');
    current.textContent = 'Mover…';
    select.append(current);
    state.groups.forEach((group) => {
      if (isChild && (!hasGroupMismatch || String(group.id) !== String(parentItem.group_id))) return;
      if (String(group.id) === String(item.group_id)) return;
      const option = document.createElement('option');
      option.value = String(group.id);
      option.textContent = isChild ? `Reparar: mover al grupo de ${group.name || 'su elemento principal'}` : `Mover a ${group.name || 'grupo'}`;
      select.append(option);
    });
    select.disabled = !canEditBoard() || state.groups.length < 2;
    return select;
  }

  function createDetailsButton(item) {
    const button = makeElement('button', 'boards-row-details');
    button.type = 'button';
    button.dataset.openItemDetails = String(item.id);
    button.setAttribute('aria-label', `Abrir comentarios y detalles de ${item.name || 'elemento'}`);
    button.title = 'Comentarios y detalles';
    const icon = makeElement('i', 'fa-regular fa-comment-dots');
    icon.setAttribute('aria-hidden', 'true');
    button.append(icon);
    const commentCount = Number(item.comment_count || 0);
    if (commentCount > 0) {
      button.classList.add('has-comments');
      const count = makeElement('span', 'boards-row-comment-count', commentCount > 99 ? '99+' : String(commentCount));
      count.setAttribute('aria-label', `${commentCount} ${commentCount === 1 ? 'comentario' : 'comentarios'}`);
      button.append(count);
    }
    return button;
  }

  function createGroupSummaryRow(columns, groupItems) {
    const summaryTypes = new Set(['status', 'file', 'people', 'person', 'numbers', 'progress', 'timeline', 'tags', 'date']);
    const hasSummary = columns.some((column) => summaryTypes.has(columnType(column))
      || (columnType(column) === 'formula' && typeof column.options?.formula === 'string' && column.options.formula.trim()));
    if (!hasSummary) return null;
    const summaryItems = groupItems.filter((item) => item.parent_item_id == null);
    const row = makeElement('tr', 'boards-table-summary-row');
    row.append(makeElement('td', 'boards-table-summary-label'));
    row.append(makeElement('td', 'boards-table-summary-spacer'));
    columns.forEach((column) => {
      const cell = makeElement('td', 'boards-table-summary-cell');
      const type = columnType(column);
      if (type === 'status') {
        const options = parseOptions(column.options);
        const counts = new Map(options.map((option) => [String(option.value), 0]));
        let filled = 0;
        summaryItems.forEach((item) => {
          const value = getCellValue(item, column);
          if (value === null || value === undefined || String(value) === '') return;
          const key = String(value);
          counts.set(key, (counts.get(key) || 0) + 1);
          filled += 1;
        });
        if (!filled) {
          cell.append(makeElement('span', 'boards-summary-count', '—'));
        } else {
          const summaryOptions = options.slice();
          counts.forEach((count, value) => {
            if (count && !summaryOptions.some((option) => String(option.value) === value)) {
              summaryOptions.push({ value, label: value, color: '#8792a2' });
            }
          });
          const bar = makeElement('div', 'boards-summary-bar');
          bar.setAttribute('role', 'img');
          bar.setAttribute('aria-label', `Distribución de ${column.name || 'estado'}: ${Array.from(counts).filter(([, count]) => count).map(([value, count]) => `${summaryOptions.find((option) => String(option.value) === value)?.label || value}: ${count} de ${summaryItems.length}, ${summaryItems.length ? ((count / summaryItems.length) * 100).toFixed(1) : '0.0'}%`).join(', ')}`);
          summaryOptions.forEach((option) => {
            const count = counts.get(String(option.value)) || 0;
            if (!count) return;
            const segment = makeElement('span', 'boards-summary-segment');
            segment.style.width = `${(count / (summaryItems.length || 1)) * 100}%`;
            segment.style.backgroundColor = option.color || '#8792a2';
            segment.title = `${option.label || option.value} ${count}/${summaryItems.length}  ${summaryItems.length ? ((count / summaryItems.length) * 100).toFixed(1) : '0.0'}%`;
            segment.dataset.tooltip = segment.title;
            bar.append(segment);
          });
          cell.append(bar);
        }
      } else if (type === 'file') {
        const files = summaryItems.flatMap((item) => filesForItem(item).filter((file) => String(file.column_id) === String(column.id)));
        const count = makeElement('span', 'boards-summary-count', `${files.length} ${files.length === 1 ? 'archivo' : 'archivos'}`);
        cell.append(count);
        if (files.length) {
          const download = makeElement('button', 'boards-summary-download');
          download.type = 'button';
          download.dataset.downloadGroupFiles = String(summaryItems[0]?.group_id || '');
          download.dataset.fileIds = files.map((file) => String(file.file_id)).join(',');
          download.title = `Descargar ${files.length} ${files.length === 1 ? 'archivo' : 'archivos'} de ${column.name || 'esta columna'} en ZIP`;
          download.setAttribute('aria-label', download.title);
          download.innerHTML = '<i class="fa-solid fa-download" aria-hidden="true"></i><span>Descargar archivos</span>';
          cell.append(download);
        }
      } else if (type === 'people' || type === 'person') {
        const people = new Set(summaryItems.flatMap((item) => selectedIds(getCellValue(item, column)).map(String)));
        const list = makeElement('div', 'boards-summary-people');
        Array.from(people).slice(0, 5).forEach((id) => {
          const person = state.summaryPeople.get(id);
          const name = person?.name || `Persona ${id}`;
          const initials = personInitials(name);
          const avatar = makeElement('span', 'boards-summary-person', initials || id.slice(-2));
          avatar.title = name;
          avatar.setAttribute('aria-label', avatar.title);
          list.append(avatar);
        });
        if (people.size > 5) list.append(makeElement('span', 'boards-summary-count', `+${people.size - 5}`));
        list.append(makeElement('span', 'boards-summary-count', `${people.size} ${people.size === 1 ? 'persona' : 'personas'}`));
        cell.append(list);
      } else if (type === 'numbers' || (type === 'formula' && typeof column.options?.formula === 'string' && column.options.formula.trim())) {
        const values = summaryItems.map((item) => getCellValue(item, column)).filter((value) => value !== null && value !== undefined && value !== '').map(Number).filter(Number.isFinite);
        const selectedFunction = state.summaryFunctions[String(column.id)] || 'sum';
        const functionLabels = { sum: 'Suma', average: 'Promedio', median: 'Mediana', min: 'Mínimo', max: 'Máximo', count: 'Conteo' };
        const controls = makeElement('div', 'boards-summary-number-controls');
        const menuButton = makeElement('button', 'boards-summary-function-menu', '⋮');
        menuButton.type = 'button';
        menuButton.dataset.summaryFunctionToggle = String(column.id);
        menuButton.title = `Tipo de cálculo: ${functionLabels[selectedFunction] || 'Suma'}`;
        menuButton.setAttribute('aria-label', `Cambiar cálculo. Actual: ${functionLabels[selectedFunction] || 'Suma'}`);
        menuButton.setAttribute('aria-expanded', 'false');
        const menu = makeElement('div', 'boards-summary-function-menu-list');
        menu.hidden = true;
        [['sum', 'Suma'], ['average', 'Promedio'], ['median', 'Mediana'], ['min', 'Mínimo'], ['max', 'Máximo'], ['count', 'Conteo']].forEach(([value, label]) => {
          const option = makeElement('button', 'boards-summary-function-option', label);
          option.type = 'button';
          option.dataset.summaryFunctionOption = value;
          option.dataset.summaryColumn = String(column.id);
          if (value === selectedFunction) option.setAttribute('aria-current', 'true');
          menu.append(option);
        });
        controls.append(menuButton, menu);
        let result = '—';
        if (values.length) {
          const sorted = values.slice().sort((a, b) => a - b);
          const middle = Math.floor(sorted.length / 2);
          const results = {
            sum: values.reduce((sum, value) => sum + value, 0),
            average: values.reduce((sum, value) => sum + value, 0) / values.length,
            median: sorted.length % 2 ? sorted[middle] : (sorted[middle - 1] + sorted[middle]) / 2,
            min: sorted[0], max: sorted[sorted.length - 1], count: values.length
          };
          result = new Intl.NumberFormat('es-MX', { maximumFractionDigits: 2 }).format(results[selectedFunction] ?? results.sum);
        }
        const resultLabel = makeElement('span', 'boards-summary-count', result);
        resultLabel.classList.add('boards-summary-number-result');
        cell.append(resultLabel, controls);
      } else if (type === 'progress') {
        const values = summaryItems.map((item) => getCellValue(item, column)).filter((value) => value !== null && value !== undefined && value !== '').map(Number).filter(Number.isFinite).map((value) => Math.max(0, Math.min(100, value)));
        const average = values.length ? values.reduce((sum, value) => sum + value, 0) / values.length : 0;
        const progress = makeElement('div', 'boards-summary-progress');
        progress.setAttribute('role', 'img');
        progress.setAttribute('aria-label', `${Math.round(average)}% de progreso promedio del grupo`);
        const fill = makeElement('span', 'boards-summary-progress-fill');
        fill.style.width = `${average}%`;
        progress.append(fill);
        cell.append(progress, makeElement('span', 'boards-summary-count', values.length ? `${Math.round(average)}% promedio` : '—'));
      } else if (type === 'timeline' || type === 'date') {
        const ranges = summaryItems.map((item) => type === 'date'
          ? { start: dateOnly(getCellValue(item, column)), end: dateOnly(getCellValue(item, column)) }
          : dateRange(getCellValue(item, column))).filter((range) => range.start || range.end);
        if (!ranges.length) cell.append(makeElement('span', 'boards-summary-count', '—'));
        else {
          const starts = ranges.map((range) => range.start || range.end).filter(Boolean).sort();
          const ends = ranges.map((range) => range.end || range.start).filter(Boolean).sort();
          const start = starts[0];
          const end = ends[ends.length - 1];
          const rangeLabel = `${formatDate(start, { day: 'numeric', month: 'short' })} – ${formatDate(end, { day: 'numeric', month: 'short' })}`;
          if (type === 'date') {
            const summary = makeElement('span', 'boards-summary-count', `${ranges.length} ${ranges.length === 1 ? 'fecha' : 'fechas'} · ${rangeLabel}`);
            summary.title = `Rango de fechas con valor: ${rangeLabel}`;
            cell.append(summary);
          } else {
            cell.append(makeElement('span', 'boards-summary-count', rangeLabel));
            const track = makeElement('div', 'boards-summary-progress');
            const span = Math.max(1, new Date(`${end}T00:00:00`) - new Date(`${start}T00:00:00`));
            const elapsed = Math.max(0, Math.min(1, (Date.now() - new Date(`${start}T00:00:00`)) / span));
            const fill = makeElement('span', 'boards-summary-progress-fill');
            fill.style.width = `${Math.max(4, elapsed * 100)}%`;
            track.append(fill);
            cell.append(track);
          }
        }
      } else if (type === 'tags') {
        const options = parseOptions(column.options);
        const tagLabels = new Map(options.map((option) => [String(option.value), String(option.label || option.value)]));
        const tags = new Set(summaryItems.flatMap((item) => {
          const value = parseStoredValue(getCellValue(item, column));
          const values = Array.isArray(value) ? value : String(value ?? '').split(',');
          return values.map((tag) => {
            const raw = String(tag && typeof tag === 'object' ? (tag.label ?? tag.name ?? tag.value ?? '') : tag).trim();
            return tagLabels.get(raw) || raw;
          }).filter(Boolean);
        }));
        const list = makeElement('div', 'boards-summary-tags');
        Array.from(tags).slice(0, 4).forEach((tag) => list.append(makeElement('span', 'boards-summary-tag', tag)));
        if (tags.size > 4) list.append(makeElement('span', 'boards-summary-count', `+${tags.size - 4}`));
        if (!tags.size) list.append(makeElement('span', 'boards-summary-count', '—'));
        cell.append(list);
      }
      row.append(cell);
    });
    return row;
  }

  async function downloadFilesZip(button) {
    const fileIds = String(button.dataset.fileIds || '').split(',').map(Number).filter((id) => Number.isInteger(id) && id > 0);
    if (!fileIds.length || !state.board?.id) return;
    const original = button.innerHTML;
    button.disabled = true;
    button.innerHTML = '<i class="fa-solid fa-spinner fa-spin" aria-hidden="true"></i><span>Preparando ZIP…</span>';
    try {
      const response = await fetch(apiUrl('download_files_zip'), {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', Accept: 'application/zip, application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': csrfToken },
        body: JSON.stringify({ csrf_token: csrfToken, board_id: state.board.id, file_ids: fileIds })
      });
      if (!response.ok) {
        let error = {};
        try { error = await response.json(); } catch (_) { /* The server may return a plain HTTP error. */ }
        throw new Error(error.message || 'No se pudo preparar el archivo ZIP.');
      }
      const url = URL.createObjectURL(await response.blob());
      const link = document.createElement('a');
      link.href = url;
      link.download = `archivos-tablero-${state.board.id}.zip`;
      document.body.append(link);
      link.click();
      link.remove();
      window.setTimeout(() => URL.revokeObjectURL(url), 30000);
      setNotice('La descarga ZIP está lista.', 'success');
    } catch (error) {
      setNotice(errorMessage(error, 'No se pudieron descargar los archivos.'), 'error');
    } finally {
      button.disabled = false;
      button.innerHTML = original;
    }
  }

  function bindColumnResizing(table) {
    const storageKey = `totalgas-board-column-widths-${state.board?.id || ''}`;
    let widths = {};
    try {
      const saved = JSON.parse(localStorage.getItem(storageKey) || '{}');
      if (saved && typeof saved === 'object' && !Array.isArray(saved)) widths = saved;
    } catch (_) { /* Ignore unavailable or invalid local preferences. */ }

    const applyWidth = (key, columnIndex, width) => {
      const minWidth = key === 'item' ? 260 : 156;
      const nextWidth = Math.max(minWidth, Math.round(width));
      table.querySelectorAll(':scope > tbody > tr').forEach((row) => {
        const cell = row.children[columnIndex];
        if (!cell || cell.colSpan !== 1) return;
        cell.style.width = `${nextWidth}px`;
        cell.style.minWidth = `${nextWidth}px`;
        cell.style.maxWidth = `${nextWidth}px`;
      });
      widths[key] = nextWidth;
      try { localStorage.setItem(storageKey, JSON.stringify(widths)); } catch (_) { /* Resizing still works for this render. */ }
      return nextWidth;
    };

    table.querySelectorAll('.boards-group-columns th[data-resize-key]').forEach((header) => {
      const key = header.dataset.resizeKey;
      const columnIndex = Array.prototype.indexOf.call(header.parentElement.children, header);
      const savedWidth = Number(widths[key]);
      if (Number.isFinite(savedWidth) && savedWidth > 0) applyWidth(key, columnIndex, savedWidth);

      const handle = makeElement('button', 'boards-column-resize-handle');
      handle.type = 'button';
      handle.dataset.resizeKey = key;
      handle.dataset.resizeIndex = String(columnIndex);
      handle.setAttribute('role', 'separator');
      handle.setAttribute('aria-orientation', 'vertical');
      handle.setAttribute('aria-label', `Cambiar ancho de ${header.textContent.trim() || 'columna'}`);
      header.append(handle);

      handle.addEventListener('keydown', (event) => {
        if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') return;
        event.preventDefault();
        const current = Number(widths[key]) || header.getBoundingClientRect().width;
        applyWidth(key, columnIndex, current + (event.key === 'ArrowRight' ? 16 : -16));
      });
      handle.addEventListener('pointerdown', (event) => {
        if (event.button !== 0) return;
        event.preventDefault();
        const startX = event.clientX;
        const startWidth = Number(widths[key]) || header.getBoundingClientRect().width;
        table.classList.add('is-resizing-column');
        const move = (moveEvent) => applyWidth(key, columnIndex, startWidth + moveEvent.clientX - startX);
        const finish = () => {
          table.classList.remove('is-resizing-column');
          document.removeEventListener('pointermove', move);
          document.removeEventListener('pointerup', finish);
          document.removeEventListener('pointercancel', finish);
        };
        document.addEventListener('pointermove', move);
        document.addEventListener('pointerup', finish);
        document.addEventListener('pointercancel', finish);
      });
    });
  }

  function resetColumnMenuState() {
    state.columnMenuState = { filters: [], sort: null, groupBy: null, collapsedColumns: new Set() };
  }

  function makeColumnHeader(column) {
    const th = makeElement('th', 'boards-column-heading');
    th.scope = 'col';
    th.dataset.resizeKey = String(column.id);
    th.dataset.columnHeader = String(column.id);
    const collapsed = state.columnMenuState.collapsedColumns.has(String(column.id));
    th.classList.toggle('is-column-collapsed', collapsed);
    const title = makeElement('span', 'boards-column-heading-title', column.name || 'Columna');
    th.append(title);
    if (column.required) th.append(makeElement('span', 'boards-required-label', 'Requerido'));
    const trigger = makeElement('button', 'boards-column-menu-trigger', '⋮');
    trigger.type = 'button';
    trigger.dataset.openColumnMenu = String(column.id);
    trigger.setAttribute('aria-label', `Acciones de la columna ${column.name || ''}`);
    trigger.setAttribute('aria-haspopup', 'menu');
    trigger.setAttribute('aria-expanded', 'false');
    th.append(trigger);
    return th;
  }

  function closeColumnMenus() {
    document.querySelectorAll('[data-open-column-menu][aria-expanded="true"]').forEach((button) => button.setAttribute('aria-expanded', 'false'));
    document.querySelectorAll('.boards-column-menu').forEach((menu) => menu.remove());
  }

  function openColumnMenu(column, trigger) {
    if (trigger.getAttribute('aria-expanded') === 'true') {
      closeColumnMenus();
      trigger.focus();
      return;
    }
    closeColumnMenus();
    const th = trigger.closest('th');
    if (!th) return;
    const menu = makeElement('div', 'boards-column-menu');
    menu.setAttribute('role', 'menu');
    menu.setAttribute('aria-label', `Acciones de ${column.name || 'columna'}`);
    menu.dataset.columnMenuColumn = String(column.id);
    const addAction = (label, action, disabled = false, disabledReason = '') => {
      const button = makeElement('button', '', label);
      button.type = 'button';
      button.setAttribute('role', 'menuitem');
      button.dataset.columnMenuAction = action;
      button.disabled = disabled;
      if (disabledReason) button.title = disabledReason;
      menu.append(button);
    };
    addAction('Configuración', 'configure', !canManageStructure() || !['status', 'dropdown', 'tags'].includes(columnType(column)));
    addAction('Filtrar…', 'filter');
    addAction('Ordenar ascendente', 'sort-asc');
    addAction('Ordenar descendente', 'sort-desc');
    addAction(state.columnMenuState.collapsedColumns.has(String(column.id)) ? 'Mostrar columna' : 'Contraer', 'collapse');
    addAction('Agrupar por', 'group');
    menu.append(makeElement('hr'));
    addAction('Duplicar estructura', 'duplicate-structure', !canManageStructure());
    const cannotCopyData = ['people', 'person', 'board_relation', 'subtasks', 'dependency', 'file'].includes(columnType(column));
    addAction('Duplicar con datos', 'duplicate-data', !canManageStructure() || cannotCopyData,
      cannotCopyData ? 'Este tipo incluye relaciones o archivos que no se duplican automáticamente.' : 'Crea una copia con los valores actuales.');
    addAction('Agregar columna a la derecha', 'add-right', !canManageStructure());
    addAction('Cambiar tipo…', 'change-type', !canManageStructure());
    addAction('Renombrar', 'rename', !canManageStructure());
    addAction('Ocultar', 'hide');
    addAction('Eliminar', 'delete', !canManageStructure());
    document.body.append(menu);
    const triggerRect = trigger.getBoundingClientRect();
    const menuRect = menu.getBoundingClientRect();
    const viewportPadding = 8;
    const left = Math.max(viewportPadding, Math.min(triggerRect.left, window.innerWidth - menuRect.width - viewportPadding));
    let top = triggerRect.bottom - 2;
    if (top + menuRect.height > window.innerHeight - viewportPadding) top = triggerRect.top - menuRect.height + 2;
    top = Math.max(viewportPadding, Math.min(top, window.innerHeight - menuRect.height - viewportPadding));
    menu.style.left = `${left}px`;
    menu.style.right = 'auto';
    menu.style.top = `${top}px`;
    trigger.setAttribute('aria-expanded', 'true');
    menu.querySelector('button:not(:disabled)')?.focus();
  }

  async function runColumnMenuAction(action, column, trigger) {
    const id = String(column.id);
    if (action === 'configure') { openLabelsEditor(column); return; }
    if (action === 'filter') {
      const input = window.prompt(`Filtrar «${column.name}» (deja vacío para quitar el filtro):`);
      if (input === null) return;
      state.columnMenuState.filters = state.columnMenuState.filters.filter((filter) => String(filter.column_id) !== id);
      if (input.trim()) state.columnMenuState.filters.push({ column_id: id, operator: 'contains', value: input.trim() });
      renderActiveView(); return;
    }
    if (action === 'sort-asc' || action === 'sort-desc') {
      state.columnMenuState.sort = { columnId: id, direction: action === 'sort-desc' ? 'desc' : 'asc' };
      renderActiveView(); return;
    }
    if (action === 'collapse') {
      if (state.columnMenuState.collapsedColumns.has(id)) state.columnMenuState.collapsedColumns.delete(id);
      else state.columnMenuState.collapsedColumns.add(id);
      renderActiveView(); return;
    }
    if (action === 'group') {
      state.columnMenuState.groupBy = state.columnMenuState.groupBy === id ? null : id;
      setNotice(state.columnMenuState.groupBy ? `Agrupación temporal por «${column.name}» seleccionada.` : 'Agrupación temporal quitada.', 'success');
      renderActiveView(); return;
    }
    if (action === 'rename') {
      els.createColumnForm.reset();
      window.setTimeout(() => {
        state.columnDialogAction = { type: 'rename', columnId: id };
        document.getElementById('createColumnTitle').textContent = 'Renombrar columna';
        document.getElementById('newColumnName').value = column.name || '';
        document.getElementById('columnTypeField').classList.add('d-none');
        document.getElementById('columnOptionsField').classList.add('d-none');
        document.getElementById('columnRatingField').classList.add('d-none');
        els.createColumnForm.querySelector('[type="submit"]').textContent = 'Guardar nombre';
        openDialog(els.createColumnDialog, document.getElementById('newColumnName'));
      }, 0);
      return;
    }
    if (action === 'duplicate-structure' || action === 'duplicate-data') {
      const mode = action === 'duplicate-data';
      if (mode && ['people', 'person', 'board_relation', 'subtasks', 'dependency', 'file'].includes(columnType(column))) {
        throw new Error('Este tipo usa datos relacionados que no se pueden duplicar automáticamente. Puedes duplicar su estructura.');
      }
      await post(apiUrl('duplicate_column'), { board_id: state.board.id, column_id: column.id, copy_data: mode });
      await loadBoard(state.board.id, true);
      setNotice(mode ? 'Columna y datos duplicados.' : 'Estructura de columna duplicada.', 'success');
      return;
    }
    if (action === 'add-right') {
      els.createColumnForm.reset();
      window.setTimeout(() => {
        state.insertAfterColumnId = id;
        document.getElementById('createColumnTitle').textContent = 'Agregar columna a la derecha';
        els.createColumnForm.querySelector('[type="submit"]').textContent = 'Agregar columna';
        openDialog(els.createColumnDialog);
      }, 0);
      return;
    }
    if (action === 'change-type') {
      els.createColumnForm.reset();
      window.setTimeout(() => {
        const typeSelect = document.getElementById('newColumnType');
        if (!typeSelect) {
          setNotice('No se encontró el selector de tipo de columna. Recarga el tablero e inténtalo de nuevo.');
          return;
        }
        state.columnDialogAction = { type: 'change-type', columnId: id, originalOptions: parseOptions(column.options) };
        document.getElementById('createColumnTitle').textContent = 'Cambiar tipo de columna';
        document.getElementById('columnNameField').classList.add('d-none');
        els.newColumnName.value = column.name || '';
        typeSelect.value = column.type || 'text';
        document.getElementById('newColumnFormula').value = typeof column.options?.formula === 'string' ? column.options.formula : '';
        const labelOptions = parseOptions(column.options).map((option) => option.label);
        els.newColumnOptions.value = labelOptions.join('\n');
        if (column.type === 'rating' && column.options && typeof column.options === 'object') {
          document.getElementById('newColumnRatingDisplay').value = column.options.display || 'stars';
        }
        typeSelect.dispatchEvent(new Event('change'));
        els.createColumnForm.querySelector('[type="submit"]').textContent = 'Revisar conversión';
        openDialog(els.createColumnDialog, typeSelect);
      }, 0);
      return;
    }
    if (action === 'hide') {
      const hidden = new Set(state.viewConfig.hidden_column_ids || []); hidden.add(id);
      state.viewConfig.hidden_column_ids = [...hidden]; markViewModified(); renderActiveView(); return;
    }
    if (action === 'delete') {
      await runRecycleAction(recycleAction(`Eliminar columna ${column.name || ''}`, 'column', column.id, 'trash', state.board?.id));
      return;
    }
  }

  function renderTable() {
    itemSortables.forEach((sortable) => sortable.destroy());
    itemSortables = [];
    columnSortables.forEach((sortable) => sortable.destroy());
    columnSortables = [];
    const query = boardSearchValue().trim().toLocaleLowerCase();
    const filteredItems = getFilteredItems();
    const columns = orderedColumns();
    const visibleCount = filteredItems.length;
    updateItemCount(visibleCount);
    groupSortable?.destroy();
    groupSortable = null;
    els.boardTableContainer.replaceChildren();
    const table = document.createElement('table');
    table.className = 'boards-table';
    table.setAttribute('aria-label', `Elementos de ${state.board?.name || 'tablero'}`);

    const createColumnRow = (group, groupItems) => {
      const row = makeElement('tr', 'boards-group-columns');
      const selectHead = makeElement('th', 'boards-select-head');
      selectHead.scope = 'col';
      if (canEditBoard() && groupItems.length) {
        const checkbox = document.createElement('input');
        checkbox.type = 'checkbox';
        checkbox.dataset.selectGroup = String(group.id);
        checkbox.setAttribute('aria-label', `Seleccionar elementos del grupo ${group.name || 'sin nombre'}`);
        const selected = groupItems.filter((item) => state.selectedItemIds.has(String(item.id))).length;
        checkbox.checked = selected === groupItems.length;
        checkbox.indeterminate = selected > 0 && selected < groupItems.length;
        selectHead.append(checkbox);
      }
      row.append(selectHead);
      const itemHead = makeElement('th', 'boards-item-head', 'Elemento');
      itemHead.scope = 'col';
      itemHead.dataset.resizeKey = 'item';
      row.append(itemHead);
      columns.forEach((column) => {
        row.append(makeColumnHeader(column));
      });
      return row;
    };

    state.groups.forEach((group) => {
      const groupItems = orderItemsByHierarchy(filteredItems.filter((item) => String(item.group_id) === String(group.id)));
      if (query && !groupItems.length) return;
      const tbody = document.createElement('tbody');
      tbody.className = 'boards-group-body';
      tbody.dataset.groupBody = String(group.id);
      tbody.append(createGroupRow(group, groupItems.length, columns.length));
      if (state.collapsedGroups.has(String(group.id))) {
        const summaryRow = createGroupSummaryRow(columns, groupItems);
        if (summaryRow) tbody.append(summaryRow);
        table.append(tbody);
        return;
      }
      tbody.append(createColumnRow(group, groupItems));
      if (!groupItems.length) {
        if (query || state.filters.length || !canEditBoard()) {
          const emptyRow = makeElement('tr', 'boards-empty-group-row');
          const emptyCell = makeElement('td', '', query || state.filters.length ? 'No hay coincidencias en este grupo.' : 'Este grupo todavía no tiene elementos.');
          emptyCell.colSpan = columns.length + 2;
          emptyRow.append(emptyCell);
          tbody.append(emptyRow);
        }
      }
      const visibleItemIds = new Set(groupItems.map((item) => String(item.id)));
      const childrenByParent = new Map();
      groupItems.forEach((item) => {
        const parentId = item.parent_item_id == null ? '' : String(item.parent_item_id);
        if (!parentId || !visibleItemIds.has(parentId)) return;
        if (!childrenByParent.has(parentId)) childrenByParent.set(parentId, []);
        childrenByParent.get(parentId).push(item);
      });
      const renderItemRow = (item) => {
        const row = document.createElement('tr');
        const isChild = item.parent_item_id != null;
        row.className = `boards-item-row${isChild ? ' is-child-row' : ''}${childrenByParent.has(String(item.id)) ? ' has-child-rows' : ''}`;
        row.dataset.itemRow = '1';
        row.dataset.openItemDetails = String(item.id);
        if (isChild) row.dataset.parentItemId = String(item.parent_item_id);
        row.tabIndex = 0;
        row.draggable = false;
        row.setAttribute('aria-label', `Abrir detalles de ${item.name || 'elemento'}`);
        row.style.setProperty('--group-color', safeGroupColor(group.color));
        const selectCell = makeElement('td', 'boards-select-cell');
        if (canEditBoard()) {
          const checkbox = document.createElement('input');
          checkbox.type = 'checkbox';
          checkbox.dataset.selectItem = String(item.id);
          checkbox.checked = state.selectedItemIds.has(String(item.id));
          checkbox.setAttribute('aria-label', `Seleccionar ${item.name || 'elemento'}`);
          selectCell.append(checkbox);
        }
        row.append(selectCell);
        const nameCell = document.createElement('th');
        nameCell.scope = 'row';
        nameCell.className = 'boards-item-name';
        nameCell.draggable = !window.Sortable && canEditBoard() && item.parent_item_id == null;
        nameCell.append(createTableItemName(item));
        row.append(nameCell);
        columns.forEach((column) => {
          const cell = document.createElement('td');
          cell.dataset.columnCell = String(column.id);
          cell.classList.toggle('is-column-collapsed', state.columnMenuState.collapsedColumns.has(String(column.id)));
          if (columnType(column) === 'date') cell.classList.add('boards-date-cell');
          if (['status', 'dropdown'].includes(columnType(column))) cell.dataset.statusTone = statusTone(column, getCellValue(item, column));
          if (columnType(column) === 'status') {
            const chosen = parseOptions(column.options).find((entry) => entry.value === String(getCellValue(item, column) ?? ''));
            if (chosen) cell.style.setProperty('--status-color', chosen.color);
          }
          cell.append(createCellEditor(item, column, getCellValue(item, column)));
          row.append(cell);
        });
        return row;
      };
      const makeChildPanel = (parent, children) => {
        const panelRow = makeElement('tr', 'boards-subitems-panel-row');
        panelRow.dataset.childrenOf = String(parent.id);
        const panelCell = document.createElement('td');
        panelCell.colSpan = columns.length + 2;
        const panel = makeElement('div', 'boards-subitems-panel');
        panel.setAttribute('role', 'group');
        panel.setAttribute('aria-label', `Subelementos de ${parent.name || 'elemento'}`);
        const innerScroll = makeElement('div', 'boards-subitems-scroll');
        const innerTable = document.createElement('table');
        innerTable.className = 'boards-table boards-subitems-table';
        innerTable.setAttribute('aria-label', `Subelementos de ${parent.name || 'elemento'}`);
        const head = document.createElement('thead');
        const headRow = document.createElement('tr');
        const selectHead = makeElement('th', 'boards-select-head');
        selectHead.scope = 'col';
        headRow.append(selectHead);
        const itemHead = makeElement('th', 'boards-item-head', 'Elemento');
        itemHead.scope = 'col';
        headRow.append(itemHead);
        columns.forEach((column) => {
          headRow.append(makeColumnHeader(column));
        });
        head.append(headRow);
        innerTable.append(head);
        const childBody = document.createElement('tbody');
        children.forEach((child) => {
          childBody.append(renderItemRow(child));
          const grandchildren = childrenByParent.get(String(child.id)) || [];
          if (grandchildren.length) childBody.append(makeChildPanel(child, grandchildren));
        });
        if (canEditBoard()) {
          const addRow = makeElement('tr', 'boards-subitem-add-row');
          const addCell = document.createElement('td');
          addCell.colSpan = columns.length + 2;
          const add = makeElement('button', 'boards-subitem-add', 'Agregar subelemento');
          add.type = 'button';
          add.dataset.addSubitem = String(parent.id);
          add.prepend(makeElement('i', 'fa-solid fa-plus'));
          addCell.append(add);
          addRow.append(addCell);
          childBody.append(addRow);
        }
        innerTable.append(childBody);
        innerScroll.append(innerTable);
        panel.append(innerScroll);
        panelCell.append(panel);
        panelRow.append(panelCell);
        return panelRow;
      };
      const roots = groupItems.filter((item) => item.parent_item_id == null || !visibleItemIds.has(String(item.parent_item_id)));
      const groupedByColumn = state.columnMenuState.groupBy
        ? state.columns.find((column) => String(column.id) === String(state.columnMenuState.groupBy))
        : null;
      const sections = new Map();
      roots.forEach((item) => {
        const raw = groupedByColumn ? getCellValue(item, groupedByColumn) : '';
        const key = raw == null || raw === '' ? 'Sin valor' : stringifyValue(raw);
        if (!sections.has(key)) sections.set(key, []);
        sections.get(key).push(item);
      });
      sections.forEach((sectionItems, sectionName) => {
        if (groupedByColumn) {
          const heading = makeElement('tr', 'boards-ephemeral-group-row');
          const label = makeElement('th', '', `${groupedByColumn.name}: ${sectionName}`);
          label.scope = 'rowgroup';
          label.colSpan = columns.length + 2;
          heading.append(label);
          tbody.append(heading);
        }
        sectionItems.forEach((item) => {
          tbody.append(renderItemRow(item));
          const children = childrenByParent.get(String(item.id)) || [];
          if (children.length) tbody.append(makeChildPanel(item, children));
        });
      });
      if (canEditBoard() && !query && !state.filters.length && !state.columnMenuState.filters.length && !state.columnMenuState.sort && !state.columnMenuState.groupBy) {
        const addRow = makeElement('tr', 'boards-add-row');
        const addCell = document.createElement('td');
        addCell.colSpan = columns.length + 2;
        if (state.inlineAddGroupId === String(group.id)) {
          const form = makeElement('form', 'boards-inline-add-form');
          form.dataset.inlineAddForm = String(group.id);
          const input = document.createElement('input');
          input.type = 'text';
          input.name = 'name';
          input.maxLength = 500;
          input.required = true;
          input.placeholder = 'Nombre del elemento';
          input.setAttribute('aria-label', `Nuevo elemento en ${group.name || 'grupo'}`);
          const save = makeElement('button', 'boards-inline-add-save', 'Agregar');
          save.type = 'submit';
          const cancel = makeElement('button', 'boards-inline-add-cancel', 'Cancelar');
          cancel.type = 'button';
          cancel.dataset.cancelInlineAdd = '1';
          form.append(input, save, cancel);
          addCell.append(form);
        } else {
          const add = makeElement('button', '', 'Agregar elemento');
          add.type = 'button';
          add.dataset.inlineAddGroup = String(group.id);
          add.prepend(makeElement('i', 'fa-solid fa-plus'));
          addCell.append(add);
        }
        addRow.append(addCell);
        tbody.append(addRow);
      }
      const summaryRow = createGroupSummaryRow(columns, groupItems);
      if (summaryRow) tbody.append(summaryRow);
      table.append(tbody);
    });

    if (!state.groups.length) {
      const tbody = document.createElement('tbody');
      const emptyRow = document.createElement('tr');
      const emptyCell = document.createElement('td');
      emptyCell.colSpan = columns.length + 2;
      emptyCell.className = 'boards-table-empty';
      emptyCell.textContent = canManageStructure() ? 'Crea un grupo para empezar a agregar elementos.' : 'Este tablero todavía no tiene grupos.';
      emptyRow.append(emptyCell);
      tbody.append(emptyRow);
      table.append(tbody);
    }
    els.boardTableContainer.append(table);
    bindColumnResizing(table);
    syncGroupHeadingWidths();
    if (window.Sortable && canManageStructure() && !columnOrderSaving && !query && !state.filters.length
      && !state.columnMenuState.filters.length && !state.columnMenuState.sort && !state.columnMenuState.groupBy) {
      table.querySelectorAll('tr.boards-group-columns').forEach((headerRow) => {
        const headers = headerRow.querySelectorAll('th[data-column-header]');
        if (headers.length < 2) return;
        columnSortables.push(window.Sortable.create(headerRow, {
          draggable: 'th[data-column-header]',
          handle: '.boards-column-heading-title',
          filter: '.boards-column-menu-trigger',
          preventOnFilter: false,
          animation: 180,
          forceFallback: true,
          fallbackOnBody: true,
          fallbackTolerance: 4,
          touchStartThreshold: 5,
          ghostClass: 'boards-column-sortable-ghost',
          chosenClass: 'boards-column-sortable-chosen',
          onEnd: () => {
            const visibleOrder = [...headerRow.querySelectorAll('th[data-column-header]')]
              .map((header) => String(header.dataset.columnHeader));
            const priorVisibleOrder = [...orderedColumns().map((column) => String(column.id))];
            if (visibleOrder.length !== priorVisibleOrder.length
              || visibleOrder.every((id, index) => id === priorVisibleOrder[index])) return;
            const previousOrder = orderedColumns(true).map((column) => String(column.id));
            const nextOrder = orderedColumns(true).map((column) => String(column.id));
            const visibleSet = new Set(priorVisibleOrder);
            let visibleIndex = 0;
            const reordered = nextOrder.map((id) => visibleSet.has(id) ? visibleOrder[visibleIndex++] : id);
            state.viewConfig.column_order = reordered;
            renderColumnControls();
            renderActiveView();
            void saveColumnOrder(reordered, previousOrder);
          }
        }));
      });
    }
    if (window.Sortable && canEditBoard() && !query && !state.filters.length && !state.columnMenuState.filters.length && !state.columnMenuState.sort && !state.columnMenuState.groupBy) {
      table.querySelectorAll(':scope > tbody[data-group-body]').forEach((body) => {
        itemSortables.push(window.Sortable.create(body, {
          group: 'board-root-items',
          draggable: 'tr.boards-item-row:not(.is-child-row)',
          handle: '.boards-item-name',
          filter: '.boards-item-name-form, .boards-item-name-form *, .boards-item-subtask-add, [data-recycle-type], .boards-select-cell, .boards-select-cell *',
          preventOnFilter: false,
          animation: 180, forceFallback: true, fallbackOnBody: true, fallbackTolerance: 4,
          ghostClass: 'boards-sortable-ghost',
          disabled: itemOrderSaving,
          onStart: (event) => {
            const currentId = event.item.dataset.openItemDetails;
            const current = state.items.find((item) => String(item.id) === currentId);
            // A row move is persisted as one atomic item operation. Moving a
            // selection would require sequential writes with stale row versions.
            event.item._movingItems = current ? [current] : [];
            const panel = event.item.nextElementSibling;
            if (panel?.dataset.childrenOf === event.item.dataset.openItemDetails) {
              event.item._childPanel = panel;
              panel.hidden = true;
            }
            state.suppressItemClickUntil = Date.now() + 1000;
          },
          onMove: (event) => {
            if (event.related.matches('.boards-group-row, .boards-group-columns')) return false;
            if (event.related.matches('.boards-add-row, .boards-table-summary-row')) return event.willInsertAfter ? false : -1;
          },
          onEnd: (event) => {
            const panel = event.item._childPanel;
            if (panel) { event.item.after(panel); panel.hidden = false; delete event.item._childPanel; }
            [event.from, event.to].forEach((body) => {
              [...body.children].filter((row) => row.dataset.childrenOf).forEach((childPanel) => {
                const parent = [...body.children].find((row) => row.dataset.openItemDetails === childPanel.dataset.childrenOf);
                if (parent) parent.after(childPanel);
              });
            });
            state.suppressItemClickUntil = Date.now() + 800;
            const roots = [...event.to.children].filter((row) => row.matches('tr.boards-item-row:not(.is-child-row)'));
            const movingItems = (event.item._movingItems || []).filter(Boolean);
            delete event.item._movingItems;
            const movingIds = new Set(movingItems.map((item) => String(item.id)));
            const position = roots.slice(0, roots.indexOf(event.item)).filter((row) => !movingIds.has(row.dataset.openItemDetails)).length;
            const item = state.items.find((candidate) => String(candidate.id) === event.item.dataset.openItemDetails);
            if (!item || position < 0) { renderActiveView(); return; }
            if (event.from === event.to && event.oldIndex === event.newIndex) return;
            void saveSortableItem(item, event.to.dataset.groupBody, position, movingItems);
          }
        }));
      });
    }
    if (window.Sortable && canEditBoard() && state.groups.length > 1) {
      groupSortable = window.Sortable.create(table, {
        animation: 180,
        easing: 'cubic-bezier(0.2, 0, 0, 1)',
        draggable: 'tbody.boards-group-body',
        handle: '.boards-group-heading',
        filter: '.boards-group-meta button, .boards-group-meta a',
        preventOnFilter: false,
        ghostClass: 'boards-group-sortable-ghost',
        chosenClass: 'boards-group-sortable-chosen',
        dragClass: 'boards-group-sortable-drag',
        forceFallback: true,
        fallbackOnBody: true,
        fallbackTolerance: 4,
        touchStartThreshold: 5,
        swapThreshold: 0.65,
        onStart: (event) => {
          state.draggedGroupId = event.item.dataset.groupBody;
          state.previousGroupOrder = [...state.groups];
          state.suppressGroupClickUntil = Date.now() + 1000;
        },
        onEnd: (event) => {
          const groupIds = [...table.querySelectorAll(':scope > tbody[data-group-body]')].map((body) => body.dataset.groupBody);
          const previous = state.previousGroupOrder || [...state.groups];
          const changed = groupIds.some((id, index) => id !== String(previous[index]?.id));
          state.draggedGroupId = '';
          state.previousGroupOrder = null;
          if (changed) {
            state.suppressGroupClickUntil = Date.now() + 800;
            void saveGroupOrder(groupIds, previous);
          }
        }
      });
    }
    requestAnimationFrame(() => {
      table.querySelectorAll('td[data-status-tone] .boards-status-select').forEach((select) => {
        const cell = select.closest('td');
        if (cell) select.style.height = `${cell.getBoundingClientRect().height}px`;
      });
    });
    els.boardTableStatus.hidden = state.groups.length > 0;
    els.boardTableStatus.textContent = state.groups.length ? '' : 'Agrega un grupo para organizar los elementos de este tablero.';
    loadSummaryPeople();
    updateSelectionBar();
  }

  function loadSummaryPeople() {
    const boardId = Number(state.board?.id);
    if (!boardId) return;
    const peopleColumns = state.columns.filter((column) => ['people', 'person'].includes(columnType(column)));
    const assignedIds = Array.from(new Set(state.items.flatMap((item) => peopleColumns.flatMap((column) => selectedIds(getCellValue(item, column)).map(String)))));
    const missing = assignedIds.filter((id) => !state.summaryPeople.has(id) && !state.summaryPeopleRequested.has(id));
    if (!missing.length) return;
    const batch = missing.slice(0, 100);
    batch.forEach((id) => state.summaryPeopleRequested.add(id));
    request(`${apiUrl('users')}?board_id=${encodeURIComponent(boardId)}&ids=${encodeURIComponent(batch.join(','))}`)
      .then((result) => {
        if (Number(state.board?.id) !== boardId) return;
        (Array.isArray(result.data) ? result.data : []).forEach((person) => state.summaryPeople.set(String(person.id), person));
        renderBoardSearchColumns();
        renderTable();
      })
      .catch(() => {});
    if (missing.length > batch.length) {
      const rest = missing.slice(batch.length);
      window.setTimeout(() => {
        if (Number(state.board?.id) !== boardId) return;
        rest.forEach((id) => state.summaryPeopleRequested.delete(id));
        loadSummaryPeople();
      }, 0);
    }
  }

  function updateItemCount(visibleCount) {
    const exportBoard = document.getElementById('exportWholeBoard');
    if (exportBoard) exportBoard.disabled = !state.board || state.items.length === 0 || exportBoard.dataset.exporting === '1';
    const hasConditions = Boolean(boardSearchValue().trim()) || state.filters.length > 0;
    els.boardItemCount.textContent = hasConditions
      ? `${visibleCount} de ${state.items.length} elementos`
      : `${state.items.length} ${state.items.length === 1 ? 'elemento' : 'elementos'}`;
    els.boardFilterCount.textContent = state.filters.length ? String(state.filters.length) : '';
    els.boardFilterCount.hidden = state.filters.length === 0;
  }

  async function exportWholeBoardToExcel() {
    if (!state.board || !state.items.length) return;
    const boardId = state.board.id;
    const boardName = state.board.name || 'Tablero';
    const button = document.getElementById('exportWholeBoard');
    if (button) {
      button.dataset.exporting = '1';
      button.disabled = true;
    }
    try {
      const response = await fetch(apiUrl('export_board'), {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrfToken, Accept: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet, application/json' },
        body: JSON.stringify({ board_id: boardId, csrf_token: csrfToken })
      });
      const blob = await response.blob();
      if (!response.ok || !String(response.headers.get('content-type') || '').includes('spreadsheetml')) {
        let message = `Error del servidor (HTTP ${response.status}).`;
        try { const payload = JSON.parse(await blob.text()); message = payload.message || payload.error?.message || message; } catch (error) {}
        throw new Error(message);
      }
      const safeName = String(boardName || 'tablero').replace(/[\\/:*?"<>|]+/g, '-').trim() || 'tablero';
      const url = URL.createObjectURL(blob);
      const link = document.createElement('a');
      link.href = url;
      link.download = `${safeName}-completo.xlsx`;
      document.body.append(link);
      link.click();
      link.remove();
      window.setTimeout(() => URL.revokeObjectURL(url), 1000);
      setNotice('Archivo de Excel descargado.', 'success');
    } catch (error) {
      setNotice(errorMessage(error), 'error');
    } finally {
      if (button) {
        delete button.dataset.exporting;
        button.disabled = !state.board || state.items.length === 0;
      }
    }
  }

  function updateSelectionBar() {
    const bar = document.getElementById('boardSelectionBar');
    const count = document.getElementById('boardSelectionCount');
    const target = document.getElementById('bulkMoveGroup');
    const move = document.getElementById('bulkMoveItems');
    if (!bar || !count || !target || !move) return;
    const validIds = new Set(state.items.map((item) => String(item.id)));
    state.selectedItemIds.forEach((id) => { if (!validIds.has(id)) state.selectedItemIds.delete(id); });
    const total = state.selectedItemIds.size;
    const selectedItems = state.items.filter((item) => state.selectedItemIds.has(String(item.id)));
    const selectedRoots = new Set(selectedItems.filter((item) => item.parent_item_id == null).map((item) => String(item.id)));
    const itemsById = new Map(state.items.map((item) => [String(item.id), item]));
    const blockedChildren = selectedItems.filter((item) => {
      let parentId = item.parent_item_id == null ? '' : String(item.parent_item_id);
      const visited = new Set();
      while (parentId && !visited.has(parentId)) {
        if (selectedRoots.has(parentId)) return false;
        visited.add(parentId);
        parentId = itemsById.get(parentId)?.parent_item_id == null ? '' : String(itemsById.get(parentId).parent_item_id);
      }
      return Boolean(item.parent_item_id != null);
    });
    bar.hidden = total === 0 || !canEditBoard();
    count.textContent = `${total} ${total === 1 ? 'elemento seleccionado' : 'elementos seleccionados'}`;
    const previous = target.value;
    target.replaceChildren();
    const prompt = makeElement('option', '', 'Mover a otro grupo');
    prompt.value = '';
    target.append(prompt);
    state.groups.forEach((group) => {
      const option = makeElement('option', '', group.name || 'Grupo sin nombre');
      option.value = String(group.id);
      target.append(option);
    });
    if (state.groups.some((group) => String(group.id) === previous)) target.value = previous;
    move.disabled = state.bulkMoveInFlight || !target.value || !total || blockedChildren.length > 0;
    move.title = blockedChildren.length ? 'Quita la relación principal antes de mover un subelemento por separado.' : 'Mover elementos raíz también mueve sus subelementos.';
    target.disabled = state.bulkMoveInFlight;
    document.getElementById('clearSelection').disabled = state.bulkMoveInFlight;
    const bulkDelete = document.getElementById('bulkTrashItems');
    if (bulkDelete) bulkDelete.disabled = state.bulkMoveInFlight || !total || blockedChildren.length > 0;
    const exportSelected = document.getElementById('exportSelectedItems');
    if (exportSelected) exportSelected.disabled = state.bulkMoveInFlight || !total;
    els.boardTableContainer.querySelectorAll('[data-select-item], [data-select-group]').forEach((checkbox) => { checkbox.disabled = state.bulkMoveInFlight; });
    els.boardTableContainer.querySelectorAll('[data-select-group]').forEach((checkbox) => {
      const groupItems = getFilteredItems().filter((item) => String(item.group_id) === checkbox.dataset.selectGroup);
      const selected = groupItems.filter((item) => state.selectedItemIds.has(String(item.id))).length;
      checkbox.checked = groupItems.length > 0 && selected === groupItems.length;
      checkbox.indeterminate = selected > 0 && selected < groupItems.length;
    });
  }

  async function exportSelectedItemsToExcel() {
    if (!state.board || !state.selectedItemIds.size) return;
    const boardName = state.board.name || 'Tablero';
    const compareBoardOrder = (a, b) => Number(a.sort_order || 0) - Number(b.sort_order || 0) || Number(a.id) - Number(b.id);
    const orderedItems = state.groups.flatMap((group) => orderItemsByHierarchy(
      state.items.filter((item) => String(item.group_id) === String(group.id)), compareBoardOrder
    ));
    const orderedIds = new Set(orderedItems.map((item) => String(item.id)));
    orderedItems.push(...state.items.filter((item) => !orderedIds.has(String(item.id))));
    const selected = orderedItems.filter((item) => state.selectedItemIds.has(String(item.id)));
    if (!selected.length) return;
    const columns = state.columns.filter((column) => !['subtasks', 'dependency'].includes(columnType(column)));
    const exportColumns = [
      { kind: 'name', name: 'Elemento', type: 'name', options: {} },
      ...columns.flatMap((column) => {
        const maxFiles = columnType(column) === 'file'
          ? Math.max(0, ...selected.map((item) => filesForItem(item).filter((file) => String(file.column_id || '') === String(column.id)).length))
          : 0;
        const metadata = { type: columnType(column), options: parseOptions(column.options) };
        if (maxFiles <= 1) return [{ kind: 'column', column, fileIndex: 0, name: column.name || 'Columna sin nombre', ...metadata }];
        return Array.from({ length: maxFiles }, (_, index) => ({ kind: 'column', column, fileIndex: index, name: `${column.name || 'Archivo'} ${index + 1}`, ...metadata }));
      })
    ];
    const headers = exportColumns.map((column) => column.name);
    const rowGroups = selected.map((item) => {
      const group = state.groups.find((candidate) => String(candidate.id) === String(item.group_id));
      return { name: group?.name || 'Sin grupo', color: safeGroupColor(group?.color) };
    });
    const rows = selected.map((item) => {
      return exportColumns.map((exportColumn) => {
        if (exportColumn.kind === 'name') return item.name || 'Elemento sin nombre';
        if (columnType(exportColumn.column) === 'file') {
          const file = filesForItem(item).filter((entry) => String(entry.column_id || '') === String(exportColumn.column.id))[exportColumn.fileIndex];
          if (!file) return '';
          return { text: file.name || file.original_name || `Archivo ${file.file_id}`, url: new URL(fileEndpoint(file), window.location.href).href };
        }
        return getCellValue(item, exportColumn.column);
      });
    });
    const button = document.getElementById('exportSelectedItems');
    if (button) button.disabled = true;
    try {
      const response = await fetch(apiUrl('export_selection'), {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrfToken, Accept: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet, application/json' },
        body: JSON.stringify({
          board_id: state.board.id,
          board_name: boardName,
          columns: headers,
          column_meta: exportColumns.map(({ type, options }) => ({ type, options })),
          rows,
          row_groups: rowGroups
        })
      });
      const blob = await response.blob();
      if (!response.ok || !String(response.headers.get('content-type') || '').includes('spreadsheetml')) {
        let message = `Error del servidor (HTTP ${response.status}).`;
        try { const payload = JSON.parse(await blob.text()); message = payload.message || payload.error?.message || message; } catch (error) {}
        throw new Error(message);
      }
      const url = URL.createObjectURL(blob);
      const link = document.createElement('a');
      const safeName = String(boardName || 'tablero').replace(/[\\/:*?"<>|]+/g, '-').trim() || 'tablero';
      link.href = url;
      link.download = `${safeName}-seleccion.xlsx`;
      document.body.append(link);
      link.click();
      link.remove();
      window.setTimeout(() => URL.revokeObjectURL(url), 1000);
      setNotice('Archivo de Excel descargado.', 'success');
    } catch (error) {
      setNotice(errorMessage(error), 'error');
    } finally {
      if (button) button.disabled = state.bulkMoveInFlight || !state.selectedItemIds.size;
    }
  }

  function columnType(column) {
    return String(column?.type || '').toLowerCase();
  }

  function dateOnly(value) {
    if (value && typeof value === 'object') {
      return dateOnly(value.start_date ?? value.start ?? value.from ?? value.date ?? value.value ?? '');
    }
    const match = String(value ?? '').match(/\d{4}-\d{2}-\d{2}/);
    return match ? match[0] : '';
  }

  function dateRange(value) {
    if (value && typeof value === 'object' && !Array.isArray(value)) {
      return {
        start: dateOnly(value.start_date ?? value.start ?? value.from ?? value.date ?? value.value ?? ''),
        end: dateOnly(value.end_date ?? value.end ?? value.to ?? value.date ?? value.value ?? '')
      };
    }
    const date = dateOnly(value);
    return { start: date, end: date };
  }

  function localDate(date) {
    return date ? new Date(`${date}T00:00:00`) : null;
  }

  function formatDate(date, options = { day: 'numeric', month: 'short', year: 'numeric' }) {
    const parsed = typeof date === 'string' ? localDate(date) : date;
    return parsed && !Number.isNaN(parsed.getTime())
      ? new Intl.DateTimeFormat('es-MX', options).format(parsed)
      : 'Sin fecha';
  }

  function makeElement(tag, className, text) {
    const element = document.createElement(tag);
    if (className) element.className = className;
    if (text !== undefined && text !== null) element.textContent = String(text);
    return element;
  }

  function commentAvatar(name, id) {
    const parts = String(name || 'Usuario').trim().split(/\s+/).filter(Boolean);
    const initials = (parts.length > 1 ? `${parts[0][0]}${parts[parts.length - 1][0]}` : (parts[0] || '?').slice(0, 2)).toLocaleUpperCase('es-MX');
    const palette = ['#6677d8', '#168f85', '#c07835', '#9564c7', '#d05e78', '#398db1'];
    const key = String(id || name || 'Usuario');
    const color = palette[Array.from(key).reduce((sum, char) => sum + char.charCodeAt(0), 0) % palette.length];
    const avatar = makeElement('span', 'boards-comment-avatar', initials || '?');
    avatar.style.setProperty('--person-color', color);
    avatar.title = name || 'Usuario';
    avatar.setAttribute('aria-label', `Autor: ${name || 'Usuario'}`);
    return avatar;
  }

  function appendCommentText(container, value) {
    const text = String(value || '');
    const urlPattern = /(?<![\w@.-])(?:https?:\/\/|www\.)?[a-z0-9](?:[a-z0-9-]*[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]*[a-z0-9])?)+(?:\:\d{2,5})?(?:[/?#][^\s<>]*)?/gi;
    let lastIndex = 0;
    let match;
    while ((match = urlPattern.exec(text)) !== null) {
      let rawUrl = match[0];
      let trailing = '';
      while (/[.,!?;:)]$/.test(rawUrl)) {
        trailing = rawUrl.slice(-1) + trailing;
        rawUrl = rawUrl.slice(0, -1);
      }
      if (!rawUrl) continue;
      container.append(document.createTextNode(text.slice(lastIndex, match.index)));
      const href = /^https?:\/\//i.test(rawUrl) ? rawUrl : `https://${rawUrl}`;
      try {
        const parsed = new URL(href);
        if (!['http:', 'https:'].includes(parsed.protocol)) throw new Error('Unsupported URL protocol');
        const link = makeElement('a', 'boards-comment-link', rawUrl);
        link.href = parsed.href;
        link.target = '_blank';
        link.rel = 'noopener noreferrer';
        container.append(link);
      } catch (_) {
        container.append(document.createTextNode(rawUrl));
      }
      if (trailing) container.append(document.createTextNode(trailing));
      lastIndex = match.index + match[0].length;
    }
    container.append(document.createTextNode(text.slice(lastIndex)));
  }

  function appendSafeCommentHtml(container, value) {
    const source = String(value || '');
    if (!/[<][a-z!/]/i.test(source)) { appendCommentText(container, source); return; }
    const parsed = new DOMParser().parseFromString(source, 'text/html');
    const allowed = new Set(['B', 'STRONG', 'I', 'EM', 'U', 'SPAN', 'BR', 'P', 'DIV', 'UL', 'OL', 'LI', 'A']);
    const copyChildren = (from, to, insideLink = false) => {
      Array.from(from.childNodes).forEach((node) => {
        if (node.nodeType === Node.TEXT_NODE) { if (insideLink) to.append(document.createTextNode(node.nodeValue || '')); else appendCommentText(to, node.nodeValue || ''); return; }
        if (node.nodeType !== Node.ELEMENT_NODE) return;
        const tag = node.tagName.toUpperCase();
        if (!allowed.has(tag)) { if (!['SCRIPT', 'STYLE', 'IFRAME', 'OBJECT', 'SVG', 'MATH'].includes(tag)) copyChildren(node, to, insideLink); return; }
        const element = document.createElement(tag.toLowerCase());
        if (tag === 'SPAN') {
          const color = node.style?.color || '';
          if (/^(#[0-9a-f]{3,8}|(?:rgb|hsl)a?\([\d.%\s,/-]+\))$/i.test(color.trim())) element.style.color = color;
        } else if (tag === 'A') {
          try {
            const url = new URL(node.getAttribute('href') || '', window.location.origin);
            if (!['https:', 'http:'].includes(url.protocol)) throw new Error('invalid protocol');
            element.href = url.href; element.target = '_blank'; element.rel = 'noopener noreferrer';
          } catch (_) { copyChildren(node, to); return; }
        }
        copyChildren(node, element, insideLink || tag === 'A'); to.append(element);
      });
    };
    copyChildren(parsed.body, container);
  }

  function fieldSelect(labelText, setting, columns, selectedValue, emptyText = 'Selecciona una columna') {
    const label = makeElement('label', 'boards-view-field');
    const text = makeElement('span', '', labelText);
    const select = document.createElement('select');
    select.className = 'form-select';
    select.dataset.viewSetting = setting;
    select.setAttribute('aria-label', labelText);
    const prompt = makeElement('option', '', emptyText);
    prompt.value = '';
    select.append(prompt);
    columns.forEach((column) => {
      const option = makeElement('option', '', column.name || 'Columna');
      option.value = String(column.id);
      select.append(option);
    });
    select.value = selectedValue || '';
    label.append(text, select);
    return { label, select };
  }

  function dateColumns(includeTimeline = false) {
    return state.columns.filter((column) => columnType(column) === 'date' || (includeTimeline && columnType(column) === 'timeline'));
  }

  function statusColumns() {
    return state.columns.filter((column) => ['status', 'dropdown'].includes(columnType(column)));
  }

  function ensureViewConfigDefaults() {
    const dates = dateColumns(true);
    const dateFields = dateColumns(true);
    const status = statusColumns();
    if (!dateFields.some((column) => String(column.id) === String(state.viewConfig.calendar_date_column_id))) state.viewConfig.calendar_date_column_id = dateFields.length ? String(dateFields[0].id) : '';
    if (!dates.some((column) => String(column.id) === String(state.viewConfig.timeline_start_column_id))) state.viewConfig.timeline_start_column_id = dates.length ? String(dates[0].id) : '';
    if (state.viewConfig.timeline_end_column_id && !dates.some((column) => String(column.id) === String(state.viewConfig.timeline_end_column_id))) state.viewConfig.timeline_end_column_id = '';
    if (state.viewConfig.kanban_column_id !== 'groups' && !status.some((column) => String(column.id) === String(state.viewConfig.kanban_column_id))) state.viewConfig.kanban_column_id = status.length ? String(status[0].id) : 'groups';
    if (!status.some((column) => String(column.id) === String(state.viewConfig.panel_column_id))) state.viewConfig.panel_column_id = status.length ? String(status[0].id) : '';
  }

  function markViewModified() {
    state.activeSavedViewId = '';
    els.savedViewSelect.value = '';
  }

  function renderViewOptions() {
    ensureViewConfigDefaults();
    const type = state.activeViewType;
    els.boardViewOptions.replaceChildren();
    els.boardViewOptions.hidden = type === 'table';
    if (type === 'table') return;
    const options = makeElement('div', 'boards-view-options-inner');
      const fieldColumns = dateColumns(true);
    if (type === 'calendar') {
      const field = fieldSelect('Fecha del calendario', 'calendar_date_column_id', fieldColumns, state.viewConfig.calendar_date_column_id, 'Selecciona fecha');
      options.append(field.label);
      field.select.addEventListener('change', () => {
        state.viewConfig.calendar_date_column_id = field.select.value;
        markViewModified();
        renderActiveView();
      });
    } else if (type === 'timeline') {
      const start = fieldSelect('Fecha de inicio', 'timeline_start_column_id', fieldColumns, state.viewConfig.timeline_start_column_id, 'Selecciona inicio');
      const end = fieldSelect('Fecha de término', 'timeline_end_column_id', fieldColumns, state.viewConfig.timeline_end_column_id, 'Sin fecha de término');
      options.append(start.label, end.label);
      start.select.addEventListener('change', () => {
        state.viewConfig.timeline_start_column_id = start.select.value;
        markViewModified();
        renderActiveView();
      });
      end.select.addEventListener('change', () => {
        state.viewConfig.timeline_end_column_id = end.select.value;
        markViewModified();
        renderActiveView();
      });
    } else if (type === 'kanban') {
      const label = makeElement('label', 'boards-view-field');
      label.append(makeElement('span', '', 'Agrupar por'));
      const select = document.createElement('select');
      select.className = 'form-select';
      select.dataset.viewSetting = 'kanban_column_id';
      const groupsOption = makeElement('option', '', 'Grupos del tablero');
      groupsOption.value = 'groups';
      select.append(groupsOption);
      statusColumns().forEach((column) => {
        const option = makeElement('option', '', column.name || 'Estado');
        option.value = String(column.id);
        select.append(option);
      });
      select.value = state.viewConfig.kanban_column_id || 'groups';
      select.addEventListener('change', () => {
        state.viewConfig.kanban_column_id = select.value;
        markViewModified();
        renderActiveView();
      });
      label.append(select);
      options.append(label);
    } else if (type === 'dashboard') {
      const status = statusColumns();
      if (status.length) {
        const field = fieldSelect('Resumen por estado', 'panel_column_id', status, state.viewConfig.panel_column_id, 'Sin desglose por estado');
        options.append(field.label);
        field.select.addEventListener('change', () => {
          state.viewConfig.panel_column_id = field.select.value;
          markViewModified();
          renderActiveView();
        });
      }
    }
    const note = makeElement('span', 'boards-view-options-note', type === 'calendar'
      ? 'Los valores se leen de las columnas de fecha.'
      : (type === 'timeline' ? 'Las fechas se muestran como un rango relativo.' : 'La vista usa los datos cargados de este tablero.'));
    options.append(note);
    els.boardViewOptions.append(options);
  }

  function filterOperators(column) {
    const type = columnType(column);
    const common = [['is_empty', 'Está vacío'], ['not_empty', 'No está vacío']];
    if (['number', 'numbers'].includes(type)) return [['equals', 'Es igual a'], ['not_equals', 'No es igual a'], ['greater_than', 'Es mayor que'], ['less_than', 'Es menor que'], ...common];
    if (['date', 'timeline'].includes(type)) return [['equals', 'Es'], ['before', 'Es anterior a'], ['after', 'Es posterior a'], ...common];
    if (['text', 'long_text', 'email', 'phone', 'link'].includes(type)) return [['contains', 'Contiene'], ['equals', 'Es igual a'], ['not_equals', 'No es igual a'], ...common];
    return [['equals', 'Es igual a'], ['not_equals', 'No es igual a'], ...common];
  }

  function renderFilterValueControl(filter, column, index, operator) {
    if (['is_empty', 'not_empty'].includes(operator)) return null;
    const type = columnType(column);
    let control;
    const choices = ['status', 'dropdown'].includes(type) ? parseOptions(column.options) : [];
    if (choices.length) {
      control = document.createElement('select');
      control.className = 'form-select';
      const prompt = makeElement('option', '', 'Selecciona valor');
      prompt.value = '';
      control.append(prompt);
      if (filter.value && !choices.some((choice) => choice.value === String(filter.value))) {
        const current = makeElement('option', '', String(filter.value));
        current.value = String(filter.value);
        control.append(current);
      }
      choices.forEach((choice) => {
        const option = makeElement('option', '', choice.label);
        option.value = choice.value;
        control.append(option);
      });
    } else {
      control = document.createElement('input');
      control.type = ['date', 'timeline'].includes(type) ? 'date' : (['number', 'numbers'].includes(type) ? 'number' : 'text');
      if (control.type === 'number') control.step = 'any';
      control.placeholder = 'Valor';
      control.className = 'form-control';
    }
    control.value = filter.value ?? '';
    control.dataset.filterPart = 'value';
    control.dataset.filterIndex = String(index);
    control.setAttribute('aria-label', `Valor del filtro ${index + 1}`);
    control.addEventListener('input', () => { state.filterDraft[index].value = control.value; });
    control.addEventListener('change', () => { state.filterDraft[index].value = control.value; });
    return control;
  }

  function renderFilterPanel() {
    const rows = els.boardFilterRows;
    rows.replaceChildren();
    const addButton = document.getElementById('addBoardFilter');
    addButton.disabled = state.columns.length === 0;
    if (!state.columns.length) {
      rows.append(makeElement('p', 'boards-filter-empty', 'Agrega una columna para filtrar por campo.'));
      return;
    }
    state.filterDraft.forEach((filter, index) => {
      const column = state.columns.find((candidate) => String(candidate.id) === String(filter.column_id)) || state.columns[0];
      filter.column_id = String(column.id);
      const operators = filterOperators(column);
      if (!operators.some(([key]) => key === filter.operator)) filter.operator = operators[0][0];
      const row = makeElement('div', 'boards-filter-row');
      const columnSelect = document.createElement('select');
      columnSelect.className = 'form-select';
      columnSelect.setAttribute('aria-label', `Columna del filtro ${index + 1}`);
      state.columns.forEach((candidate) => {
        const option = makeElement('option', '', candidate.name || 'Columna');
        option.value = String(candidate.id);
        columnSelect.append(option);
      });
      columnSelect.value = String(column.id);
      columnSelect.addEventListener('change', () => {
        state.filterDraft[index] = { column_id: columnSelect.value, operator: '', value: '' };
        renderFilterPanel();
      });

      const operatorSelect = document.createElement('select');
      operatorSelect.className = 'form-select';
      operatorSelect.setAttribute('aria-label', `Condición del filtro ${index + 1}`);
      operators.forEach(([key, label]) => {
        const option = makeElement('option', '', label);
        option.value = key;
        operatorSelect.append(option);
      });
      operatorSelect.value = filter.operator;
      operatorSelect.addEventListener('change', () => {
        state.filterDraft[index].operator = operatorSelect.value;
        renderFilterPanel();
      });
      const valueControl = renderFilterValueControl(filter, column, index, operatorSelect.value);
      const remove = makeElement('button', 'boards-filter-remove', 'Quitar');
      remove.type = 'button';
      remove.setAttribute('aria-label', `Quitar filtro ${index + 1}`);
      remove.addEventListener('click', () => {
        state.filterDraft.splice(index, 1);
        renderFilterPanel();
      });
      row.append(columnSelect, operatorSelect);
      if (valueControl) row.append(valueControl);
      row.append(remove);
      rows.append(row);
    });
  }

  function renderSavedViews() {
    const select = els.savedViewSelect;
    const selected = state.activeSavedViewId;
    select.replaceChildren();
    const placeholder = makeElement('option', '', state.viewsAvailable ? 'Vistas guardadas' : 'Vistas guardadas no disponibles');
    placeholder.value = '';
    select.append(placeholder);
    state.views.forEach((view) => {
      const option = makeElement('option', '', `${view.name || 'Vista'}${view.is_shared ? ' · compartida' : ''}`);
      option.value = String(view.id);
      select.append(option);
    });
    select.value = selected && state.views.some((view) => String(view.id) === String(selected)) ? String(selected) : '';
    select.disabled = !state.viewsAvailable || state.views.length === 0;
  }

  function normalizeViewType(type) {
    return ['table', 'calendar', 'timeline', 'kanban', 'dashboard'].includes(String(type || '').toLowerCase())
      ? String(type).toLowerCase()
      : 'table';
  }

  function applySavedView(view) {
    resetColumnMenuState();
    let config = view.config;
    if (typeof config === 'string') {
      try { config = JSON.parse(config); } catch (error) { config = {}; }
    }
    state.activeSavedViewId = String(view.id);
    state.activeViewType = normalizeViewType(view.view_type);
    state.viewConfig = config && typeof config === 'object' ? { ...config } : {};
    state.viewConfig.item_size = getLocalBoardItemSize(state.board?.id)
      || (['simple', 'double', 'triple'].includes(state.viewConfig.item_size) ? state.viewConfig.item_size : 'double');
    normalizeColumnViewConfig();
    state.filters = Array.isArray(state.viewConfig.filters) ? state.viewConfig.filters.map((filter) => ({ ...filter })) : [];
    state.filterDraft = state.filters.map((filter) => ({ ...filter }));
    els.savedViewSelect.value = String(view.id);
    renderFilterPanel();
    renderActiveView();
  }

  function savedViewConfig() {
    ensureViewConfigDefaults();
    return {
      filters: state.filters.map((filter) => ({ column_id: String(filter.column_id), operator: filter.operator, value: filter.value ?? '' })),
      calendar_date_column_id: state.viewConfig.calendar_date_column_id || '',
      timeline_start_column_id: state.viewConfig.timeline_start_column_id || '',
      timeline_end_column_id: state.viewConfig.timeline_end_column_id || '',
      kanban_column_id: state.viewConfig.kanban_column_id || 'groups',
      item_size: ['simple', 'double', 'triple'].includes(state.viewConfig.item_size) ? state.viewConfig.item_size : 'double',
      panel_column_id: state.viewConfig.panel_column_id || '',
      column_order: orderedColumns(true).map((column) => String(column.id)),
      hidden_column_ids: state.viewConfig.hidden_column_ids.slice()
    };
  }

  function switchView(type) {
    resetColumnMenuState();
    state.activeViewType = normalizeViewType(type);
    state.activeSavedViewId = '';
    els.savedViewSelect.value = '';
    renderActiveView();
  }

  function renderActiveView() {
    kanbanSortables.forEach((sortable) => sortable.destroy());
    kanbanSortables = [];
    const type = normalizeViewType(state.activeViewType);
    if (type !== 'table') {
      itemSortables.forEach((sortable) => sortable.destroy());
      itemSortables = [];
      columnSortables.forEach((sortable) => sortable.destroy());
      columnSortables = [];
      groupSortable?.destroy();
      groupSortable = null;
    }
    state.activeViewType = type;
    renderBoardSearchColumns();
    applyBoardItemSize(state.viewConfig.item_size || 'double');
    updateItemCount(getFilteredItems().length);
    document.querySelectorAll('.boards-view-tab[data-view-type]').forEach((button) => {
      const active = button.dataset.viewType === type;
      button.classList.toggle('is-active', active);
      if (active) button.setAttribute('aria-current', 'page');
      else button.removeAttribute('aria-current');
    });
    renderViewOptions();
    renderColumnControls();
    const isTable = type === 'table';
    const selectionBar = document.getElementById('boardSelectionBar');
    if (selectionBar && !isTable) selectionBar.hidden = true;
    els.boardTableFrame.hidden = !isTable;
    els.boardTableStatus.hidden = isTable ? state.groups.length > 0 : true;
    els.boardRendererArea.hidden = isTable;
    if (isTable) {
      renderTable();
      return;
    }
    els.boardRendererArea.replaceChildren();
    if (type === 'calendar') renderCalendar();
    else if (type === 'timeline') renderTimeline();
    else if (type === 'kanban') renderKanban();
    else renderPanel();
  }

  function applyBoardItemSize(size) {
    const normalized = ['simple', 'double', 'triple'].includes(size) ? size : 'double';
    state.viewConfig.item_size = normalized;
    if (state.board?.id) {
      try { localStorage.setItem(`totalgas-board-item-size-${state.board.id}`, normalized); } catch (_) { /* Keep the preference for this session. */ }
    }
    app.dataset.itemSize = normalized;
    const label = document.getElementById('boardItemSizeLabel');
    if (label) label.textContent = normalized === 'simple' ? 'Simple' : (normalized === 'triple' ? 'Triple' : 'Doble');
    document.querySelectorAll('[data-board-item-size]').forEach((button) => {
      const selected = button.dataset.boardItemSize === normalized;
      button.classList.toggle('is-selected', selected);
      if (selected) button.setAttribute('aria-pressed', 'true');
      else button.setAttribute('aria-pressed', 'false');
    });
  }

  function getLocalBoardItemSize(boardId) {
    if (!boardId) return '';
    try {
      const size = localStorage.getItem(`totalgas-board-item-size-${boardId}`) || '';
      return ['simple', 'double', 'triple'].includes(size) ? size : '';
    } catch (_) {
      return '';
    }
  }

  function renderEmptyRenderer(title, description) {
    const empty = makeElement('div', 'boards-renderer-empty');
    empty.append(makeElement('h3', '', title), makeElement('p', '', description));
    els.boardRendererArea.append(empty);
  }

  function renderCalendar() {
    const dateColumn = state.columns.find((column) => String(column.id) === String(state.viewConfig.calendar_date_column_id));
    if (!dateColumn || !['date', 'timeline'].includes(columnType(dateColumn))) {
      renderEmptyRenderer('Elige una columna de fecha', dateColumns(true).length
        ? 'Selecciona la columna que determina cuándo aparece cada elemento.'
        : 'Este tablero no tiene columnas de fecha o cronograma. Agrega una para usar el calendario.');
      return;
    }
    const month = state.calendarMonth;
    const year = month.getFullYear();
    const monthIndex = month.getMonth();
    const heading = makeElement('div', 'boards-calendar-heading');
    const monthTitle = makeElement('h3', '', new Intl.DateTimeFormat('es-MX', { month: 'long', year: 'numeric' }).format(month));
    const navigation = makeElement('div', 'boards-calendar-navigation');
    const previous = makeElement('button', 'boards-calendar-nav', '‹');
    previous.type = 'button';
    previous.dataset.calendarShift = '-1';
    previous.setAttribute('aria-label', 'Mes anterior');
    const today = makeElement('button', 'boards-button-light boards-calendar-today', 'Hoy');
    today.type = 'button';
    today.dataset.calendarToday = '1';
    const next = makeElement('button', 'boards-calendar-nav', '›');
    next.type = 'button';
    next.dataset.calendarShift = '1';
    next.setAttribute('aria-label', 'Mes siguiente');
    navigation.append(previous, today, next);
    heading.append(monthTitle, navigation);

    const grid = makeElement('div', 'boards-calendar-grid');
    grid.setAttribute('role', 'grid');
    ['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'].forEach((day) => {
      const label = makeElement('div', 'boards-calendar-weekday', day);
      label.setAttribute('role', 'columnheader');
      grid.append(label);
    });
    const firstDay = new Date(year, monthIndex, 1);
    const offset = (firstDay.getDay() + 6) % 7;
    const daysInMonth = new Date(year, monthIndex + 1, 0).getDate();
    const totalCells = Math.ceil((offset + daysInMonth) / 7) * 7;
    const now = new Date();
    const todayString = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
    const events = new Map();
    getFilteredItems().forEach((item) => {
      const date = dateRange(getCellValue(item, dateColumn)).start;
      if (!date) return;
      if (!events.has(date)) events.set(date, []);
      events.get(date).push(item);
    });
    for (let index = 0; index < totalCells; index += 1) {
      const dayNumber = index - offset + 1;
      const cellDate = new Date(year, monthIndex, dayNumber);
      const dateKey = `${cellDate.getFullYear()}-${String(cellDate.getMonth() + 1).padStart(2, '0')}-${String(cellDate.getDate()).padStart(2, '0')}`;
      const cell = makeElement('div', 'boards-calendar-day');
      cell.setAttribute('role', 'gridcell');
      cell.setAttribute('aria-label', formatDate(dateKey, { day: 'numeric', month: 'long', year: 'numeric' }));
      if (cellDate.getMonth() !== monthIndex) cell.classList.add('is-outside');
      if (dateKey === todayString) cell.classList.add('is-today');
      const number = makeElement('span', 'boards-calendar-day-number', cellDate.getDate());
      cell.append(number);
      (events.get(dateKey) || []).forEach((item) => {
        const group = state.groups.find((candidate) => String(candidate.id) === String(item.group_id));
        const event = makeElement('button', 'boards-calendar-event', item.name || 'Elemento sin nombre');
        event.type = 'button';
        event.dataset.openItemDetails = String(item.id);
        event.setAttribute('aria-label', `Ver detalles: ${item.name || 'Elemento sin nombre'}`);
        event.title = `${item.name || 'Elemento'} · ${group?.name || 'Sin grupo'}`;
        event.style.setProperty('--group-color', safeGroupColor(group?.color));
        cell.append(event);
      });
      grid.append(cell);
    }
    const monthPrefix = `${year}-${String(monthIndex + 1).padStart(2, '0')}-`;
    const eventCount = Array.from(events.entries()).reduce((total, [date, items]) => total + (date.startsWith(monthPrefix) ? items.length : 0), 0);
    const note = makeElement('p', 'boards-renderer-caption', `${eventCount} elementos tienen fecha en este mes; la fecha proviene de «${dateColumn.name || 'Fecha'}».`);
    els.boardRendererArea.append(heading, grid, note);
    updateItemCount(getFilteredItems().length);
  }

  function renderTimeline() {
    const startColumn = state.columns.find((column) => String(column.id) === String(state.viewConfig.timeline_start_column_id));
    const endColumn = state.columns.find((column) => String(column.id) === String(state.viewConfig.timeline_end_column_id));
    if (!startColumn || !['date', 'timeline'].includes(columnType(startColumn))) {
      renderEmptyRenderer('Elige la fecha de inicio', dateColumns(true).length
        ? 'Selecciona una columna para ordenar y ubicar los elementos en el cronograma.'
        : 'Este tablero no tiene columnas de fecha o cronograma.');
      return;
    }
    const entries = getFilteredItems().map((item) => {
      const sourceRange = dateRange(getCellValue(item, startColumn));
      const start = sourceRange.start;
      let end = endColumn && String(endColumn.id) !== String(startColumn.id) ? dateRange(getCellValue(item, endColumn)).end : sourceRange.end;
      if (!end) end = start;
      if (start && end && end < start) end = start;
      return { item, start, end };
    }).filter((entry) => entry.start).sort((a, b) => a.start.localeCompare(b.start));
    if (!entries.length) {
      renderEmptyRenderer('No hay elementos con fecha de inicio', 'Agrega fechas en la columna elegida o cambia los filtros para ver elementos en el cronograma.');
      return;
    }
    const minDate = entries[0].start;
    const maxDate = entries.reduce((max, entry) => entry.end > max ? entry.end : max, entries[0].end);
    const startMs = localDate(minDate).getTime();
    const endMs = localDate(maxDate).getTime();
    const span = Math.max(1, Math.round((endMs - startMs) / 86400000) + 1);
    const heading = makeElement('div', 'boards-timeline-heading');
    heading.append(makeElement('h3', '', 'Cronograma de trabajo'));
    heading.append(makeElement('p', '', `${entries.length} elementos con fecha · inicio: ${startColumn.name || 'Fecha'}${endColumn ? ` · término: ${endColumn.name || 'Fecha'}` : ''}`));
    const axis = makeElement('div', 'boards-timeline-axis');
    axis.append(makeElement('span', 'boards-timeline-axis-name', 'Elemento'));
    const ticks = makeElement('div', 'boards-timeline-axis-track');
    ticks.append(makeElement('span', '', formatDate(minDate)));
    ticks.append(makeElement('span', '', formatDate(new Date((startMs + endMs) / 2))));
    ticks.append(makeElement('span', '', formatDate(maxDate)));
    axis.append(ticks);
    const list = makeElement('div', 'boards-timeline-list');
    entries.forEach(({ item, start, end }) => {
      const row = makeElement('div', 'boards-timeline-row');
      const label = createItemNameControl(item, 'boards-timeline-item-name');
      const track = makeElement('div', 'boards-timeline-track');
      const group = state.groups.find((candidate) => String(candidate.id) === String(item.group_id));
      const bar = makeElement('div', 'boards-timeline-bar');
      const itemStart = localDate(start).getTime();
      const itemEnd = localDate(end).getTime();
      const left = Math.max(0, ((itemStart - startMs) / (span * 86400000)) * 100);
      const width = Math.max(1.4, (((itemEnd - itemStart) / 86400000 + 1) / span) * 100);
      bar.style.left = `${left}%`;
      bar.style.width = `${Math.min(width, Math.max(1.4, 100 - left))}%`;
      bar.style.setProperty('--group-color', safeGroupColor(group?.color));
      bar.title = `${item.name || 'Elemento'} · ${formatDate(start)}${end !== start ? ` – ${formatDate(end)}` : ''}`;
      track.append(bar);
      const dates = makeElement('span', 'boards-timeline-date', end !== start ? `${formatDate(start)} – ${formatDate(end)}` : formatDate(start));
      row.append(label, track, dates);
      list.append(row);
    });
    els.boardRendererArea.append(heading, axis, list);
    updateItemCount(getFilteredItems().length);
  }

  function renderKanban() {
    const fieldId = state.viewConfig.kanban_column_id || 'groups';
    const column = fieldId === 'groups' ? null : state.columns.find((candidate) => String(candidate.id) === String(fieldId));
    const items = getFilteredItems();
    const canDragKanban = canEditBoard() && !boardSearchValue().trim() && !state.filters.length;
    const board = makeElement('div', 'boards-kanban-board');
    let lanes = [];
    if (!column) {
      lanes = state.groups.map((group) => ({ key: String(group.id), name: group.name || 'Grupo sin nombre', color: group.color, group }));
    } else {
      const options = parseOptions(column.options);
      const values = options.map((option) => option.value);
      items.forEach((item) => {
        const value = stringifyValue(getCellValue(item, column));
        if (value && !values.includes(value)) values.push(value);
      });
      if (items.some((item) => !stringifyValue(getCellValue(item, column)))) values.push('');
      lanes = values.map((value, index) => {
        const option = options.find((entry) => entry.value === value);
        const name = option?.label || value || 'Sin estado';
        return { key: value, name, color: kanbanStatusColor(name, option?.color, index) };
      });
    }
    if (!lanes.length) {
      renderEmptyRenderer(column ? 'No hay valores para mostrar' : 'No hay grupos para mostrar', column
        ? 'No hay elementos con valores en esta columna y no hay opciones configuradas.'
        : 'Crea un grupo o elige una columna de estado para organizar las tarjetas.');
      return;
    }
    board.style.setProperty('--kanban-lane-count', String(lanes.length));
    lanes.forEach((lane) => {
      const laneItems = items.filter((item) => column
        ? stringifyValue(getCellValue(item, column)) === lane.key
        : String(item.group_id) === String(lane.key));
      const laneElement = makeElement('section', 'boards-kanban-lane');
      laneElement.style.setProperty('--group-color', safeGroupColor(lane.color));
      const header = makeElement('header', 'boards-kanban-lane-heading');
      header.append(makeElement('span', 'boards-kanban-marker'), makeElement('h3', '', lane.name), makeElement('span', 'boards-kanban-count', laneItems.length));
      const cardList = makeElement('div', 'boards-kanban-cards');
      cardList.dataset.kanbanLane = lane.key;
      cardList.dataset.kanbanColumn = column ? String(column.id) : '';
      if (!laneItems.length) cardList.append(makeElement('p', 'boards-kanban-empty', 'Sin elementos'));
      laneItems.forEach((item) => {
        const card = makeElement('article', 'boards-kanban-card');
        card.dataset.kanbanItem = String(item.id);
        const canDragCard = canDragKanban && item.parent_item_id == null;
        card.classList.toggle('is-draggable', canDragCard);
        card.draggable = canDragCard && !window.Sortable;
        if (column && ['status', 'dropdown'].includes(columnType(column))) card.style.setProperty('--kanban-status-color', safeGroupColor(lane.color));
        card.append(createItemNameControl(item, 'boards-kanban-card-title'));
        const group = state.groups.find((candidate) => String(candidate.id) === String(item.group_id));
        if (column && group) card.append(makeElement('p', 'boards-kanban-card-group', group.name));
        const fields = makeElement('dl', 'boards-kanban-card-fields');
        const visibleFields = orderedColumns().filter((field) => {
          if (column && String(field.id) === String(column.id)) return;
          const value = getCellValue(item, field);
          if (['people', 'person'].includes(columnType(field))) {
            const parsedValue = parseStoredValue(value);
            if (parsedValue == null || parsedValue === ''
              || (Array.isArray(parsedValue) && parsedValue.length === 0)
              || (typeof parsedValue === 'object' && !Array.isArray(parsedValue) && Object.keys(parsedValue).length === 0)) return false;
          }
          return value !== null && value !== '' && columnType(field) !== 'file';
        }).slice(0, 3);
        visibleFields.forEach((field) => {
          const value = getCellValue(item, field);
          const entry = makeElement('div', 'boards-kanban-card-field');
          entry.append(makeElement('dt', '', field.name || 'Dato'), makeElement('dd', '', displayColumnValue(field, value)));
          fields.append(entry);
        });
        if (fields.childElementCount) card.append(fields);
        const files = filesForItem(item);
        orderedColumns().filter((field) => columnType(field) === 'file').forEach((field) => {
          const fieldFiles = files.filter((file) => String(file.column_id || '') === String(field.id));
          if (!fieldFiles.length) return;
          const evidence = makeElement('div', 'boards-kanban-evidence');
          evidence.append(makeElement('span', 'boards-kanban-evidence-label', field.name || 'Archivos'));
          const previews = makeElement('div', 'boards-kanban-evidence-items');
          const images = fieldFiles.filter((file) => fileTypeInfo(file).previewKind === 'image');
          const shownImages = new Set(images.slice(0, 3));
          const visibleFiles = fieldFiles.filter((file) => fileTypeInfo(file).previewKind !== 'image' || shownImages.has(file));
          visibleFiles.forEach((file) => {
            const safeToPreview = ['clean', 'unscanned'].includes(String(file.scan_status || '').toLowerCase());
            const info = fileTypeInfo(file);
            const chip = makeElement('button', `boards-kanban-file${info.previewKind === 'image' && safeToPreview ? ' has-thumbnail' : ''}`);
            chip.type = 'button';
            chip.title = file.name || file.original_name || 'Archivo';
            chip.setAttribute('aria-label', `${field.name || 'Archivo'}: ${chip.title}`);
            chip.disabled = !safeToPreview;
            if (info.previewKind === 'image' && safeToPreview) {
              const thumbnail = document.createElement('img');
              thumbnail.src = thumbnailFileEndpoint(file);
              thumbnail.alt = '';
              thumbnail.loading = 'lazy';
              thumbnail.addEventListener('error', () => {
                thumbnail.remove();
                chip.classList.remove('has-thumbnail');
                const icon = makeElement('i', `fa-solid ${info.icon}`, '');
                icon.setAttribute('aria-hidden', 'true');
                chip.append(icon);
              }, { once: true });
              chip.append(thumbnail);
            } else {
              const icon = makeElement('i', `fa-solid ${info.icon}`, '');
              icon.setAttribute('aria-hidden', 'true');
              chip.append(icon);
            }
            if (safeToPreview) chip.addEventListener('click', () => openFilePreview(file, item));
            previews.append(chip);
          });
          if (images.length > 3) previews.append(makeElement('span', 'boards-kanban-file-more', `+${images.length - 3}`));
          evidence.append(previews);
          card.append(evidence);
        });
        if (column && ['status', 'dropdown'].includes(columnType(column))) {
          const moveControl = makeElement('div', 'boards-kanban-card-action');
          moveControl.append(makeElement('span', '', 'Estado'));
          moveControl.append(createCellEditor(item, column, getCellValue(item, column)));
          card.append(moveControl);
        }
        card.append(createDetailsButton(item));
        cardList.append(card);
      });
      laneElement.append(header, cardList);
      board.append(laneElement);
    });
    els.boardRendererArea.append(board);
    if (window.Sortable && canDragKanban) {
      const laneLists = [...board.querySelectorAll('.boards-kanban-cards')];
      laneLists.forEach((cardList) => {
        kanbanSortables.push(window.Sortable.create(cardList, {
          group: { name: `kanban-board-${state.board.id}`, pull: true, put: true },
          draggable: '.boards-kanban-card.is-draggable',
          handle: '.boards-kanban-card',
          filter: 'button:not(.boards-kanban-card-title), input, select, textarea, a',
          preventOnFilter: false,
          animation: 180,
          easing: 'cubic-bezier(0.2, 0, 0, 1)',
          forceFallback: true,
          fallbackOnBody: true,
          fallbackTolerance: 4,
          touchStartThreshold: 5,
          swapThreshold: 0.65,
          ghostClass: 'boards-sortable-ghost',
          chosenClass: 'boards-kanban-sortable-chosen',
          dragClass: 'boards-kanban-sortable-drag',
          onStart: () => { state.suppressItemClickUntil = Date.now() + 1000; },
          onMove: (event) => {
            if (column && event.from === event.to) return false;
            board.querySelectorAll('.boards-kanban-lane.is-drop-target').forEach((lane) => lane.classList.remove('is-drop-target'));
            event.to.closest('.boards-kanban-lane')?.classList.add('is-drop-target');
            return true;
          },
          onEnd: (event) => {
            board.querySelectorAll('.boards-kanban-lane.is-drop-target').forEach((lane) => lane.classList.remove('is-drop-target'));
            state.suppressItemClickUntil = Date.now() + 800;
            const item = state.items.find((candidate) => String(candidate.id) === event.item.dataset.kanbanItem);
            if (!item) { renderActiveView(); return; }
            if (column) {
              const laneKey = event.to.dataset.kanbanLane;
              if (event.from === event.to || String(getCellValue(item, column) ?? '') === String(laneKey ?? '')) {
                renderActiveView();
                return;
              }
              void updateItemCell(item, column, laneKey);
              return;
            }
            const targetCards = [...event.to.querySelectorAll(':scope > .boards-kanban-card')]
              .filter((card) => state.items.find((candidate) => String(candidate.id) === card.dataset.kanbanItem)?.parent_item_id == null);
            const sortOrder = targetCards.indexOf(event.item);
            if (sortOrder < 0) { renderActiveView(); return; }
            if (event.from === event.to && event.oldIndex === event.newIndex) return;
            void saveSortableItem(item, event.to.dataset.kanbanLane, sortOrder);
          }
        }));
      });
    } else if (!window.Sortable) {
      board.addEventListener('dragstart', (event) => {
        const card = event.target.closest('[data-kanban-item]');
        if (!card || !card.draggable) { event.preventDefault(); return; }
        state.draggedItemId = card.dataset.kanbanItem;
        event.dataTransfer.effectAllowed = 'move';
        event.dataTransfer.setData('text/plain', state.draggedItemId);
        card.classList.add('is-dragging');
      });
      board.addEventListener('dragover', (event) => {
        const lane = event.target.closest('[data-kanban-lane]');
        if (!lane || !state.draggedItemId) return;
        event.preventDefault();
        event.dataTransfer.dropEffect = 'move';
        lane.closest('.boards-kanban-lane')?.classList.add('is-drop-target');
      });
      board.addEventListener('dragleave', (event) => {
        const lane = event.target.closest('[data-kanban-lane]');
        if (lane && (!event.relatedTarget || !lane.contains(event.relatedTarget))) lane.closest('.boards-kanban-lane')?.classList.remove('is-drop-target');
      });
      board.addEventListener('drop', async (event) => {
        const lane = event.target.closest('[data-kanban-lane]');
        const item = state.items.find((candidate) => String(candidate.id) === state.draggedItemId);
        if (!lane || !item) return;
        event.preventDefault();
        lane.closest('.boards-kanban-lane')?.classList.remove('is-drop-target');
        state.suppressItemClickUntil = Date.now() + 800;
        const targetColumn = lane.dataset.kanbanColumn
          ? state.columns.find((candidate) => String(candidate.id) === lane.dataset.kanbanColumn)
          : null;
        if (targetColumn) await updateItemCell(item, targetColumn, lane.dataset.kanbanLane);
        else await moveItemToGroup(item, lane.dataset.kanbanLane);
      });
      board.addEventListener('dragend', () => {
        state.draggedItemId = '';
        board.querySelectorAll('.is-dragging, .is-drop-target').forEach((element) => element.classList.remove('is-dragging', 'is-drop-target'));
      });
    }
    updateItemCount(items.length);
  }

  async function updateItemCell(item, column, value) {
    if (!item || !column || !canEditBoard()) return;
    const previous = getCellValue(item, column);
    if (String(previous ?? '') === String(value ?? '')) return;
    try {
      const result = await post(apiUrl('update_cell'), {
        board_id: state.board.id,
        item_id: item.id,
        column_id: column.id,
        value,
        version: item.version
      });
      item.version = result.data?.version ?? item.version;
      if (!item.cells) item.cells = {};
      item.cells[String(column.id)] = value;
      renderActiveView();
      setNotice('Elemento actualizado.', 'success');
    } catch (error) {
      setNotice(errorMessage(error, 'No se pudo actualizar el elemento.'), 'error');
      if (error.status === 409 || error.code === 'conflict' || /409|actualiz|conflict/i.test(error.message)) await loadBoard(state.board.id, true);
      else renderActiveView();
    }
  }

  function renderPanel() {
    const items = getFilteredItems();
    const panel = makeElement('div', 'boards-panel-view');
    const heading = makeElement('div', 'boards-panel-heading');
    heading.append(makeElement('h3', '', 'Resumen del tablero'));
    if (state.filters.length || boardSearchValue().trim()) heading.append(makeElement('p', '', 'Los totales reflejan la búsqueda y los filtros activos.'));
    const metrics = makeElement('div', 'boards-panel-metrics');
    [
      ['Elementos', items.length],
      ['Grupos', state.groups.length],
      ['Columnas', state.columns.length]
    ].forEach(([label, value]) => {
      const metric = makeElement('div', 'boards-panel-metric');
      metric.append(makeElement('strong', '', value), makeElement('span', '', label));
      metrics.append(metric);
    });
    const breakdowns = makeElement('div', 'boards-panel-breakdowns');
    const groupSection = makeElement('section', 'boards-panel-breakdown');
    groupSection.append(makeElement('h4', '', 'Elementos por grupo'));
    const maxGroupCount = Math.max(1, ...state.groups.map((group) => items.filter((item) => String(item.group_id) === String(group.id)).length));
    state.groups.forEach((group) => {
      const count = items.filter((item) => String(item.group_id) === String(group.id)).length;
      const row = makeElement('div', 'boards-panel-bar-row');
      const label = makeElement('span', 'boards-panel-bar-label', group.name || 'Grupo sin nombre');
      const track = makeElement('span', 'boards-panel-bar-track');
      const bar = makeElement('span', 'boards-panel-bar');
      bar.style.width = `${(count / maxGroupCount) * 100}%`;
      bar.style.setProperty('--group-color', safeGroupColor(group.color));
      track.append(bar);
      row.append(label, track, makeElement('strong', 'boards-panel-bar-count', count));
      groupSection.append(row);
    });
    if (!state.groups.length) groupSection.append(makeElement('p', 'boards-panel-empty', 'Este tablero aún no tiene grupos.'));
    breakdowns.append(groupSection);
    const statusColumn = state.columns.find((column) => String(column.id) === String(state.viewConfig.panel_column_id));
    if (statusColumn) {
      const statusSection = makeElement('section', 'boards-panel-breakdown');
      statusSection.append(makeElement('h4', '', `Elementos por ${statusColumn.name || 'estado'}`));
      const statusOptions = parseOptions(statusColumn.options);
      const values = statusOptions.map((option) => option.value);
      items.forEach((item) => {
        const value = stringifyValue(getCellValue(item, statusColumn));
        if (value && !values.includes(value)) values.push(value);
      });
      const blankCount = items.filter((item) => !stringifyValue(getCellValue(item, statusColumn))).length;
      if (blankCount) values.push('');
      const statusCounts = values.map((value) => ({ value, count: items.filter((item) => stringifyValue(getCellValue(item, statusColumn)) === value).length }));
      const maxCount = Math.max(1, ...statusCounts.map((entry) => entry.count));
      statusCounts.forEach((entry, index) => {
        const row = makeElement('div', 'boards-panel-bar-row');
        const statusOption = statusOptions.find((option) => option.value === entry.value);
        const statusLabel = statusOption?.label || entry.value;
        const label = makeElement('span', 'boards-panel-bar-label', statusLabel || 'Sin estado');
        const track = makeElement('span', 'boards-panel-bar-track');
        const bar = makeElement('span', 'boards-panel-bar');
        bar.style.width = `${(entry.count / maxCount) * 100}%`;
        bar.style.setProperty('--group-color', safeGroupColor(statusOption?.color || statusLabelColor(statusLabel, index)));
        track.append(bar);
        row.append(label, track, makeElement('strong', 'boards-panel-bar-count', entry.count));
        statusSection.append(row);
      });
      if (!statusCounts.length) statusSection.append(makeElement('p', 'boards-panel-empty', 'No hay valores para resumir.'));
      breakdowns.append(statusSection);
    }
    panel.append(heading, metrics, breakdowns);
    els.boardRendererArea.append(panel);
    updateItemCount(items.length);
  }

  function refreshGroupOptions(selectedGroupId = '') {
    els.newItemGroup.replaceChildren();
    state.groups.forEach((group) => {
      const option = document.createElement('option');
      option.value = String(group.id);
      option.textContent = group.name || 'Grupo sin nombre';
      els.newItemGroup.append(option);
    });
    if (selectedGroupId && state.groups.some((group) => String(group.id) === String(selectedGroupId))) {
      els.newItemGroup.value = String(selectedGroupId);
    }
  }

  function openCreateItem(groupId = '') {
    if (!canEditBoard() || !state.groups.length) {
      setNotice(state.groups.length ? 'No tienes permiso para editar este tablero.' : 'Crea un grupo antes de agregar elementos.', 'info');
      return;
    }
    const targetGroupId = String(groupId || state.groups[0].id);
    if (state.activeViewType === 'table' && !boardSearchValue().trim() && !state.filters.length) {
      state.inlineAddGroupId = targetGroupId;
      state.collapsedGroups.delete(targetGroupId);
      renderTable();
      const input = els.boardTableContainer.querySelector('[data-inline-add-form] input[name="name"]');
      input?.focus();
      return;
    }
    state.createParentId = '';
    document.getElementById('createItemTitle').textContent = 'Agregar elemento';
    document.querySelector('#createItemForm .boards-dialog-heading p').textContent = 'Después de crearlo, puedes editar el nombre desde el tablero.';
    document.querySelector('#createItemForm button[type="submit"]').textContent = 'Agregar elemento';
    els.newItemGroup.disabled = false;
    refreshGroupOptions(groupId);
    openDialog(els.createItemDialog);
  }

  function resetCreateItemMode() {
    state.createParentId = '';
    els.newItemGroup.disabled = false;
    document.getElementById('createItemTitle').textContent = 'Agregar elemento';
    document.querySelector('#createItemForm .boards-dialog-heading p').textContent = 'Después de crearlo, puedes editar el nombre desde el tablero.';
    document.querySelector('#createItemForm button[type="submit"]').textContent = 'Agregar elemento';
  }

  function openCreateSubitem(parentId = state.detailItemId) {
    const parent = state.items.find((item) => String(item.id) === String(parentId));
    if (!parent || !canEditBoard()) return;
    state.createParentId = String(parent.id);
    refreshGroupOptions(parent.group_id);
    els.newItemGroup.value = String(parent.group_id);
    els.newItemGroup.disabled = true;
    document.getElementById('createItemTitle').textContent = 'Agregar subelemento';
    document.querySelector('#createItemForm .boards-dialog-heading p').textContent = `Se agregará dentro del grupo de “${parent.name || 'este elemento'}”.`;
    document.querySelector('#createItemForm button[type="submit"]').textContent = 'Agregar subelemento';
    if (els.itemDetailsDialog.open) closeDialog(els.itemDetailsDialog);
    openDialog(els.createItemDialog);
  }

  function applyAffectedItems(affectedItems, fallbackItem, groupId, responseVersion) {
    const affected = Array.isArray(affectedItems) ? affectedItems : null;
    if (!affected) return false;
    affected.forEach((updated) => {
      const item = state.items.find((candidate) => String(candidate.id) === String(updated.id));
      if (!item) return;
      if (updated.group_id !== undefined) item.group_id = updated.group_id;
      if (updated.version !== undefined) item.version = updated.version;
    });
    if (fallbackItem && !affected.some((entry) => String(entry.id) === String(fallbackItem.id))) {
      fallbackItem.group_id = groupId;
      fallbackItem.version = responseVersion ?? fallbackItem.version;
    }
    return true;
  }

  async function submitInlineItem(form) {
    if (!canEditBoard() || !state.board) return;
    const boardId = state.board.id;
    const name = form.querySelector('input[name="name"]')?.value.trim() || '';
    const groupId = form.dataset.inlineAddForm;
    if (!name || !groupId) return;
    const button = form.querySelector('[type="submit"]');
    button.disabled = true;
    try {
      const result = await post(apiUrl('create_item'), { board_id: boardId, group_id: groupId, name });
      if (!state.board || String(state.board.id) !== String(boardId)) return;
      const item = result.data || {};
      if (!item.id || item.version == null) {
        await loadBoard(state.board.id, true);
        throw new Error('No se pudo confirmar el elemento. Se recargó el tablero.');
      }
      state.items.push({ ...item, name, group_id: groupId, sort_order: item.sort_order ?? state.items.length, cells: item.cells || {} });
      state.items.sort((a, b) => Number(a.sort_order || 0) - Number(b.sort_order || 0));
      state.inlineAddGroupId = groupId;
      renderActiveView();
      els.boardTableContainer.querySelector('[data-inline-add-form] input[name="name"]')?.focus();
      setNotice('Elemento agregado.', 'success');
    } catch (error) {
      setNotice(errorMessage(error, 'No se pudo agregar el elemento.'), 'error');
      if (document.contains(button)) button.disabled = false;
    }
  }

  function parseEditorValue(editor) {
    const kind = editor.dataset.valueKind;
    if (kind === 'date') return editor.querySelector('input[type="date"]')?.value || '';
    if (kind === 'timeline') {
      const start = editor.querySelector('[data-timeline-part="start"]')?.value || '';
      const end = editor.querySelector('[data-timeline-part="end"]')?.value || '';
      if (!start && !end) return null;
      return { ...(start ? { start } : {}), ...(end ? { end } : {}) };
    }
    if (kind === 'structured') {
      const textarea = editor.querySelector('textarea');
      return setStructuredEditorValue(textarea, ['board_relation', 'subtasks', 'dependency'].includes(editor.dataset.columnType));
    }
    if (kind === 'status') return editor.querySelector('select')?.value ?? '';
    if (kind === 'people') {
      return Array.from(editor.querySelector('select')?.selectedOptions || [], (option) => Number(option.value)).filter(Number.isInteger);
    }
    if (kind === 'tags') return Array.from(editor.querySelector('select')?.selectedOptions || [], (option) => option.value);
    if (kind === 'tags-text') return editor.value.split(',').map((tag) => tag.trim()).filter(Boolean);
    const value = editor.value;
    if (kind === 'number') {
      if (value === '') return null;
      const number = Number(value.replace(/,/g, ''));
      if (!Number.isFinite(number)) throw new Error('Escribe un número válido.');
      return number;
    }
    return value;
  }

  function setEditorDisabled(editor, disabled) {
    if (editor instanceof HTMLInputElement || editor instanceof HTMLSelectElement || editor instanceof HTMLTextAreaElement) {
      editor.disabled = disabled;
      return;
    }
    editor.querySelectorAll('input, select, textarea, button').forEach((control) => { control.disabled = disabled; });
  }

  function editorValidityTarget(editor) {
    return editor instanceof HTMLInputElement || editor instanceof HTMLSelectElement || editor instanceof HTMLTextAreaElement
      ? editor
      : editor.querySelector('textarea, input, select');
  }

  async function saveCell(editor) {
    const item = state.items.find((candidate) => String(candidate.id) === editor.dataset.itemId);
    if (!item || !state.board) return;
    let value;
    try {
      value = parseEditorValue(editor);
    } catch (error) {
      const target = editorValidityTarget(editor);
      if (target) {
        target.setCustomValidity(error.message);
        target.reportValidity();
      } else setNotice(error.message, 'error');
      return;
    }
    const validityTarget = editorValidityTarget(editor);
    validityTarget?.setCustomValidity('');
    const columnId = editor.dataset.columnId;
    const previous = getCellValue(item, { id: columnId });
    if (JSON.stringify(value) === JSON.stringify(previous)) return;
    setEditorDisabled(editor, true);
    try {
      const result = await post(apiUrl('update_cell'), {
        board_id: state.board.id,
        item_id: item.id,
        column_id: columnId,
        value,
        version: item.version
      });
      item.version = result.data?.version ?? item.version;
      if (!item.cells) item.cells = {};
      item.cells[columnId] = value;
      if (result.data?.formula_cells && typeof result.data.formula_cells === 'object' && !Array.isArray(result.data.formula_cells)) {
        Object.assign(item.cells, result.data.formula_cells);
      }
      editor.dataset.savedValue = JSON.stringify(value);
      editor.classList.remove('has-error');
      const editedColumn = state.columns.find((column) => String(column.id) === String(columnId));
      if (editedColumn && ['status', 'dropdown'].includes(columnType(editedColumn))) {
        const tone = statusTone(editedColumn, value);
        editor.dataset.statusTone = tone;
        const cell = editor.closest('td');
        if (cell) {
          cell.dataset.statusTone = tone;
          if (columnType(editedColumn) === 'status') {
            const chosen = parseOptions(editedColumn.options).find((entry) => entry.value === String(value ?? ''));
            if (chosen) cell.style.setProperty('--status-color', chosen.color);
            else cell.style.removeProperty('--status-color');
          }
        }
      }
      if ((editedColumn && ['status', 'dropdown', 'numbers', 'tags'].includes(columnType(editedColumn)))
        || state.activeViewType !== 'table' || boardSearchValue().trim() || state.filters.length) {
        const activeKanbanColumn = state.activeViewType === 'kanban'
          && String(state.viewConfig.kanban_column_id || 'groups') === String(editedColumn?.id || '');
        if (activeKanbanColumn) syncKanbanCardsFromState();
        else renderActiveView();
      }
    } catch (error) {
      editor.classList.add('has-error');
      setNotice(errorMessage(error, 'No se pudo guardar el cambio.'), 'error');
      if (error.status === 409 || error.code === 'conflict' || /409|actualiz|conflict/i.test(error.message)) {
        if (state.activeViewType === 'kanban') {
          setNotice('El tablero cambió en otra sesión. No se guardó el movimiento; vuelve a intentarlo.', 'info');
          syncKanbanCardsFromState();
        } else {
          setNotice('El tablero cambió en otra sesión. Se recargaron los datos más recientes.', 'info');
          await loadBoard(state.board.id, true);
        }
      }
    } finally {
      if (document.contains(editor)) setEditorDisabled(editor, false);
    }
  }

  async function moveItem(select) {
    const item = state.items.find((candidate) => String(candidate.id) === select.dataset.itemId);
    const groupId = select.value;
    if (!item || !groupId || String(item.group_id) === String(groupId)) return;
    select.disabled = true;
    try {
      await moveItemToGroup(item, groupId);
    } finally {
      if (document.contains(select)) {
        select.value = String(item.group_id);
        select.disabled = false;
      }
    }
  }

  async function saveSortableItem(item, groupId, sortOrder, movingItems = [item]) {
    if (itemOrderSaving) { renderActiveView(); return; }
    itemOrderSaving = true;
    const boardId = state.board?.id;
    itemSortables.forEach((sortable) => sortable.option('disabled', true));
    kanbanSortables.forEach((sortable) => sortable.option('disabled', true));
    groupSortable?.option('disabled', true);
    try {
      await moveItemToGroup(item, groupId, sortOrder, movingItems);
    } finally {
      itemOrderSaving = false;
      if (String(state.board?.id) === String(boardId)) {
        if (state.activeViewType === 'kanban') {
          syncKanbanCardsFromState();
          kanbanSortables.forEach((sortable) => sortable.option('disabled', false));
        } else {
          renderActiveView();
          const row = els.boardTableContainer.querySelector(`[data-open-item-details="${item.id}"]`);
          row?.focus({ preventScroll: true });
        }
      }
    }
  }

  async function moveItemToGroup(item, groupId, sortOrder = null, movingItems = [item]) {
    if (!item || !groupId || !canEditBoard()) return;
    if (String(item.group_id) === String(groupId) && sortOrder === null) return;
    let movedCount = 0;
    try {
      if (Number.isInteger(sortOrder) && sortOrder >= 0) {
        const orderedItems = movingItems.slice().sort((a, b) => Number(a.sort_order || 0) - Number(b.sort_order || 0) || Number(a.id) - Number(b.id));
        const reordering = orderedItems.every((candidate) => String(candidate.group_id) === String(groupId));
        const updateKanbanLocally = state.activeViewType === 'kanban' && orderedItems.length === 1 && orderedItems[0].parent_item_id == null;
        const sourceGroupIds = new Set(orderedItems.map((candidate) => String(candidate.group_id)));
        const sequence = reordering ? orderedItems.slice().reverse() : orderedItems;
        for (const candidate of sequence) {
          const originalIndex = orderedItems.findIndex((entry) => String(entry.id) === String(candidate.id));
          const result = await post(apiUrl('move_item'), {
            board_id: state.board.id,
            item_id: candidate.id,
            group_id: groupId,
            sort_order: sortOrder + originalIndex,
            version: candidate.version
          });
          if (updateKanbanLocally) {
            const applied = applyAffectedItems(result.data?.affected_items, candidate, groupId, result.data?.version);
            if (!applied) {
              candidate.group_id = groupId;
              candidate.version = result.data?.version ?? candidate.version;
            }
          }
          movedCount += 1;
        }
        if (updateKanbanLocally) {
          sourceGroupIds.forEach((sourceGroupId) => updateLocalGroupSortOrder(sourceGroupId));
          updateLocalGroupSortOrder(String(groupId), orderedItems, sortOrder);
        } else {
          await loadBoard(state.board.id, true);
        }
        const message = orderedItems.length > 1
          ? (reordering ? `${orderedItems.length} elementos reordenados en el grupo.` : `${orderedItems.length} elementos movidos al grupo.`)
          : (reordering ? 'Elemento reordenado dentro del grupo.' : 'Elemento y subelementos movidos al grupo y posición seleccionados.');
        setNotice(message, 'success');
        return true;
      }
      const payload = {
        board_id: state.board.id,
        item_id: item.id,
        group_id: groupId,
        version: item.version
      };
      const result = await post(apiUrl('move_item'), payload);
      item.group_id = groupId;
      item.version = result.data?.version ?? item.version;
      const hasAffected = applyAffectedItems(result.data?.affected_items, item, groupId, result.data?.version);
      if (!hasAffected) {
        await loadBoard(state.board.id, true);
        setNotice('Elemento y subelementos movidos. Se actualizaron los datos del tablero.', 'success');
        return;
      }
      renderActiveView();
      setNotice('Elemento y sus subelementos movidos al grupo seleccionado.', 'success');
      return true;
    } catch (error) {
      setNotice(errorMessage(error, 'No se pudo mover el elemento.'), 'error');
      if (movedCount || error.status === 409 || error.code === 'conflict' || /409|actualiz|conflict/i.test(error.message)) {
        if (state.activeViewType !== 'kanban') await loadBoard(state.board.id, true);
      }
      return false;
    }
  }

  function updateLocalGroupSortOrder(groupId, insertedItems = [], insertAt = null) {
    const normalizedGroupId = String(groupId);
    const insertedRoots = insertedItems.filter((item) => item.parent_item_id == null);
    const insertedIds = new Set(insertedRoots.map((item) => String(item.id)));
    const roots = state.items
      .filter((item) => String(item.group_id) === normalizedGroupId && item.parent_item_id == null && !insertedIds.has(String(item.id)))
      .sort((a, b) => Number(a.sort_order || 0) - Number(b.sort_order || 0) || Number(a.id) - Number(b.id));
    if (insertedRoots.length) roots.splice(Math.max(0, Math.min(Number(insertAt) || 0, roots.length)), 0, ...insertedRoots);

    const childrenByParent = new Map();
    state.items.forEach((item) => {
      if (item.parent_item_id == null) return;
      const key = String(item.parent_item_id);
      if (!childrenByParent.has(key)) childrenByParent.set(key, []);
      childrenByParent.get(key).push(item);
    });
    childrenByParent.forEach((children) => children.sort((a, b) => Number(a.sort_order || 0) - Number(b.sort_order || 0) || Number(a.id) - Number(b.id)));

    const ordered = [];
    const visited = new Set();
    const appendTree = (current) => {
      const key = String(current.id);
      if (visited.has(key)) return;
      visited.add(key);
      ordered.push(current);
      (childrenByParent.get(key) || []).forEach(appendTree);
    };
    roots.forEach(appendTree);
    state.items
      .filter((item) => String(item.group_id) === normalizedGroupId && !visited.has(String(item.id)))
      .sort((a, b) => Number(a.sort_order || 0) - Number(b.sort_order || 0) || Number(a.id) - Number(b.id))
      .forEach(appendTree);
    ordered.forEach((item, index) => { item.sort_order = index; });
    state.items.sort((a, b) => Number(a.sort_order || 0) - Number(b.sort_order || 0) || Number(a.id) - Number(b.id));
  }

  function syncKanbanCardsFromState() {
    const board = els.boardRendererArea.querySelector('.boards-kanban-board');
    if (!board) return;
    const items = getFilteredItems();
    const cards = new Map([...board.querySelectorAll('.boards-kanban-card[data-kanban-item]')]
      .map((card) => [card.dataset.kanbanItem, card]));
    board.querySelectorAll('.boards-kanban-cards').forEach((list) => {
      const laneColumnId = list.dataset.kanbanColumn;
      const column = laneColumnId ? state.columns.find((candidate) => String(candidate.id) === laneColumnId) : null;
      const laneKey = list.dataset.kanbanLane;
      const laneItems = items.filter((item) => column
        ? stringifyValue(getCellValue(item, column)) === laneKey
        : String(item.group_id) === laneKey);
      list.querySelectorAll(':scope > .boards-kanban-card').forEach((card) => card.remove());
      list.querySelectorAll(':scope > .boards-kanban-empty').forEach((empty) => empty.remove());
      laneItems.forEach((item) => {
        const card = cards.get(String(item.id));
        if (card) list.append(card);
      });
      if (!laneItems.length) list.append(makeElement('p', 'boards-kanban-empty', 'Sin elementos'));
      const count = list.closest('.boards-kanban-lane')?.querySelector('.boards-kanban-count');
      if (count) count.textContent = String(laneItems.length);
    });
  }

  function rootBoardItem(item) {
    let current = item;
    const visited = new Set();
    while (current?.parent_item_id != null && !visited.has(String(current.id))) {
      visited.add(String(current.id));
      current = state.items.find((candidate) => String(candidate.id) === String(current.parent_item_id));
      if (!current) return item;
    }
    return current || item;
  }

  function itemDropPosition(draggedItems, targetGroupId, targetRow, pointerY) {
    const draggedRoots = draggedItems.map(rootBoardItem);
    const draggedRootIds = new Set(draggedRoots.map((item) => String(item.id)));
    const roots = state.items
      .filter((item) => String(item.group_id) === String(targetGroupId) && item.parent_item_id == null && !draggedRootIds.has(String(item.id)))
      .sort((a, b) => Number(a.sort_order || 0) - Number(b.sort_order || 0) || Number(a.id) - Number(b.id));
    if (!targetRow) return roots.length;
    const targetItem = state.items.find((item) => String(item.id) === targetRow.dataset.openItemDetails);
    if (!targetItem) return roots.length;
    const targetRoot = rootBoardItem(targetItem);
    if (draggedRootIds.has(String(targetRoot.id))) return null;
    let index = roots.findIndex((item) => String(item.id) === String(targetRoot.id));
    if (index < 0) return roots.length;
    const rect = targetRow.getBoundingClientRect();
    if (pointerY > rect.top + rect.height / 2) index += 1;
    return index;
  }

  async function moveSelectedItems() {
    const target = document.getElementById('bulkMoveGroup');
    const button = document.getElementById('bulkMoveItems');
    const groupId = target?.value || '';
    if (state.bulkMoveInFlight || !groupId || !canEditBoard() || !state.board || !state.selectedItemIds.size) return;
    const boardId = state.board.id;
    const selected = state.items.filter((item) => state.selectedItemIds.has(String(item.id)) && item.parent_item_id == null);
    let moved = 0;
    let failed = 0;
    let needsReload = false;
    state.bulkMoveInFlight = true;
    button.disabled = true;
    updateSelectionBar();
    try {
      for (const item of selected) {
        if (!state.board || String(state.board.id) !== String(boardId)) break;
        if (String(item.group_id) === groupId) {
          state.selectedItemIds.delete(String(item.id));
          continue;
        }
        try {
          const result = await post(apiUrl('move_item'), {
            board_id: boardId,
            item_id: item.id,
            group_id: groupId,
            version: item.version
          });
          if (!state.board || String(state.board.id) !== String(boardId)) break;
          if (!applyAffectedItems(result.data?.affected_items, item, groupId, result.data?.version)) {
            needsReload = true;
            state.selectedItemIds.clear();
            moved += 1;
            break;
          }
          (result.data?.affected_items || []).forEach((affected) => state.selectedItemIds.delete(String(affected.id)));
          state.selectedItemIds.delete(String(item.id));
          moved += 1;
        } catch (error) {
          failed += 1;
        }
      }
      if (!state.board || String(state.board.id) !== String(boardId)) return;
      if (needsReload) await loadBoard(boardId, true);
      if (!state.board || String(state.board.id) !== String(boardId)) return;
      renderActiveView();
      if (failed) {
        setNotice(`${moved} ${moved === 1 ? 'elemento movido' : 'elementos movidos'}; ${failed} sin mover. Recarga el tablero antes de volver a intentarlo.`, 'error');
      } else {
        setNotice(`${moved} ${moved === 1 ? 'elemento movido' : 'elementos movidos'} al grupo seleccionado.`, 'success');
      }
    } finally {
      state.bulkMoveInFlight = false;
      updateSelectionBar();
    }
  }

  async function trashSelectedItems() {
    if (state.bulkMoveInFlight || !canEditBoard() || !state.board || !state.selectedItemIds.size) return;
    const selected = state.items.filter((item) => state.selectedItemIds.has(String(item.id)) && item.parent_item_id == null);
    if (!selected.length || !await confirmAction(`Se moverán ${selected.length} elemento(s) seleccionado(s) y sus subelementos a la papelera.`, { title: 'Mover elementos a la papelera', confirmLabel: 'Mover a papelera', danger: true })) return;
    const button = document.getElementById('bulkTrashItems');
    button.disabled = true;
    try {
      await post(apiUrl('trash'), { entity_type: 'item', entity_ids: selected.map((item) => item.id), board_id: state.board.id });
      state.selectedItemIds.clear();
      await loadBoard(state.board.id, true);
      setNotice('Elementos movidos a la papelera.', 'success');
    } catch (error) { setNotice(errorMessage(error), 'error'); }
    finally { updateSelectionBar(); }
  }

  function getFormValue(formData, name) {
    return String(formData.get(name) || '').trim();
  }

  function setupDialogs() {
    els.createColumnDialog.addEventListener('close', () => els.createColumnForm.reset());
    document.addEventListener('click', (event) => {
      const action = event.target.closest('[data-recycle-action]');
      if (!action) return;
      event.preventDefault();
      event.stopPropagation();
      runRecycleAction(action);
    });
    els.createItemDialog.addEventListener('close', resetCreateItemMode);
    els.createItemDialog.addEventListener('cancel', resetCreateItemMode);
    document.querySelectorAll('[data-close-dialog]').forEach((button) => {
      button.addEventListener('click', () => closeDialog(button.closest('dialog')));
    });
    [els.createBoardDialog, els.duplicateBoardDialog, els.createWorkspaceDialog, els.workspaceMembersDialog, els.createFolderDialog, els.createGroupDialog, els.createColumnDialog, els.manageLabelsDialog, els.createItemDialog, els.shareBoardDialog, els.saveViewDialog, els.confirmDialog].forEach((dialog) => {
      dialog.addEventListener('click', (event) => {
        if (event.target === dialog) closeDialog(dialog);
      });
    });
    document.getElementById('openCreateBoard')?.addEventListener('click', () => openCreateBoard(state.board?.workspace_id || state.selectedWorkspaceId, state.board?.folder_id || ''));
    document.getElementById('openTrashView')?.addEventListener('click', () => loadRecycleView('trash'));
    document.getElementById('openArchiveView')?.addEventListener('click', () => loadRecycleView('archive'));
    ['trashTypeFilter', 'trashLocationFilter', 'trashDateFilter'].forEach((id) => {
      document.getElementById(id)?.addEventListener('change', renderRecycleEntries);
    });
    document.getElementById('clearTrashFilters')?.addEventListener('click', () => {
      document.getElementById('trashTypeFilter').value = '';
      document.getElementById('trashLocationFilter').value = '';
      document.getElementById('trashDateFilter').value = '';
      renderRecycleEntries();
    });
    document.getElementById('closeTrashArchiveView')?.addEventListener('click', () => {
      document.getElementById('trashArchiveView').hidden = true;
      state.recycleMode = '';
      if (state.board) els.boardWorkspace.hidden = false;
      else showEmptyState();
    });
    document.getElementById('trashBoard')?.addEventListener('click', (event) => {
      event.stopPropagation();
      const button = event.currentTarget;
      button.dataset.recycleAction = 'trash'; button.dataset.recycleType = 'board'; button.dataset.recycleId = String(state.board?.id || '');
      runRecycleAction(button);
    });
    document.getElementById('archiveBoard')?.addEventListener('click', (event) => {
      event.stopPropagation();
      const button = event.currentTarget;
      button.dataset.recycleAction = 'archive'; button.dataset.recycleType = 'board'; button.dataset.recycleId = String(state.board?.id || '');
      runRecycleAction(button);
    });
    document.getElementById('emptyCreateBoard')?.addEventListener('click', () => openCreateBoard());
    document.getElementById('navCreateWorkspace')?.addEventListener('click', () => openDialog(els.createWorkspaceDialog));
    document.getElementById('manageWorkspaceMembers')?.addEventListener('click', async () => {
      if (!selectedWorkspace()?.can_manage_members) return;
      const workspace = selectedWorkspace();
      document.getElementById('workspaceMembersTitle').textContent = `Miembros de ${workspace.name || 'este espacio'}`;
      openDialog(els.workspaceMembersDialog, document.getElementById('workspaceMembersTitle'));
      await loadWorkspaceMembers();
    });
    els.workspaceMemberForm?.addEventListener('submit', addWorkspaceMember);
    els.workspaceMemberSearch?.addEventListener('input', () => {
      els.workspaceMemberUserId.value = '';
      els.workspaceMemberSearch.classList.remove('has-selection');
      const query = els.workspaceMemberSearch.value.trim();
      window.clearTimeout(state.userSearchTimer);
      if (!query) { els.workspaceMemberResults.hidden = true; els.workspaceMemberSearch.setAttribute('aria-expanded', 'false'); return; }
      state.userSearchTimer = window.setTimeout(() => searchWorkspaceUsers(query), 220);
    });
    els.workspaceMemberSearch?.addEventListener('keydown', (event) => {
      if (event.key === 'Escape') {
        shareUserSearchRequest += 1;
        els.workspaceMemberResults.hidden = true;
        els.workspaceMemberSearch.setAttribute('aria-expanded', 'false');
        els.workspaceMemberSearch.removeAttribute('aria-busy');
      }
      if (event.key === 'ArrowDown' && !els.workspaceMemberResults.hidden) {
        event.preventDefault(); els.workspaceMemberResults.querySelector('button')?.focus();
      }
    });
    els.workspaceMemberResults?.addEventListener('keydown', (event) => {
      if (event.key === 'Escape') { els.workspaceMemberResults.hidden = true; els.workspaceMemberSearch.focus(); }
    });
    document.getElementById('navCreateFolder')?.addEventListener('click', () => openCreateFolder());
    document.getElementById('openCreateGroup').addEventListener('click', () => {
      if (canManageStructure()) openDialog(els.createGroupDialog);
      else setNotice('Se requiere permiso de administración para agregar grupos.', 'error');
    });
    document.getElementById('openCreateColumn').addEventListener('click', () => {
      if (canManageStructure()) openDialog(els.createColumnDialog);
      else setNotice('Se requiere permiso de administración para configurar columnas.', 'error');
    });
    document.getElementById('addManagedLabel')?.addEventListener('click', addManagedLabel);
    dialogSubmit(els.manageLabelsForm, async () => {
      if (!canManageStructure()) throw new Error('Se requiere permiso de diseño para editar etiquetas.');
      const columnId = String(els.manageLabelsForm.dataset.columnId || '');
      const rows = Array.from(els.managedLabelsList.querySelectorAll('.boards-managed-label-row'));
      const options = rows.map((row) => ({
        value: row.dataset.optionValue || '',
        label: row.querySelector('.boards-label-name')?.value.trim() || '',
        color: normalizedLabelColor(row.querySelector('.boards-label-color-picker')?.value)
      }));
      if (!options.length) throw new Error('Agrega al menos una etiqueta.');
      if (options.some((option) => !option.value || !option.label)) throw new Error('Cada etiqueta necesita un nombre.');
      const result = await post(apiUrl('update_column_options'), { board_id: state.board.id, column_id: columnId, options });
      const column = state.columns.find((entry) => String(entry.id) === columnId);
      if (!column) throw new Error('La columna ya no está disponible; vuelve a cargar el tablero.');
      column.options = result.data?.options || options;
      closeDialog(els.manageLabelsDialog);
      renderActiveView();
      setNotice('Etiquetas y colores guardados.', 'success');
    });
    document.getElementById('openCreateItem').addEventListener('click', () => openCreateItem());
    document.getElementById('openShareBoard')?.addEventListener('click', async () => {
      els.shareUserSearch.value = '';
      els.shareUserSelect.value = '';
      selectedShareUser = null;
      els.clearShareUser.hidden = true;
      els.shareUserResults.replaceChildren();
      openDialog(els.shareBoardDialog);
      await loadBoardMembers();
      await searchUsers('');
    });
    els.openManageBoardShare?.addEventListener('click', async () => {
      if (!state.board || !canShareBoard()) return;
      els.shareUserSearch.value = '';
      els.shareUserSelect.value = '';
      selectedShareUser = null;
      els.clearShareUser.hidden = true;
      els.shareUserResults.replaceChildren();
      openDialog(els.shareBoardDialog);
      await loadBoardMembers();
      await searchUsers('');
    });
    document.getElementById('openSaveView').addEventListener('click', () => {
      document.getElementById('savedViewType').value = state.activeViewType;
      document.getElementById('savedViewName').value = '';
      document.getElementById('savedViewShared').checked = false;
      openDialog(els.saveViewDialog);
    });

    document.getElementById('openDuplicateBoard')?.addEventListener('click', () => {
      const role = String(state.board?.role || '').toLowerCase();
      if (!['owner', 'designer', 'editor'].includes(role) || !state.board?.id) return;
      document.getElementById('duplicateBoardName').value = `Duplicado de ${state.board.name || 'tablero'}`;
      const destinationSelect = document.getElementById('duplicateBoardWorkspace');
      if (destinationSelect) {
        destinationSelect.replaceChildren();
        state.workspaces.filter((workspace) => canCreateInWorkspace(workspace)).forEach((workspace) => {
          const option = makeElement('option', '', workspace.name || 'Espacio sin nombre');
          option.value = String(workspace.id);
          destinationSelect.append(option);
        });
        const sourceWorkspaceId = String(state.board.workspace_id || '');
        destinationSelect.value = Array.from(destinationSelect.options).some((option) => option.value === sourceWorkspaceId)
          ? sourceWorkspaceId : (destinationSelect.options[0]?.value || '');
      }
      document.getElementById('duplicateBoardMode').value = 'structure';
      document.getElementById('duplicateBoardSubscribers').checked = false;
      document.getElementById('duplicateBoardModeHelp').textContent = 'Se copiarán grupos y columnas, sin elementos.';
      openDialog(els.duplicateBoardDialog);
    });
    document.getElementById('duplicateBoardMode')?.addEventListener('change', (event) => {
      const help = document.getElementById('duplicateBoardModeHelp');
      if (help) help.textContent = event.target.value === 'items'
        ? 'Se copiarán los nombres y la jerarquía de los elementos; los valores de las columnas quedarán vacíos.'
        : event.target.value === 'updates'
          ? 'Se copiarán los elementos, sus valores y las actualizaciones.'
          : 'Se copiarán grupos y columnas, sin elementos.';
    });

    dialogSubmit(els.duplicateBoardForm, async (formData) => {
      const role = String(state.board?.role || '').toLowerCase();
      if (!['owner', 'designer', 'editor'].includes(role)) throw new Error('No tienes permiso para duplicar este tablero.');
      const result = await post(apiUrl('duplicate_board'), {
        board_id: state.board.id,
        name: getFormValue(formData, 'name'),
        workspace_id: getFormValue(formData, 'workspace_id'),
        mode: getFormValue(formData, 'mode') || 'structure',
        keep_subscribers: formData.get('keep_subscribers') === '1'
      });
      const board = result.data || result;
      if (!board.id) throw new Error('El servidor no devolvió el tablero duplicado.');
      closeDialog(els.duplicateBoardDialog);
      await loadBoards();
      const duplicated = state.boards.find((candidate) => String(candidate.id) === String(board.id)) || board;
      if (!state.boards.some((candidate) => String(candidate.id) === String(board.id))) state.boards.push(duplicated);
      renderBoardOptions();
      els.boardSelect.value = String(board.id);
      await loadBoard(board.id);
      setNotice('Tablero duplicado.', 'success');
    });

    dialogSubmit(els.createBoardForm, async (formData) => {
      const name = getFormValue(formData, 'name');
      const description = getFormValue(formData, 'description');
      const workspaceId = getFormValue(formData, 'workspace_id');
      const workspace = state.workspaces.find((entry) => String(entry.id) === String(workspaceId));
      if (!canCreateInWorkspace(workspace)) throw new Error('No tienes permiso para crear tableros en este espacio.');
      const folderId = getFormValue(formData, 'folder_id');
      const visibility = getFormValue(formData, 'visibility') || 'private';
      const result = await post(apiUrl('create_board'), { name, workspace_id: workspaceId, visibility, ...(folderId ? { folder_id: folderId } : {}), ...(description ? { description } : {}) });
      const board = result.data || {};
      if (!board.id) throw new Error('El servidor no devolvió el tablero creado.');
      closeDialog(els.createBoardDialog);
      state.boards.push({ ...board, name: board.name || name });
      state.selectedWorkspaceId = String(workspaceId);
      renderBoardOptions();
      els.boardSelect.value = String(board.id);
      setNotice('Tablero creado.', 'success');
      await loadBoard(board.id);
    });

    dialogSubmit(els.createWorkspaceForm, async (formData) => {
      if (!canCreateBoard) throw new Error('No tienes permiso para crear espacios de trabajo.');
      const name = getFormValue(formData, 'name');
      const visibility = getFormValue(formData, 'visibility') || 'private';
      const result = await post(apiUrl('create_workspace'), { name, visibility });
      const workspace = result.data || {};
      if (!workspace.id) throw new Error('El servidor no devolvió el espacio creado.');
      state.workspaces.push(workspace);
      state.workspaces.sort((a, b) => String(a.name || '').localeCompare(String(b.name || ''), 'es-MX'));
      state.selectedWorkspaceId = String(workspace.id);
      state.board = null;
      closeDialog(els.createWorkspaceDialog);
      renderBoardOptions();
      showEmptyState();
      els.boardsEmptyText.textContent = 'Espacio creado. Agrega una carpeta o crea un tablero para comenzar.';
      setNotice('Espacio de trabajo creado.', 'success');
    });

    dialogSubmit(els.createFolderForm, async (formData) => {
      const name = getFormValue(formData, 'name');
      const workspaceId = getFormValue(formData, 'workspace_id');
      const workspace = state.workspaces.find((entry) => String(entry.id) === String(workspaceId));
      if (!canCreateInWorkspace(workspace)) throw new Error('No tienes permiso para crear carpetas en este espacio.');
      const parentFolderId = getFormValue(formData, 'parent_folder_id');
      const color = getFormValue(formData, 'color');
      const result = await post(apiUrl('create_folder'), { name, color, workspace_id: workspaceId, ...(parentFolderId ? { parent_folder_id: parentFolderId } : {}) });
      const folder = result.data || {};
      if (!folder.id) throw new Error('El servidor no devolvió la carpeta creada.');
      state.folders.push(folder);
      state.folders.sort((a, b) => Number(a.sort_order || 0) - Number(b.sort_order || 0) || String(a.name || '').localeCompare(String(b.name || ''), 'es-MX'));
      state.selectedWorkspaceId = String(workspaceId);
      closeDialog(els.createFolderDialog);
      renderBoardNav();
      setNotice('Carpeta creada.', 'success');
    });

    document.getElementById('newBoardWorkspace')?.addEventListener('change', (event) => refreshFolderChoices(event.target.value, false));
    document.getElementById('newFolderWorkspace')?.addEventListener('change', (event) => refreshFolderChoices(event.target.value, false));

    dialogSubmit(els.createGroupForm, async (formData) => {
      if (!canManageStructure()) throw new Error('Se requiere permiso de administración para agregar grupos.');
      const name = getFormValue(formData, 'name');
      const color = getFormValue(formData, 'color');
      const result = await post(apiUrl('create_group'), { board_id: state.board.id, name, color });
      const group = result.data || {};
      state.groups.push({ id: group.id, name, color, sort_order: group.sort_order ?? state.groups.length });
      state.groups.sort((a, b) => Number(a.sort_order || 0) - Number(b.sort_order || 0));
      closeDialog(els.createGroupDialog);
      renderActiveView();
      setNotice('Grupo creado.', 'success');
    });

    els.newColumnType.addEventListener('change', () => {
      const optionsType = ['status', 'dropdown', 'tags'].includes(els.newColumnType.value);
      els.columnOptionsField.classList.toggle('d-none', !optionsType);
      document.getElementById('columnRatingField').classList.toggle('d-none', els.newColumnType.value !== 'rating');
      const formulaField = document.getElementById('columnFormulaField');
      const isFormula = els.newColumnType.value === 'formula';
      formulaField.classList.toggle('d-none', !isFormula);
      const submitButton = els.createColumnForm.querySelector('[type="submit"]');
      if (isFormula && !state.columnDialogAction?.type) submitButton.textContent = 'Revisar fórmula';
      else if (state.columnDialogAction?.type === 'change-type') submitButton.textContent = 'Revisar conversión';
      else if (!state.columnDialogAction?.type) submitButton.textContent = 'Agregar columna';
      const formulaColumns = document.getElementById('formulaColumnsList');
      const formulaFunctions = document.getElementById('formulaFunctionsList');
      formulaColumns.replaceChildren();
      state.columns.filter((column) => columnType(column) === 'numbers').forEach((column) => {
        const button = document.createElement('button'); button.type = 'button'; button.className = 'boards-formula-insert';
        button.textContent = column.name || `Columna ${column.id}`; button.dataset.formulaInsert = `{#${column.id}}`;
        button.setAttribute('aria-label', `Insertar referencia a ${column.name || `columna ${column.id}`}`); formulaColumns.append(button);
      });
      formulaFunctions.replaceChildren();
      const formulaFunctionLabels = { SUM: 'suma', MULTIPLY: 'multiplica', AVERAGE: 'promedio', MIN: 'mínimo', MAX: 'máximo', ROUND: 'redondea', ABS: 'valor absoluto', IF: 'condición' };
      ['SUM', 'MULTIPLY', 'AVERAGE', 'MIN', 'MAX', 'ROUND', 'ABS', 'IF'].forEach((fn) => {
        const button = document.createElement('button'); button.type = 'button'; button.className = 'boards-formula-insert';
        button.textContent = `${fn} · ${formulaFunctionLabels[fn]}`; button.dataset.formulaInsert = `${fn}()`; button.setAttribute('aria-label', `Insertar función ${fn}: ${formulaFunctionLabels[fn]}`); formulaFunctions.append(button);
      });
      const help = {
        status: 'Define los estados y su orden. Cada uno tendrá un color inicial que podrás ajustar después.',
        formula: 'Calcula un resultado por elemento con columnas numéricas y las funciones disponibles.',
        people: 'La celda permite buscar usuarios activos de TotalGas.',
        person: 'La celda permite asignar una persona activa de TotalGas.',
        team: 'La celda acepta texto o JSON; no hay catálogo de equipos disponible.',
        file: 'Adjunta archivos desde la celda o desde Detalles. Máximo 500 MB; las imágenes conservan su formato original y los videos MP4/WebM se reproducen en la vista previa. Los archivos quedan disponibles inmediatamente y no se analizan con antivirus.',
        board_relation: 'La relación debe incluir un tablero o elemento al que tengas acceso.',
        subtasks: 'Usa una lista u objeto JSON con IDs de elementos del mismo tablero.',
        dependency: 'Usa una lista u objeto JSON con IDs de elementos del mismo tablero.'
      };
      els.columnTypeHelp.textContent = help[els.newColumnType.value] || 'El tipo determina el editor y las validaciones disponibles para cada celda.';
      const optionsHelp = els.columnOptionsField.querySelector('.boards-field-help');
      if (optionsHelp) optionsHelp.textContent = els.newColumnType.value === 'status'
        ? 'Los estados se mostrarán como etiquetas coloreadas. Puedes cambiar sus colores después.'
        : 'Agrega opciones en el orden en que quieres que aparezcan.';
      document.getElementById('addColumnOption').querySelector('span').textContent = els.newColumnType.value === 'status' ? 'Agregar estado' : 'Agregar opción';
      renderNewColumnOptions();
      els.columnOptionsField.querySelectorAll('.boards-new-option-name').forEach((input) => { input.disabled = !optionsType; });
    });
    document.getElementById('columnFormulaField').addEventListener('click', (event) => {
      if (event.target.closest('#focusColumnFormula')) { document.getElementById('newColumnFormula').focus(); return; }
      const button = event.target.closest('[data-formula-insert]');
      if (!button) return;
      const input = document.getElementById('newColumnFormula');
      const start = input.selectionStart ?? input.value.length;
      const end = input.selectionEnd ?? start;
      const insertion = button.dataset.formulaInsert;
      let prefix = '';
      if (insertion.startsWith('{#')) {
        const before = input.value.slice(0, start);
        const after = input.value.slice(end);
        const previousIsValue = /(?:\{#\d+\}|\d+(?:\.\d+)?|\))\s*$/.test(before);
        const nextNeedsNoSeparator = /^\s*(?:,|[+\-*/<>])/.test(after);
        if (previousIsValue && !nextNeedsNoSeparator) {
          let depth = 0;
          let openParen = -1;
          for (let index = before.length - 1; index >= 0; index -= 1) {
            if (before[index] === ')') depth += 1;
            else if (before[index] === '(') {
              if (depth === 0) { openParen = index; break; }
              depth -= 1;
            }
          }
          const insideFunction = openParen >= 0 && /[A-Za-z]+\s*$/.test(before.slice(0, openParen));
          prefix = insideFunction ? ', ' : ' + ';
        }
      }
      input.setRangeText(`${prefix}${insertion}`, start, end, 'end');
      input.focus();
      if (insertion.endsWith('()')) input.setSelectionRange(input.selectionStart - 1, input.selectionStart - 1);
      input.dispatchEvent(new Event('input', { bubbles: true }));
    });
    document.getElementById('addColumnOption').addEventListener('click', () => addNewColumnOption());
    document.getElementById('newColumnOptionsList').addEventListener('input', (event) => {
      if (event.target.matches('.boards-new-option-name')) syncNewColumnOptions();
    });
    document.getElementById('newColumnOptionsList').addEventListener('click', handleNewColumnOptionAction);
    document.getElementById('newColumnOptionsList').addEventListener('keydown', (event) => {
      if (event.key !== 'Enter' || !event.target.matches('.boards-new-option-name')) return;
      event.preventDefault();
      const row = event.target.closest('.boards-new-option-row');
      const rows = Array.from(document.querySelectorAll('#newColumnOptionsList .boards-new-option-row'));
      addNewColumnOption(rows.indexOf(row) + 1);
    });
    els.createColumnForm.addEventListener('reset', () => {
      window.setTimeout(() => {
        state.insertAfterColumnId = '';
        state.columnDialogAction = null;
        document.getElementById('createColumnTitle').textContent = 'Configurar columna';
        els.createColumnForm.querySelector('[type="submit"]').textContent = 'Agregar columna';
        document.getElementById('columnNameField').classList.remove('d-none');
        document.getElementById('columnTypeField').classList.remove('d-none');
        els.newColumnOptions.value = '';
        document.getElementById('newColumnFormula').value = '';
        document.getElementById('columnFormulaField').classList.add('d-none');
        els.newColumnType.dispatchEvent(new Event('change'));
      }, 0);
    });
    dialogSubmit(els.createColumnForm, async (formData) => {
      if (!canManageStructure()) throw new Error('Se requiere permiso de administración para agregar columnas.');
      if (state.columnDialogAction?.type === 'rename') {
        const columnId = state.columnDialogAction.columnId;
        const name = getFormValue(formData, 'name').trim();
        if (!name) throw new Error('Escribe un nombre para la columna.');
        await post(apiUrl('rename_column'), { board_id: state.board.id, column_id: columnId, name });
        const column = state.columns.find((entry) => String(entry.id) === String(columnId));
        if (column) column.name = name;
        closeDialog(els.createColumnDialog);
        renderActiveView();
        setNotice('Nombre de columna actualizado.', 'success');
        return;
      }
      if (state.columnDialogAction?.type === 'change-type') {
        const columnId = state.columnDialogAction.columnId;
        const column = state.columns.find((entry) => String(entry.id) === String(columnId));
        const type = getFormValue(formData, 'type');
        if (!column) throw new Error('La columna ya no está disponible; vuelve a cargar el tablero.');
        let options = [];
        if (['status', 'dropdown', 'tags'].includes(type)) {
          const priorOptions = state.columnDialogAction.originalOptions || [];
          options = els.newColumnOptions.value.split(/\r?\n/).map((label) => label.trim()).filter(Boolean).map((label, index) => {
            const prior = priorOptions.find((option) => option.label === label || option.value === label);
            return prior ? { ...prior, label } : { value: label, label, color: statusLabelColor(label, index) };
          });
        } else if (type === 'rating') {
          const display = getFormValue(formData, 'rating_display') === 'percentage' ? 'percentage' : 'stars';
          options = { display, max: display === 'percentage' ? 100 : 5 };
        } else if (type === 'formula') {
          const formula = document.getElementById('newColumnFormula').value.trim();
          if (!formula) throw new Error('Escribe una expresión para la fórmula.');
          options = { formula };
        }
        const payload = { board_id: state.board.id, column_id: columnId, type, options };
        const preview = await post(apiUrl('preview_column_type_change'), payload);
        const detail = preview.data || {};
        const examples = Array.isArray(detail.invalid_examples) ? detail.invalid_examples.map((entry) => `Elemento ${entry.item_id}: ${entry.reason}`).join('\n') : '';
        const summary = `Tipo actual: ${detail.from_type || column.type}\nTipo nuevo: ${type}\n\nValores compatibles: ${detail.valid_count ?? '—'}\nValores inválidos: ${detail.invalid_count ?? '—'}\nConflictos de valor único: ${detail.unique_conflict_count ?? '—'}${examples ? `\n\nEjemplos:\n${examples}` : ''}`;
        if (!detail.can_commit) throw new Error(`${summary}\n\nAjusta el tipo u opciones y vuelve a revisar. No se modificó la columna.`);
        const confirmed = await confirmAction(summary, { title: 'Revisar cambio de tipo', confirmLabel: 'Cambiar tipo' });
        if (!confirmed) { closeDialog(els.createColumnDialog); return; }
        await post(apiUrl('change_column_type'), payload);
        closeDialog(els.createColumnDialog);
        await loadBoard(state.board.id, true);
        setNotice('Tipo de columna actualizado.', 'success');
        return;
      }
      const name = getFormValue(formData, 'name');
      const type = getFormValue(formData, 'type');
      let options = ['status', 'dropdown', 'tags'].includes(type)
        ? els.newColumnOptions.value.split(/\r?\n/).map((value) => value.trim()).filter(Boolean)
        : undefined;
      if (type === 'status' && options?.length) {
        options = options.map((label, index) => ({ value: label, label, color: statusLabelColor(label, index) }));
      }
      if (type === 'rating') {
        const display = getFormValue(formData, 'rating_display') === 'percentage' ? 'percentage' : 'stars';
        options = { display, max: display === 'percentage' ? 100 : 5 };
      }
      if (type === 'formula') {
        const formula = document.getElementById('newColumnFormula').value.trim();
        if (!formula) throw new Error('Escribe una expresión para la fórmula.');
        options = { formula };
      }
      const result = await post(apiUrl('create_column'), { board_id: state.board.id, name, type, ...(options ? { options } : {}), ...(state.insertAfterColumnId ? { insert_after_column_id: state.insertAfterColumnId } : {}) });
      const column = result.data || {};
      state.columns.push({ id: column.id, name, type, options: options || [], required: false, sort_order: column.sort_order ?? state.columns.length });
      state.insertAfterColumnId = '';
      state.columns.sort((a, b) => Number(a.sort_order || 0) - Number(b.sort_order || 0));
      closeDialog(els.createColumnDialog);
      if (type === 'formula') await loadBoard(state.board.id, true);
      else renderActiveView();
      setNotice('Columna agregada.', 'success');
    });

    dialogSubmit(els.createItemForm, async (formData) => {
      if (!canEditBoard()) throw new Error('No tienes permiso para editar este tablero.');
      const name = getFormValue(formData, 'name');
      const groupId = els.newItemGroup.value;
      const parentId = state.createParentId;
      const result = await post(apiUrl('create_item'), { board_id: state.board.id, group_id: groupId, name, ...(parentId ? { parent_item_id: parentId } : {}) });
      const item = result.data || {};
      if (!item.id || item.version == null) {
        await loadBoard(state.board.id, true);
        throw new Error('No se pudo confirmar la versión del elemento. Se actualizaron los datos del tablero.');
      }
      state.items.push({ ...item, name, group_id: groupId, ...(parentId ? { parent_item_id: item.parent_item_id ?? parentId } : {}), sort_order: item.sort_order ?? state.items.length, cells: item.cells || {} });
      state.items.sort((a, b) => Number(a.sort_order || 0) - Number(b.sort_order || 0));
      state.createParentId = '';
      els.newItemGroup.disabled = false;
      closeDialog(els.createItemDialog);
      renderActiveView();
      setNotice('Elemento agregado.', 'success');
    });

    dialogSubmit(els.shareBoardForm, async (formData) => {
      if (!canShareBoard()) throw new Error('Se requiere permiso de diseño para compartir este tablero.');
      const userId = getFormValue(formData, 'user_id');
      const role = getFormValue(formData, 'role');
      if (!userId) throw new Error('Selecciona una persona del equipo.');
      await post(apiUrl('share_board'), { board_id: state.board.id, user_id: userId, role });
      await loadBoardMembers();
      closeDialog(els.shareBoardDialog);
      setNotice('Acceso actualizado.', 'success');
    });

    dialogSubmit(els.saveViewForm, async (formData) => {
      const name = getFormValue(formData, 'name');
      const viewType = normalizeViewType(getFormValue(formData, 'view_type'));
      const isShared = Boolean(formData.get('is_shared'));
      if (isShared && !canShareBoard()) throw new Error('No tienes permiso para compartir vistas.');
      const result = await post(apiUrl('create_view'), {
        board_id: state.board.id,
        name,
        view_type: viewType,
        config: savedViewConfig(),
        is_shared: isShared
      });
      const view = result.data || {};
      if (!view.id) throw new Error('La vista se guardó, pero el servidor no devolvió su identificador.');
      const saved = { ...view, name: view.name || name, view_type: view.view_type || viewType, config: view.config || savedViewConfig(), is_shared: view.is_shared ?? isShared };
      state.views.push(saved);
      state.viewsAvailable = true;
      closeDialog(els.saveViewDialog);
      renderSavedViews();
      applySavedView(saved);
      setNotice('Vista guardada.', 'success');
    });
  }

  async function searchUsers(query) {
    const requestId = ++shareUserSearchRequest;
    const params = new URLSearchParams({ q: query, board_id: String(state.board?.id || ''), directory: '1' });
    if (!state.board) return;
    els.shareUserSearch.setAttribute('aria-busy', 'true');
    els.shareUserResults.replaceChildren(makeElement('div', 'boards-share-user-empty', 'Buscando personas…'));
    els.shareUserResults.hidden = false;
    try {
      const result = await request(`${apiUrl('users')}?${params.toString()}`);
      if (requestId !== shareUserSearchRequest || !els.shareBoardDialog.open) return;
      const users = (Array.isArray(result.data) ? result.data : []).filter((user) =>
        !state.boardMembers.some((member) => String(member.user_id) === String(user.id))
      );
      els.shareUserResults.replaceChildren();
      if (!users.length) {
        els.shareUserResults.append(makeElement('div', 'boards-share-user-empty', query ? 'No hay usuarios activos de TG que coincidan.' : 'Escribe un nombre para buscar usuarios activos de TG.'));
      }
      users.forEach((user) => {
        const option = makeElement('button', 'boards-share-user-option');
        option.type = 'button';
        option.setAttribute('role', 'option');
        option.setAttribute('aria-selected', String(selectedShareUser?.id) === String(user.id) ? 'true' : 'false');
        const initials = String(user.name || user.username || '?').trim().split(/\s+/).slice(0, 2).map((part) => part[0]).join('').toLocaleUpperCase('es-MX');
        option.append(makeElement('span', 'boards-share-user-avatar', initials || '?'));
        const copy = makeElement('span', 'boards-share-user-copy');
        copy.append(makeElement('strong', '', user.name || user.username || 'Persona'));
        const secondary = user.username && user.username !== user.name ? user.username : (user.email || '');
        if (secondary) copy.append(makeElement('small', '', secondary));
        option.append(copy);
        option.addEventListener('click', () => {
          shareUserSearchRequest += 1;
          window.clearTimeout(state.userSearchTimer);
          selectedShareUser = user;
          els.shareUserSelect.value = String(user.id);
          els.shareUserSearch.value = user.name || user.username || '';
          els.shareUserSearch.setAttribute('aria-expanded', 'false');
          els.shareUserSearch.classList.add('has-selection');
          els.clearShareUser.hidden = false;
          els.shareUserResults.hidden = true;
        });
        els.shareUserResults.append(option);
      });
      els.shareUserSearch.setAttribute('aria-expanded', 'true');
    } catch (error) {
      if (requestId !== shareUserSearchRequest) return;
      els.shareUserResults.replaceChildren(makeElement('div', 'boards-share-user-empty', errorMessage(error, 'No se pudo buscar personas.')));
      els.shareUserSearch.setAttribute('aria-expanded', 'true');
    } finally {
      if (requestId === shareUserSearchRequest) els.shareUserSearch.removeAttribute('aria-busy');
    }
  }

  async function loadBoardMembers() {
    if (!state.board) return;
    const boardId = String(state.board.id);
    const requestId = ++boardMembersRequest;
    setDetailStatus('boardMembersStatus', 'Cargando personas…');
    setDetailStatus('manageBoardMembersStatus', 'Cargando personas…');
    els.boardMembersList.replaceChildren();
    els.manageBoardMembersList?.replaceChildren();
    try {
      const params = new URLSearchParams({ board_id: boardId });
      const result = await request(`${apiUrl('members')}?${params.toString()}`);
      if (requestId !== boardMembersRequest || String(state.board?.id || '') !== boardId) return;
      const data = result.data || {};
      state.boardMembers = Array.isArray(data.members) ? data.members : [];
      const entries = [{ ...data.owner, role: 'owner', isOwner: true }, ...state.boardMembers];
      entries.forEach((member) => {
        const id = String(member.user_id ?? '');
        const row = makeElement('div', 'boards-member-row');
        row.setAttribute('role', 'listitem');
        const details = makeElement('div', 'boards-member-person');
        const displayName = member.name || member.username || 'Usuario de TG';
        details.append(makeElement('strong', '', displayName));
        if (member.username && member.username !== displayName) details.append(makeElement('span', '', member.username));
        else if (member.email) details.append(makeElement('span', '', member.email));
        const roleLabels = { owner: 'Propietario', designer: 'Diseñador', editor: 'Editor', contributor: 'Colaborador', viewer: 'Lector' };
        row.append(details, makeElement('span', 'boards-member-role', roleLabels[String(member.role || '').toLowerCase()] || String(member.role || 'Acceso')));
        if (member.access_source) row.append(makeElement('span', 'boards-member-source', accessSourceLabel(member.access_source)));
        if (member.residual_access) {
          const residual = member.residual_access;
          row.append(makeElement('span', 'boards-member-source', `Si se retira la invitación: ${residual.role || 'lector'} por ${accessSourceLabel(residual.source)}`));
        }
        if (!member.isOwner && canShareBoard()) {
          const roleSelect = document.createElement('select');
          roleSelect.className = 'form-select boards-member-role-select';
          roleSelect.dataset.updateMemberRole = id;
          roleSelect.setAttribute('aria-label', `Cambiar función de ${displayName}`);
          [['viewer', 'Lector'], ['contributor', 'Colaborador'], ['editor', 'Editor'], ['designer', 'Diseñador']].forEach(([value, label]) => roleSelect.add(new Option(label, value)));
          roleSelect.value = ['viewer', 'contributor', 'editor', 'designer'].includes(String(member.role || '').toLowerCase()) ? String(member.role).toLowerCase() : 'viewer';
          row.append(roleSelect);
          const revoke = makeElement('button', 'boards-text-button is-danger', 'Retirar acceso');
          revoke.type = 'button';
          revoke.dataset.revokeMember = id;
          revoke.setAttribute('aria-label', `Retirar acceso a ${displayName}`);
          row.append(revoke);
        }
        els.boardMembersList.append(row);
        els.manageBoardMembersList?.append(row.cloneNode(true));
      });
      const boardName = state.board?.name || 'este tablero';
      const message = `${entries.length} ${entries.length === 1 ? 'persona' : 'personas'} con acceso en «${boardName}»`;
      setDetailStatus('boardMembersStatus', message);
      setDetailStatus('manageBoardMembersStatus', message);
    } catch (error) {
      if (requestId !== boardMembersRequest || String(state.board?.id || '') !== boardId) return;
      const message = errorMessage(error, 'No se pudo cargar la lista de acceso.');
      setDetailStatus('boardMembersStatus', message, true);
      setDetailStatus('manageBoardMembersStatus', message, true);
      els.boardMembersList.append(makeElement('p', 'boards-detail-empty', 'La lista de personas no está disponible.'));
      els.manageBoardMembersList?.append(makeElement('p', 'boards-detail-empty', 'La lista de personas no está disponible.'));
    }
  }

  async function revokeBoardMember(userId) {
    if (!canShareBoard()) return;
    const member = state.boardMembers.find((entry) => String(entry.user_id) === String(userId));
    const directoryName = member?.name || member?.username || 'usuario de TG';
    const residual = member?.residual_access;
    const remaining = residual ? ` Seguirá teniendo acceso como ${residual.role || 'miembro'} por ${accessSourceLabel(residual.source)}.` : ' No se reporta otro acceso heredado.';
    const residualNotice = document.getElementById('boardResidualAccessNotice');
    if (residualNotice) {
      residualNotice.textContent = residual
        ? `${directoryName} conservará acceso como ${residual.role || 'miembro'} por ${accessSourceLabel(residual.source)} después de retirar la invitación directa.`
        : `No se reporta otro acceso para ${directoryName} después de retirar la invitación directa.`;
      residualNotice.hidden = false;
    }
    if (!await confirmAction(`¿Retirar la invitación directa de ${directoryName}?${remaining}`, { title: 'Retirar invitación', confirmLabel: 'Retirar acceso', danger: true })) return;
    try {
      await post(apiUrl('revoke_member'), { board_id: state.board.id, user_id: userId });
      await loadBoardMembers();
      await loadBoards();
      setNotice(residual ? `Invitación directa retirada. ${directoryName} conserva acceso por ${accessSourceLabel(residual.source)}.` : `Invitación directa retirada de ${directoryName}.`, 'success');
    } catch (error) { setNotice(errorMessage(error, 'No se pudo retirar el acceso.'), 'error'); }
  }

  async function selectManageBoard(boardId) {
    const board = getManageableBoards().find((entry) => String(entry.id) === String(boardId));
    state.board = board || null;
    state.boardMembers = [];
    if (els.openManageBoardShare) els.openManageBoardShare.disabled = !board;
    if (!board) {
      els.manageBoardMembersList?.replaceChildren();
      if (els.manageBoardMembersStatus) els.manageBoardMembersStatus.textContent = 'Selecciona un tablero.';
      return;
    }
    await loadBoardMembers();
  }

  function handleManageBoardSelection() {
    const boardId = String(els.manageBoardSelect?.value || '');
    if (!boardId || String(state.board?.id || '') === boardId) return;
    selectManageBoard(boardId);
  }

  async function updateBoardMemberRole(userId, role, select) {
    if (!canShareBoard() || !state.board) return;
    const member = state.boardMembers.find((entry) => String(entry.user_id) === String(userId));
    if (!member || String(member.role).toLowerCase() === role) return;
    select.disabled = true;
    setDetailStatus('boardMembersStatus', `Guardando función de ${member.name || member.username || 'la persona'}…`);
    setDetailStatus('manageBoardMembersStatus', `Guardando función de ${member.name || member.username || 'la persona'}…`);
    try {
      await post(apiUrl('share_board'), { board_id: state.board.id, user_id: userId, role });
      await loadBoardMembers();
      setNotice('Función actualizada.', 'success');
    } catch (error) {
      await loadBoardMembers();
      setNotice(errorMessage(error, 'No se pudo actualizar la función.'), 'error');
    }
  }

  function selectedWorkspace() {
    return state.workspaces.find((workspace) => String(workspace.id) === String(state.selectedWorkspaceId));
  }

  async function loadWorkspaceMembers() {
    const workspace = selectedWorkspace();
    if (!workspace?.can_manage_members) return;
    els.workspaceMembersStatus.textContent = 'Cargando miembros…';
    els.workspaceMembersList.replaceChildren();
    els.workspaceMembersOwner.replaceChildren();
    els.workspaceMembersOwner.hidden = true;
    els.workspaceMembersOwner.dataset.userId = '';
    try {
      const result = await request(`${apiUrl('workspace_members')}?workspace_id=${encodeURIComponent(workspace.id)}`);
      const data = result.data || {};
      state.workspaceMembers = Array.isArray(data.members) ? data.members : [];
      if (data.owner) {
        els.workspaceMembersOwner.hidden = false;
        els.workspaceMembersOwner.dataset.userId = String(data.owner.user_id ?? data.owner.id ?? '');
        const ownerName = data.owner.name || data.owner.username || 'Propietario del espacio';
        els.workspaceMembersOwner.append(makeElement('strong', '', ownerName), makeElement('span', '', 'Propietario del espacio'));
      } else els.workspaceMembersOwner.dataset.userId = '';
      state.workspaceMembers.forEach((member) => {
        const row = makeElement('div', 'boards-member-row boards-workspace-member-row');
        row.setAttribute('role', 'listitem');
        const details = makeElement('div', 'boards-member-person');
        const displayName = member.name || member.username || 'Usuario de TG';
        details.append(makeElement('strong', '', displayName));
        if (member.username && member.username !== displayName) details.append(makeElement('span', '', member.username));
        const role = document.createElement('select');
        role.className = 'form-select boards-workspace-role-select';
        role.setAttribute('aria-label', `Función de ${displayName}`);
        [['viewer', 'Lector'], ['editor', 'Editor']].forEach(([value, label]) => {
          const option = makeElement('option', '', label); option.value = value; role.append(option);
        });
        role.value = member.role === 'editor' ? 'editor' : 'viewer';
        role.addEventListener('change', async () => {
          role.disabled = true;
          try {
            await post(apiUrl('update_workspace_member'), { workspace_id: workspace.id, user_id: member.user_id, role: role.value });
            setNotice(`Función de ${displayName} actualizada.`, 'success');
            await loadWorkspaceMembers();
          } catch (error) {
            setNotice(errorMessage(error, 'No se pudo cambiar la función.'), 'error');
            role.value = member.role === 'editor' ? 'editor' : 'viewer';
            role.disabled = false;
          }
        });
        const revoke = makeElement('button', 'boards-text-button is-danger', 'Retirar');
        revoke.type = 'button';
        revoke.setAttribute('aria-label', `Retirar a ${displayName} del espacio`);
        revoke.addEventListener('click', async () => {
          if (!await confirmAction(`¿Retirar a ${displayName} de este espacio? Los tableros compartidos directamente seguirán disponibles.`, { title: 'Retirar del espacio', confirmLabel: 'Retirar persona', danger: true })) return;
          revoke.disabled = true;
          try {
            await post(apiUrl('revoke_workspace_member'), { workspace_id: workspace.id, user_id: member.user_id });
            setNotice(`${displayName} fue retirado del espacio.`, 'success');
            await loadWorkspaceMembers();
            await refreshStructurePreservingBoard();
          } catch (error) { revoke.disabled = false; setNotice(errorMessage(error, 'No se pudo retirar a la persona.'), 'error'); }
        });
        row.append(details, role, revoke);
        els.workspaceMembersList.append(row);
      });
      els.workspaceMembersStatus.textContent = state.workspaceMembers.length ? `${state.workspaceMembers.length} miembros` : 'Este espacio no tiene miembros adicionales.';
    } catch (error) {
      els.workspaceMembersStatus.textContent = errorMessage(error, 'No se pudieron cargar los miembros del espacio.');
      els.workspaceMembersList.append(makeElement('p', 'boards-detail-empty', 'La lista de miembros no está disponible.'));
    }
  }

  async function refreshStructurePreservingBoard() {
    const result = await request(apiUrl('structure'));
    const structure = result.data || {};
    state.workspaces = Array.isArray(structure.workspaces) ? structure.workspaces : [];
    state.boards = Array.isArray(structure.boards) ? structure.boards : [];
    state.folders = Array.isArray(structure.folders) ? structure.folders : [];
    renderBoardNav();
    renderBoardOptions();
  }

  async function searchWorkspaceUsers(query) {
    const dialog = els.workspaceMembersDialog;
    const requestId = ++shareUserSearchRequest;
    const params = new URLSearchParams({ q: query, workspace_id: String(state.selectedWorkspaceId || ''), directory: '1' });
    els.workspaceMemberResults.hidden = false;
    els.workspaceMemberResults.replaceChildren(makeElement('div', 'boards-share-user-empty', 'Buscando personas…'));
    els.workspaceMemberSearch.setAttribute('aria-busy', 'true');
    try {
      const result = await request(`${apiUrl('users')}?${params.toString()}`);
      if (requestId !== shareUserSearchRequest || !dialog.open) return;
      const currentIds = new Set(state.workspaceMembers.map((member) => String(member.user_id)));
      const workspaceOwner = els.workspaceMembersOwner.dataset.userId || '';
      if (workspaceOwner) currentIds.add(String(workspaceOwner));
      const users = (Array.isArray(result.data) ? result.data : []).filter((user) => user && user.id != null && !currentIds.has(String(user.id)));
      els.workspaceMemberResults.replaceChildren();
      if (!users.length) els.workspaceMemberResults.append(makeElement('div', 'boards-share-user-empty', query ? 'No hay usuarios activos de TG que coincidan.' : 'Escribe un nombre para buscar usuarios activos de TG.'));
      users.forEach((user) => {
        const option = makeElement('button', 'boards-share-user-option');
        option.type = 'button'; option.setAttribute('role', 'option');
        option.append(makeElement('span', 'boards-share-user-avatar', String(user.name || user.username || '?').trim().split(/\s+/).slice(0, 2).map((part) => part[0]).join('').toUpperCase()));
        const copy = makeElement('span', 'boards-share-user-copy');
        copy.append(makeElement('strong', '', user.name || user.username || 'Persona'));
        if (user.username) copy.append(makeElement('small', '', user.username));
        option.append(copy);
        option.addEventListener('click', () => {
          shareUserSearchRequest += 1;
          els.workspaceMemberUserId.value = String(user.id);
          els.workspaceMemberSearch.value = user.name || user.username || '';
          els.workspaceMemberSearch.setAttribute('aria-expanded', 'false');
          els.workspaceMemberResults.hidden = true;
          els.workspaceMemberSearch.classList.add('has-selection');
        });
        els.workspaceMemberResults.append(option);
      });
      els.workspaceMemberSearch.setAttribute('aria-expanded', 'true');
    } catch (error) {
      if (requestId === shareUserSearchRequest) {
        els.workspaceMemberResults.replaceChildren(makeElement('div', 'boards-share-user-empty', errorMessage(error, 'No se pudo buscar personas.')));
        els.workspaceMemberSearch.setAttribute('aria-expanded', 'true');
      }
    } finally {
      if (requestId === shareUserSearchRequest) els.workspaceMemberSearch.removeAttribute('aria-busy');
    }
  }

  async function addWorkspaceMember(event) {
    event.preventDefault();
    const workspace = selectedWorkspace();
    const userId = els.workspaceMemberUserId.value;
    const role = document.getElementById('workspaceMemberRole').value;
    if (!workspace?.can_manage_members || !userId) return;
    const submit = els.workspaceMemberForm.querySelector('[type="submit"]');
    submit.disabled = true;
    els.workspaceMembersStatus.textContent = 'Agregando miembro…';
    try {
      await post(apiUrl('share_workspace'), { workspace_id: workspace.id, user_id: userId, role });
      els.workspaceMemberForm.reset();
      els.workspaceMemberUserId.value = '';
      els.workspaceMemberSearch.classList.remove('has-selection');
      setNotice('Miembro agregado al espacio.', 'success');
      await loadWorkspaceMembers();
      await refreshStructurePreservingBoard();
    } catch (error) {
      els.workspaceMembersStatus.textContent = errorMessage(error, 'No se pudo agregar al miembro.');
    } finally { submit.disabled = false; }
  }

  function attachEvents() {
    document.getElementById('boardNavSearch')?.addEventListener('input', renderBoardNav);
    const workspacePickerButton = document.getElementById('workspacePickerButton');
    const workspacePickerOptions = document.getElementById('workspacePickerOptions');
    workspacePickerButton?.addEventListener('click', () => {
      const opening = workspacePickerOptions?.hidden;
      if (!workspacePickerOptions) return;
      workspacePickerOptions.hidden = !opening;
      workspacePickerButton.setAttribute('aria-expanded', String(Boolean(opening)));
      workspacePickerButton.closest('.boards-workspace-menu')?.classList.toggle('is-open', Boolean(opening));
      if (opening) workspacePickerOptions.querySelector('[aria-selected="true"]')?.focus();
    });
    workspacePickerOptions?.addEventListener('click', (event) => {
      const option = event.target.closest('[data-workspace-id]');
      if (!option || !els.workspaceSelect) return;
      els.workspaceSelect.value = option.dataset.workspaceId;
      closeWorkspacePicker();
      els.workspaceSelect.dispatchEvent(new Event('change', { bubbles: true }));
      workspacePickerButton?.focus();
    });
    workspacePickerOptions?.addEventListener('keydown', (event) => {
      const current = event.target.closest('[data-workspace-id]');
      if (event.key === 'Escape') {
        closeWorkspacePicker();
        workspacePickerButton?.focus();
      } else if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
        event.preventDefault();
        const items = [...workspacePickerOptions.querySelectorAll('[data-workspace-id]')];
        const index = items.indexOf(current);
        const step = event.key === 'ArrowDown' ? 1 : -1;
        items[(index + step + items.length) % items.length]?.focus();
      }
    });
    document.addEventListener('click', (event) => {
      if (!event.target.closest('.boards-workspace-menu')) closeWorkspacePicker();
    });
    workspacePickerButton?.addEventListener('keydown', (event) => {
      if (event.key === 'Escape') closeWorkspacePicker();
    });
    els.workspaceSelect?.addEventListener('change', () => {
      state.selectedWorkspaceId = els.workspaceSelect.value;
      state.board = null;
      renderBoardNav();
      const firstBoard = state.boards.find((board) => String(board.workspace_id) === String(state.selectedWorkspaceId));
      if (firstBoard) {
        els.boardSelect.value = String(firstBoard.id);
        loadBoard(firstBoard.id);
      } else {
        els.boardSelect.value = '';
        updateBoardRoute('');
        showEmptyState();
        els.boardsEmptyText.textContent = 'Este espacio aún no tiene tableros a los que tengas acceso.';
      }
    });
    document.getElementById('boardNavList')?.addEventListener('click', (event) => {
      if (Date.now() < suppressNavClickUntil) {
        suppressNavClickUntil = 0;
        event.preventDefault();
        event.stopImmediatePropagation();
        return;
      }
      const button = event.target.closest('[data-nav-board]');
      if (button) {
        els.boardSelect.value = button.dataset.navBoard;
        loadBoard(button.dataset.navBoard);
        return;
      }
      const recycleFolder = event.target.closest('[data-recycle-type="folder"]');
      if (recycleFolder) {
        event.preventDefault();
        event.stopPropagation();
        runRecycleAction(recycleFolder);
        return;
      }
      const folderToggle = event.target.closest('[data-toggle-folder]');
      if (folderToggle) {
        const id = folderToggle.dataset.toggleFolder;
        if (state.collapsedFolderIds.has(id)) state.collapsedFolderIds.delete(id);
        else state.collapsedFolderIds.add(id);
        renderBoardNav();
        return;
      }
      const childFolder = event.target.closest('[data-create-child-folder]');
      if (childFolder) {
        openCreateFolder(state.selectedWorkspaceId, childFolder.dataset.createChildFolder);
        return;
      }
      const createBoardInFolder = event.target.closest('[data-create-board-folder]');
      if (createBoardInFolder) openCreateBoard(state.selectedWorkspaceId, createBoardInFolder.dataset.createBoardFolder);
    });
    document.getElementById('navCreateBoard')?.addEventListener('click', () => openCreateBoard());
    els.boardSelect.addEventListener('change', () => {
      const board = state.boards.find((candidate) => String(candidate.id) === els.boardSelect.value);
      if (board) loadBoard(board.id);
      else {
        updateBoardRoute('');
        showEmptyState();
      }
    });
    window.addEventListener('popstate', () => {
      const id = getRouteBoardId();
      const board = state.boards.find((candidate) => String(candidate.id) === String(id));
      if (board) {
        els.boardSelect.value = String(board.id);
        loadBoard(board.id, true);
      } else if (!id) {
        showEmptyState();
      }
    });
    const boardSearchShell = els.boardSearch.closest('.boards-search');
    boardSearchShell?.addEventListener('input', (event) => {
      if (event.target === els.boardSearch) renderActiveView();
    });
    boardSearchShell?.addEventListener('change', (event) => {
      if (event.target === els.boardSearch && els.boardSearch.tagName === 'SELECT') renderActiveView();
    });
    els.boardSearchColumn?.addEventListener('change', () => {
      els.boardSearchColumn.setAttribute('aria-label', els.boardSearchColumn.value
        ? `Buscar en ${els.boardSearchColumn.selectedOptions[0]?.textContent || 'columna'}`
        : 'Buscar en todas las columnas');
      renderActiveView();
    });
    document.querySelectorAll('.boards-view-tab[data-view-type]').forEach((button) => {
      button.addEventListener('click', () => switchView(button.dataset.viewType));
    });
    els.savedViewSelect.addEventListener('change', () => {
      const view = state.views.find((candidate) => String(candidate.id) === els.savedViewSelect.value);
      if (view) applySavedView(view);
      else {
        state.activeSavedViewId = '';
        renderActiveView();
      }
    });
    const filterToggle = document.getElementById('toggleBoardFilters');
    filterToggle.addEventListener('click', () => {
      const opening = els.boardFiltersPanel.hidden;
      els.boardFiltersPanel.hidden = !opening;
      filterToggle.setAttribute('aria-expanded', opening ? 'true' : 'false');
      if (opening) {
        state.filterDraft = state.filters.map((filter) => ({ ...filter }));
        renderFilterPanel();
      }
    });
    document.getElementById('addBoardFilter').addEventListener('click', () => {
      const column = state.columns[0];
      if (!column) return;
      const operator = filterOperators(column)[0][0];
      state.filterDraft.push({ column_id: String(column.id), operator, value: '' });
      renderFilterPanel();
    });
    document.getElementById('applyBoardFilters').addEventListener('click', () => {
      const incomplete = state.filterDraft.find((filter) => !['is_empty', 'not_empty'].includes(filter.operator) && String(filter.value ?? '').trim() === '');
      if (incomplete) {
        setNotice('Completa el valor de cada filtro o selecciona una condición de campo vacío.', 'error');
        return;
      }
      state.filters = state.filterDraft.map((filter) => ({ ...filter }));
      markViewModified();
      renderActiveView();
      setNotice(state.filters.length ? 'Filtros aplicados.' : 'No hay filtros activos.', 'success');
    });
    document.getElementById('clearBoardFilters').addEventListener('click', () => {
      state.filters = [];
      state.filterDraft = [];
      markViewModified();
      renderFilterPanel();
      renderActiveView();
      setNotice('Filtros eliminados.', 'info');
    });
    const columnsToggle = document.getElementById('toggleColumnControls');
    columnsToggle.addEventListener('click', () => {
      const opening = els.columnControlsPanel.hidden;
      els.columnControlsPanel.hidden = !opening;
      columnsToggle.setAttribute('aria-expanded', opening ? 'true' : 'false');
      if (opening) renderColumnControls();
    });
    els.columnControlsList.addEventListener('change', (event) => {
      const checkbox = event.target.closest('[data-column-visibility]');
      if (!checkbox) return;
      const id = checkbox.dataset.columnVisibility;
      const hidden = new Set(state.viewConfig.hidden_column_ids || []);
      if (checkbox.checked) hidden.delete(id);
      else hidden.add(id);
      state.viewConfig.hidden_column_ids = Array.from(hidden);
      markViewModified();
      renderColumnControls();
      renderActiveView();
    });
    els.columnControlsList.addEventListener('click', (event) => {
      const button = event.target.closest('[data-move-column]');
      if (button) moveColumnInView(button.dataset.moveColumn, Number(button.dataset.direction));
      const labelsButton = event.target.closest('[data-manage-column-labels]');
      if (labelsButton) {
        const column = state.columns.find((entry) => String(entry.id) === labelsButton.dataset.manageColumnLabels);
        if (column) openLabelsEditor(column);
      }
    });
    const itemSizeToggle = document.getElementById('toggleBoardItemSize');
    const itemSizeMenu = document.getElementById('boardItemSizeMenu');
    itemSizeToggle.addEventListener('click', () => {
      const opening = itemSizeMenu.hidden;
      itemSizeMenu.hidden = !opening;
      itemSizeToggle.setAttribute('aria-expanded', opening ? 'true' : 'false');
    });
    itemSizeMenu.addEventListener('click', (event) => {
      const option = event.target.closest('[data-board-item-size]');
      if (!option) return;
      applyBoardItemSize(option.dataset.boardItemSize);
      itemSizeMenu.hidden = true;
      itemSizeToggle.setAttribute('aria-expanded', 'false');
      markViewModified();
    });
    document.addEventListener('pointerdown', (event) => {
      if (!event.target.closest('.boards-item-size-control')) {
        itemSizeMenu.hidden = true;
        itemSizeToggle.setAttribute('aria-expanded', 'false');
      }
    });
    els.boardTableContainer.addEventListener('click', (event) => {
      const summaryFunctionToggle = event.target.closest('[data-summary-function-toggle]');
      if (summaryFunctionToggle) {
        event.preventDefault();
        event.stopPropagation();
        const controls = summaryFunctionToggle.closest('.boards-summary-number-controls');
        const menu = controls?.querySelector('.boards-summary-function-menu-list');
        const willOpen = Boolean(menu?.hidden);
        els.boardTableContainer.querySelectorAll('.boards-summary-function-menu-list:not([hidden])').forEach((openMenu) => { openMenu.hidden = true; });
        els.boardTableContainer.querySelectorAll('[data-summary-function-toggle][aria-expanded="true"]').forEach((button) => button.setAttribute('aria-expanded', 'false'));
        if (menu && willOpen) {
          menu.hidden = false;
          summaryFunctionToggle.setAttribute('aria-expanded', 'true');
        }
        return;
      }
      const summaryFunctionOption = event.target.closest('[data-summary-function-option]');
      if (summaryFunctionOption) {
        event.preventDefault();
        event.stopPropagation();
        state.summaryFunctions[summaryFunctionOption.dataset.summaryColumn] = summaryFunctionOption.dataset.summaryFunctionOption;
        renderTable();
        return;
      }
      els.boardTableContainer.querySelectorAll('.boards-summary-function-menu-list:not([hidden])').forEach((menu) => { menu.hidden = true; });
      els.boardTableContainer.querySelectorAll('[data-summary-function-toggle][aria-expanded="true"]').forEach((button) => button.setAttribute('aria-expanded', 'false'));
      const menuTrigger = event.target.closest('[data-open-column-menu]');
      if (menuTrigger) {
        event.preventDefault(); event.stopPropagation();
        const column = state.columns.find((entry) => String(entry.id) === menuTrigger.dataset.openColumnMenu);
        if (column) openColumnMenu(column, menuTrigger);
        return;
      }
      const menuAction = event.target.closest('[data-column-menu-action]');
      if (menuAction) {
        event.preventDefault(); event.stopPropagation();
        const columnId = menuAction.closest('.boards-column-menu')?.dataset.columnMenuColumn;
        const column = state.columns.find((entry) => String(entry.id) === columnId);
        closeColumnMenus();
        if (column) runColumnMenuAction(menuAction.dataset.columnMenuAction, column, menuAction).catch((error) => setNotice(error.message || 'No se pudo realizar la acción de columna.', 'error'));
        return;
      }
      const download = event.target.closest('[data-download-group-files]');
      if (download) {
        event.preventDefault();
        event.stopPropagation();
        downloadFilesZip(download);
        return;
      }
      const toggle = event.target.closest('[data-toggle-group]');
      if (toggle) {
        if (Date.now() < (state.suppressGroupClickUntil || 0)) {
          state.suppressGroupClickUntil = 0;
          return;
        }
        const id = toggle.dataset.toggleGroup;
        if (state.collapsedGroups.has(id)) state.collapsedGroups.delete(id);
        else state.collapsedGroups.add(id);
        renderActiveView();
        return;
      }
      const add = event.target.closest('[data-add-item-group]');
      if (add) openCreateItem(add.dataset.addItemGroup);
      const inlineAdd = event.target.closest('[data-inline-add-group]');
      if (inlineAdd) openCreateItem(inlineAdd.dataset.inlineAddGroup);
      if (event.target.closest('[data-cancel-inline-add]')) {
        state.inlineAddGroupId = '';
        renderTable();
      }
    });
    document.addEventListener('pointerdown', (event) => {
      if (!event.target.closest('.boards-column-menu, [data-open-column-menu]')) closeColumnMenus();
      if (!event.target.closest('.boards-summary-number-controls')) {
        els.boardTableContainer.querySelectorAll('.boards-summary-function-menu-list:not([hidden])').forEach((menu) => { menu.hidden = true; });
        els.boardTableContainer.querySelectorAll('[data-summary-function-toggle][aria-expanded="true"]').forEach((button) => button.setAttribute('aria-expanded', 'false'));
      }
    });
    document.addEventListener('click', (event) => {
      const menuAction = event.target.closest('[data-column-menu-action]');
      if (!menuAction) return;
      event.preventDefault();
      event.stopPropagation();
      const columnId = menuAction.closest('.boards-column-menu')?.dataset.columnMenuColumn;
      const column = state.columns.find((entry) => String(entry.id) === String(columnId));
      closeColumnMenus();
      if (column) runColumnMenuAction(menuAction.dataset.columnMenuAction, column, menuAction)
        .catch((error) => setNotice(error.message || 'No se pudo realizar la acción de columna.', 'error'));
    });
    document.addEventListener('scroll', (event) => {
      if (event.target.closest?.('.boards-column-menu')) return;
      closeColumnMenus();
    }, true);
    window.addEventListener('resize', closeColumnMenus);
    document.addEventListener('keydown', (event) => {
      const menu = event.target.closest?.('.boards-column-menu');
      if (menu && ['ArrowDown', 'ArrowUp', 'Home', 'End'].includes(event.key)) {
        const actions = [...menu.querySelectorAll('button[role="menuitem"]:not(:disabled)')];
        const index = actions.indexOf(document.activeElement);
        const next = event.key === 'Home' ? 0
          : event.key === 'End' ? actions.length - 1
            : (index + (event.key === 'ArrowDown' ? 1 : -1) + actions.length) % actions.length;
        event.preventDefault();
        actions[next]?.focus();
        return;
      }
      if (event.key === 'Escape' && document.querySelector('.boards-column-menu')) {
        const trigger = document.querySelector('[data-open-column-menu][aria-expanded="true"]');
        closeColumnMenus();
        trigger?.focus();
      }
    });
    els.boardTableContainer.addEventListener('dragstart', (event) => {
      if (event.target.closest('.boards-group-heading')) return;
      const row = event.target.closest('[data-item-row]');
      const nameField = event.target.closest('.boards-item-name');
      const control = event.target.closest('button, a, input, select, textarea, [contenteditable="true"]');
      const item = row ? state.items.find((candidate) => String(candidate.id) === row.dataset.openItemDetails) : null;
      if (!row || !nameField || control || !item || item.parent_item_id != null || !canEditBoard()) {
        event.preventDefault();
        return;
      }
      state.draggedItemId = String(item.id);
      let movingItems = [item];
      if (state.selectedItemIds.has(String(item.id))) {
        const groupOrder = new Map(state.groups.map((group, index) => [String(group.id), index]));
        const selectedRoots = state.items
          .filter((candidate) => candidate.parent_item_id == null
            && state.selectedItemIds.has(String(candidate.id)))
          .sort((a, b) => (groupOrder.get(String(a.group_id)) ?? 0) - (groupOrder.get(String(b.group_id)) ?? 0)
            || Number(a.sort_order || 0) - Number(b.sort_order || 0)
            || Number(a.id) - Number(b.id));
        if (selectedRoots.length > 1) movingItems = selectedRoots;
      }
      state.draggedItemIds = movingItems.map((candidate) => String(candidate.id));
      movingItems.forEach((candidate) => {
        const selectedRow = els.boardTableContainer.querySelector(`[data-item-row][data-open-item-details="${candidate.id}"]`);
        selectedRow?.classList.add('is-dragging');
      });
      event.dataTransfer.effectAllowed = 'move';
      event.dataTransfer.setData('text/plain', String(item.id));
    });
    els.boardTableContainer.addEventListener('dragover', (event) => {
      if (!state.draggedItemId) return;
      const body = event.target.closest('[data-group-body]');
      const draggedItems = state.draggedItemIds.map((id) => state.items.find((candidate) => String(candidate.id) === id)).filter(Boolean);
      const item = draggedItems[0];
      const targetRow = event.target.closest('[data-item-row]');
      if (!body || !item) return;
      if (targetRow && String(targetRow.dataset.openItemDetails) === String(item.id)) return;
      event.preventDefault();
      event.dataTransfer.dropEffect = 'move';
      els.boardTableContainer.querySelectorAll('.is-drop-target, .is-drop-before, .is-drop-after').forEach((target) => target.classList.remove('is-drop-target', 'is-drop-before', 'is-drop-after'));
      if (targetRow) {
        const position = itemDropPosition(draggedItems, body.dataset.groupBody, targetRow, event.clientY);
        if (position === null) return;
        const rect = targetRow.getBoundingClientRect();
        targetRow.classList.add(event.clientY > rect.top + rect.height / 2 ? 'is-drop-after' : 'is-drop-before');
      } else {
        body.classList.add('is-drop-target');
      }
    });
    els.boardTableContainer.addEventListener('dragleave', (event) => {
      const body = event.target.closest('[data-group-body]');
      if (body && (!event.relatedTarget || !body.contains(event.relatedTarget))) body.classList.remove('is-drop-target');
    });
    els.boardTableContainer.addEventListener('drop', (event) => {
      const body = event.target.closest('[data-group-body]');
      if (!state.draggedItemId || !body) return;
      const draggedItems = state.draggedItemIds.map((id) => state.items.find((candidate) => String(candidate.id) === id)).filter(Boolean);
      const item = draggedItems[0];
      const targetRow = event.target.closest('[data-item-row]');
      if (!item) return;
      const sortOrder = itemDropPosition(draggedItems, body.dataset.groupBody, targetRow, event.clientY);
      if (sortOrder === null) return;
      event.preventDefault();
      body.classList.remove('is-drop-target');
      targetRow?.classList.remove('is-drop-before', 'is-drop-after');
      state.suppressItemClickUntil = Date.now() + 800;
      moveItemToGroup(item, body.dataset.groupBody, sortOrder, draggedItems);
    });
    els.boardTableContainer.addEventListener('dragend', () => {
      state.draggedItemId = '';
      state.draggedItemIds = [];
      els.boardTableContainer.querySelectorAll('.is-dragging, .is-drop-target, .is-drop-before, .is-drop-after').forEach((row) => row.classList.remove('is-dragging', 'is-drop-target', 'is-drop-before', 'is-drop-after'));
    });
    els.boardTableContainer.addEventListener('keydown', (event) => {
      const itemRow = event.target.closest('.boards-item-row:not(.is-child-row)');
      if (itemRow && event.target === itemRow && ['ArrowUp', 'ArrowDown'].includes(event.key)
        && canEditBoard() && !state.filters.length && !boardSearchValue().trim()) {
        const item = state.items.find((candidate) => String(candidate.id) === itemRow.dataset.openItemDetails);
        const siblings = state.items.filter((candidate) => candidate.parent_item_id == null && String(candidate.group_id) === String(item?.group_id))
          .sort((a, b) => Number(a.sort_order || 0) - Number(b.sort_order || 0) || Number(a.id) - Number(b.id));
        const current = siblings.indexOf(item);
        const next = current + (event.key === 'ArrowUp' ? -1 : 1);
        if (item && current >= 0 && next >= 0 && next < siblings.length) {
          event.preventDefault();
          void saveSortableItem(item, item.group_id, next);
        }
        return;
      }
      const heading = event.target.closest('.boards-group-heading');
      if (!heading || !['ArrowUp', 'ArrowDown'].includes(event.key) || !canEditBoard()) return;
      const current = state.groups.findIndex((group) => String(group.id) === heading.closest('[data-group-body]')?.dataset.groupBody);
      const next = Math.max(0, Math.min(state.groups.length - 1, current + (event.key === 'ArrowUp' ? -1 : 1)));
      if (current < 0 || current === next) return;
      event.preventDefault();
      const previous = [...state.groups];
      const ids = previous.map((group) => String(group.id));
      ids.splice(next, 0, ids.splice(current, 1)[0]);
      void saveGroupOrder(ids, previous);
    });
    els.boardTableContainer.addEventListener('submit', (event) => {
      const form = event.target.closest('[data-inline-add-form]');
      if (!form) return;
      event.preventDefault();
      if (form.reportValidity()) submitInlineItem(form);
    });
    els.boardTableContainer.addEventListener('change', (event) => {
      const itemCheckbox = event.target.closest('[data-select-item]');
      if (itemCheckbox) {
        const id = itemCheckbox.dataset.selectItem;
        if (itemCheckbox.checked) state.selectedItemIds.add(id);
        else state.selectedItemIds.delete(id);
        updateSelectionBar();
        return;
      }
      const groupCheckbox = event.target.closest('[data-select-group]');
      if (groupCheckbox) {
        getFilteredItems()
          .filter((item) => String(item.group_id) === groupCheckbox.dataset.selectGroup)
          .forEach((item) => {
            const id = String(item.id);
            if (groupCheckbox.checked) state.selectedItemIds.add(id);
            else state.selectedItemIds.delete(id);
            const rowCheckbox = els.boardTableContainer.querySelector(`[data-select-item="${id}"]`);
            if (rowCheckbox) rowCheckbox.checked = groupCheckbox.checked;
          });
        updateSelectionBar();
      }
    });
    document.getElementById('bulkMoveGroup')?.addEventListener('change', updateSelectionBar);
    document.getElementById('bulkMoveItems')?.addEventListener('click', moveSelectedItems);
    document.getElementById('bulkTrashItems')?.addEventListener('click', trashSelectedItems);
    document.getElementById('exportSelectedItems')?.addEventListener('click', exportSelectedItemsToExcel);
    document.getElementById('exportWholeBoard')?.addEventListener('click', exportWholeBoardToExcel);
    document.getElementById('clearSelection')?.addEventListener('click', () => {
      state.selectedItemIds.clear();
      els.boardTableContainer.querySelectorAll('[data-select-item]').forEach((checkbox) => { checkbox.checked = false; });
      updateSelectionBar();
    });
    [els.boardTableContainer, els.boardRendererArea].forEach((host) => {
      host.addEventListener('change', (event) => {
        const editor = event.target.closest('[data-cell-editor]');
        // Native date inputs can emit `change` while the user is still editing
        // one segment (for example, the year). Saving disables the input and
        // steals focus, so commit dates only after the user leaves the field.
        if (editor && !['timeline', 'date'].includes(editor.dataset.valueKind)) saveCell(editor);
        const mover = event.target.closest('[data-move-editor]');
        if (mover) moveItem(mover);
      });
      host.addEventListener('focusout', (event) => {
        const editor = event.target.closest('[data-cell-editor][data-value-kind="date"]');
        if (editor && !editor.contains(event.relatedTarget)) saveCell(editor);
      });
      host.addEventListener('click', (event) => {
        const statusCell = event.target.closest('td[data-status-tone]');
        const statusSelect = statusCell?.querySelector('select.boards-status-select');
        if (statusSelect && !event.target.closest('select.boards-status-select')) {
          event.stopPropagation();
          statusSelect.focus();
          if (typeof statusSelect.showPicker === 'function') statusSelect.showPicker();
          else statusSelect.click();
          return;
        }
        const addSubitem = event.target.closest('[data-add-subitem]');
        if (addSubitem) {
          openCreateSubitem(addSubitem.dataset.addSubitem);
          return;
        }
        const nameButton = event.target.closest('[data-item-name-button]');
        if (nameButton) {
          if (Date.now() < state.suppressItemClickUntil) {
            state.suppressItemClickUntil = 0;
            event.preventDefault();
            event.stopImmediatePropagation();
            return;
          }
          event.stopPropagation();
          beginItemNameEdit(nameButton);
          return;
        }
        const save = event.target.closest('[data-save-cell]');
        if (save) {
          const editor = save.closest('[data-cell-editor]');
          if (editor) saveCell(editor);
        }
      });
      host.addEventListener('keydown', (event) => {
      const input = event.target.closest('[data-cell-editor]:not(textarea)');
      if (input && event.key === 'Enter') {
        if (input.dataset.valueKind === 'date') {
          event.preventDefault();
          input.querySelector('.boards-date-picker')?.click();
          return;
        }
        event.preventDefault();
        input.blur();
      }
      });
    });
    els.boardRendererArea.addEventListener('click', (event) => {
      const shift = event.target.closest('[data-calendar-shift]');
      if (shift) {
        state.calendarMonth = new Date(state.calendarMonth.getFullYear(), state.calendarMonth.getMonth() + Number(shift.dataset.calendarShift), 1);
        renderActiveView();
        return;
      }
      if (event.target.closest('[data-calendar-today]')) {
        state.calendarMonth = new Date(new Date().getFullYear(), new Date().getMonth(), 1);
        renderActiveView();
      }
    });
    document.addEventListener('keydown', (event) => {
      if (event.key !== '/' || event.ctrlKey || event.metaKey || event.altKey) return;
      const target = event.target;
      if (target instanceof HTMLElement && (target.matches('input, textarea, select, [contenteditable="true"]') || target.closest('dialog[open]'))) return;
      if (els.boardWorkspace.hidden) return;
      event.preventDefault();
      els.boardSearch.focus();
    });
    els.shareUserSearch?.addEventListener('focus', () => {
      if (!els.shareUserSearch.value.trim()) searchUsers('');
    });
    els.shareUserSearch?.addEventListener('input', () => {
      if (selectedShareUser) {
        selectedShareUser = null;
        els.shareUserSelect.value = '';
        els.clearShareUser.hidden = true;
      }
      els.shareUserSearch.classList.remove('has-selection');
      els.shareUserSearch.setAttribute('aria-expanded', 'true');
      window.clearTimeout(state.userSearchTimer);
      const query = els.shareUserSearch.value.trim();
      state.userSearchTimer = window.setTimeout(() => searchUsers(query), 250);
    });
    els.clearShareUser?.addEventListener('click', () => {
      selectedShareUser = null;
      els.shareUserSelect.value = '';
      els.shareUserSearch.value = '';
      els.clearShareUser.hidden = true;
      els.shareUserSearch.focus();
      searchUsers('');
    });
    els.shareUserSearch?.addEventListener('keydown', (event) => {
      if (event.key === 'Escape') {
        shareUserSearchRequest += 1;
        els.shareUserResults.hidden = true;
        els.shareUserSearch.setAttribute('aria-expanded', 'false');
        els.shareUserSearch.removeAttribute('aria-busy');
      }
      if (event.key === 'ArrowDown') {
        event.preventDefault();
        els.shareUserResults.querySelector('button')?.focus();
      }
      if (event.key === 'Enter' && !els.shareUserResults.hidden) {
        const first = els.shareUserResults.querySelector('button');
        if (first) { event.preventDefault(); first.click(); }
      }
    });
    els.shareUserResults?.addEventListener('keydown', (event) => {
      if (event.key === 'Escape') {
        shareUserSearchRequest += 1;
        els.shareUserResults.hidden = true;
        els.shareUserSearch.setAttribute('aria-expanded', 'false');
        els.shareUserSearch.removeAttribute('aria-busy');
        els.shareUserSearch.focus();
      }
    });
    document.addEventListener('pointerdown', (event) => {
      if (!event.target.closest('.boards-share-person-picker')) {
        shareUserSearchRequest += 1;
        els.shareUserResults.hidden = true;
        els.shareUserSearch.setAttribute('aria-expanded', 'false');
        els.shareUserSearch.removeAttribute('aria-busy');
      }
    });
  }

  function setupExtendedEvents() {
    const navigatorToggle = document.getElementById('toggleBoardNavigator');
    const boardsMain = navigatorToggle?.closest('.boards-main');
    const boardNavigator = document.getElementById('boardNavigator');
    const setNavigatorCollapsed = (collapsed, persist = true) => {
      if (!boardsMain || !navigatorToggle) return;
      boardsMain.classList.toggle('is-navigator-collapsed', collapsed);
      if (boardNavigator) boardNavigator.hidden = collapsed;
      navigatorToggle.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
      const label = collapsed ? 'Mostrar navegación de espacios y carpetas' : 'Ocultar navegación de espacios y carpetas';
      navigatorToggle.setAttribute('aria-label', label);
      navigatorToggle.title = label;
      navigatorToggle.innerHTML = `<i class="fa-solid ${collapsed ? 'fa-chevron-right' : 'fa-chevron-left'}" aria-hidden="true"></i>`;
      if (persist) {
        try { localStorage.setItem('tableros-navigator-collapsed', collapsed ? '1' : '0'); } catch (_) {}
      }
    };
    let navigatorCollapsed = false;
    try { navigatorCollapsed = localStorage.getItem('tableros-navigator-collapsed') === '1'; } catch (_) {}
    setNavigatorCollapsed(navigatorCollapsed, false);
    navigatorToggle?.addEventListener('click', () => setNavigatorCollapsed(!boardsMain?.classList.contains('is-navigator-collapsed')));

    els.workspaceManagementList?.addEventListener('click', (event) => {
      const button = event.target.closest('[data-workspace-action]');
      if (button) runWorkspaceManagementAction(button);
    });
    els.manageBoardSelect?.addEventListener('change', handleManageBoardSelection);
    els.manageBoardSelect?.addEventListener('input', handleManageBoardSelection);
    els.boardVisibilityList?.addEventListener('change', (event) => {
      const select = event.target.closest('[data-board-visibility-select]');
      if (!select) return;
      const board = state.boards.find((entry) => String(entry.id) === select.dataset.boardVisibilitySelect);
      const save = [...els.boardVisibilityList.querySelectorAll('[data-save-board-visibility]')].find((button) => button.dataset.saveBoardVisibility === select.dataset.boardVisibilitySelect);
      if (save) save.disabled = !board || select.value === board.visibility;
    });
    els.boardVisibilityList?.addEventListener('click', (event) => {
      const button = event.target.closest('[data-save-board-visibility]');
      if (button) saveBoardVisibility(button.dataset.saveBoardVisibility, button);
    });
    els.filePreviewDialog.addEventListener('close', () => {
      clearFilePreviewObjectUrl();
      if (imageStageObserver) {
        imageStageObserver.disconnect();
        imageStageObserver = null;
      }
    });
    els.filePreviewDialog.addEventListener('click', (event) => {
      const button = event.target.closest('[data-preview-action]');
      if (!button || !activePreviewFile || !canEditBoard()) return;
      button.dataset.recycleAction = button.dataset.previewAction;
      button.dataset.recycleType = 'file';
      button.dataset.recycleId = String(activePreviewFile.file_id);
      button.dataset.recycleBoard = String(state.board?.id || '');
      runRecycleAction(button);
    });
    setupFilePreviewRail();
    [els.itemDetailsDialog, els.filePreviewDialog].forEach((dialog) => {
      dialog.addEventListener('click', (event) => {
        if (event.target === dialog) closeDialog(dialog);
      });
    });

    [els.boardTableContainer, els.boardRendererArea].forEach((host) => {
      host.addEventListener('click', (event) => {
        const details = event.target.closest('[data-open-item-details]');
        if (!details) return;
        if (details.matches('.boards-item-row')) {
          if (Date.now() < state.suppressItemClickUntil) {
            state.suppressItemClickUntil = 0;
            return;
          }
          if (event.target.closest('button, a, input, select, textarea, [contenteditable], [role="button"], [data-cell-editor], .boards-item-name-form')) return;
          details.focus();
          openItemDetails(details.dataset.openItemDetails);
          return;
        }
        openItemDetails(details.dataset.openItemDetails);
      });
    });
    els.boardTableContainer.addEventListener('keydown', (event) => {
      const row = event.target.closest('.boards-item-row');
      if (!row || event.target !== row || !['Enter', ' '].includes(event.key)) return;
      event.preventDefault();
      openItemDetails(row.dataset.openItemDetails);
    });
    const detailTabs = [...els.itemDetailsDialog.querySelectorAll('[role="tab"]')];
    const activateDetailTab = (tab, focus = false) => {
      detailTabs.forEach((candidate) => {
        const selected = candidate === tab;
        candidate.setAttribute('aria-selected', selected ? 'true' : 'false');
        candidate.tabIndex = selected ? 0 : -1;
        document.getElementById(candidate.getAttribute('aria-controls')).hidden = !selected;
      });
      if (focus) tab.focus();
    };
    detailTabs.forEach((tab, index) => {
      tab.addEventListener('click', () => activateDetailTab(tab));
      tab.addEventListener('keydown', (event) => {
        if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return;
        event.preventDefault();
        const next = event.key === 'Home' ? 0 : event.key === 'End' ? detailTabs.length - 1 : (index + (event.key === 'ArrowRight' ? 1 : detailTabs.length - 1)) % detailTabs.length;
        activateDetailTab(detailTabs[next], true);
      });
    });
    setupItemCommentComposer();
    els.itemCommentForm.addEventListener('submit', submitItemComment);
    [els.boardMembersList, els.manageBoardMembersList].forEach((list) => {
      list?.addEventListener('click', (event) => {
        const revoke = event.target.closest('[data-revoke-member]');
        if (revoke) revokeBoardMember(revoke.dataset.revokeMember);
      });
      list?.addEventListener('change', (event) => {
        const select = event.target.closest('[data-update-member-role]');
        if (select) updateBoardMemberRole(select.dataset.updateMemberRole, select.value, select);
      });
    });
    els.itemFileTypes.addEventListener('click', (event) => {
      const typeFilter = event.target.closest('[data-file-type]');
      if (!typeFilter) return;
      state.itemFileTypeFilter = typeFilter.dataset.fileType;
      renderItemFiles();
    });
    els.itemFilesList.addEventListener('click', (event) => {
      const history = event.target.closest('[data-file-history]');
      if (history) {
        const fileId = history.dataset.fileHistory;
        const key = String(fileId);
        state.fileHistoryVisible[key] = !state.fileHistoryVisible[key];
        renderItemFiles();
        if (state.fileHistoryVisible[key] && !Array.isArray(state.fileVersions[key]) && !state.fileHistoryLoading[key]) loadFileHistory(fileId);
        return;
      }
    });
    els.itemRelationForm.addEventListener('submit', addItemRelation);
    els.relationTargetBoard.addEventListener('change', () => loadRelationTargetItems(els.relationTargetBoard.value));
    els.itemRelationsList.addEventListener('click', (event) => {
      const remove = event.target.closest('[data-remove-relation]');
      if (remove) removeRelation(remove.dataset.removeRelation);
    });
    els.itemDependencyForm.addEventListener('submit', addItemDependency);
    els.itemDependenciesList.addEventListener('click', (event) => {
      const remove = event.target.closest('[data-remove-dependency]');
      if (remove) removeDependency(remove.dataset.removeDependency);
    });
    document.getElementById('saveItemParent').addEventListener('click', saveItemParent);
  }

  setupDialogs();
  attachEvents();
  setupExtendedEvents();
  if (window.ResizeObserver && els.boardTableContainer) {
    groupHeadingResizeObserver = new ResizeObserver(syncGroupHeadingWidths);
    groupHeadingResizeObserver.observe(els.boardTableContainer);
  } else {
    window.addEventListener('resize', syncGroupHeadingWidths);
  }
  loadBoards();
})();
