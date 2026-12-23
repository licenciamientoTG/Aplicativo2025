let datatables_mis_recepciones = null;

/**
 * Agrega una fila de filtros de texto por columna en el thead del DataTable
 * (mismo patrón usado en payment.js::addColumnFilters). Soporta tablas con
 * y sin scrollX/scrollY, y conserva lo escrito al reconstruirse.
 * @param {string} tableId id de la tabla (sin '#')
 * @param {object} api     instancia DataTables API (this.api() dentro de initComplete)
 */
function addColumnFilters(tableId, api) {
    var settings = api.settings()[0];
    var usaScroll = !!(settings.oScroll.sX || settings.oScroll.sY);

    function getHeaderContainer() {
        if (usaScroll) {
            return $("#" + tableId + "_wrapper .dataTables_scrollHead thead");
        }
        return $("#" + tableId + " thead");
    }

    function rebuildFilterRow() {
        var $head = getHeaderContainer();
        if (!$head.length) return;

        var valores = {};
        $head.find("tr.filter th input").each(function () {
            valores[$(this).closest("th").data("col-idx")] = this.value;
        });

        $head.find("tr.filter").remove();

        var $headerCells = $head.find("tr:first th");
        if (!$headerCells.length) return;

        var totalCols = $headerCells.length;
        var $filterRow = $('<tr class="filter"></tr>');
        $headerCells.each(function (colIdx) {
            var title = $(this).text().trim();
            var isLast = colIdx === totalCols - 1;
            if (isLast || title === "") {
                $filterRow.append('<th data-col-idx="' + colIdx + '"></th>');
            } else {
                var $th = $('<th data-col-idx="' + colIdx + '"></th>');
                var $input = $('<input type="text" class="form-control form-control-sm" placeholder="' +
                    title + '" style="font-size:.75rem;" />');
                if (valores[colIdx] !== undefined) $input.val(valores[colIdx]);
                $th.append($input);
                $filterRow.append($th);
            }
        });
        $head.append($filterRow);

        $head.find("tr.filter th input").on("keyup change", function () {
            var colIdx = $(this).closest("th").data("col-idx");
            api.column(colIdx).search(this.value).draw();
        });

        $head.find("tr.filter th input").on("click", function (e) {
            e.stopPropagation();
        });
    }

    rebuildFilterRow();
    setTimeout(rebuildFilterRow, 50);

    if (usaScroll) {
        api.on("column-sizing.dt", function () {
            rebuildFilterRow();
        });
    }

    api.on("column-visibility.dt", function () {
        rebuildFilterRow();
    });
}

function construirConfigDataTable() {
    return {
        dom: '<"top"Bf>rt<"bottom"lip>',
        pageLength: 100,
        buttons: [
            {
                extend: 'excel',
                className: 'btn btn-success',
                text: '<i class="fa-regular fa-file-excel me-1"></i> Excel',
                exportOptions: { columns: ':visible:not(:last-child)' },
            },
            {
                extend: 'colvis',
                className: 'btn btn-sm btn-secondary',
                text: '<i class="fa-regular fa-eye me-1"></i> Columnas',
                columns: ':not(:last-child)',
            },
            {
                text: '<i class="fa-solid fa-triangle-exclamation me-1"></i> Sin documento',
                className: 'btn btn-outline-warning',
                action: function (e, dt, node) {
                    filtroSinDocumentoActivo = !filtroSinDocumentoActivo;
                    node.toggleClass('btn-outline-warning btn-warning');
                    dt.draw();
                },
            },
            {
                text: '<i class="fa-solid fa-truck"></i> Sin carta porte',
                className: 'btn btn-outline-warning',
                action: function (e, dt, node) {
                    filtroSinCartaPorteActivo = !filtroSinCartaPorteActivo;
                    node.toggleClass('btn-outline-warning btn-warning');
                    dt.draw();
                },
            },
        ],
        ajax: {
            url: routeUrl('station_portal.datatables_recepciones'),
            data: function (d) {
                d.fecha_desde = $('#fecha_desde').val();
                d.fecha_hasta = $('#fecha_hasta').val();
                const codgasSelect = $('#codgas_recepciones');
                if (codgasSelect.length) {
                    d.codgas = codgasSelect.val();
                }
            },
            beforeSend: function () {
                $('#datatables_mis_recepciones').closest('.table-responsive').addClass('loading');
                $('#btnBuscarRecepciones').prop('disabled', true);
            },
            complete: function () {
                $('#datatables_mis_recepciones').closest('.table-responsive').removeClass('loading');
                $('#btnBuscarRecepciones').prop('disabled', false);
            },
            error: function() {
                alertify.myAlert(
                    `<div class="container text-center text-danger">
                        <h4 class="mt-2 text-danger">¡Error!</h4>
                    </div>
                    <div class="text-dark">
                        <p class="text-center">No se pudieron cargar las recepciones. Intente nuevamente.</p>
                    </div>`
                );
            }
        },
        deferRender: true,
        order: [[1, 'desc'], [2, 'desc']],
        columns: [
            { data: 'estacion', defaultContent: '' },
            { data: 'fecha' },
            { data: 'hora' },
            { data: 'tanque' },
            { data: 'producto' },
            { data: 'volumen', className: 'text-end', render: $.fn.dataTable.render.number(',', '.', 2) },
            {
                // Litros capturados en el documento de compra de ControlGas
                // (mismo producto). Sin documento (o ApiER aún sin el campo): "—".
                data: 'litros_documento',
                defaultContent: '',
                className: 'text-end',
                render: function (data, type) {
                    if (data === null || data === undefined || data === '') return type === 'display' ? '<span class="text-muted">—</span>' : '';
                    if (type !== 'display') return data;
                    return Number(data).toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                }
            },
            {
                // Litros despachados del mismo producto mientras la pipa
                // descargaba (de la hora de inicio a la de fin de la
                // recepción). Solo informativo: NO entra en la diferencia.
                data: 'despachos_descarga',
                defaultContent: '',
                className: 'text-end',
                render: function (data, type) {
                    if (data === null || data === undefined || data === '') return type === 'display' ? '<span class="text-muted">—</span>' : '';
                    if (type !== 'display') return data;
                    return Number(data).toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                }
            },
            {
                // Documento menos volumen recibido (mismo producto, sin
                // despachos). El documento viene a 20 °C y lo recibido a
                // temperatura ambiente, así que unos puntos son normales:
                // hasta 2 % verde, de 2 a 5 % ámbar, más de 5 % rojo.
                data: 'dif_litros',
                defaultContent: '',
                className: 'text-end',
                render: function (data, type, row) {
                    if (data === null || data === undefined || data === '') return type === 'display' ? '<span class="text-muted">—</span>' : '';
                    if (type !== 'display') return data;
                    const dif = Number(data);
                    const pct = Number(row.dif_pct);
                    const signo = dif > 0 ? '+' : (dif < 0 ? '−' : '');
                    const difTxt = signo + Math.abs(dif).toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                    const pctTxt = isNaN(pct) ? '' : `${signo}${Math.abs(pct).toFixed(1)} %`;
                    const clase = isNaN(pct) || Math.abs(pct) <= 2
                        ? 'bg-success-subtle text-success-emphasis border-success-subtle'
                        : (Math.abs(pct) > 5 ? 'bg-danger-subtle text-danger-emphasis border-danger-subtle' : 'bg-warning-subtle text-warning-emphasis border-warning-subtle');
                    return `<span class="badge badge-doc ${clase} border" title="Documento − volumen recibido">${difTxt}</span>` +
                        (pctTxt ? `<div class="text-muted small">${pctTxt}</div>` : '');
                }
            },
            { data: 'documento', defaultContent: '' },
            { data: 'referencia', defaultContent: '' },
            {
                // UUID del CFDI en ControlGas: si no hay, el XML no se ha
                // subido allá. Varias compras en una recepción vienen "; ".
                data: 'uuid',
                defaultContent: '',
                className: 'col-uuid',
                render: function (data, type) {
                    if (type !== 'display') return data || '';
                    if (!data) return '<span class="badge badge-doc bg-warning-subtle text-warning-emphasis border border-warning-subtle">Sin XML</span>';
                    // <wbr> tras cada guion: el UUID completo se parte en
                    // líneas cortas en vez de empujar la columna de acciones
                    // (el export a Excel quita las etiquetas y queda íntegro).
                    return String(data).split(';').map(function (u) {
                        return `<span class="font-monospace">${escHtml(u.trim()).replace(/-/g, '-<wbr>')}</span>`;
                    }).join('<br>');
                }
            },
            {
                data: 'total_remisiones',
                render: function (data) {
                    return data > 0
                        ? `<span class="badge badge-doc bg-success-subtle text-success-emphasis border border-success-subtle">${data} subida${data > 1 ? 's' : ''}</span>`
                        : `<span class="badge badge-doc bg-warning-subtle text-warning-emphasis border border-warning-subtle">Sin remisión</span>`;
                }
            },
            {
                data: 'total_cartas_porte',
                defaultContent: 0,
                render: function (data) {
                    return data > 0
                        ? `<span class="badge badge-doc bg-success-subtle text-success-emphasis border border-success-subtle">${data} subida${data > 1 ? 's' : ''}</span>`
                        : `<span class="badge badge-doc bg-warning-subtle text-warning-emphasis border border-warning-subtle">Sin carta porte</span>`;
                }
            },
            {
                data: null,
                orderable: false,
                className: 'col-acciones',
                render: function (row) {
                    // Un botón por tipo de documento; ambos abren el mismo
                    // modal (#modalSubirRemision), que se ajusta según data-tipo.
                    const attrs = `data-nrotrn="${row.nrotrn}" data-codgas="${row.codgas}" data-fchtrn="${row.fchtrn}" data-fecha="${row.fecha}"` +
                        ` data-hora="${row.hora || ''}" data-estacion="${escHtml(row.estacion || '')}" data-tanque="${row.tanque || ''}"` +
                        ` data-producto="${escHtml(row.producto || '')}" data-volumen="${row.volumen || 0}"`;
                    // Subir documentos requiere el permiso 86 (el mismo de
                    // eliminar); con solo el 84 la estación únicamente consulta.
                    const puedeSubir = String($('#datatables_mis_recepciones').data('can-delete')) === '1';
                    // Botones de línea (outline gris) agrupados: nunca se
                    // parten en dos renglones (la celda es nowrap).
                    let html = '';
                    if (puedeSubir) {
                        html += `<button type="button" class="btn btn-subir-remision" data-tipo="remision" ${attrs} data-bs-toggle="tooltip" title="Subir remisión"><i data-feather="upload"></i></button>`;
                        html += `<button type="button" class="btn btn-subir-remision" data-tipo="carta_porte" ${attrs} data-bs-toggle="tooltip" title="Subir carta porte"><i data-feather="truck"></i></button>`;
                    }
                    if (row.total_remisiones > 0 || row.total_cartas_porte > 0) {
                        html += `<button type="button" class="btn btn-ver-remisiones" data-nrotrn="${row.nrotrn}" data-codgas="${row.codgas}" data-fchtrn="${row.fchtrn}" data-bs-toggle="tooltip" title="Ver documentos subidos"><i data-feather="eye"></i></button>`;
                    }
                    return html ? `<div class="btn-group btn-group-sm acciones-recepcion" role="group">${html}</div>` : '';
                }
            },
        ],
        initComplete: function () {
            addColumnFilters('datatables_mis_recepciones', this.api());
        },
        drawCallback: function () {
            // Íconos de acciones (Feather, línea delgada) se dibujan por fila.
            if (typeof feather !== 'undefined') feather.replace({ width: 15, height: 15, 'stroke-width': 1.75 });
            $('#datatables_mis_recepciones [data-bs-toggle="tooltip"]').each(function () {
                bootstrap.Tooltip.getOrCreateInstance(this);
            });
        },
    };
}

// Filtro "Sin documento": togglea vía el botón nativo de DataTables (junto a
// Excel/Columnas). El estado vive en esta variable, no en una clase del DOM,
// porque el botón se re-renderiza en cada init de la tabla.
let filtroSinDocumentoActivo = false;

// Solo afecta datatables_mis_recepciones y solo mientras el filtro está activo.
$.fn.dataTable.ext.search.push(function (settings, data, dataIndex) {
    if (settings.nTable.id !== 'datatables_mis_recepciones') return true;
    if (!filtroSinDocumentoActivo) return true;

    const rowData = settings.aoData[dataIndex] ? settings.aoData[dataIndex]._aData : null;
    return rowData ? !rowData.documento : true;
});

// Filtro "Sin carta porte": mismo patrón que "Sin documento".
let filtroSinCartaPorteActivo = false;

$.fn.dataTable.ext.search.push(function (settings, data, dataIndex) {
    if (settings.nTable.id !== 'datatables_mis_recepciones') return true;
    if (!filtroSinCartaPorteActivo) return true;

    const rowData = settings.aoData[dataIndex] ? settings.aoData[dataIndex]._aData : null;
    return rowData ? !(rowData.total_cartas_porte > 0) : true;
});

function rangoEsValido() {
    const desde = $('#fecha_desde').val();
    const hasta = $('#fecha_hasta').val();

    if (!desde || !hasta) {
        alertify.myAlert('<div class="text-danger text-center"><p>Selecciona ambas fechas.</p></div>');
        return false;
    }

    if (desde > hasta) {
        alertify.myAlert('<div class="text-danger text-center"><p>La fecha "Desde" no puede ser posterior a "Hasta".</p></div>');
        return false;
    }

    return true;
}

$('#btnBuscarRecepciones').on('click', function () {
    if (!rangoEsValido()) {
        return;
    }

    if (datatables_mis_recepciones === null) {
        datatables_mis_recepciones = $('#datatables_mis_recepciones').DataTable(construirConfigDataTable());
    } else {
        datatables_mis_recepciones.ajax.reload();
    }

    cargarRecepcionesProgramadas();

    // El resumen "Sin documento" solo se recalcula si ya estaba abierto
    // (nunca se dispara solo). Si está cerrado, cargarResumenSinDocumento()
    // se llamará solo cuando el usuario lo abra (evento shown.bs.collapse).
    if ($('#collapseResumenSinDocumento').hasClass('show')) {
        cargarResumenSinDocumento();
    }
});

function escProgramadas(v) {
    if (v === null || v === undefined) return '';
    return String(v).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;');
}

// Tarjeta "Recepciones programadas": lo que Abastos ya capturó en
// /supply/scheduling para la misma estación y rango que se está
// consultando aquí. Con "(TODAS)" (codgas=0, solo con permiso de todas las
// estaciones) muestra todas y agrega la columna Estación; sin estación
// elegida se oculta.
function cargarRecepcionesProgramadas() {
    const $row = $('#rowRecepcionesProgramadas');
    const $body = $('#recepcionesProgramadasBody');

    const params = {
        fecha_desde: $('#fecha_desde').val(),
        fecha_hasta: $('#fecha_hasta').val(),
    };
    const codgasSelect = $('#codgas_recepciones');
    if (codgasSelect.length) {
        params.codgas = codgasSelect.val();
    }
    if (codgasSelect.length && (params.codgas === null || params.codgas === undefined || params.codgas === '')) {
        $row.hide();
        return;
    }
    const verTodas = codgasSelect.length && params.codgas === '0';

    $body.html('<div class="text-center text-muted py-2"><div class="spinner-border spinner-border-sm me-2"></div>Cargando…</div>');
    $row.show();

    $.get(routeUrl('station_portal.recepciones_programadas'), params)
        .done(function (resp) {
            const filas = resp.data || [];
            if (!filas.length) {
                $body.html('<p class="text-muted mb-0">Sin recepciones programadas en este rango.</p>');
                return;
            }

            let html = `
                <table class="table table-sm mb-0">
                    <thead>
                        <tr>
                            <th>Fecha</th>
                            ${verTodas ? '<th>Estación</th>' : ''}
                            <th>Proveedor</th>
                            <th>Producto</th>
                            <th>Litros</th>
                            <th>Documento</th>
                        </tr>
                    </thead>
                    <tbody>
            `;
            filas.forEach(function (f) {
                const producto = escProgramadas(f.product) + (f.mezcla ? ' (' + escProgramadas(f.mezcla) + ')' : '');
                let celdaDocumento = '<span class="text-muted">—</span>';
                if (f.invoice_id) {
                    const folio = [f.invoice_serie, f.invoice_folio].filter(Boolean).join(' ');
                    const titulo = `${escProgramadas(f.invoice_proveedor) || ''} · ${escProgramadas(folio)}`;
                    // Nombre del documento (folio + proveedor emisor) junto a las
                    // descargas, para identificarlo sin abrirlo. El nombre de
                    // archivo guardado es solo el UUID, no aporta.
                    celdaDocumento = `
                        <div class="d-flex align-items-center gap-2">
                            <div class="lh-sm">
                                <div class="fw-semibold small">${folio ? 'Factura ' + escProgramadas(folio) : 'Factura'}</div>
                                ${f.invoice_proveedor ? `<div class="text-muted" style="font-size:.72rem;">${escProgramadas(f.invoice_proveedor)}</div>` : ''}
                                ${f.invoice_uuid ? `<div class="text-muted font-monospace text-break" style="font-size:.68rem;" title="UUID (nombre del archivo al descargar)">${escProgramadas(f.invoice_uuid)}</div>` : ''}
                            </div>
                            <div class="btn-group btn-group-sm flex-shrink-0">
                                <a class="btn btn-outline-success" href="${routeUrl('station_portal.descargar_factura_programada', { id: f.id, tipo: 'pdf' })}" title="PDF · ${titulo}">PDF</a>
                                <a class="btn btn-outline-success" href="${routeUrl('station_portal.descargar_factura_programada', { id: f.id, tipo: 'xml' })}" title="XML · ${titulo}">XML</a>
                            </div>
                        </div>
                    `;
                }
                html += `
                    <tr>
                        <td>${escProgramadas(f.fecha)}</td>
                        ${verTodas ? `<td>${escProgramadas(f.station_nombre) || '<span class="text-muted">—</span>'}</td>` : ''}
                        <td>${escProgramadas(f.supplier_nombre) || '<span class="text-muted">—</span>'}</td>
                        <td>${producto}</td>
                        <td>${Number(f.litros).toLocaleString('es-MX')}</td>
                        <td>${celdaDocumento}</td>
                    </tr>
                `;
            });
            html += '</tbody></table>';
            $body.html(html);
        })
        .fail(function () {
            $body.html('<p class="text-danger mb-0">No se pudo cargar la programación.</p>');
        });
}

// --- Resumen "Sin documento" (solo visible con permiso de todas las
// estaciones, card colapsado por defecto en la vista) ---
// Se calcula únicamente al abrir el panel — nunca en la carga de la página ni
// como efecto de "Buscar" mientras está cerrado — para no generar tráfico
// extra a quien no lo abre. "(TODAS)" implica que el backend recorre las
// 38 estaciones, así que puede tardar más que la tabla normal.
const $collapseResumen = $('#collapseResumenSinDocumento');

if ($collapseResumen.length) {
    $collapseResumen.on('shown.bs.collapse', function () {
        $('#iconResumenSinDocumento').attr('data-feather', 'chevron-down');
        if (typeof feather !== 'undefined') feather.replace();
        cargarResumenSinDocumento();
    });

    $collapseResumen.on('hidden.bs.collapse', function () {
        $('#iconResumenSinDocumento').attr('data-feather', 'chevron-right');
        if (typeof feather !== 'undefined') feather.replace();
    });
}

// Días transcurridos entre una fecha (YYYY-MM-DD) y hoy, calculado en el
// cliente para no depender del timezone del servidor. 0 = hoy mismo.
function diasDesde(fechaStr) {
    if (!fechaStr) return null;
    const hoy = new Date();
    const fecha = new Date(fechaStr + 'T00:00:00');
    const diffMs = new Date(hoy.getFullYear(), hoy.getMonth(), hoy.getDate()) - fecha;
    return Math.round(diffMs / 86400000);
}

function formatoVolumen(v) {
    return Number(v || 0).toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function cargarResumenSinDocumento() {
    if (!rangoEsValido()) {
        return;
    }

    const $body = $('#resumenSinDocumentoBody');
    const $badge = $('#badgeResumenSinDocumento');
    $body.html('<div class="text-center text-muted py-3"><div class="spinner-border spinner-border-sm me-2"></div>Calculando (puede tardar unos segundos con "TODAS")...</div>');

    const params = {
        fecha_desde: $('#fecha_desde').val(),
        fecha_hasta: $('#fecha_hasta').val(),
    };
    const codgasSelect = $('#codgas_recepciones');
    if (codgasSelect.length) {
        params.codgas = codgasSelect.val();
    }

    $.get(routeUrl('station_portal.resumen_sin_documento'), params)
        .done(function (resp) {
            if (resp.error) {
                $badge.html('');
                $body.html(`
                    <div class="text-center text-danger py-2">
                        <i data-feather="alert-circle"></i>
                        <p class="mb-2">${resp.error}</p>
                        <button type="button" class="btn btn-sm btn-outline-danger" id="btnReintentarResumen">Reintentar</button>
                    </div>
                `);
                if (typeof feather !== 'undefined') feather.replace();
                return;
            }

            if (!resp.total) {
                $badge.html('<span class="badge bg-success">0</span>');
                $body.html('<p class="text-success mb-0"><i data-feather="check-circle" class="align-middle"></i> Todas las recepciones del rango tienen documento.</p>');
                if (typeof feather !== 'undefined') feather.replace();
                return;
            }

            $badge.html(`<span class="badge bg-warning text-dark">${resp.total}</span>`);

            const diasMasAntiguo = resp.por_estacion.reduce((max, f) => {
                const d = diasDesde(f.fecha_mas_antigua);
                return d !== null && d > max ? d : max;
            }, 0);

            let html = '<div class="row g-3 mb-3">';
            html += statTile('alert-triangle', 'text-warning', resp.total, 'Recepciones sin documento');
            html += statTile('droplet', 'text-primary', formatoVolumen(resp.volumen_total) + ' L', 'Volumen involucrado');
            if (diasMasAntiguo > 0) {
                html += statTile('clock', diasMasAntiguo >= 7 ? 'text-danger' : 'text-warning', diasMasAntiguo + ' día(s)', 'Más antigua sin documento');
            }
            if (resp.total_estaciones_consultadas > 1) {
                html += statTile('map-pin', 'text-secondary', resp.por_estacion.length + ' / ' + resp.total_estaciones_consultadas, 'Estaciones con pendientes');
            }
            html += '</div>';

            // por_estacion solo trae más de una fila cuando el pedido fue
            // "(TODAS)"; con una sola estación seleccionada siempre hay 0 o 1,
            // así que la tabla de desglose no aporta nada y se omite.
            if (resp.por_estacion && resp.por_estacion.length > 1) {
                html += '<div class="table-responsive"><table class="table table-sm table-striped table-hover mb-0" id="tablaResumenPorEstacion"><thead><tr>' +
                    '<th>Estación</th><th class="text-end">Sin documento</th><th class="text-end">Volumen (L)</th><th class="text-end">Antigüedad</th></tr></thead><tbody>';
                resp.por_estacion.forEach(function (fila) {
                    const dias = diasDesde(fila.fecha_mas_antigua);
                    const badgeDias = dias === null ? '-' : `<span class="badge ${dias >= 7 ? 'bg-danger' : (dias >= 3 ? 'bg-warning text-dark' : 'bg-light text-dark')}">${dias} día(s)</span>`;
                    html += `<tr class="resumen-fila-estacion" style="cursor:pointer;" data-codgas="${fila.codgas}" title="Filtrar la tabla por esta estación">` +
                        `<td>${fila.nombre}</td><td class="text-end">${fila.total}</td><td class="text-end">${formatoVolumen(fila.volumen)}</td><td class="text-end">${badgeDias}</td></tr>`;
                });
                html += '</tbody></table></div>';
            }

            if (resp.fallidas && resp.fallidas.length) {
                html += `<p class="text-warning small mt-2 mb-0"><i data-feather="alert-triangle" class="align-middle"></i> No se pudo consultar ${resp.fallidas.length} estación(es); el resumen puede estar incompleto.</p>`;
            }

            $body.html(html);
            if (typeof feather !== 'undefined') feather.replace();
        })
        .fail(function () {
            $badge.html('');
            $body.html(`
                <div class="text-center text-danger py-2">
                    <i data-feather="wifi-off"></i>
                    <p class="mb-2">Error al calcular el resumen.</p>
                    <button type="button" class="btn btn-sm btn-outline-danger" id="btnReintentarResumen">Reintentar</button>
                </div>
            `);
            if (typeof feather !== 'undefined') feather.replace();
        });
}

function statTile(icon, colorClass, valor, etiqueta) {
    return `
        <div class="col-6 col-md-3">
            <div class="border rounded p-2 text-center h-100">
                <i data-feather="${icon}" class="${colorClass}"></i>
                <div class="fs-5 fw-bold">${valor}</div>
                <div class="text-muted small">${etiqueta}</div>
            </div>
        </div>
    `;
}

$(document).on('click', '#btnReintentarResumen', function () {
    cargarResumenSinDocumento();
});

// Click en una fila de estación del resumen: filtra la tabla principal por
// esa estación y refresca. Solo aplica cuando el resumen fue "(TODAS)".
$(document).on('click', '.resumen-fila-estacion', function () {
    const codgas = $(this).data('codgas');
    const $select = $('#codgas_recepciones');
    if ($select.length) {
        $select.val(String(codgas));
        $select.selectpicker('refresh');
    }
    $('#btnBuscarRecepciones').trigger('click');
});

function escHtml(s) {
    return String(s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
}

// ---- Modal de subida (remisión / carta porte) ----
// Un solo modal para ambos tipos; el atributo data-tipo del modal cambia el
// color de acento (CSS) y el título/ícono se ajustan al abrirlo.
const SUBIR_DOC_TIPOS = {
    remision:    { titulo: 'Subir remisión',    icono: 'fa-file-invoice' },
    carta_porte: { titulo: 'Subir carta porte', icono: 'fa-truck' },
};
const SUBIR_DOC_MAX_BYTES = 10 * 1024 * 1024;
const SUBIR_DOC_EXT = ['pdf', 'jpg', 'jpeg', 'png'];
const SUBIR_DOC_BTN_HTML = '<i class="fa-solid fa-upload me-1"></i> Subir';

function formatoTamano(bytes) {
    if (bytes < 1024) return bytes + ' B';
    if (bytes < 1024 * 1024) return (bytes / 1024).toFixed(1) + ' KB';
    return (bytes / 1024 / 1024).toFixed(2) + ' MB';
}

function subirDocError(mensaje) {
    $('#subirDocError').text(mensaje || '').toggleClass('d-none', !mensaje);
}

function subirDocLimpiarArchivo() {
    $('#archivo_remision').val('');
    $('#subirDocPreview').empty();
    $('#subirDocArchivo').addClass('d-none');
    $('#subirDocDropzone').removeClass('d-none');
    $('#btnConfirmarSubirRemision').prop('disabled', true);
}

// Valida el archivo elegido (o soltado) y muestra su tarjeta con vista previa.
function subirDocMostrarArchivo(file) {
    subirDocError('');
    const ext = (file.name.split('.').pop() || '').toLowerCase();
    if (!SUBIR_DOC_EXT.includes(ext)) {
        subirDocLimpiarArchivo();
        subirDocError('Tipo de archivo no permitido. Usa PDF, JPG o PNG.');
        return;
    }
    if (file.size > SUBIR_DOC_MAX_BYTES) {
        subirDocLimpiarArchivo();
        subirDocError('El archivo excede el tamaño máximo de 10 MB.');
        return;
    }

    const $preview = $('#subirDocPreview').empty();
    if (ext === 'pdf') {
        $preview.html('<i class="fa-solid fa-file-pdf"></i>');
    } else {
        const url = URL.createObjectURL(file);
        $('<img alt="">').attr('src', url).on('load', () => URL.revokeObjectURL(url)).appendTo($preview);
    }
    $('#subirDocNombre').text(file.name).attr('title', file.name);
    $('#subirDocTamano').text(formatoTamano(file.size));
    $('#subirDocDropzone').addClass('d-none');
    $('#subirDocArchivo').removeClass('d-none');
    $('#btnConfirmarSubirRemision').prop('disabled', false);
}

$(document).on('click', '.btn-subir-remision', function () {
    const $btn = $(this);
    // reset() primero: limpia el input de archivo y también pondría en blanco
    // los hidden inputs, así que los valores se asignan después.
    $('#formSubirRemision')[0].reset();
    $('#subir_nrotrn').val($btn.data('nrotrn'));
    $('#subir_codgas').val($btn.data('codgas'));
    $('#subir_fchtrn').val($btn.data('fchtrn'));
    $('#subir_fecha').val($btn.data('fecha'));

    const tipo = $btn.data('tipo') === 'carta_porte' ? 'carta_porte' : 'remision';
    $('#subir_tipo_documento').val(tipo);
    $('#modalSubirRemision').attr('data-tipo', tipo);
    $('#modalSubirRemisionTitulo').text(SUBIR_DOC_TIPOS[tipo].titulo);
    $('#modalSubirRemisionIcono').attr('class', 'fa-solid ' + SUBIR_DOC_TIPOS[tipo].icono);
    $('#modalSubirRemisionSubtitulo').text(`Recepción #${$btn.data('nrotrn')}`);

    // Resumen de la recepción, para que el operador confirme que es la correcta.
    const volumen = Number($btn.data('volumen') || 0).toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const dato = (etiqueta, valor) => `<div><div class="etiqueta">${etiqueta}</div><div class="fw-semibold">${escHtml(valor || '-')}</div></div>`;
    $('#subirDocRecepcion').html(
        dato('Estación', $btn.data('estacion')) +
        dato('Fecha y hora', `${$btn.data('fecha') || ''} ${$btn.data('hora') || ''}`.trim()) +
        dato('Tanque / Producto', `${$btn.data('tanque') || '-'} · ${$btn.data('producto') || '-'}`) +
        dato('Volumen recibido', volumen + ' L')
    );

    subirDocLimpiarArchivo();
    subirDocError('');
    $('#btnConfirmarSubirRemision').html(SUBIR_DOC_BTN_HTML);

    // Si no se oculta, el tooltip queda flotando encima del modal.
    bootstrap.Tooltip.getInstance(this)?.hide();
    $('#modalSubirRemision').modal('show');
});

$('#archivo_remision').on('change', function () {
    if (this.files && this.files[0]) {
        subirDocMostrarArchivo(this.files[0]);
    }
});

$('#subirDocQuitar').on('click', function () {
    bootstrap.Tooltip.getInstance(this)?.hide();
    subirDocLimpiarArchivo();
    subirDocError('');
});

$('#subirDocDropzone')
    .on('dragenter dragover', function (e) {
        e.preventDefault();
        $(this).addClass('arrastrando');
    })
    .on('dragleave dragend', function (e) {
        e.preventDefault();
        $(this).removeClass('arrastrando');
    })
    .on('drop', function (e) {
        e.preventDefault();
        $(this).removeClass('arrastrando');
        const files = e.originalEvent.dataTransfer.files;
        if (!files || !files.length) return;
        // Se asigna al input real para que FormData lo incluya al subir.
        const dt = new DataTransfer();
        dt.items.add(files[0]);
        $('#archivo_remision')[0].files = dt.files;
        subirDocMostrarArchivo(files[0]);
    });

$('[data-bs-toggle="tooltip"]', '#modalSubirRemision').each(function () {
    bootstrap.Tooltip.getOrCreateInstance(this);
});

$('#btnConfirmarSubirRemision').on('click', async function () {
    const $btn = $(this);
    if (!$('#archivo_remision')[0].files.length) {
        subirDocError('Selecciona un archivo.');
        return;
    }

    const formData = new FormData($('#formSubirRemision')[0]);
    $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span> Subiendo...');
    subirDocError('');

    try {
        const response = await fetch(routeUrl('station_portal.upload_remision'), {
            method: 'POST',
            body: formData,
            credentials: 'include',
        });
        const result = await response.json();

        if (result.success) {
            $('#modalSubirRemision').modal('hide');
            datatables_mis_recepciones.ajax.reload(null, false);
            if (alertify.success) alertify.success(result.message);
        } else {
            subirDocError(result.message);
        }
    } catch (error) {
        subirDocError('Error al subir el archivo. Intenta nuevamente.');
    } finally {
        $btn.html(SUBIR_DOC_BTN_HTML).prop('disabled', !$('#archivo_remision')[0].files.length);
    }
});

$(document).on('click', '.btn-ver-remisiones', async function () {
    const nrotrn = $(this).data('nrotrn');
    const codgas = $(this).data('codgas');
    const fchtrn = $(this).data('fchtrn');

    try {
        const response = await fetch(`${routeUrl('station_portal.remisiones_by_recepcion')}?nrotrn=${nrotrn}&codgas=${codgas}&fchtrn=${fchtrn}`, {
            method: 'GET',
            credentials: 'include',
        });
        const content = await response.text();
        $('#modalVerRemisionesContent').html(content);
        $('#modalVerRemisiones').modal('show');
    } catch (error) {
        alertify.myAlert('<div class="text-danger text-center"><p>Error al cargar los documentos.</p></div>');
    }
});

$(document).on('click', '.btn-eliminar-remision', function () {
    const $btn = $(this);
    const id = $btn.data('id');
    const nombre = $btn.closest('.remision-row').find('a').first().text().trim();
    // Confirmación antes de eliminar (es soft delete: queda el registro de
    // quién y cuándo, y el archivo no se borra del disco).
    alertify.confirm(
        'Eliminar documento',
        `¿Eliminar <b>${escHtml(nombre || 'este documento')}</b>? Dejará de aparecer en la recepción.`,
        function () { eliminarRemision($btn, id); },
        function () {}
    ).set('labels', { ok: 'Eliminar', cancel: 'Cancelar' });
});

async function eliminarRemision($btn, id) {
    try {
        const response = await fetch(routeUrl('station_portal.delete_remision'), {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: `id=${id}`,
            credentials: 'include',
        });
        const result = await response.json();

        if (result.success) {
            $btn.closest('.remision-row').remove();
            datatables_mis_recepciones.ajax.reload(null, false);
        } else {
            alertify.myAlert(`<div class="text-danger text-center"><p>${escHtml(result.message)}</p></div>`);
        }
    } catch (error) {
        alertify.myAlert('<div class="text-danger text-center"><p>Error al eliminar el documento.</p></div>');
    }
}

// ---- Manual de usuario (ícono junto al título) ----
// El iframe se carga solo la primera vez que se abre el modal, para no pedir
// el manual (con sus capturas incrustadas) en cada carga de la página.
$('#btnManualRecepciones').on('click', function () {
    bootstrap.Tooltip.getInstance(this)?.hide();
    const iframe = document.getElementById('iframeManualRecepciones');
    if (!iframe.getAttribute('src')) {
        iframe.setAttribute('src', routeUrl('station_portal.manual'));
    }
    $('#modalManualRecepciones').modal('show');
});

$('#btnManualRecepciones').each(function () {
    bootstrap.Tooltip.getOrCreateInstance(this);
});

// Sin selector de estación (sin permiso de todas las estaciones) la vista
// carga sola la búsqueda del día al entrar; las fechas ya vienen en hoy.
if ($('#datatables_mis_recepciones').data('auto-buscar') == 1) {
    $('#btnBuscarRecepciones').trigger('click');
}
