function dateToInt() {
    let myDate = $('#date_to_int').val();
    let referenceDate = new Date('1900-01-01');
    let inputDate = new Date(myDate);
    let daysDifference = Math.floor((inputDate - referenceDate) / (1000 * 60 * 60 * 24)) + 1;
    $('#resultInt').val(daysDifference);
}

function intToDate() {
    let daysDifference = parseInt($('#int_to_date').val());
    let referenceDate = new Date('1900-01-01');
    let inputDate = new Date(referenceDate.getTime() + (daysDifference * (1000 * 60 * 60 * 24)));

    let year = inputDate.getFullYear();
    let month = String(inputDate.getMonth() + 1).padStart(2, '0');
    let day = String(inputDate.getDate()).padStart(2, '0');

    $('#resultDate').val(year + '-' + month + '-' + day);
}


// Tabla de usuarios
let datatables_users = $('#datatables_users').DataTable({
    colReorder: true,
    dom: '<"top"Bf>rt<"bottom"lip>',
    pageLength: 100,
    buttons: [
        {
            extend: 'excel',
            className: 'd-none',
        },
        {
            extend: 'pdf', // Agrega el botón de exportación a PDF
            className: 'd-none',
            text: 'PDF',
            customize: function (doc) {
                // Establecer la orientación horizontal (apaisada)
                doc.pageOrientation = 'landscape';
                // Ajustar todas las columnas al ancho del PDF
                let colWidths = [];
                let tableWidth = doc.pageOrientation === 'landscape' ? 1060 : 500; // Ancho de página para orientación horizontal o vertical
                let totalColWidths = 0;

                console.log(tableWidth);
                $('#datatables_users thead th').each(function () {
                    let colWidth = $(this).outerWidth() / tableWidth;
                    totalColWidths += colWidth;
                    colWidths.push(colWidth * 100 + '%');
                });

                if (totalColWidths < 1) {
                    colWidths.push('*'); // Columna extra para completar el ancho restante
                }

                doc.content[1].table.widths = colWidths;
            }
        },
        {
            extend: 'print', // Agrega el botón de impresión
            className: 'd-none',
        }
    ],
    ajax: {
        url: '/it/datatables_users',
        error: function() {
            alertify.myAlert(
                `<div class="container text-center text-danger">
                    <h4 class="mt-2 text-danger">¡Error!</h4>
                </div>
                <div class="text-dark">
                    <p class="text-center">No existen registros con los parametros dados. Intentelo nuevamente.</p>
                </div>`
            );
        },
        beforeSend: function() {
            $('.table-responsive').addClass('loading');
        }
    },
    deferRender: true,
    columns: [
        {'data': 'ID'},
        {'data': 'USUARIO'},
        {'data': 'NOMBRE'},
        {
            'data': 'STATUS',
            'render': function(data, type) {
                if (type === 'display') {
                    return data == 1
                        ? '<span class="badge bg-success">Activo</span>'
                        : '<span class="badge bg-danger">Inactivo</span>';
                }
                return data == 1 ? 'Activo' : 'Inactivo';
            }
        },
        {'data': 'PERFIL'},
        {'data': 'CORREO'},
        {'data': 'ESTACION'},
        {'data': 'FECHA'},
        {'data': 'PERMISOS'},
        {'data': 'ACCIONES'}
    ],
    rowId: 'ID',
    initComplete: function () {
        $('.dt-buttons').addClass('d-none');
        $('.table-responsive').removeClass('loading');
    }
});

// Tabla de usuarios
let binnacle_table = $('#binnacle_table').DataTable({
    colReorder: true,
    dom: '<"top"Bf>rt<"bottom"lip>',
    pageLength: 100,
    buttons: [
        {
            extend: 'excel',
            className: 'd-none',
        },
        {
            extend: 'pdf', // Agrega el botón de exportación a PDF
            className: 'd-none',
            text: 'PDF',
            customize: function (doc) {
                // Establecer la orientación horizontal (apaisada)
                doc.pageOrientation = 'landscape';
                // Ajustar todas las columnas al ancho del PDF
                let colWidths = [];
                let tableWidth = doc.pageOrientation === 'landscape' ? 1060 : 500; // Ancho de página para orientación horizontal o vertical
                let totalColWidths = 0;

                console.log(tableWidth);
                $('#datatables_users thead th').each(function () {
                    let colWidth = $(this).outerWidth() / tableWidth;
                    totalColWidths += colWidth;
                    colWidths.push(colWidth * 100 + '%');
                });

                if (totalColWidths < 1) {
                    colWidths.push('*'); // Columna extra para completar el ancho restante
                }

                doc.content[1].table.widths = colWidths;
            }
        },
        {
            extend: 'print', // Agrega el botón de impresión
            className: 'd-none',
        }
    ],
    initComplete: function () {
        $('.dt-buttons').addClass('d-none');
        $('.table-responsive').removeClass('loading');
    }
});

// Evento para aplicar los filtros cuando cambien los valores en los inputs de filtrado
$('#filtro-datatables_users input').on('keyup change clear', function () {
    datatables_users
        .column(0).search($('#ID').val().trim())
        .column(1).search($('#USUARIO').val().trim())
        .column(2).search($('#NOMBRE').val().trim())
        .column(3).search($('#STATUS').val().trim())
        .column(4).search($('#PERFIL').val().trim())
        .column(5).search($('#CORREO').val().trim())
        .column(6).search($('#ESTACION').val().trim())
        .column(7).search($('#FECHA').val().trim())
        .column(8).search($('#PERMISOS').val().trim())
        .draw();
  });

// Filtros Excel por columna: funcionan junto con la búsqueda global y los inputs existentes.
(function () {
    const selectedValues = {};
    let activeColumn = null;
    let activeTrigger = null;
    const $table = $('#datatables_users');

    function cellValue(rowIndex, columnIndex) {
        const rendered = datatables_users.cell(rowIndex, columnIndex).render('filter');
        return rendered == null ? '' : String(rendered).trim();
    }

    function distinctValues(columnIndex) {
        const values = new Set();
        datatables_users.rows({ search: 'none' }).indexes().each(function (rowIndex) {
            values.add(cellValue(rowIndex, columnIndex));
        });
        return Array.from(values).sort(function (a, b) { return a.localeCompare(b, 'es', { numeric: true }); });
    }

    $.fn.dataTable.ext.search.push(function (settings, data, dataIndex) {
        if (settings.nTable !== $table[0]) return true;
        return Object.keys(selectedValues).every(function (key) {
            const columnIndex = Number(key);
            const selected = selectedValues[columnIndex];
            return !selected || selected.has(cellValue(dataIndex, columnIndex));
        });
    });

    function closeMenu(restoreFocus) {
        $('#users-excel-filter').remove();
        if (restoreFocus && activeTrigger) {
            $(activeTrigger).attr('aria-expanded', 'false').trigger('focus');
        } else if (activeTrigger) {
            $(activeTrigger).attr('aria-expanded', 'false');
        }
        activeTrigger = null;
        activeColumn = null;
    }

    function openMenu(columnIndex, trigger) {
        if (activeTrigger) $(activeTrigger).attr('aria-expanded', 'false');
        $('#users-excel-filter').remove();
        activeColumn = columnIndex;
        activeTrigger = trigger;
        $(trigger).attr('aria-expanded', 'true');
        const values = distinctValues(columnIndex);
        const applied = selectedValues[columnIndex];
        const draft = new Set(applied ? Array.from(applied) : values);
        const columnName = $(trigger).closest('th').clone().children().remove().end().text().trim();
        const $menu = $('<div id="users-excel-filter" role="dialog"></div>').attr('aria-label', 'Filtrar columna ' + columnName);
        const $search = $('<input type="search" class="form-control form-control-sm" aria-label="Buscar valores" placeholder="Buscar">');
        const $all = $('<label class="users-filter-value"><input type="checkbox" class="users-filter-select-all"> <span>(Seleccionar todo)</span></label>');
        const $list = $('<div class="users-filter-values" role="group"></div>');

        values.forEach(function (value, index) {
            const $label = $('<label class="users-filter-value"></label>');
            const $checkbox = $('<input type="checkbox" class="users-filter-option">').val(value).prop('checked', draft.has(value));
            const $text = $('<span></span>').text(value === '' ? '(Vacío)' : value);
            $label.attr('data-filter-text', value.toLocaleLowerCase('es')).append($checkbox, $text);
            $list.append($label);
        });
        const $selectAll = $all.find('input');
        function syncSelectAll() {
            const shown = $list.find('.users-filter-option:visible');
            const checked = shown.filter(':checked').length;
            $selectAll.prop('checked', shown.length > 0 && checked === shown.length).prop('indeterminate', checked > 0 && checked < shown.length);
        }
        $search.on('input', function () {
            const query = this.value.toLocaleLowerCase('es');
            $list.children().each(function () { $(this).toggle($(this).attr('data-filter-text').indexOf(query) >= 0); });
            syncSelectAll();
        });
        $list.on('change', '.users-filter-option', function () {
            if (this.checked) draft.add(this.value); else draft.delete(this.value);
            syncSelectAll();
        });
        $selectAll.on('change', function () {
            $list.find('.users-filter-option:visible').each(function () {
                $(this).prop('checked', $selectAll.prop('checked'));
                if (this.checked) draft.add(this.value); else draft.delete(this.value);
            });
            syncSelectAll();
        });
        const $cancel = $('<button type="button" class="btn btn-sm btn-light">Cancelar</button>').on('click', function () { closeMenu(true); });
        const $accept = $('<button type="button" class="btn btn-sm btn-primary">Aceptar</button>').on('click', function () {
            if (draft.size === values.length) delete selectedValues[columnIndex];
            else selectedValues[columnIndex] = new Set(draft);
            closeMenu(true);
            datatables_users.draw();
        });
        const $actions = $('<div class="users-filter-actions"></div>').append($cancel, $accept);
        $menu.append($search, $all, $list, $actions).appendTo(document.body);
        const rect = trigger.getBoundingClientRect();
        const menuWidth = $menu.outerWidth();
        const menuHeight = $menu.outerHeight();
        const left = Math.max(8, Math.min(rect.left, window.innerWidth - menuWidth - 8));
        const roomBelow = window.innerHeight - rect.bottom - 12;
        const roomAbove = rect.top - 12;
        const top = roomBelow >= Math.min(menuHeight, 300) || roomBelow >= roomAbove
            ? Math.max(8, Math.min(rect.bottom + 4, window.innerHeight - menuHeight - 8))
            : Math.max(8, rect.top - Math.min(menuHeight, roomAbove) - 4);
        $menu.css({ left: left + 'px', top: top + 'px', maxHeight: Math.max(120, window.innerHeight - 16) + 'px' });
        $list.css('max-height', Math.max(60, Math.min(220, $menu.innerHeight() - 118)) + 'px');
        syncSelectAll();
        $search.trigger('focus');
    }

    function addHeaderFilters() {
        $table.find('thead th').each(function () {
            const columnIndex = datatables_users.column(this).index();
            if (columnIndex == null || columnIndex >= 9 || $(this).find('.users-filter-trigger').length) return;
            const columnName = $(this).clone().children().remove().end().text().trim();
            const $trigger = $('<button type="button" class="users-filter-trigger" aria-haspopup="dialog" aria-expanded="false"><i class="fas fa-filter" aria-hidden="true"></i></button>')
                .attr('aria-label', 'Filtrar columna ' + columnName);
            $trigger.on('click', function (event) { event.stopPropagation(); openMenu(columnIndex, this); });
            $(this).append($trigger);
        });
    }

    datatables_users.on('init.dt', addHeaderFilters);
    datatables_users.on('xhr.dt', addHeaderFilters);
    addHeaderFilters();
    $(document).on('click.usersExcelFilter', function (event) {
        if (!$(event.target).closest('#users-excel-filter, .users-filter-trigger').length) closeMenu();
    }).on('keydown.usersExcelFilter', function (event) {
        if (event.key === 'Escape' && activeTrigger) closeMenu(true);
    });
    $(window).on('resize.usersExcelFilter scroll.usersExcelFilter', function () { closeMenu(false); });
})();

// Agregar un evento clic de refresh
$('.refresh_datatables_users').on('click', function () {
    datatables_users.clear().draw();
    datatables_users.ajax.reload();
});


// Tabla de usuarios/permisos
let datatables_permissions_users = $('#datatables_permissions_users').DataTable({
    colReorder: true,
    dom: '<"top"Bf>rt<"bottom"lip>',
    pageLength: 100,
    buttons: [
        {
            extend: 'excel',
            className: 'd-none',
        },
        {
            extend: 'pdf', // Agrega el botón de exportación a PDF
            className: 'd-none',
            text: 'PDF',
            customize: function (doc) {
                // Establecer la orientación horizontal (apaisada)
                doc.pageOrientation = 'landscape';
                // Ajustar todas las columnas al ancho del PDF
                let colWidths = [];
                let tableWidth = doc.pageOrientation === 'landscape' ? 1060 : 500; // Ancho de página para orientación horizontal o vertical
                let totalColWidths = 0;

                console.log(tableWidth);
                $('#datatables_permissions_users thead th').each(function () {
                    let colWidth = $(this).outerWidth() / tableWidth;
                    totalColWidths += colWidth;
                    colWidths.push(colWidth * 100 + '%');
                });

                if (totalColWidths < 1) {
                    colWidths.push('*'); // Columna extra para completar el ancho restante
                }

                doc.content[1].table.widths = colWidths;
            }
        },
        {
            extend: 'print', // Agrega el botón de impresión
            className: 'd-none',
        }
    ],
    ajax: {
        data: {'user_id': $('#datatables_permissions_users').data('user')},
        url: '/it/datatables_permissions_users',
        error: function() {
            $('#datatables_permissions_users').waitMe('hide');
            alertify.myAlert(
                `<div class="container text-center text-danger">
                    <h4 class="mt-2 text-danger">¡Error!</h4>
                </div>
                <div class="text-dark">
                    <p class="text-center">No existen registros con los parametros dados. Intentelo nuevamente.</p>
                </div>`
            );
        },
        beforeSend: function() {
            $('.table-responsive').addClass('loading');
        }
    },
    deferRender: true,
    columns: [
        {'data': 'ID'},
        {'data': 'CLASE'},
        {'data': 'DEPARTAMENTO'},
        {'data': 'DESCRIPCION'},
        {'data': 'STATUS'},
        {'data': 'FECHA'},
        {'data': 'ACCIONES'}
    ],
    rowId: 'ID',
    createdRow: function (row, data, dataIndex) {
    },
    initComplete: function () {
        $('.dt-buttons').addClass('d-none');
        $('.table-responsive').removeClass('loading');
    }
});

// Evento para aplicar los filtros cuando cambien los valores en los inputs de filtrado
$('#filtro-datatables_permissions_users input').on('keyup change clear', function () {
    datatables_permissions_users
        .column(0).search($('#ID').val().trim())
        .column(1).search($('#CLASE').val().trim())
        .column(2).search($('#DEPARTAMENTO').val().trim())
        .column(3).search($('#DESCRIPCION').val().trim())
        .column(4).search($('#STATUS').val().trim())
        .column(5).search($('#FECHA').val().trim())
        .draw();
  });

// Agregar un evento clic de refresh
$('.refresh_datatables_permissions_users').on('click', function () {
    datatables_permissions_users.clear().draw();
    datatables_permissions_users.ajax.reload();
    $('#datatables_permissions_users').waitMe('hide');
});

// Aplicar perfil Encargado de estación: marca los permisos IDs 13,14,15,19,20,21,37,38
$('#applyProfileEncargado').on('click', function (e) {
    e.preventDefault();
    const profileIds = [13, 14, 15, 19, 20, 21, 37, 38];
    profileIds.forEach(function (id) {
        const rowNode = datatables_permissions_users.row('#' + id).node();
        if (!rowNode) return;
        const checkbox = $(rowNode).find('input[type="checkbox"]');
        if (checkbox.length && !checkbox.prop('checked')) {
            checkbox.prop('checked', true);
            assignPermission(checkbox[0]);
        }
    });
    toastr.info('Perfil Encargado de estación aplicado', '', { timeOut: 3000 });
});




// Creador de estaciones (/it/stations)
// La tabla carga sin revisar la conexión; después se revisa cada servidor en paralelo.
let datatables_stations = $('#datatables_stations').DataTable({
    dom: '<"d-none"B>rt<"bottom"ip>',
    paging: false,
    order: [[0, 'asc']],
    language: {
        info: '_TOTAL_ estaciones',
        infoEmpty: 'Sin estaciones',
        infoFiltered: '(de _MAX_)',
        zeroRecords: 'Ninguna estación coincide con los filtros.',
        emptyTable: 'No hay estaciones registradas.',
        loadingRecords: 'Cargando estaciones…'
    },
    buttons: [
        {
            extend: 'excel',
            title: 'Estaciones',
            exportOptions: { columns: ':not(:last-child)', orthogonal: 'export' }
        }
    ],
    ajax: {
        url: '/it/datatables_stations',
        error: function (xhr) {
            console.error(xhr.responseText);
            const msg = (xhr.responseJSON && xhr.responseJSON.message) || 'No se pudo cargar el catálogo de estaciones. Presiona Recargar.';
            toastr.error(msg, 'Error', { timeOut: 6000 });
        }
    },
    columns: [
        { data: 'ID', className: 'st-num' },
        { data: 'NOMBRE', className: 'fw-semibold' },
        { data: 'DOMICILIO' },
        { data: 'ESTACION' },
        { data: 'SERVIDOR', className: 'st-num' },
        { data: 'BD' },
        { data: 'CRE' },
        { data: 'DENOMINACION' },
        { data: 'ZONA', className: 'text-center st-num' },
        { data: 'RFC' },
        {
            data: 'ACTIVA',
            render: function (activa, type) {
                if (type === 'display') {
                    return activa ? '<span class="badge bg-success">Activa</span>' : '<span class="badge bg-secondary">Inactiva</span>';
                }
                return activa ? 'Activa' : 'Inactiva';
            }
        },
        {
            data: null,
            name: 'conexion',
            orderable: false,
            render: function (row, type) {
                const estado = stationConnections[row.ID];
                if (type !== 'display') {
                    return { conectado: 'Sí', sin_conexion: 'No', sin_servidor: 'Sin servidor' }[estado] || '';
                }
                if (estado === 'conectado')    { return '<span class="text-success" title="El servidor responde en el puerto 1433">● Conectado</span>'; }
                if (estado === 'sin_conexion') { return '<span class="text-danger fw-semibold" title="El servidor no responde en el puerto 1433">● Sin conexión</span>'; }
                if (estado === 'sin_servidor') { return '<span class="text-body-secondary">Sin servidor</span>'; }
                if (estado === 'error')        { return '<span class="text-warning-emphasis">No se pudo revisar</span>'; }
                return '<span class="text-body-secondary"><span class="spinner-border spinner-border-sm" style="width:.7rem;height:.7rem" aria-hidden="true"></span> Revisando…</span>';
            }
        },
        {
            data: 'ID',
            orderable: false,
            className: 'text-end',
            render: function (id, type) {
                return type === 'display'
                    ? '<button type="button" class="btn btn-sm btn-link p-0" data-bs-toggle="modal" data-bs-target="#stationModal" data-codgas="' + id + '">Editar</button>'
                    : '';
            }
        }
    ],
    rowId: 'ID',
    initComplete: function () { fillStationsZonas(); },
});

let stationConnections = {};
let stationConnQueue = [];
let stationConnRunning = 0;

function fillStationsZonas() {
    const $sel = $('#stationsZona');
    if (!$sel.length) { return; }
    const current = $sel.val();
    const zonas = [...new Set(datatables_stations.column(8).data().toArray().filter(z => z !== null && z !== '').map(String))]
        .sort((a, b) => Number(a) - Number(b));
    $sel.find('option:not(:first)').remove();
    zonas.forEach(z => $sel.append($('<option>').val(z).text('Zona ' + z)));
    $sel.val(zonas.includes(current) ? current : '');
}

function renderStationsConnSummary() {
    const values = Object.values(stationConnections);
    const pending = datatables_stations.rows().count() - values.length;
    const down = values.filter(v => v === 'sin_conexion').length;
    let text = pending > 0 ? 'Revisando conexión… faltan ' + pending : 'Conexión revisada';
    if (down > 0) { text += ' · <span class="text-danger fw-semibold">' + down + ' sin conexión</span>'; }
    $('#stationsConnSummary').html(text);
}

function nextStationConnection() {
    while (stationConnRunning < 6 && stationConnQueue.length) {
        const id = stationConnQueue.shift();
        stationConnRunning++;
        $.ajax({ url: '/it/station_connection/' + id, dataType: 'json', timeout: 15000 })
            .done(data => { stationConnections[id] = (data && data.ok) ? data.estado : 'error'; })
            .fail(() => { stationConnections[id] = 'error'; })
            .always(() => {
                stationConnRunning--;
                const row = datatables_stations.row('#' + id);
                if (row.any()) { row.invalidate(); }
                datatables_stations.draw(false);
                renderStationsConnSummary();
                nextStationConnection();
            });
    }
}

datatables_stations.on('xhr', function () {
    stationConnections = {};
    stationConnQueue = [];
    setTimeout(function () {
        stationConnQueue = datatables_stations.rows().data().toArray().map(r => r.ID);
        renderStationsConnSummary();
        nextStationConnection();
        fillStationsZonas();
    }, 0);
});

let stationsSearchTimer = null;
$('#stationsSearch').on('input', function () {
    clearTimeout(stationsSearchTimer);
    const value = $(this).val();
    stationsSearchTimer = setTimeout(() => datatables_stations.search(value.trim()).draw(), 250);
});
$('#stationsZona').on('change', function () {
    const v = $(this).val();
    datatables_stations.column(8).search(v ? '^' + $.fn.dataTable.util.escapeRegex(v) + '$' : '', true, false).draw();
});
$('#stationsStatus').on('change', function () {
    const v = $(this).val();
    datatables_stations.column(10).search(v ? '^' + v + '$' : '', true, false).draw();
});
$('#reloadStations').on('click', function () {
    datatables_stations.ajax.reload(null, false);
});
$('#exportStations').on('click', function () {
    datatables_stations.button(0).trigger();
});



// Tabla de usuarios/permisos
let datatables_permissions = $('#datatables_permissions').DataTable({
    colReorder: true,
    dom: '<"top"Bf>rt<"bottom"lip>',
    pageLength: 100,
    buttons: [
        {
            extend: 'excel',
            className: 'd-none',
        },
        {
            extend: 'pdf', // Agrega el botón de exportación a PDF
            className: 'd-none',
            text: 'PDF',
            customize: function (doc) {
                // Establecer la orientación horizontal (apaisada)
                doc.pageOrientation = 'landscape';
                // Ajustar todas las columnas al ancho del PDF
                let colWidths = [];
                let tableWidth = doc.pageOrientation === 'landscape' ? 1060 : 500; // Ancho de página para orientación horizontal o vertical
                let totalColWidths = 0;

                console.log(tableWidth);
                $('#datatables_permissions thead th').each(function () {
                    let colWidth = $(this).outerWidth() / tableWidth;
                    totalColWidths += colWidth;
                    colWidths.push(colWidth * 100 + '%');
                });

                if (totalColWidths < 1) {
                    colWidths.push('*'); // Columna extra para completar el ancho restante
                }

                doc.content[1].table.widths = colWidths;
            }
        },
        {
            extend: 'print', // Agrega el botón de impresión
            className: 'd-none',
        }
    ],
    ajax: {
        data: {'user_id': $('#datatables_permissions').data('user')},
        url: '/it/datatables_permissions',
        error: function() {
            $('#datatables_permissions').waitMe('hide');
            alertify.myAlert(
                `<div class="container text-center text-danger">
                    <h4 class="mt-2 text-danger">¡Error!</h4>
                </div>
                <div class="text-dark">
                    <p class="text-center">No existen registros con los parametros dados. Intentelo nuevamente.</p>
                </div>`
            );
        },
        beforeSend: function() {
            $('.table-responsive').addClass('loading');
        }
    },
    deferRender: true,
    columns: [
        {'data': 'ID'},
        {'data': 'CLASE'},
        {'data': 'DEPARTAMENTO'},
        {'data': 'DESCRIPCION'},
        {'data': 'STATUS'},
        {'data': 'FECHA'},
        {'data': 'ACCIONES'}
    ],
    rowId: 'ID',
    createdRow: function (row, data, dataIndex) {

    },
    initComplete: function () {
        $('.dt-buttons').addClass('d-none');
        $('.table-responsive').removeClass('loading');
    }
});

// Evento para aplicar los filtros cuando cambien los valores en los inputs de filtrado
$('#filtro-datatables_permissions input').on('keyup change clear', function () {
    datatables_permissions
        .column(0).search($('#ID').val().trim())
        .column(1).search($('#CLASE').val().trim())
        .column(2).search($('#DEPARTAMENTO').val().trim())
        .column(3).search($('#DESCRIPCION').val().trim())
        .column(4).search($('#STATUS').val().trim())
        .column(5).search($('#FECHA').val().trim())
        .draw();
  });

// Agregar un evento clic de refresh
$('.refresh_datatables_permissions').on('click', function () {
    datatables_permissions.clear().draw();
    datatables_permissions.ajax.reload();
    $('#datatables_permissions').waitMe('hide');
});



// =====================================================================
// Liberación de despachos (views/it/release_dispatches.html)
// Busca un despacho en la base de la estación y lo libera en la estación
// Y en el central (limpia UUID, RFC, cliente y factura).
// =====================================================================
const releaseDispatchPage = (function () {
    const $result = $('#rd-result');
    if (!$result.length) return null;

    const STATION_KEY = 'it.release_dispatches.codgas';
    const $form = $('#rd-form');
    const $nrotrn = $('#nrotrn');
    const $codgas = $('#codgas');
    const $formError = $('#rd-form-error');
    const fmtLitros = new Intl.NumberFormat('es-MX', { minimumFractionDigits: 3, maximumFractionDigits: 3 });
    const fmtMonto = new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' });

    const ICONS = {
        info: '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>',
        error: '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>',
        warn: '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>',
        ok: '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>'
    };

    function esc(value) {
        return String(value ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    }

    function stationName(codgas) {
        const opt = $codgas.find(`option[value="${codgas}"]`);
        return opt.length ? opt.text().trim() : `estación ${codgas}`;
    }

    function message(type, title, text) {
        return `<div class="rd-msg rd-msg--${type}" role="${type === 'error' ? 'alert' : 'status'}">
                    ${ICONS[type]}
                    <div><strong>${esc(title)}</strong>${esc(text)}</div>
                </div>`;
    }

    function hasBilling(d) {
        return d.uuid !== '' || d.rfc !== '' || d.codcli > 0 || d.nrofac > 0 || d.gasfac > 0;
    }

    function clientLabel(d) {
        if (d.codcli <= 0) return '';
        return d.cliente ? `${d.codcli} · ${d.cliente}` : String(d.codcli);
    }

    function field(label, value, cls = '') {
        const shown = value === '' || value === null || value === undefined
            ? '<span class="rd-empty-val">Sin asignar</span>'
            : esc(value);
        return `<div class="${cls}"><dt>${esc(label)}</dt><dd>${shown}</dd></div>`;
    }

    function renderDispatch(d, notice) {
        const billed = hasBilling(d);
        const station = d.station || stationName(d.codgas);
        const billingCls = billed ? 'rd-billing' : '';
        const factura = d.nrofac > 0 ? (d.gasfac > 0 ? `${d.nrofac} (est. ${d.gasfac})` : String(d.nrofac)) : '';

        const action = billed
            ? `<div class="rd-action">
                    <p>Al liberar se quitan UUID, RFC, cliente y factura <strong>en la estación y en el central</strong>, para que el despacho pueda volver a facturarse.</p>
                    <button type="button" class="btn btn-danger" id="rd-release-btn">Liberar despacho</button>
               </div>`
            : `<div class="rd-action">
                    <p>Este despacho no tiene factura, UUID, RFC ni cliente en la estación: ya está libre. Si en el central aún aparece facturado, puedes liberarlo de todos modos.</p>
                    <button type="button" class="btn btn-outline-danger" id="rd-release-btn">Liberar de todos modos</button>
               </div>`;

        $result.html(`
            ${notice || ''}
            <section class="rd-card" aria-labelledby="rd-title">
                <div class="rd-head">
                    <h2 id="rd-title">Despacho ${esc(d.nrotrn)}</h2>
                    <span class="rd-sub">${esc(station)} · ${esc(d.fecha)}</span>
                    <span class="rd-status ${billed ? 'rd-status--billed' : 'rd-status--free'}">${billed ? 'Facturado / asignado' : 'Libre'}</span>
                </div>
                <dl class="rd-fields">
                    ${field('Litros', fmtLitros.format(d.litros), 'rd-num')}
                    ${field('Monto', fmtMonto.format(d.monto), 'rd-num')}
                    ${field('Última modificación', d.logfch)}
                    ${field('Factura', factura, billingCls)}
                    ${field('RFC', d.rfc, billingCls + ' rd-mono')}
                    ${field('Cliente', clientLabel(d), billingCls)}
                    ${field('UUID', d.uuid, billingCls + ' rd-mono rd-wide')}
                </dl>
                ${action}
            </section>`);

        $('#rd-release-btn').on('click', () => confirmRelease(d));
    }

    function search(nrotrn, codgas, notice) {
        $result.html(`${notice || ''}<div class="rd-loading"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span> Buscando el despacho ${esc(nrotrn)} en ${esc(stationName(codgas))}…</div>`);
        $('#rd-search-btn').prop('disabled', true);

        return $.ajax({
            url: '/it/datatables_release_dispatches',
            method: 'GET',
            dataType: 'json',
            data: { nrotrn, codgas }
        }).done(function (res) {
            const rows = (res && res.data) || [];
            if (!rows.length) {
                $result.html((notice || '') + message('info',
                    `No encontramos el despacho ${nrotrn} en ${stationName(codgas)}.`,
                    ' Revisa que el número y la estación sean correctos. Si el despacho es muy reciente, puede que la estación aún no lo registre.'));
                return;
            }
            renderDispatch(rows[0], notice);
        }).fail(function (xhr) {
            if (xhr.status === 401) return; // main.js redirige al login
            const detail = xhr.responseJSON && xhr.responseJSON.message
                ? ' ' + xhr.responseJSON.message
                : ' No hubo respuesta de la base de la estación. Verifica que la estación esté en línea e inténtalo de nuevo.';
            $result.html(message('error', 'No se pudo consultar el despacho.', detail) +
                '<button type="button" class="btn btn-outline-primary mt-3" id="rd-retry">Reintentar</button>');
            $('#rd-retry').on('click', () => search(nrotrn, codgas));
        }).always(function () {
            $('#rd-search-btn').prop('disabled', false);
        });
    }

    function confirmRelease(d) {
        const station = d.station || stationName(d.codgas);
        const show = v => (v === '' || v === null) ? '<em>sin asignar</em>' : `<strong>${esc(v)}</strong>`;
        const factura = d.nrofac > 0 ? String(d.nrofac) : '';

        const body = `
            <p>Vas a liberar el despacho <strong>${esc(d.nrotrn)}</strong> de <strong>${esc(station)}</strong>
               (${esc(d.fecha)}, ${esc(fmtMonto.format(d.monto))}).</p>
            <p class="mb-1">Se van a <strong>borrar</strong> estos datos:</p>
            <ul class="mb-3">
                <li>UUID: ${show(d.uuid)}</li>
                <li>RFC: ${show(d.rfc)}</li>
                <li>Cliente: ${show(clientLabel(d))}</li>
                <li>Factura: ${show(factura)}</li>
            </ul>
            <p class="rd-confirm-warn" role="alert">
                <strong>El cambio se aplica en la base de la estación Y en el central (SG12).</strong>
                No se puede deshacer desde esta pantalla: para recuperar la factura habrá que volver a asignarla.
            </p>`;

        const dlg = alertify.confirm(
            'Confirmar liberación del despacho',
            body,
            function () { release(d); },
            function () { /* cancelado: no se modificó nada */ }
        ).set({
            labels: { ok: 'Sí, liberar en estación y central', cancel: 'Cancelar' },
            defaultFocus: 'cancel'
        });
        // El confirm de alertify es compartido: se pintan los botones solo mientras está abierto.
        const $btns = $(dlg.elements.buttons.primary);
        $btns.find('.ajs-ok').addClass('btn btn-danger');
        $btns.find('.ajs-cancel').addClass('btn btn-outline-secondary');
        dlg.set('onclose', function () {
            $btns.find('.ajs-button').removeClass('btn btn-danger btn-outline-secondary');
        });
    }

    function release(d) {
        const $btn = $('#rd-release-btn');
        $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span> Liberando…');

        $.ajax({
            url: '/it/release_dispatch',
            method: 'POST',
            dataType: 'json',
            data: { nrotrn: d.nrotrn, codgas: d.codgas }
        }).done(function (res) {
            const status = res && res.status;
            const msg = (res && res.message) || '';
            if (status === 'OK') {
                toastr.success(msg, 'Despacho liberado', { timeOut: 4000 });
                search(d.nrotrn, d.codgas, message('ok', 'Despacho liberado.', ' ' + msg));
            } else if (status === 'PARTIAL') {
                search(d.nrotrn, d.codgas, message('warn', 'Liberación incompleta.', ' ' + msg));
            } else {
                $btn.prop('disabled', false).text('Liberar despacho');
                $result.prepend(message('error', 'No se liberó el despacho.', ' ' + (msg || 'El servidor no confirmó el cambio. Inténtalo de nuevo.')));
            }
        }).fail(function (xhr) {
            if (xhr.status === 401) return;
            $btn.prop('disabled', false).text('Liberar despacho');
            $result.prepend(message('error', 'No se liberó el despacho.',
                ' El servidor no respondió. Es posible que el cambio no se haya aplicado: vuelve a buscar el despacho para ver su estado real antes de reintentar.'));
        });
    }

    // Recordar la última estación usada
    if (!$result.data('codgas')) {
        try {
            const saved = localStorage.getItem(STATION_KEY);
            if (saved && $codgas.find(`option[value="${saved}"]`).length) {
                $codgas.val(saved);
                if ($.fn.selectpicker) $codgas.selectpicker('val', saved);
            }
        } catch (e) { /* almacenamiento no disponible */ }
    }

    $form.on('submit', function (e) {
        const nrotrn = parseInt($nrotrn.val(), 10);
        const codgas = parseInt($codgas.val(), 10);
        const problems = [];
        if (!codgas) problems.push('selecciona una estación');
        if (!nrotrn || nrotrn < 1) problems.push('escribe un número de despacho válido');
        if (problems.length) {
            e.preventDefault();
            $formError.text('Para buscar, ' + problems.join(' y ') + '.').removeAttr('hidden').addClass('text-danger');
            (!codgas ? $codgas : $nrotrn).trigger('focus');
            return;
        }
        $formError.attr('hidden', true);
        try { localStorage.setItem(STATION_KEY, String(codgas)); } catch (err) { /* ignore */ }
        // Se deja enviar el GET: la URL queda compartible (?codgas=..&nrotrn=..)
    });

    const initial = { nrotrn: parseInt($result.data('nrotrn'), 10), codgas: parseInt($result.data('codgas'), 10) };
    if (initial.nrotrn > 0 && initial.codgas > 0) {
        search(initial.nrotrn, initial.codgas);
    }

    return { search };
})();

// Tabla de despachos a marcar como jarreo
let datatables_mark_jarreo = $('#datatables_mark_jarreo').DataTable({
    colReorder: true,
    dom: '<"top"Bf>rt<"bottom"lip>',
    pageLength: 100,
    buttons: [
        { extend: 'excel', className: 'd-none' },
        { extend: 'pdf', className: 'd-none' },
        { extend: 'print', className: 'd-none' }
    ],
    ajax: {
        data: {'fecha': $('#fecha').val(), 'codgas': $('#codgas').val()},
        url: '/it/datatables_mark_jarreo',
        error: function() {
            $('#datatables_mark_jarreo').waitMe('hide');
            alertify.myAlert(
                `<div class="container text-center text-danger">
                    <h4 class="mt-2 text-danger">¡Error!</h4>
                </div>
                <div class="text-dark">
                    <p class="text-center">No existen registros con los parametros dados. Intentelo nuevamente.</p>
                </div>`
            );
        },
        beforeSend: function() {
            $('.table-responsive').addClass('loading');
        }
    },
    deferRender: true,
    columns: [
        {'data': 'SELECT', 'orderable': false},
        {'data': 'DESPACHO'},
        {'data': 'TIPO'},
        {'data': 'FDESPACHO'},
        {'data': 'POSICION'},
        {'data': 'LITROS', 'render': $.fn.dataTable.render.number( ',', '.', 3, '' )},
        {'data': 'MONTO', 'render': $.fn.dataTable.render.number( ',', '.', 2, '$' )},
        {'data': 'FACTURA'},
        {'data': 'FACTEST'},
    ],
    rowId: 'DESPACHO',
    initComplete: function () {
        $('.dt-buttons').addClass('d-none');
        $('.table-responsive').removeClass('loading');
    },
    drawCallback: function () {
        $('.table-responsive').removeClass('loading');
    }
});

$('.refresh_datatables_mark_jarreo').on('click', function () {
    datatables_mark_jarreo.clear().draw();
    datatables_mark_jarreo.ajax.reload();
    $('#datatables_mark_jarreo').waitMe('hide');
});

$(document).on('change', '.jarreo-checkbox', function () {
    updateBtnMarcarJarreo();
});

$(document).on('change', '#selectAllJarreo', function () {
    toggleSelectAllJarreo();
});

function toggleSelectAllJarreo() {
    const checked = $('#selectAllJarreo').is(':checked');
    $('.jarreo-checkbox').prop('checked', checked);
    updateBtnMarcarJarreo();
}

function updateBtnMarcarJarreo() {
    const checked = $('.jarreo-checkbox:checked');
    const totalChecked = checked.length;
    $('#btnMarcarJarreo').prop('disabled', totalChecked === 0);

    const allJarreo = totalChecked > 0 && checked.toArray().every(function (el) {
        const tiptrn = parseInt($(el).data('tiptrn'), 10);
        return tiptrn === 65 || tiptrn === 74;
    });
    $('#btnDesmarcarJarreo').prop('disabled', !allJarreo);

    const totalCheckboxes = $('.jarreo-checkbox').length;
    $('#selectAllJarreo').prop('checked', totalCheckboxes > 0 && totalCheckboxes === totalChecked);
}

function marcar_jarreo_seleccionados() {
    const codgas = $('#datatables_mark_jarreo').data('codgas');
    const nrotrn = $('.jarreo-checkbox:checked').map(function () {
        return $(this).val();
    }).get();

    if (nrotrn.length === 0) {
        alertify.myAlert(
            `<div class="container text-center text-danger">
                <h4 class="mt-2 text-danger">¡Error!</h4>
            </div>
            <div class="text-dark">
                <p class="text-center">Favor de seleccionar al menos un despacho.</p>
            </div>`
        );
        return;
    }

    $('.table-responsive').addClass('loading');
    $.ajax({
        url: '/it/mark_jarreo_dispatches',
        method: 'POST',
        data: {
            'codgas': codgas,
            'nrotrn': nrotrn
        },
        dataType: 'json',
        success: function(data) {
            $('.table-responsive').removeClass('loading');
            if (data.status === 'OK') {
                datatables_mark_jarreo.clear().draw();
                datatables_mark_jarreo.ajax.reload();
                $('#datatables_mark_jarreo').waitMe('hide');
                $('#btnMarcarJarreo').prop('disabled', true);
                $('#selectAllJarreo').prop('checked', false);
                alertify.myAlert(
                    `<div class="container text-center text-success">
                        <h4 class="mt-2 text-success">¡Éxito!</h4>
                    </div>
                    <div class="text-dark">
                        <p class="text-center">${data.message}</p>
                    </div>`
                );
            } else {
                alertify.myAlert(
                    `<div class="container text-center text-danger">
                        <h4 class="mt-2 text-danger">¡Error!</h4>
                    </div>
                    <div class="text-dark">
                        <p class="text-center">${data.message}</p>
                    </div>`
                );
            }
        },
        error: function(xhr, textStatus, errorThrown) {
            $('.table-responsive').removeClass('loading');
            console.error('AJAX error:', errorThrown);
        }
    });
}

function desmarcar_jarreo_seleccionados() {
    const codgas = $('#datatables_mark_jarreo').data('codgas');
    const nrotrn = $('.jarreo-checkbox:checked').map(function () {
        return $(this).val();
    }).get();

    if (nrotrn.length === 0) {
        alertify.myAlert(
            `<div class="container text-center text-danger">
                <h4 class="mt-2 text-danger">¡Error!</h4>
            </div>
            <div class="text-dark">
                <p class="text-center">Favor de seleccionar al menos un despacho.</p>
            </div>`
        );
        return;
    }

    $('.table-responsive').addClass('loading');
    $.ajax({
        url: '/it/unmark_jarreo_dispatches',
        method: 'POST',
        data: {
            'codgas': codgas,
            'nrotrn': nrotrn
        },
        dataType: 'json',
        success: function(data) {
            $('.table-responsive').removeClass('loading');
            if (data.status === 'OK') {
                datatables_mark_jarreo.clear().draw();
                datatables_mark_jarreo.ajax.reload();
                $('#datatables_mark_jarreo').waitMe('hide');
                $('#btnMarcarJarreo').prop('disabled', true);
                $('#btnDesmarcarJarreo').prop('disabled', true);
                $('#selectAllJarreo').prop('checked', false);
                alertify.myAlert(
                    `<div class="container text-center text-success">
                        <h4 class="mt-2 text-success">¡Éxito!</h4>
                    </div>
                    <div class="text-dark">
                        <p class="text-center">${data.message}</p>
                    </div>`
                );
            } else {
                alertify.myAlert(
                    `<div class="container text-center text-danger">
                        <h4 class="mt-2 text-danger">¡Error!</h4>
                    </div>
                    <div class="text-dark">
                        <p class="text-center">${data.message}</p>
                    </div>`
                );
            }
        },
        error: function(xhr, textStatus, errorThrown) {
            $('.table-responsive').removeClass('loading');
            console.error('AJAX error:', errorThrown);
        }
    });
}

// Asignar o remover permiso a un usuario
// onDone(ok) opcional: se llama al terminar, con true si se guardó.
function assignPermission(checkbox, onDone) {
    // Obtén el estado actual del checkbox
    let isChecked     = $(checkbox).prop('checked');
    let user_id       = $(checkbox).data('user');
    let permission_id = $(checkbox).data('permission');

    // Si el servidor no confirma, el switch regresa a su estado anterior.
    const fallo = function (mensaje) {
        $(checkbox).prop('checked', !isChecked);
        toastr.error(mensaje, "¡Error!", { timeOut: 3000 });
        if (onDone) onDone(false);
    };

    $(checkbox).prop('disabled', true);
    $.ajax({
        url: '/it/assignPermission',
        method: 'POST',
        data: {
            'csrf_token': $('#it-permissions-csrf').val(),
            'user_id' : user_id,
            'permission_id': permission_id,
            'check': (isChecked ? 1 : 0 ),
        },
        dataType: 'json',
        success: function(resp) {
            if (resp != 1) {
                fallo("No se pudo guardar el permiso");
                return;
            }
            if (isChecked) {
                toastr.success("Permiso agregado correctamente", "¡Éxito!", { timeOut: 2000 });
            } else {
                toastr.warning("Permiso removido correctamente", "¡Éxito!", { timeOut: 2000 });
            }
            if (onDone) onDone(true);
        },
        error: function(xhr, textStatus, errorThrown) {
            console.error('AJAX error:', errorThrown);
            fallo(xhr.status === 403 ? "No tienes permiso para asignar permisos" : "No se pudo guardar el permiso");
        },
        complete: function () {
            $(checkbox).prop('disabled', false);
        }
    });
}

// ---- Modal "Asignar a usuarios" (/it/permissions) ----
function filtrarPermissionUsers() {
    const texto = ($('#permUsersBuscar').val() || '').trim().toLowerCase();
    const filtro = $('#permUsersFiltro').val();
    let visibles = 0;
    $('#permUsersBody .perm-user-row').each(function () {
        const $tr = $(this);
        let mostrar = true;
        if (filtro === 'activos') mostrar = $tr.attr('data-activo') === '1';
        if (filtro === 'asignados') mostrar = $tr.attr('data-asignado') === '1';
        if (mostrar && texto) mostrar = ($tr.attr('data-buscar') || '').includes(texto);
        $tr.toggleClass('d-none', !mostrar);
        if (mostrar) visibles++;
    });
    $('#permUsersVacio').toggleClass('d-none', visibles > 0);
}

$(document).on('click', '.btn-asignar-usuarios', async function () {
    const id = $(this).data('id');
    const $content = $('#permissionUsersModalContent');
    $content.html('<div class="text-center p-5"><div class="spinner-border text-primary"></div></div>');
    $('#permissionUsersModal').modal('show');
    try {
        const response = await fetch(`/it/permission_users_modal?permission_id=${encodeURIComponent(id)}`, { credentials: 'include' });
        $content.html(await response.text());
        filtrarPermissionUsers();
    } catch (error) {
        $content.html('<p class="text-danger text-center m-4">Error al cargar los usuarios.</p>');
    }
});

$(document).on('input', '#permUsersBuscar', filtrarPermissionUsers);
$(document).on('change', '#permUsersFiltro', filtrarPermissionUsers);

$(document).on('change', '.perm-user-switch', function () {
    const $switch = $(this);
    assignPermission(this, function (ok) {
        if (!ok) return;
        const asignado = $switch.prop('checked');
        $switch.closest('.perm-user-row').attr('data-asignado', asignado ? '1' : '0');
        const $contador = $('#permUsersContador');
        const total = Number($contador.attr('data-total')) + (asignado ? 1 : -1);
        $contador.attr('data-total', total).text(total);
    });
});


$('#userModal').on('show.bs.modal', function (event) {
    let modal = $(this);
    // Acciones que deseas realizar antes de que el modal se muestre
    $.ajax({
        url: '/it/userModal',
        method: 'GET',
        dataType: 'json',
        success: function(data) {
            modal.find('.modal-dialog').addClass(data.size + ' ' + data.position);
            modal.find('#userModalLabel').text(data.title);
            modal.find('#content').html(data.content);
            $('.selectpicker').selectpicker();
        },
        error: function(xhr, textStatus, errorThrown) {
            console.error('AJAX error:', errorThrown);
        }
    });
});

$('#editUserModal').on('show.bs.modal', function (event) {
    let modal = $(this);
    // Recuperamos el valor de data-id del botón que abre el modal
    let id = $(event.relatedTarget).data('id');
    // Acciones que deseas realizar antes de que el modal se muestre
    $.ajax({
        url: '/it/editUserModal/' + id,
        method: 'GET',
        dataType: 'json',
        success: function(data) {
            modal.find('.modal-dialog').addClass(data.size + ' ' + data.position);
            modal.find('#editUserModalLabel').text(data.title);
            modal.find('#content').html(data.content);
            $('.selectpicker').selectpicker();
        },
        error: function(xhr, textStatus, errorThrown) {
            console.error('AJAX error:', errorThrown);
        }
    });
});



$('#changePasswordModal').on('show.bs.modal', function (event) {
    let modal = $(this);
    // Recuperamos el valor de data-id del botón que abre el modal
    let id = $(event.relatedTarget).data('id');
    // Acciones que deseas realizar antes de que el modal se muestre
    $.ajax({
        url: '/it/changePasswordModal/',
        method: 'GET',
        data: {'id': id},
        dataType: 'json',
        success: function(data) {
            modal.find('.modal-dialog').addClass(data.size + ' ' + data.position);
            modal.find('#changePasswordModalLabel').text(data.title);
            modal.find('#content').html(data.content);
            $('.selectpicker').selectpicker();
        },
        error: function(xhr, textStatus, errorThrown) {
            console.error('AJAX error:', errorThrown);
        }
    });
});

$('#permissionModal').on('show.bs.modal', function (event) {
    let modal = $(this);
    // Acciones que deseas realizar antes de que el modal se muestre
    $.ajax({
        url: '/it/permissionModal',
        method: 'GET',
        dataType: 'json',
        success: function(data) {
            modal.find('.modal-dialog').addClass(data.size + ' ' + data.position);
            modal.find('#permissionModalLabel').text(data.title);
            modal.find('#content').html(data.content);
            $('.selectpicker').selectpicker();
        },
        error: function(xhr, textStatus, errorThrown) {
            console.error('AJAX error:', errorThrown);
        }
    });
});


// Modal de alta / edición de estación
$('#stationModal').on('show.bs.modal', function (event) {
    const modal = $(this);
    const codgas = $(event.relatedTarget).data('codgas') || '';
    modal.find('#stationModalLabel').text(codgas ? 'Editar estación' : 'Nueva estación');
    modal.find('#stationModalContent').html('<div class="modal-body text-center text-body-secondary py-5"><span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span> Cargando…</div>');
    $.ajax({
        url: '/it/stationModal',
        method: 'GET',
        data: codgas ? { codgas: codgas } : {},
        dataType: 'json'
    }).done(function (data) {
        if (!data || !data.ok) {
            modal.find('#stationModalContent').html('<div class="modal-body"><div class="alert alert-danger mb-0"><div>' + ((data && data.message) || 'No se pudo abrir el formulario.') + '</div></div></div>');
            return;
        }
        modal.find('#stationModalLabel').text(data.title);
        modal.find('#stationModalContent').html(data.content);
        setTimeout(() => modal.find(codgas ? '#st_Nombre' : '#st_Codigo').trigger('focus'), 200);
    }).fail(function (xhr) {
        const msg = (xhr.responseJSON && xhr.responseJSON.message) || 'No se pudo abrir el formulario. Intenta de nuevo.';
        modal.find('#stationModalContent').html('<div class="modal-body"><div class="alert alert-danger mb-0"><div>' + msg + '</div></div></div>');
    });
});

$(document).on('submit', '#stationForm', function (e) {
    e.preventDefault();
    const $form = $(this);
    const $btn = $('#stationFormSubmit');
    const label = $btn.text();
    $form.find('.is-invalid').removeClass('is-invalid');
    $('#stationFormError').addClass('d-none');
    $btn.prop('disabled', true).text('Guardando…');

    $.ajax({ url: '/it/save_station', method: 'POST', data: $form.serialize(), dataType: 'json' })
        .done(function (data) {
            if (data && data.ok) {
                toastr.success(data.message, 'Listo', { timeOut: 2500 });
                bootstrap.Modal.getOrCreateInstance(document.getElementById('stationModal')).hide();
                datatables_stations.ajax.reload(null, false);
                return;
            }
            const errors = (data && data.errors) || {};
            Object.keys(errors).forEach(function (field) {
                $form.find('[name="' + field + '"]').addClass('is-invalid');
                $form.find('.invalid-feedback[data-for="' + field + '"]').text(errors[field]);
            });
            $('#stationFormError').removeClass('d-none').find('div').text((data && data.message) || 'No se pudo guardar la estación.');
            $form.find('.is-invalid').first().trigger('focus');
        })
        .fail(function (xhr) {
            const msg = (xhr.responseJSON && xhr.responseJSON.message) || 'No se pudo guardar la estación. Intenta de nuevo.';
            $('#stationFormError').removeClass('d-none').find('div').text(msg);
        })
        .always(function () { $btn.prop('disabled', false).text(label); });
});

$(document).on('input', '#stationForm .is-invalid', function () {
    $(this).removeClass('is-invalid');
});


// Formulario para...
$(document).on("submit", "#userForm", function (event) {
    event.preventDefault(); // Evita el envío del formulario por defecto
    let formData = $("#userForm").serialize(); // Obtén los datos del formulario
    // Validar si las contraseñas coinciden
    if ($("#password").val() !== $("#password2").val()) {
        alert("Las contraseñas no coinciden");
        return; // Detiene el envío del formulario si las contraseñas no coinciden
    }

    $.ajax({
        type: "POST",
        url: "/it/userForm", // URL de destino
        data: formData,
        success: function (response) {
            if (response == 1) { // Usuario guardado con éxito
                alertify.myAlert(
                    `<div class="container text-center text-success">
                        <h4 class="mt-2 text-success">¡Éxito!</h4>
                    </div>
                    <div class="text-dark">
                        <p class="text-center">Usuario creado correctamente</p>
                    </div>`
                );
                $("#userModal").modal("hide");
                $("#userForm")[0].reset();
                datatables_users.clear().draw();
                datatables_users.ajax.reload();
                $('.table-responsive').removeClass('loading');
            } else if (response == 2) {
                alertify.myAlert(
                    `<div class="container text-center text-danger">
                        <h4 class="mt-2 text-danger">¡Error!</h4>
                    </div>
                    <div class="text-dark">
                        <p class="text-center">Este usuario ya existe.</p>
                    </div>`
                );
            } else {
                alertify.myAlert(
                    `<div class="container text-center text-danger">
                        <h4 class="mt-2 text-danger">¡Error!</h4>
                    </div>
                    <div class="text-dark">
                        <p class="text-center">Error al crear al usuario. Favor de comunicarse on el departamento de Sistemas.</p>
                    </div>`
                );
                $("#userModal").modal("hide");
                $("#userForm")[0].reset();
            }
        },
        error: function (error) {
            console.error(error); // Manejar errores de la solicitud AJAX aquí
        }
    });
});

// Formulario para...
$(document).on("submit", "#editUserForm", function (event) {
    event.preventDefault(); // Evita el envío del formulario por defecto

    let formData = $("#editUserForm").serialize(); // Obtén los datos del formulario

    $.ajax({
        type: "POST",
        url: "/it/editUserForm", // URL de destino
        data: formData,
        success: function (response) {
            if (response == 1) {
                // Cerrar modal
                $("#editUserModal").modal("hide");
                // Mandar mensajito de exito
                toastr.success('Los datos del usuario se actualizaron correctamente', '¡Éxito!', { timeOut: 5000 });
                // Deberiamos actualizar la tabla
                datatables_users.clear().draw();
                datatables_users.ajax.reload();
                $('.table-responsive').removeClass('loading');
            } else if (response == 2) {
                toastr.warning('Ya existe otro usuario con ese nombre de usuario', '¡Atención!', { timeOut: 5000 });
            } else {
                toastr.warning('No fue posible modificar los datos del usuario', '¡Atención!', { timeOut: 5000 });
            }
        },
        error: function (error) {
            console.error(error); // Manejar errores de la solicitud AJAX aquí
            toastr.error(error.status === 403 ? 'Sin autorización o sesión vencida. Recarga la página.' : 'No fue posible guardar el usuario', '¡Error!', { timeOut: 5000 });
        }
    });
});


// Formulario para...
$(document).on("submit", "#changePasswordForm", function (event) {
    event.preventDefault(); // Evita el envío del formulario por defecto
    let password1 = $('#password1').val();
    let password2 = $('#password2').val();

    if (password1 !== password2) {
        $('#password2').addClass('is-invalid'); // Agregar una clase de Bootstrap para resaltar en rojo
        $('#password2-error').text('Las contraseñas no coinciden').show();
        return;
    }

    let formData = $("#changePasswordForm").serialize(); // Obtén los datos del formulario
    $.ajax({
        type: "POST",
        url: "/it/changePasswordModal", // URL de destino
        data: formData,
        success: function (response) {
            if (response == 1) {
                toastr.success('La contraseña se ha actualizado correctamente', '¡Éxito!', { timeOut: 5000 });
                // Cerramos el modal de la contraseña
                $("#changePasswordModal").modal("hide");
            } else {
                toastr.warning('No fue posible modificar la contraseña', '¡Atención!', { timeOut: 5000 });
            }
        },
        error: function (error) {
            console.error(error); // Manejar errores de la solicitud AJAX aquí
        }
    });
});

// Restablecer el estado del segundo campo cuando el usuario lo modifica
$('#password2').on('input', function() {
    $('#password2').removeClass('is-invalid');
    $('#password2-error').hide();
});

$('#change_password_form').submit(function(event) {
    event.preventDefault();

    // Obtener los valores de las contraseñas
    let password1 = $('#password1').val();
    let password2 = $('#password2').val();

    // Verificar que las contraseñas coincidan
    if (password1 !== password2) {
        // Manejar el caso en el que las contraseñas no coincidan
        toastr.warning('Las contraseñas no coinciden');
        return; // Detener el envío del formulario
    }

    // Aquí puedes enviar las contraseñas al servidor utilizando AJAX
    $.ajax({
        type: 'POST',
        url: '/it/change_password', // Reemplaza con tu URL
        data: {
            password1: password1,
            password2: password2
        },
        success: function(response) {
            // Manejar la respuesta del servidor
            if (response === 1) {
                toastr.success('Contraseña actualizada correctamente');
                // Ahora redirigimos a la página de inicio de sesión
                window.location.href = '/_assets/includes/logout.inc.php';
            } else {
                toastr.warning('No fue posible actualizar la contraseña');
            }
        },
        error: function(xhr, status, error) {
            // Manejar errores de la petición AJAX
            console.error('Error al cambiar la contraseña:', error);
        }
    });
});

$('#modalActivities').on('show.bs.modal', function (event) {
    let modal = $(this);
    let date = modal.find('#date_modal').val();
    // Acciones que deseas realizar antes de que el modal se muestre
    $.ajax({
        url: '/it/modalActivities',
        data: {'date': date},
        method: 'POST',
        dataType: 'json',
        success: function(data) {
            modal.find('.modal-dialog').addClass(data.size + ' ' + data.position);
            modal.find('#modalActivitiesLabel').text(data.title);
            modal.find('.content').html(data.content);
            $('.selectpicker').selectpicker();
        },
        error: function(xhr, textStatus, errorThrown) {
            console.error('AJAX error:', errorThrown);
        }
    });
});

$('#activityModal').on('show.bs.modal', function (event) {
    let modal = $(this);
    let date = modal.find('#date_modal').val();
    // Acciones que deseas realizar antes de que el modal se muestre
    $.ajax({
        url: '/it/activityModal',
        data: {'activity_id': $('input#activity_id').val()},
        method: 'POST',
        dataType: 'json',
        success: function(data) {
            modal.find('.modal-dialog').addClass(data.size + ' ' + data.position);
            modal.find('#activityModalLabel').text(data.title);
            modal.find('.content').html(data.content);
            $('.selectpicker').selectpicker();
        },
        error: function(xhr, textStatus, errorThrown) {
            console.error('AJAX error:', errorThrown);
        }
    });
});

$('#modalEditActivities').on('show.bs.modal', function (event) {
    let modal = $(this);
    let date = modal.find('#date_modal').val();
    let id = $(event.relatedTarget).data('id');
    // Acciones que deseas realizar antes de que el modal se muestre
    $.ajax({
        url: '/it/modalEditActivities',
        data: {'activity_id': id},
        method: 'POST',
        dataType: 'json',
        success: function(data) {
            modal.find('.modal-dialog').addClass(data.size + ' ' + data.position);
            modal.find('#modalEditActivitiesLabel').text(data.title);
            modal.find('.content').html(data.content);
            $('.selectpicker').selectpicker();
        },
        error: function(xhr, textStatus, errorThrown) {
            console.error('AJAX error:', errorThrown);
        }
    });
});


function out() {
    console.log("Entrabndo a la funcion");
    $.ajax({
        url: "/_assets/includes/logout2.inc.php",
        cache: false
    })
    .done(function( data ) {
        console.log(data);
    });
}


async function cfdi_comparison_table() {
    // Destruir tabla si existe
    if ($.fn.DataTable.isDataTable('#cfdis_sender_table')) {
        $('#cfdis_sender_table').DataTable().destroy();
        $('#cfdis_sender_table thead .filter').remove();
        $('#cfdis_sender_table tbody').empty(); // Limpiar tbody
    }

    const from = $('#from').val();
    const until = $('#until').val();
    const codgas = $('#codgas').val();

    // Validaciones
    if (!from || !until) {
        alertify.error('Por favor seleccione el rango de fechas');
        return;
    }
    if (!codgas) {
        alertify.error('Por favor seleccione una estación');
        return;
    }

    // Agregar filtros en encabezados
    $('#cfdis_sender_table thead').prepend($('#cfdis_sender_table thead tr').clone().addClass('filter'));
    $('#cfdis_sender_table thead tr.filter th').each(function (index) {
        const col = $('#cfdis_sender_table thead th').length / 2;
        if (index < col) {
            const title = $(this).text();
            $(this).html('<input type="text" class="form-control form-control-sm" placeholder="' + title + '" />');
        }
    });

    // Event listeners para filtros
    $('#cfdis_sender_table thead tr.filter th input').on('keyup change', function () {
        const index = $(this).parent().index();
        const table = $('#cfdis_sender_table').DataTable();
        table.column(index).search(this.value).draw();
    });

    // Inicializar DataTable
    const table = $('#cfdis_sender_table').DataTable({
        order: [0, "desc"],
        colReorder: true,
        dom: '<"top"Bf>rt<"bottom"lip>',
        scrollY: '700px',
        scrollX: true,
        scrollCollapse: true,
        paging: false,
        // paging: true,1
        // pageLength: 50,
        buttons: [
            {
                extend: 'excel',
                className: 'btn btn-success btn-sm',
                text: '<i class="fas fa-file-excel"></i> Excel',
                title: 'Comparacion_CFDI_' + from + '_' + until,
                // exportOptions: {
                //     columns: [0, 1, 2, 3, 4, 5, 6, 7, 8, 9, 10,11]
                // }
            },
            {
                extend: 'pdf',
                className: 'btn btn-danger btn-sm',
                text: '<i class="fas fa-file-pdf"></i> PDF',
                orientation: 'landscape',
                pageSize: 'LEGAL',
                title: 'Comparacion_CFDI_' + from + '_' + until
            },
            {
                extend: 'print',
                className: 'btn btn-info btn-sm',
                text: '<i class="fas fa-print"></i> Imprimir'
            }
        ],
        ajax: {
            method: 'POST',
            data: {
                'from': from,
                'until': until,
                'codgas': codgas
            },
            url: '/it/cfdi_comparison_table',
            timeout: 600000,
            error: function (xhr, error, thrown) {
                $('.table-responsive').removeClass('loading');
                alertify.error('Error al cargar datos: ' + thrown);
            },
            beforeSend: function () {
                $('.table-responsive').addClass('loading');
            }
        },
        columns: [
            { 'data': 'estacion', className: 'text-nowrap' },
            { 'data': 'fecha_fac', className: 'text-center text-nowrap' },
            { 'data': 'despacho', className: 'text-center' },
            { 'data': 'factura_corp', className: 'text-center' },
            { 'data': 'serie', className: 'text-center' },
            { 'data': 'cliente', className: 'text-nowrap' },
            { 'data': 'rfc', className: 'text-center' },
            { 
                'data': 'uuid_corp', 
                className: 'uuid-cell',
                render: function(data) {
                    if (data && data.length > 20) {
                        return '<span title="' + data + '">' + data.substring(0, 20) + '...</span>';
                    }
                    return data;
                }
            },
            { 'data': 'despacho_estacion', className: 'text-center' },
            { 'data': 'factura_estacion', className: 'text-center' },
            { 
                'data': 'uuid_estacion', 
                className: 'uuid-cell',
                render: function(data) {
                    if (data && data.length > 20 && !data.includes('text-muted')) {
                        return '<span title="' + data + '">' + data.substring(0, 20) + '...</span>';
                    }
                    return data;
                }
            },
            { 'data': 'estado', className: 'text-center' }
        ],
        deferRender: true,
        createdRow: function (row, data, dataIndex) {
            // Resaltar filas según estado
            if (data.estado_raw === 'missing') {
                $(row).css('background-color', '#fff5f5');
            } else if (data.estado_raw === 'match') {
                $(row).css('background-color', '#f0fff4');
            } else if (data.estado_raw === 'mismatch') {
                $(row).css('background-color', '#fff9e6');
            }
        },
        initComplete: function () {
            $('.table-responsive').removeClass('loading');
            updateSummaryCards(this.api());
        },
        drawCallback: function() {
            updateSummaryCards(this.api());
        }
    });

    // Función para actualizar cards de resumen
    function updateSummaryCards(api) {
        const data = api.rows({ search: 'applied' }).data();
        
        let totalMatch = 0;
        let totalMissing = 0;
        let totalPending = 0;
        let totalMismatch = 0;

        data.each(function(row) {
            switch(row.estado_raw) {
                case 'match':
                    totalMatch++;
                    break;
                case 'missing':
                    totalMissing++;
                    break;
                case 'mismatch':
                    totalMismatch++;
                    break;
                case 'pending':
                    totalPending++;
                    break;
            }
        });

        const total = data.length;
        
        $('#total-facturas').text(total);
        $('#total-match').text(totalMatch);
        $('#total-missing').text(totalMissing);
        $('#total-pending').text(totalPending + totalMismatch);
        
        // Calcular porcentajes
        if (total > 0) {
            const matchPercent = ((totalMatch / total) * 100).toFixed(1);
            const missingPercent = ((totalMissing / total) * 100).toFixed(1);
            const pendingPercent = (((totalPending + totalMismatch) / total) * 100).toFixed(1);
            
            $('#total-match').parent().find('.summary-label').html('Coincidencias<br><small>' + matchPercent + '%</small>');
            $('#total-missing').parent().find('.summary-label').html('Faltantes<br><small>' + missingPercent + '%</small>');
            $('#total-pending').parent().find('.summary-label').html('Pendientes<br><small>' + pendingPercent + '%</small>');
        } else {
            $('#total-match').parent().find('.summary-label').html('Coincidencias');
            $('#total-missing').parent().find('.summary-label').html('Faltantes');
            $('#total-pending').parent().find('.summary-label').html('Pendientes');
        }
    }
}

// Inicializar selectpicker si está disponible
// $(document).ready(function() {
//     if ($.fn.selectpicker) {
//         $('.selectpicker').selectpicker('refresh');
//     }
// });
