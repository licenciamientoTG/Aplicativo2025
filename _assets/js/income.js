
let datatables_duplicate_dispatches = $('#datatables_duplicate_dispatches').DataTable({
    order: [7, "desc"],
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
                $('#datatables_duplicate_dispatches thead th').each(function () {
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
        data: {'from': $('#datatables_duplicate_dispatches').data('from'), 'until': $('#datatables_duplicate_dispatches').data('until'), 'interval': $('#datatables_duplicate_dispatches').data('interval'), 'codgas': $('#datatables_duplicate_dispatches').data('codgas'), 'client': $('#datatables_duplicate_dispatches').data('client')},
        url: '/income/datatables_duplicate_dispatches',
        error: function() {
            $('#datatables_duplicate_dispatches').waitMe('hide');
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
        {'data': 'Fecha'},
        {'data': 'Hora'},
        {'data': 'Despacho'},
        {'data': 'codcliente'},
        {'data': 'Cliente'},
        {'data': 'Tipo'},
        {'data': 'Placas'},
        {'data': 'Tarjeta'},
        {'data': 'Grupo'},
        {'data': 'Descripcion'},
        {'data': 'Cant despacho', 'render': $.fn.dataTable.render.number( ',', '.', 3, '' )},
        {'data': 'Monto despacho', 'render': $.fn.dataTable.render.number( ',', '.', 2, '$' )},
        {'data': 'Producto'},
        {'data': 'Estación'},
        {'data': 'Bomba'},
        {'data': 'Check'}
    ],
    rowId: 'Despacho',
    createdRow: function (row, data, dataIndex) {
        if (data['Placas'] === '') {
            $('td', row).eq(6).addClass('bg-danger text-dark text-center').html('S/P');
        }
        if (data['Check'] === '1') {
            $(row).addClass('table-danger text-dark');
        }
        if (data['Check'] === '2') {
            $('td', row).eq(15).html('0');
        }
    },
    initComplete: function () {
        $('.dt-buttons').addClass('d-none');
        $('.table-responsive').removeClass('loading');
    }
});

// Evento para aplicar los filtros cuando cambien los valores en los inputs de filtrado
$('#filtro-container input').on('keyup  change clear', function () {
    datatables_duplicate_dispatches
        .column(0).search($('#FECHA').val().trim())
        .column(1).search($('#HORA').val().trim())
        .column(2).search($('#DESPACHO').val().trim())
        .column(3).search($('#CODCLIENTE').val().trim())
        .column(4).search($('#CLIENTE').val().trim())
        .column(5).search($('#TIPO').val().trim())
        .column(6).search($('#PLACAS').val().trim())
        .column(7).search($('#TARJETA').val().trim())
        .column(8).search($('#GRUPO').val().trim())
        .column(9).search($('#DESCRIPCION').val().trim())
        .column(10).search($('#LITROS').val().trim())
        .column(11).search($('#MONTO').val().trim())
        .column(12).search($('#PRODUCTO').val().trim())
        .column(13).search($('#ESTACIÓN').val().trim())
        .column(14).search($('#BOMBA').val().trim())
        .column(15).search($('#INCIDENCIA').val().trim())
        .draw();
  });

// Agregar un evento clic de refresh
$('.refresh_datatables_duplicate_dispatches').on('click', function () {
    datatables_duplicate_dispatches.clear().draw();
    datatables_duplicate_dispatches.ajax.reload();
    $('#datatables_duplicate_dispatches').waitMe('hide');
});



// Table de Despachos de Crédito y Débito
let datatables_credit_debit = $('#datatables_credit_debit').DataTable({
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
                $('#datatables_credit_debit thead th').each(function () {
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
        data: {'from': $('#datatables_credit_debit').data('from'), 'until': $('#datatables_credit_debit').data('until'), 'codgas': $('#datatables_credit_debit').data('codgas'), 'client_type': $('#datatables_credit_debit').data('client_type')},
        url: '/income/datatables_credit_debit',
        error: function() {
            $('#datatables_credit_debit').waitMe('hide');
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
        {'data': 'Fecha'},
        {'data': 'Hora'},
        {'data': 'Despacho'},
        {'data': 'codcliente'},
        {'data': 'Cliente'},
        {'data': 'Tipo'},
        {'data': 'Placas'},
        {'data': 'Tarjeta'},
        {'data': 'Grupo'},
        {'data': 'Descripcion'},
        {'data': 'Cant despacho', 'render': $.fn.dataTable.render.number( ',', '.', 3, '' )},
        {'data': 'Monto despacho', 'render': $.fn.dataTable.render.number( ',', '.', 2, '$' )},
        {'data': 'Producto'},
        {'data': 'Estación'},
        {'data': 'Bomba'},
        {'data': 'Factura'},
        {'data': 'UUID'},
        {'data': 'RFC'},
    ],
    rowId: 'Despacho',
    createdRow: function (row, data, dataIndex) {
        if (data['Placas'] === '') {
            $('td', row).eq(6).addClass('bg-danger text-dark text-center').html('S/P');
        }
    },
    initComplete: function () {
        $('.dt-buttons').addClass('d-none');
        $('.table-responsive').removeClass('loading');
    }
});

// Evento para aplicar los filtros cuando cambien los valores en los inputs de filtrado
$('#filtro-datatables_credit_debit input').on('keyup  change clear', function () {
    datatables_credit_debit
        .column(0).search($('#FECHA').val().trim())
        .column(1).search($('#HORA').val().trim())
        .column(2).search($('#DESPACHO').val().trim())
        .column(3).search($('#CODCLIENTE').val().trim())
        .column(4).search($('#CLIENTE').val().trim())
        .column(5).search($('#TIPO').val().trim())
        .column(6).search($('#PLACAS').val().trim())
        .column(7).search($('#TARJETA').val().trim())
        .column(8).search($('#GRUPO').val().trim())
        .column(9).search($('#TARJETA').val().trim())
        .column(10).search($('#LITROS').val().trim())
        .column(11).search($('#MONTO').val().trim())
        .column(12).search($('#PRODUCTO').val().trim())
        .column(13).search($('#ESTACIÓN').val().trim())
        .column(14).search($('#BOMBA').val().trim())
        .column(15).search($('#FACTURA').val().trim())
        .column(16).search($('#UUID').val().trim())
        .column(16).search($('#RFC').val().trim())
        .draw();
});

// Agregar un evento clic de refresh
$('.refresh_datatables_credit_debit').on('click', function () {
    datatables_credit_debit.clear().draw();
    datatables_credit_debit.ajax.reload();
    $('#datatables_credit_debit').waitMe('hide');
});



// Mini dashboard del listado de vehículos: tipval 3 = Crédito, 4 = Débito
// (mismo criterio que el resto de la app, ver ClientesModel). est 3 = Suspendido.
function pintarEstadisticasVehiculos(rows) {
    let total = rows.length;
    let credito = 0, debito = 0, suspendidos = 0;
    rows.forEach(function (row) {
        if (parseInt(row.Tipval, 10) === 3) credito++;
        if (parseInt(row.Tipval, 10) === 4) debito++;
        if (parseInt(row.Status, 10) === 3) suspendidos++;
    });
    $('#stat-vehiculos-total').text(total.toLocaleString('es-MX'));
    $('#stat-vehiculos-credito').text(credito.toLocaleString('es-MX'));
    $('#stat-vehiculos-debito').text(debito.toLocaleString('es-MX'));
    $('#stat-vehiculos-suspendidos').text(suspendidos.toLocaleString('es-MX'));
}

// Table de Despachos de Crédito y Débito
let datatables_vehicles = $('#datatables_vehicles').DataTable({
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
                $('#datatables_vehicles thead th').each(function () {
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
        // data: {'from': $('#datatables_vehicles').data('from'), 'until': $('#datatables_vehicles').data('until'), 'codgas': $('#datatables_vehicles').data('codgas')},
        url: '/income/datatables_vehicles',
        dataSrc: function (json) {
            pintarEstadisticasVehiculos(json.data || []);
            return json.data || [];
        },
        error: function() {
            $('#datatables_vehicles').waitMe('hide');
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
        {'data': 'CodCliente'},
        {'data': 'Cliente'},
        {'data': 'Tarjeta'},
        {'data': 'Placas'},
        {'data': 'Económico'},
        {'data': 'Vehículo'},
        {'data': 'Grupo'},
        {'data': 'Descripcion'},
        {
            'data': 'Tipval', className: 'text-nowrap text-center',
            render: function (v) {
                switch (parseInt(v, 10)) {
                    case 3: return 'Crédito';
                    case 4: return 'Débito';
                    default: return 'Otro';
                }
            }
        },
        {
            'data': 'Status', className: 'text-nowrap text-center',
            render: function (v) {
                switch (parseInt(v, 10)) {
                    case 1: return 'Habilitado';
                    case 2: return 'Cargando';
                    case 3: return 'Suspendido';
                    case 4: return 'Uso interno';
                    case 5: return 'Verificación pendiente';
                    case 6: return 'Baja administrativa';
                    default: return 'Valor Desconocido';
                }
            }
        },
        {'data': 'Saldo', render: $.fn.dataTable.render.number(',', '.', 2, '$'), className: 'text-nowrap text-end'},
    ],
    // rowId: 'Despacho',
    createdRow: function (row, data, dataIndex) {

    },
    initComplete: function () {
        $('.dt-buttons').addClass('d-none');
        $('.table-responsive').removeClass('loading');
    }
});

// Evento para aplicar los filtros cuando cambien los valores en los inputs de filtrado
$('#filtro-datatables_vehicles input').on('keyup  change clear', function () {
    datatables_vehicles
        .column(0).search($('#CODCLI').val().trim())
        .column(1).search($('#CLIENTE').val().trim())
        .column(2).search($('#TARJETA').val().trim())
        .column(3).search($('#PLACAS').val().trim())
        .column(4).search($('#ECONOMICO').val().trim())
        .column(5).search($('#VEHICULO').val().trim())
        .column(6).search($('#GRUPO').val().trim())
        .column(7).search($('#DESCRIPCION').val().trim())
        .column(8).search($('#TIPO').val().trim())
        .column(9).search($('#STATUS').val().trim())
        .draw();
});

// Agregar un evento clic de refresh
$('.refresh_datatables_vehicles').on('click', function () {
    datatables_vehicles.clear().draw();
    datatables_vehicles.ajax.reload();
    $('#datatables_vehicles').waitMe('hide');
});



// Table de Despachos de Crédito y Débito
let datatables_kioskos = $('#datatables_kioskos').DataTable({
    colReorder: true,
    dom: '<"top"Bf>rt<"bottom"lip>',
    pageLength: 100,
    buttons: [
        {
            extend: 'excel',
            className: 'd-none',
        }
    ],
    ajax: {
        method: 'POST',
        data: {'from': $('#from').val(), 'until': $('#until').val()},
        url: '/income/datatables_kioskos',
        error: function() {
            $('#datatables_kioskos').waitMe('hide');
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
        {'data': 'FECHA'},
        {'data': 'HORA'},
        {'data': 'NO_DESPACHO'},
        {'data': 'IMPORTE'},
        {'data': 'REF_BANCARIA'},
        {'data': 'NO_TARJETA'},
        {'data': 'AUTORIZACION'},
        {'data': 'AFI_BANCARIA'},
        {'data': 'ACCIONES'},
    ],
    // rowId: 'Despacho',
    createdRow: function (row, data, dataIndex) {

    },
    initComplete: function () {
        $('.dt-buttons').addClass('d-none');
        $('.table-responsive').removeClass('loading');
    }
});

// Evento para aplicar los filtros cuando cambien los valores en los inputs de filtrado
$('#filtro-datatables_kioskos input').on('keyup  change clear', function () {
    datatables_kioskos
        .column(0).search($('#FECHA').val().trim())
        .column(1).search($('#HORA').val().trim())
        .column(2).search($('#NO_DESPACHO').val().trim())
        .column(3).search($('#IMPORTE').val().trim())
        .column(4).search($('#REF_BANCARIA').val().trim())
        .column(5).search($('#NO_TARJETA').val().trim())
        .column(6).search($('#AUTORIZACION').val().trim())
        .column(7).search($('#AFI_BANCARIA').val().trim())
        .draw();
});

// Agregar un evento clic de refresh
$('.refresh_datatables_kioskos').on('click', function () {
    datatables_kioskos.clear().draw();
    datatables_kioskos.ajax.reload();
    $('#datatables_kioskos').waitMe('hide');
});



// Table de Despachos de Crédito y Débito
let datatables_diffs = $('#datatables_diffs').DataTable({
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
                $('#datatables_diffs thead th').each(function () {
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
        url: '/income/datatables_diffs/' + $('#datatables_diffs').data('from') + '/' + $('#datatables_diffs').data('until') + '/' + $('#datatables_diffs').data('codgas'),
        error: function() {
            $('#datatables_diffs').waitMe('hide');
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
        {'data': 'FECHA'},
        {'data': 'ESTACION'},
        {'data': 'TOTALCORTE', 'render': $.fn.dataTable.render.number( ',', '.', 2, '$')},
        {'data': 'TOTALDESPACHOS', 'render': $.fn.dataTable.render.number( ',', '.', 2, '$')},
        {'data': 'TOTALCONSUMOS', 'render': $.fn.dataTable.render.number( ',', '.', 2, '$')},
        {'data': 'DIFERENCIA', 'render': $.fn.dataTable.render.number( ',', '.', 2, '$')},
        {'data': 'ACCIONES'},
    ],
    createdRow: function (row, data, dataIndex) {
        // Vamos a comprara los valores de TOTALCORTE, TOTALDESPACHOS y TOTALCONSUMOS para pintar la celda de color verde si son iguales
        if (data['TOTALCORTE'] === data['TOTALDESPACHOS'] && data['TOTALCORTE'] === data['TOTALCONSUMOS']) {
            // Si los valores son diferentes, se pintarán de color rojo
        } else {
            // Si los valores son diferentes, se pintarán de color rojo
            $('td', row).eq(2).addClass('bg-danger text-light text-center');
            $('td', row).eq(3).addClass('bg-danger text-light text-center');
            $('td', row).eq(4).addClass('bg-danger text-light text-center');
            $('td', row).eq(5).addClass('text-danger');
        }
    },
    initComplete: function () {
        $('.dt-buttons').addClass('d-none');
        $('.table-responsive').removeClass('loading');
    }
});

// Evento para aplicar los filtros cuando cambien los valores en los inputs de filtrado
$('#filtro-datatables_diffs input').on('keyup  change clear', function () {
    datatables_diffs
        .column(0).search($('#FECHA').val().trim())
        .column(1).search($('#ESTACION').val().trim())
        .column(2).search($('#TOTALCORTE').val().trim())
        .column(3).search($('#TOTALDESPACHOS').val().trim())
        .column(4).search($('#TOTALCONSUMOS').val().trim())
        .column(5).search($('#DIFERENCIA').val().trim())
        .draw();
});

// Table de Despachos de Crédito y Débito
let datatables_diff_analysis = $('#datatables_diff_analysis').DataTable({
    colReorder: true,
    dom: '<"top"Bf>rt<"bottom"lip>',
    pageLength: 100,
    buttons: [
        {
            extend: 'excel',
            className: 'd-none',
        },
        {
            extend: 'print', // Agrega el botón de impresión
            className: 'd-none',
        }
    ],
    ajax: {
        url: '/income/datatables_diff_analysis/' + $('input#fch').val() + '/' + $('input#codgas').val(),
        error: function() {
            $('#datatables_diff_analysis').waitMe('hide');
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
        {'data': 'DESPACHO'},
        {'data': 'HORA'},
        {'data': 'CLIENTE'},
        {'data': 'TIPO'},
        {'data': 'TARJETA'},
        {'data': 'PRODUCTO'},
        {'data': 'FACTURA'},
        {'data': 'PRECIO', 'render': $.fn.dataTable.render.number( ',', '.', 2, '$')},
        {'data': 'MONTO', 'render': $.fn.dataTable.render.number( ',', '.', 2, '$')},
        {'data': 'DATOS'},
        {'data': 'TURNO'},
        {'data': 'ISLA'},
        {'data': 'FECHA'},
        {'data': 'ESTACIÓN'},
        {'data': 'COINCIDENCIA'}
    ],
    createdRow: function (row, data, dataIndex) {
        // Si el valor del campo Tipo es 'Crédito', se pinta la celda de color amarillo
        if (data['TIPO'] === 'Crédito') {
            $('td', row).eq(3).addClass('bg-warning text-dark text-center');
        }

        // Si el valor del campo Tipo es 'Débito', se pinta la celda de color verde
        if (data['TIPO'] === 'Débito') {
            $('td', row).eq(3).addClass('bg-success text-light text-center');
        }

        if (data['COINCIDENCIA'] == '-NO-') {
            // Vamos a pintar toda la fila de color rojo si la coincidencia es 0
            $(row).addClass('table-danger text-dark');
        }
    },
    initComplete: function () {
        $('.dt-buttons').addClass('d-none');
        $('.table-responsive').removeClass('loading');
    },
    // Vamos a agregar un footer callback para sumar los valores de la columna Monto
    footerCallback: function ( row, data, start, end, display ) {
        var api = this.api(), data;
        // Remove the formatting to get integer data for summation
        var intVal = function (i) {
            return typeof i === 'string' ?
                i.replace(/[\$,]/g, '') * 1 :
                typeof i === 'number' ?
                    i : 0;
        };
        // Función para calcular el total
        var calculateTotal = function () {
            return api
                .column(8, { search: 'applied' }) // Solo tomará en cuenta los datos visibles después de aplicar filtros
                .data()
                .reduce(function (a, b) {
                    return intVal(a) + intVal(b);
                }, 0);
        };
        // Total inicial
        var total = calculateTotal();
        // Update footer
        $(api.column(8).footer()).html(
            // Formatear el total con formato de moneda a dos decimales
            total.toLocaleString('es-MX', {
                style: 'currency',
                currency: 'MXN'
            })
        );
        // Evento draw para recalcular el total cuando se redibuja la tabla
        api.on('draw', function () {
            var total = calculateTotal();
            $(api.column(8).footer()).html(
                total.toLocaleString('es-MX', {
                    style: 'currency',
                    currency: 'MXN'
                })
            );
        });
    }
});

// Table de Despachos de Crédito y Débito
let datatables_consumes = $('#datatables_consumes').DataTable({
    colReorder: true,
    dom: '<"top"Bf>rt<"bottom"lip>',
    pageLength: 100,
    buttons: [
        {
            extend: 'excel',
            className: 'd-none',
        },
        {
            extend: 'print', // Agrega el botón de impresión
            className: 'd-none',
        }
    ],
    ajax: {

        url: '/income/datatables_consumes/' + $('input#fch').val() + '/' + $('input#codgas').val(),
        error: function() {
            $('#datatables_consumes').waitMe('hide');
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
        {'data': 'DESPACHO'},
        {'data': 'TURNO'},
        {'data': 'CLIENTE'},
        {'data': 'TIPO'},
        {'data': 'PRODUCTO'},
        {'data': 'FACTURA'},
        {'data': 'PRECIO', 'render': $.fn.dataTable.render.number( ',', '.', 2, '$')},
        {'data': 'MONTO', 'render': $.fn.dataTable.render.number( ',', '.', 2, '$')},
        {'data': 'COINCIDENCIA'},
    ],
    createdRow: function (row, data, dataIndex) {
        // Si el valor del campo Tipo es 'Crédito', se pinta la celda de color amarillo
        if (data['TIPO'] === 'Crédito') {
            $('td', row).eq(3).addClass('bg-warning text-dark text-center');
        }

        // Si el valor del campo Tipo es 'Débito', se pinta la celda de color verde
        if (data['TIPO'] === 'Débito') {
            $('td', row).eq(3).addClass('bg-success text-light text-center');
        }

        if (data['COINCIDENCIA'] == '-NO-') {
            // Vamos a pintar toda la fila de color rojo si la coincidencia es 0
            $(row).addClass('table-danger text-dark');
        }
    },
    initComplete: function () {
        $('.dt-buttons').addClass('d-none');
        $('.table-responsive').removeClass('loading');
    },
    // Vamos a agregar un footer callback para sumar los valores de la columna Monto
    footerCallback: function ( row, data, start, end, display ) {
        var api = this.api(), data;
        // Remove the formatting to get integer data for summation
        var intVal = function (i) {
            return typeof i === 'string' ?
                i.replace(/[\$,]/g, '') * 1 :
                typeof i === 'number' ?
                    i : 0;
        };
        // Función para calcular el total
        var calculateTotal = function () {
            return api
                .column(6, { search: 'applied' }) // Solo tomará en cuenta los datos visibles después de aplicar filtros
                .data()
                .reduce(function (a, b) {
                    return intVal(a) + intVal(b);
                }, 0);
        };
        // Total inicial
        var total = calculateTotal();
        // Update footer
        $(api.column(6).footer()).html(
            // Formatear el total con formato de moneda a dos decimales
            total.toLocaleString('es-MX', {
                style: 'currency',
                currency: 'MXN'
            })
        );
        // Evento draw para recalcular el total cuando se redibuja la tabla
        api.on('draw', function () {
            var total = calculateTotal();
            $(api.column(6).footer()).html(
                total.toLocaleString('es-MX', {
                    style: 'currency',
                    currency: 'MXN'
                })
            );
        });
    }
});


// Table de Despachos de Crédito y Débito
let datatables_pending_dispatches_for_invoice = $('#datatables_pending_dispatches_for_invoice').DataTable({
    colReorder: true,
    dom: '<"top"Bf>rt<"bottom"lip>',
    pageLength: 100,
    buttons: [
        {
            extend: 'excel',
            className: 'btn btn-success',
            text: 'Excel',
            filename: 'Despachos Pendientes de Facturar',
        },
        {
            extend: 'pdf', // Agrega el botón de exportación a PDF
            className: 'btn btn-danger',
            text: 'PDF',
            customize: function (doc) {
                // Establecer la orientación horizontal (apaisada)
                doc.pageOrientation = 'landscape';
                // Ajustar todas las columnas al ancho del PDF
                let colWidths = [];
                let tableWidth = doc.pageOrientation === 'landscape' ? 1060 : 500; // Ancho de página para orientación horizontal o vertical
                let totalColWidths = 0;

                console.log(tableWidth);
                $('#datatables_pending_dispatches_for_invoice thead th').each(function () {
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
       
    ],
    ajax: {
        url: '/income/datatables_pending_dispatches_for_invoice/' + $('input#from').val() + '/' + $('input#until').val() + '/' + $('select#type').val() + '/' + $('select#status').val(),
        error: function() {
            $('#datatables_pending_dispatches_for_invoice').waitMe('hide');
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
        {'data': 'FECHA'},
        {'data': 'DESPACHO'},
        {'data': 'ESTACIÓN'},
        {'data': 'PRODUCTO'},
        {'data': 'CANTIDAD', 'render': $.fn.dataTable.render.number( ',', '.', 3)},
        {'data': 'MONTO', 'render': $.fn.dataTable.render.number( ',', '.', 2, '$')},
        {'data': 'CODCLIENTE'},
        {'data': 'CLIENTE'},
        {'data': 'TIPO'},
        {'data': 'FACTURA'},
        {'data': 'UUID'},
    ],
    createdRow: function (row, data, dataIndex) {
        // Si monto es menor o igual 0, se pinta la celda de color rojo

        // Si tipo es 'Crédito', se pinta la celda de color rojo
        if (data['TIPO'] === 'Crédito') {
            $('td', row).eq(8).addClass('bg-primary text-light text-center');
        }

        // Si tipo es 'Débito', se pinta la celda de color rojo
        if (data['TIPO'] === 'Débito') {
            $('td', row).eq(8).addClass('bg-success text-light text-center');
        }
    },
    initComplete: function () {
        $('.table-responsive').removeClass('loading');
    }
});

// Evento para aplicar los filtros cuando cambien los valores en los inputs de filtrado
$('#filtro-datatables_pending_dispatches_for_invoice input').on('keyup  change clear', function () {
    datatables_pending_dispatches_for_invoice
        .column(0).search($('#FECHA').val().trim())
        .column(1).search($('#DESPACHO').val().trim())
        .column(2).search($('#ESTACION').val().trim())
        .column(3).search($('#PRODUCTO').val().trim())
        .column(4).search($('#CANTIDAD').val().trim())
        .column(5).search($('#MONTO').val().trim())
        .column(6).search($('#CODCLIENTE').val().trim())
        .column(7).search($('#CLIENTE').val().trim())
        .column(8).search($('#TIPO').val().trim())
        .column(9).search($('#FACTURA').val().trim())
        .column(10).search($('#UUID').val().trim())
        .draw();
});

// Agregar un evento clic de refresh
$('.refresh_datatables_pending_dispatches_for_invoice').on('click', function () {
    datatables_pending_dispatches_for_invoice.clear().draw();
    datatables_pending_dispatches_for_invoice.ajax.reload();
    $('#datatables_pending_dispatches_for_invoice').waitMe('hide');
});

function release_dispatch(nrotrn, codgas) {
    // Primero validamos que las variables no esten vacias
    if (nrotrn === '' || codgas === '') {
        alertify.myAlert(
            `<div class="container text-center text-danger">
                <h4 class="mt-2 text-danger">¡Error!</h4>
            </div>
            <div class="text-dark">
                <p class="text-center">Favor de ingresar un número de transacción y un código de gasolinera.</p>
            </div>`
        );
        return;
    }

    // Ahora vamos a enviar las variables por medio de ajax de jquery a php
    $.ajax({
        url: '/it/release_dispatch',
        method: 'POST',
        data: {
            'nrotrn': nrotrn,
            'codgas': codgas
        },
        dataType: 'json',
        success: function(data) {
            if (data.status === 'OK') {
                datatables_diff_analysis.clear().draw();
                datatables_diff_analysis.ajax.reload();
                $('.table-responsive').removeClass('loading');
                toastr.success("El despacho ha sido liberado correctamente", "¡Éxito!", { timeOut: 2000 });
            }
        },
        error: function(xhr, textStatus, errorThrown) {
            console.error('AJAX error:', errorThrown);
        }
    });
}

let all_dispatches_table = $('#all_dispatches_table').DataTable({
    colReorder: true,
    dom: '<"top"B>rt<"bottom"lip>',
    pageLength: 100,
    buttons: [
        {
            extend: 'excel',
            className: 'd-none',
            // Agregamos el título al documento de Excel
            title: 'Tickets de despacho',
            messageTop: function () {
                return 'Total: ' + $('#totalRecords').text() + '   Marcados: ' + $('#totalCheckedRecords').text() + '   Pendientes: ' + $('#totalPendingRecords').text() + '\n' +
                       'Monto total: ' + $('#formattedTotal').text() + '   Marcado: ' + $('#formattedCheckedTotal').text() + '   Pendiente: ' + $('#pendignAmount').text();
            },
            exportOptions: {
                columns: [0, 1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12]
            }
        }
    ],
    ajax: {
        url: '/income/all_dispatches_table/' + $('input#from').val() + '/' + $('#codgas').val() + '/' + $('#shift').val() + '/' + $('#dispatch_type').val(),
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
        {'data': 'DESPACHO'},
        {'data': 'ESTACION'},
        {'data': 'ISLA'},
        {'data': 'CODCLIENTE'},
        {'data': 'CLIENTE'},
        {'data': 'VOLUMEN', render: $.fn.dataTable.render.number( ',', '.', 3, '', ' lts')},
        {'data': 'MONTO', render: $.fn.dataTable.render.number( ',', '.', 2, '$' )},
        {'data': 'TIPO'},
        {'data': 'TURNO'},
        {'data': 'FECHA'},
        {'data': 'PRODUCTO'},
        {'data': 'STATUS'},
        {'data': 'COMENTARIO'},
        {'data': 'ACCIONES'},
    ],
    createdRow: function (row, data, dataIndex) {
        // Vamos a verificar si la columna STATUS contine texto diferente a 'Sin verificar', y si es así pintamos la fila de verde
        if (data['STATUS'] !== 'Sin verificar') {
            $(row).addClass('table-success text-light');
        }

        // Vamos a verificar si la columna STATUS contine texto diferente a 'Sin verificar', y si es así pintamos la fila de verde
        if (data['INCIDENCIA'] == 1) {
            $('td', row).eq(9).addClass('bg-warning text-dark text-center');
        }

        if (data['CASOESPECIAL'] == 1) {
            $('td', row).eq(4).addClass('bg-danger text-light text-center');
        }
    },
    initComplete: function () {
        $('.dt-buttons').addClass('d-none');
        $('.table-responsive').removeClass('loading');
    }
});

// Evento para aplicar los filtros cuando cambien los valores en los inputs de filtrado
$('#filtro-all_dispatches_table input').on('keyup change clear', function () {
    all_dispatches_table
        .column(0).search($('#DESPACHO').val().trim())
        .column(1).search($('#ESTACION').val().trim())
        .column(2).search($('#ISLA').val().trim())
        .column(3).search($('#CODCLIENTE').val().trim())
        .column(4).search($('#CLIENTE').val().trim())
        .column(5).search($('#VOLUMEN').val().trim())
        .column(6).search($('#MONTO').val().trim())
        .column(7).search($('#TIPO').val().trim())
        .column(8).search($('#TURNO').val().trim())
        .column(9).search($('#FECHA').val().trim())
        .column(10).search($('#PRODUCTO').val().trim())
        .column(11).search($('#STATUS').val().trim())
        .column(12).search($('#COMENTARIO').val().trim())
        .draw();
});

let checked_dispatches_table = $('#checked_dispatches_table').DataTable({
    colReorder: true,
    dom: '<"top"B>rt<"bottom"lip>',
    pageLength: 100,
    buttons: [
        {
            extend: 'excel',
            className: 'd-none',
            // Agregamos el título al documento de Excel
            title: 'Tickets de despacho verificados',
            messageTop: function () {
                return 'Total: ' + $('#totalRecords').text() + '   Marcados: ' + $('#totalCheckedRecords').text() + '   Pendientes: ' + $('#totalPendingRecords').text() + '\n' +
                       'Monto total: ' + $('#formattedTotal').text() + '   Marcado: ' + $('#formattedCheckedTotal').text() + '   Pendiente: ' + $('#pendignAmount').text();
            },
            exportOptions: {
                columns: [0, 1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11]
            }
        }
    ],
    ajax: {
        url: '/income/checked_dispatches_table/' + $('input#from').val() + '/' + $('#codgas').val() + '/' + $('#shift').val(),
        data: {
            'dispatch_type': $('#dispatch_type').val(),
        },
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
        {'data': 'DESPACHO'},
        {'data': 'ESTACION'},
        {'data': 'ISLA'},
        {'data': 'CODCLIENTE'},
        {'data': 'CLIENTE'},
        {'data': 'VOLUMEN', render: $.fn.dataTable.render.number( ',', '.', 3, '', ' lts')},
        {'data': 'MONTO', render: $.fn.dataTable.render.number( ',', '.', 2, '$' )},
        {'data': 'TIPO'},
        {'data': 'TURNO'},
        {'data': 'FECHA'},
        {'data': 'PRODUCTO'},
        {'data': 'STATUS'},
        {'data': 'ACCIONES'},
    ],
    createdRow: function (row, data, dataIndex) {
        // Vamos a verificar si la columna STATUS contine texto diferente a 'Sin verificar', y si es así pintamos la fila de verde
        if (data['STATUS'] !== 'Sin verificar') {
            $(row).addClass('table-success text-light');
        }
        // Vamos a verificar si la columna STATUS contine texto diferente a 'Sin verificar', y si es así pintamos la fila de verde
        if (data['INCIDENCIA'] == 1) {
            $('td', row).eq(9).addClass('bg-warning text-dark text-center');
        }
    },
    initComplete: function () {
        $('.dt-buttons').addClass('d-none');
        $('.table-responsive').removeClass('loading');
    }
});

// Evento para aplicar los filtros cuando cambien los valores en los inputs de filtrado
$('#filtro-checked_dispatches_table input').on('keyup change clear', function () {
    checked_dispatches_table
        .column(0).search($('#DESPACHO').val().trim())
        .column(1).search($('#ESTACION').val().trim())
        .column(2).search($('#ISLA').val().trim())
        .column(3).search($('#CODCLIENTE').val().trim())
        .column(4).search($('#CLIENTE').val().trim())
        .column(5).search($('#VOLUMEN').val().trim())
        .column(6).search($('#MONTO').val().trim())
        .column(7).search($('#TIPO').val().trim())
        .column(8).search($('#TURNO').val().trim())
        .column(9).search($('#FECHA').val().trim())
        .column(10).search($('#PRODUCTO').val().trim())
        .column(11).search($('#STATUS').val().trim())
        .draw();
});


let pending_dispatches_table = $('#pending_dispatches_table').DataTable({
    colReorder: true,
    dom: '<"top"B>rt<"bottom"lip>',
    pageLength: 100,
    buttons: [
        {
            extend: 'excel',
            className: 'd-none',
            // Agregamos el título al documento de Excel
            title: 'Tickets de despacho pendientes',
            messageTop: function () {
                return 'Total: ' + $('#totalRecords').text() + '   Marcados: ' + $('#totalCheckedRecords').text() + '   Pendientes: ' + $('#totalPendingRecords').text() + '\n' +
                       'Monto total: ' + $('#formattedTotal').text() + '   Marcado: ' + $('#formattedCheckedTotal').text() + '   Pendiente: ' + $('#pendignAmount').text();
            },
            exportOptions: {
                columns: [0, 1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11]
            }
        }
    ],
    ajax: {
        url: '/income/pending_dispatches_table/' + $('input#from').val() + '/' + $('#codgas').val() + '/' + $('#shift').val() + '/' + $('#dispatch_type').val(),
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
        {'data': 'DESPACHO'},
        {'data': 'ESTACION'},
        {'data': 'ISLA'},
        {'data': 'CODCLIENTE'},
        {'data': 'CLIENTE'},
        {'data': 'VOLUMEN', render: $.fn.dataTable.render.number( ',', '.', 3, '', ' lts')},
        {'data': 'MONTO', render: $.fn.dataTable.render.number( ',', '.', 2, '$' )},
        {'data': 'TIPO'},
        {'data': 'TURNO'},
        {'data': 'FECHA'},
        {'data': 'PRODUCTO'},
        {'data': 'STATUS'}
    ],
    createdRow: function (row, data, dataIndex) {
        // Vamos a verificar si la columna STATUS contine texto diferente a 'Sin verificar', y si es así pintamos la fila de verde
        if (data['STATUS'] !== 'Sin verificar') {
            $(row).addClass('table-success text-light');
        }
    },
    initComplete: function () {
        $('.dt-buttons').addClass('d-none');
        $('.table-responsive').removeClass('loading');
    }
});

// Evento para aplicar los filtros cuando cambien los valores en los inputs de filtrado
$('#filtro-pending_dispatches_table input').on('keyup change clear', function () {
    checked_dispatches_table
        .column(0).search($('#DESPACHO').val().trim())
        .column(1).search($('#ESTACION').val().trim())
        .column(2).search($('#ISLA').val().trim())
        .column(3).search($('#CODCLIENTE').val().trim())
        .column(4).search($('#CLIENTE').val().trim())
        .column(5).search($('#VOLUMEN').val().trim())
        .column(6).search($('#MONTO').val().trim())
        .column(7).search($('#TIPO').val().trim())
        .column(8).search($('#TURNO').val().trim())
        .column(9).search($('#FECHA').val().trim())
        .column(10).search($('#PRODUCTO').val().trim())
        .column(11).search($('#STATUS').val().trim())
        .draw();
});


// Agregar un evento clic de refresh
$('.refresh').on('click', function () {
    all_dispatches_table.clear().draw();
    all_dispatches_table.ajax.reload();
    $('#all_dispatches_table').waitMe('hide');

    checked_dispatches_table.clear().draw();
    checked_dispatches_table.ajax.reload();
    $('#checked_dispatches_table').waitMe('hide');

    pending_dispatches_table.clear().draw();
    pending_dispatches_table.ajax.reload();
    $('#pending_dispatches_table').waitMe('hide');
});

all_dispatches_table.on('draw', function() {
    $('.table-responsive').removeClass('loading');

    // Sumar los valores de la columna 11 (suponiendo que los valores son números)
    var totalAmount = all_dispatches_table
        .column(6)
        .data()
        .reduce(function (sum, value) {
            // Convertir el valor a número asegurando que no sea NaN y sumar
            return sum + parseFloat(value) || 0;
        }, 0);  // 0 es el valor inicial de la suma

    // Formatear el total como moneda en pesos mexicanos
    var formattedTotal = new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(totalAmount);

    // Filtrar y sumar los valores de la columna 11 donde la columna 10 no sea 'Sin verificar'
    var totalCheckedAmount = all_dispatches_table
        .rows()
        .data()
        .reduce(function (sum, row) {
            // row[10] es la columna 10, row[11] es la columna 11
            if (row['STATUS'] !== 'Sin verificar') {
                return sum + parseFloat(row['MONTO']) || 0;
            }
            return sum;  // Si no cumple la condición, retorna la suma acumulada
        }, 0);  // 0 es el valor inicial de la suma

// Formatear el total como moneda en pesos mexicanos
    var formattedCheckedTotal = new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(totalCheckedAmount);

    var pendignAmount = totalAmount - totalCheckedAmount;
    var formattedpendignAmount = new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(pendignAmount);

    $('i#formattedTotal').text(formattedTotal);
    $('i#formattedCheckedTotal').text(formattedCheckedTotal);
    $('i#pendignAmount').text(formattedpendignAmount);


    // Ahora vamos a obtener la cantidad de registros
    var totalRecords = all_dispatches_table.rows().count();
    // Filtrar los registros donde el valor en la columna 10 es diferente de 'Sin verificar'
    var totalCheckedRecords = all_dispatches_table
        .column(11)
        .data()
        .filter(function (value, index) {
            return value !== 'Sin verificar';
        }).length;  // Contar el número de registros filtrados
    var totalPendingRecords = totalRecords - totalCheckedRecords;
    $('i#totalRecords').text(totalRecords);
    $('i#totalCheckedRecords').text(totalCheckedRecords);
    $('i#totalPendingRecords').text(totalPendingRecords);

    console.log(totalRecords, totalCheckedRecords, totalPendingRecords);
});


// Vamos a agregar un evento para cuando se abra el modal #notesModal
$('#notesModal').on('show.bs.modal', function (event) {
    let button = $(event.relatedTarget); // Botón que abre el modal
    let dispatch_id = button.data('id');
    let despacho = button.data('despacho');
    let estacion = button.data('estacion');
    let comentario = button.data('comentario');
    let modal = $(this);
    modal.find('.modal-body #input_dispatch').val(despacho);
    modal.find('.modal-body #input_codgas').val(estacion);
    modal.find('.modal-body #input_notes').val(comentario);
    modal.find('.modal-body #dispatch_id').val(dispatch_id);
});

// Cuando el formulario #notes_form sea enviado ponemos la clase.loading a el modal
$('#notes_form').on('submit', function () {
    $('.modal-content').addClass('loading');
});

// Cuando hagamos clic en el boton #exportExcel, vamos a exportar la tabla a un archivo de Excel
$('#all_dispatches_table_to_excel').on('click', function () {
    // Vamos a hacer un trigger click en el botón de exportar a Excel pero solo el de la tabla de despachos
    all_dispatches_table.button('.buttons-excel').trigger();
});

$('#checked_dispatches_table_to_excel').on('click', function () {
    // Vamos a hacer un trigger click en el botón de exportar a Excel pero solo el de la tabla de despachos
    checked_dispatches_table.button('.buttons-excel').trigger();
});

$('#pending_dispatches_table_to_excel').on('click', function () {
    // Vamos a hacer un trigger click en el botón de exportar a Excel pero solo el de la tabla de despachos
    pending_dispatches_table.button('.buttons-excel').trigger();
});

// Cuando el modal mailModal se abra, vamos a hacer una peticion ajax
$('#mailModal').on('show.bs.modal', function (event) {
    let modal = $(this);

    // Vamos a hacer una peticion ajax para obtener los correos de los usuarios
    $.ajax({
        url: '/income/get_users_emails',
        method: 'GET',
        data: {
            'dispatch_type': $('#dispatch_type').val(),
            'codgas': $('#codgas').val(),
            'nrotur': $('#nrotur').val(),
            'shift': $('#shift').val(),
            'from': $('#from').val(),
        },
        success: function(data) {
            // Vamos a recorrer el objeto data y vamos a agregar los correos a un select
            modal.find('.modal-body #sentTo').val(`${data.user_mail}; ${data.station_mail}`);
        },
        error: function(xhr, textStatus, errorThrown) {
            console.error('AJAX error:', errorThrown);
        }
    });
});

// Vamos a enviar el formulario #mail_form por medio de AJAX
$('#mail_form').on('submit', function (e) {
    e.preventDefault();
    // Primero vamos a agregar la clase .loading a .content
    $('.modal').addClass('loading');

    // Primero vamos a borrar los espacion en blanco que pueda contener el campo #sentTo
    $('#sentTo').val($('#sentTo').val().replace(/\s/g, ''));
    // Ahora vamos a verificar cada uno de los correo que se ingresaron y que estan separados por ;
    let emails = $('#sentTo').val().split(';');
    // Tenemos que verificar que cada correo termine con el dominio @totalgas.com
    let valid_emails = [];
    emails.forEach(email => {
        if (email.includes('@totalgas.com')) {
            valid_emails.push(email);
        }
    });

    // Vamos a arrojar una alerta si un correo no cumple con la condicion y a detener el envio hasta que se corrija
    if (valid_emails.length !== emails.length) {
        alertify.myAlert(
            `<div class="container text-center text-danger">
                <h4 class="mt-2 text-danger">¡Error!</h4>
            </div>
            <div class="text-dark">
                <p class="text-center">Favor de ingresar correos válidos.</p>
            </div>`
        );
        $('.modal').removeClass('loading');
        return;
    }

    // Llamada AJAX para enviar el correo
    var xhr = new XMLHttpRequest();
    xhr.open("POST", '/income/send_mail/' + $('input#from').val() + '/' + $('#codgas').val() + '/' + $('#shift').val() + '/' + $('#dispatch_type').val() + '/' + $('#sentTo').val(), true);
    xhr.setRequestHeader("Content-Type", "application/x-www-form-urlencoded");
    xhr.onreadystatechange = function() {
        if (xhr.readyState == 4 && xhr.status == 200) {
            console.log(xhr); // Muestra el mensaje de éxito o error
        }
        // Vamos a quitar la clase .loading a la clase .content
        $('.modal').removeClass('loading');
        // Vamos a cerrar el modal
        $('#mailModal').modal('hide');
    };
    xhr.send(new FormData(this));
});


// Vamos a agregar un evento para cuando se abra el modal #ticketModal
$('#ticketModal').on('show.bs.modal', function (event) {
    let button = $(event.relatedTarget); // Botón que abre el modal
    let id = button.data('id');
    // Vamos a obtener un ticket por medio de AJAX
    $.ajax({
        url: '/income/get_voucher/' + id,
        method: 'GET',
        success: function(data) {

            // Vamos a agregar el atributo onclick="print()" al botón de imprimir
            $('#print_button').attr('onclick', `print(${data.despacho})`);

            let modal = $('#ticketModal');
            modal.find('.modal-body #ticket').html(data.voucher + `
                <div style="text-align: center; max-width: 246px">
                    <canvas id="barcode"></canvas>
                </div>
            `);
            // Generar código de barras usando JsBarcode
            JsBarcode("#barcode", data.despacho + '0', {
                format: "CODE128",
                displayValue: true,
                lineColor: "#222",
                width: 1,
                height: 20,
            });
        },
        error: function(xhr, textStatus, errorThrown) {
            console.error('AJAX error:', errorThrown);
        }
    });
});


function print(despacho) {

    var ticketContent = document.getElementById('ticket').innerHTML;
    var printWindow = window.open('', '', 'width=1000,height=1000');

    printWindow.document.write('<html><head><title>Imprimir Ticket</title></head><body>');
    printWindow.document.write(ticketContent);
    printWindow.document.write('</body></html>');
    printWindow.document.close(); // Necesario para que se cargue correctamente el contenido

    // Esperar a que la nueva ventana cargue completamente antes de llamar a print
    printWindow.onload = function () {
        // Generar código de barras en la ventana de impresión
        var barcodeCanvas = printWindow.document.getElementById('barcode');
        if (barcodeCanvas) {
            JsBarcode(barcodeCanvas, despacho + '0', {
                format: "CODE128",
                displayValue: true,
                lineColor: "#222",
                width: 1,
                height: 20,
            });
        }

        // Ahora imprimimos una vez que el código de barras ha sido generado
        printWindow.print();
    };

}

// Fila de filtros por columna arriba de los títulos. Llamar antes de crear la DataTable.
function add_dispatches_credit_filters(selector){
    $(selector + ' thead tr.filter').remove();
    $(selector + ' thead').prepend($(selector + ' thead tr').clone().addClass('filter'));
    $(selector + ' thead tr.filter th').each(function () {
        var title = $(this).text();
        $(this).html('<input type="text" class="form-control form-control-sm" placeholder=" ' + title + '" />');
    });
    $(selector + ' thead tr.filter th input').on('keyup change', function () {
        $(selector).DataTable()
            .column($(this).parent().index())
            .search(this.value)
            .draw();
    });
}

async function dispatches_credit_client_table(){
    if ($.fn.DataTable.isDataTable('#dispatches_credit_client_table')) {
        $('#dispatches_credit_client_table').DataTable().destroy();  // Destruye la tabla existente
        // $('#dispatches_credit_client_table thead').empty(); // Limpia el encabezado
        // $('#dispatches_credit_client_table tbody').empty(); // Limpia el cuerpo
        // $('#dispatches_credit_client_table tfoot').empty(); // Limpia el pie de tabla si lo usas
    }
    add_dispatches_credit_filters('#dispatches_credit_client_table');
    var fromDate = document.getElementById('from').value;
    var untilDate = document.getElementById('until').value;




   $('#dispatches_credit_client_table').DataTable({
        order: [0, "asc"],
        colReorder: false,
        dom: '<"top"Bf>rt<"bottom"lip>',
        pageLength: 150,
        buttons: [
            {
                extend: 'excel',
                className: 'btn btn-success',
                text: ' Excel'
            }
        ],
        ajax: {
            method: 'POST',
            data: {
                'from':fromDate,
                'until':untilDate
            },
            url: '/income/dispatches_credit_client_table',
            error: function() {
                $('#dispatches_credit_client_table').waitMe('hide');
                $('.table-responsive').removeClass('loading');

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
            },
            complete: function () {
                $('.table-responsive').removeClass('loading');
            }
        },
        deferRender: true,
        columns: [
            {'data': 'date'},
            {'data': 'station'},
            {'data': 'cod_client'},
            {'data': 'client'},
            {'data': 'product'},
            {'data': 'dispatch'},
            {'data': 'import', 'className': 'text-end', 'render': $.fn.dataTable.render.number( ',', '.', 2, '$')},
            {'data': 'can', 'className': 'text-end', 'render': $.fn.dataTable.render.number( ',', '.', 3)},
            {'data': 'series'},
            {'data': 'nrofac'},
        ],
        destroy: true, 
        rowId: 'dispatch',
        createdRow: function (row, data, dataIndex) {
        },
        initComplete: function () {
            // $('.dt-buttons').addClass('d-none');
            $('.table-responsive').removeClass('loading');
        },
        footerCallback: function (row, data, start, end, display) {

        }
    });
    $('.dispatches_credit_client_table').on('click', function () {
        dispatches_credit_client_table.clear().draw();
        dispatches_credit_client_table.ajax.reload();
        $('#dispatches_credit_client_table').waitMe('hide');
    });
}

// Despachos de clientes de crédito sin factura (pestaña "Sin facturar")
function dispatches_credit_unbilled_table(){
    var fromDate = document.getElementById('from_unbilled').value;
    var untilDate = document.getElementById('until_unbilled').value;

    if ($.fn.DataTable.isDataTable('#dispatches_credit_unbilled_table')) {
        $('#dispatches_credit_unbilled_table').DataTable().destroy();
    }
    add_dispatches_credit_filters('#dispatches_credit_unbilled_table');

    $('#dispatches_credit_unbilled_table').DataTable({
        destroy: true,
        order: [0, "asc"],
        dom: '<"top"Bf>rt<"bottom"lip>',
        pageLength: 150,
        deferRender: true,
        buttons: [
            {
                extend: 'excel',
                className: 'btn btn-success',
                text: ' Excel',
                title: 'Despachos sin facturar Credito del ' + fromDate + ' al ' + untilDate
            }
        ],
        ajax: {
            // tipo 3 = crédito, 'pendiente' = sin factura
            url: '/income/datatables_pending_dispatches_for_invoice/' + fromDate + '/' + untilDate + '/3/pendiente',
            error: function() {
                $('.table-responsive').removeClass('loading');
                alertify.myAlert(
                    `<div class="container text-center text-danger">
                        <h4 class="mt-2 text-danger">¡Error!</h4>
                    </div>
                    <div class="text-dark">
                        <p class="text-center">No se pudo consultar los despachos. Intentelo nuevamente.</p>
                    </div>`
                );
            },
            beforeSend: function() {
                $('.table-responsive').addClass('loading');
            },
            complete: function () {
                $('.table-responsive').removeClass('loading');
            }
        },
        columns: [
            {'data': 'FECHA'},
            {'data': 'DESPACHO'},
            {'data': 'ESTACIÓN', 'render': $.fn.dataTable.render.text()},
            {'data': 'PRODUCTO', 'render': $.fn.dataTable.render.text()},
            {'data': 'CANTIDAD', 'className': 'text-end', 'render': $.fn.dataTable.render.number( ',', '.', 3)},
            {'data': 'MONTO', 'className': 'text-end', 'render': $.fn.dataTable.render.number( ',', '.', 2, '$')},
            {'data': 'CODCLIENTE'},
            {'data': 'CLIENTE', 'render': $.fn.dataTable.render.text()},
            {'data': 'TIPO'},
        ],
    });
}

async function relation_invoice_advance_table(){
    if ($.fn.DataTable.isDataTable('#relation_invoice_advance_table')) {
        $('#relation_invoice_advance_table').DataTable().destroy();  // Destruye la tabla existente
         $('#relation_invoice_advance_table thead .filter').remove(); // Limpia el encabezado
        // $('#relation_invoice_advance_table tbody').empty(); // Limpia el cuerpo
        // $('#relation_invoice_advance_table tfoot').empty(); // Limpia el pie de tabla si lo usas
    }
    var fromDate = document.getElementById('from').value;
    var untilDate = document.getElementById('until').value;

    $('#relation_invoice_advance_table thead').prepend($('#relation_invoice_advance_table thead tr').clone().addClass('filter'));
    $('#relation_invoice_advance_table thead tr.filter th').each(function (index) {
        col = $('#relation_invoice_advance_table thead th').length/2;
        if (index < col - 1) {
            var title = $(this).text(); // Obtiene el nombre de la columna
            $(this).html('<input type="text" class="form-control form-control-sm" placeholder=" ' + title + '" />');
        }
    });
    $('#relation_invoice_advance_table thead tr.filter th input').on('keyup change', function () {
        var index = $(this).parent().index(); // Obtiene el índice de la columna
        var table = $('#relation_invoice_advance_table').DataTable(); // Obtiene la instancia de DataTable
        table
            .column(index)
            .search(this.value) // Busca el valor del input
            .draw(); // Redibuja la tabla
    });

   $('#relation_invoice_advance_table').DataTable({
        order: [0, "asc"],
        colReorder: false,
        dom: '<"top"Bf>rt<"bottom"lip>',
        pageLength: 150,
        buttons: [
            {
                extend: 'excel',
                className: 'btn btn-success',
                text: ' Excel'
            }
        ],
        ajax: {
            method: 'POST',
            data: {
                'from':fromDate,
                'until':untilDate
            },
            url: '/income/relation_invoice_advance_table',
            error: function() {
                $('#relation_invoice_advance_table').waitMe('hide');
                $('.table-responsive').removeClass('loading');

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
            },
            complete: function () {
                $('.table-responsive').removeClass('loading');
            }
        },
        deferRender: true,
        columns: [
            {'data': 'fecha', className: 'text-nowrap'},
            {'data': 'factura' , className: 'text-nowrap'},
            {'data': 'factura_anticipo', className: 'text-nowrap'},
            {'data': 'client' },
            {'data': 'mto_fact_e', className: 'text-end text-nowrap', render: $.fn.dataTable.render.number( ',', '.', 2, '$') },
            {'data': 'mto_iva_e', className: 'text-end text-nowrap', render: $.fn.dataTable.render.number( ',', '.', 2, '$') },
            {'data': 'mto_total_e', className: 'text-end text-nowrap', render: $.fn.dataTable.render.number( ',', '.', 2, '$') },
            {'data': 'monto_aplicado', className: 'text-end text-nowrap', render: $.fn.dataTable.render.number( ',', '.', 2, '$') },
            {'data': 'monto', className: 'text-end text-nowrap', render: $.fn.dataTable.render.number( ',', '.', 2, '$') },
            {'data': 'mtoiva', className: 'text-end text-nowrap', render: $.fn.dataTable.render.number( ',', '.', 2, '$') },
            {'data': 'monto_original', className: 'text-end text-nowrap', render: $.fn.dataTable.render.number( ',', '.', 2, '$') },
            {'data': 'UUID'},
            {'data': 'uid_anticipo'},
            {'data': 'txt_anticipo'}
        ],
        destroy: true, 
        createdRow: function (row, data, dataIndex) {
        },
        initComplete: function () {
            // $('.dt-buttons').addClass('d-none');
            $('.table-responsive').removeClass('loading');
        },
        footerCallback: function (row, data, start, end, display) {

        }
    });
    $('.relation_invoice_advance_table').on('click', function () {
        relation_invoice_advance_table.clear().draw();
        relation_invoice_advance_table.ajax.reload();
        $('#relation_invoice_advance_table').waitMe('hide');
    });
}


async function relation_credit_table(){
    if ($.fn.DataTable.isDataTable('#relation_credit_table')) {
        $('#relation_credit_table').DataTable().destroy();  // Destruye la tabla existente
         $('#relation_credit_table thead .filter').remove(); // Limpia el encabezado
        // $('#relation_credit_table tbody').empty(); // Limpia el cuerpo
        // $('#relation_credit_table tfoot').empty(); // Limpia el pie de tabla si lo usas
    }
    var fromDate = document.getElementById('from2').value;
    var untilDate = document.getElementById('until2').value;

    $('#relation_credit_table thead').prepend($('#relation_credit_table thead tr').clone().addClass('filter'));
    $('#relation_credit_table thead tr.filter th').each(function (index) {
        col = $('#relation_credit_table thead th').length/2;
        if (index < col - 1) {
            var title = $(this).text(); // Obtiene el nombre de la columna
            $(this).html('<input type="text" class="form-control form-control-sm" placeholder=" ' + title + '" />');
        }
    });
    $('#relation_credit_table thead tr.filter th input').on('keyup change', function () {
        var index = $(this).parent().index(); // Obtiene el índice de la columna
        var table = $('#relation_credit_table').DataTable(); // Obtiene la instancia de DataTable
        table
            .column(index)
            .search(this.value) // Busca el valor del input
            .draw(); // Redibuja la tabla
    });

   $('#relation_credit_table').DataTable({
        order: [0, "asc"],
        colReorder: false,
        dom: '<"top"Bf>rt<"bottom"lip>',
        pageLength: 150,
        buttons: [
            {
                extend: 'excel',
                className: 'btn btn-success',
                text: ' Excel'
            }
        ],
        ajax: {
            method: 'POST',
            data: {
                'from':fromDate,
                'until':untilDate
            },
            url: '/income/relation_credit_table',
            error: function() {
                $('#relation_credit_table').waitMe('hide');
                $('.table-responsive').removeClass('loading');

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
            },
            complete: function () {
                $('.table-responsive').removeClass('loading');
            }
        },
        deferRender: true,
        columns: [
            {'data': 'fecha', className: 'word-wrap'},
            {'data': 'factura'},
            {'data': 'factura_anticipo'},
            {'data': 'client'},
            {'data': 'monto_sub', render: $.fn.dataTable.render.number( ',', '.', 2, '$') },
            {'data': 'monto_iva', render: $.fn.dataTable.render.number( ',', '.', 2, '$') },
            {'data': 'monto_aplicado', render: $.fn.dataTable.render.number( ',', '.', 2, '$') },
            {'data': 'monto_original', render: $.fn.dataTable.render.number( ',', '.', 2, '$') },
            {'data': 'UUID'},
            {'data': 'uid_anticipo'},
            {'data': 'txt_anticipo'}
        ],
        destroy: true, 
        createdRow: function (row, data, dataIndex) {
        },
        initComplete: function () {
            // $('.dt-buttons').addClass('d-none');
            $('.table-responsive').removeClass('loading');
        },
        footerCallback: function (row, data, start, end, display) {

        }
    });
    $('.relation_credit_table').on('click', function () {
        relation_credit_table.clear().draw();
        relation_credit_table.ajax.reload();
        $('#relation_credit_table').waitMe('hide');
    });
}



async function cash_sales_table(){
    if ($.fn.DataTable.isDataTable('#cash_sales_table')) {
        $('#cash_sales_table').DataTable().destroy();
        $('#cash_sales_table thead .filter').remove();
    }
    var fromDate = document.getElementById('from').value;
    var untilDate = document.getElementById('until').value;
    var codgas = document.getElementById('codgas').value;

    if (codgas == '') {
        alertify.myAlert(
            `<div class="container text-center text-danger">
                <h4 class="mt-2 text-danger">¡Error!</h4>
            </div>
            <div class="text-dark">
                <p class="text-center">Favor de seleccionar una estación.</p>
            </div>`
        );
        return;
    }

    $('#cash_sales_table thead').prepend($('#cash_sales_table thead tr').clone().addClass('filter'));
    $('#cash_sales_table thead tr.filter th').each(function (index) {
        col = $('#cash_sales_table thead th').length/2;
        if (index < col ) {
            var title = $(this).text(); // Obtiene el nombre de la columna
            $(this).html('<input type="text" class="form-control form-control-sm" placeholder=" ' + title + '" />');
        }
    });
    $('#cash_sales_table thead tr.filter th input').on('keyup change', function () {
        var index = $(this).parent().index(); // Obtiene el índice de la columna
        var table = $('#cash_sales_table').DataTable(); // Obtiene la instancia de DataTable
        table
            .column(index)
            .search(this.value) // Busca el valor del input
            .draw(); // Redibuja la tabla
    });
    var pesos = $.fn.dataTable.render.number(',', '.', 2, '$');
    let cash_sales_table =$('#cash_sales_table').DataTable({
        order: [0, "asc"],
        colReorder: true,
        dom: '<"top"Bf>rt<"bottom"lip>',
        paging: true,
        pageLength: 100,
        buttons: [
            {
                extend: 'excel',
                className: 'btn btn-success',
                text: '<i class="fas fa-file-excel"></i> Excel',
                // 'export' no existe en render.number: Excel recibe el número crudo, no el texto "$1,234.50"
                exportOptions: { orthogonal: 'export' }
            },
        ],
        language: {
            search: 'Buscar:',
            lengthMenu: 'Mostrar _MENU_ renglones',
            info: '_START_–_END_ de _TOTAL_ renglones',
            infoEmpty: '0 renglones',
            infoFiltered: '(filtrados de _MAX_)',
            zeroRecords: 'Ningún renglón coincide con los filtros',
            emptyTable: 'Sin ventas de contado para la estación y fechas elegidas',
            loadingRecords: 'Cargando…',
            paginate: { first: 'Primera', last: 'Última', next: 'Siguiente', previous: 'Anterior' }
        },
        ajax: {
            method: 'POST',
            data: {
                'fromDate':fromDate,
                'untilDate':untilDate,
                'codgas':codgas
            },
            url: '/income/cash_sales_table',
            timeout: 600000, 
            error: function() {
                $('#cash_sales_table').waitMe('hide');
                $('.table-responsive').removeClass('loading');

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
        columns: [
            { data: 'Fecha', name: 'Fecha' },
            { data: 'Gasolinera' },
            { data: 'Turno' },
            { data: 'Dolares', name: 'Dolares', className: 'cs-num', render: pesos },
            // Dolares2 sin "$": no está claro si son dólares o pesos, así que solo lleva separadores
            { data: 'Dolares2', name: 'Dolares2', className: 'cs-num', render: $.fn.dataTable.render.number(',', '.', 2) },
            { data: 'Mn', name: 'Mn', className: 'cs-num', render: pesos },
            { data: 'Morralla', name: 'Morralla', className: 'cs-num', render: pesos },
            { data: 'Cheques', name: 'Cheques', className: 'cs-num', render: pesos },
            { data: 'INTERL - Efectivo', name: 'Interl', className: 'cs-num', render: pesos },
        ],
        deferRender: true,
        // destroy: true,
        createdRow: function (row, data, dataIndex) {
        },
        initComplete: function () {
            $('.table-responsive').removeClass('loading');
            // addStationSummaryRow(dynamicColumns);  // Agregar fila de sumatoria por estación

        },
        // Totales de los renglones que quedan tras el buscador y los filtros; columnas por nombre porque colReorder las mueve
        footerCallback: function () {
            var api = this.api();
            var visibles = { search: 'applied' };
            var filtrado = api.rows(visibles).count() < api.rows().count();
            $(api.column('Fecha:name').footer()).text(filtrado ? 'Total filtrado' : 'Total');
            ['Dolares', 'Dolares2', 'Mn', 'Morralla', 'Cheques', 'Interl'].forEach(function (nombre) {
                var col = api.column(nombre + ':name', visibles);
                var tot = col.data().reduce(function (a, b) { return a + (parseFloat(b) || 0); }, 0);
                var fmt = nombre === 'Dolares2' ? $.fn.dataTable.render.number(',', '.', 2) : pesos;
                $(api.column(nombre + ':name').footer()).text(fmt.display(tot));
            });
        }
    });
}

async function values_report_table(){
    if ($.fn.DataTable.isDataTable('#values_report_table')) {
        $('#values_report_table').DataTable().destroy();
        $('#values_report_table thead .filter').remove();
    }
    var fromDate = document.getElementById('from').value;
    var untilDate = document.getElementById('until').value;
    var codgas = document.getElementById('codgas').value;
    var codVal = $('#codVal').val();
    codVal = codVal ? codVal.join(',') : '';

    $('#values_report_table thead').prepend($('#values_report_table thead tr').clone().addClass('filter'));
    $('#values_report_table thead tr.filter th').each(function (index) {
        col = $('#values_report_table thead th').length/2;
        if (index < col ) {
            var title = $(this).text(); // Obtiene el nombre de la columna
            $(this).html('<input type="text" class="form-control form-control-sm" placeholder=" ' + title + '" />');
        }
    });
    $('#values_report_table thead tr.filter th input').on('keyup change', function () {
        var index = $(this).parent().index(); // Obtiene el índice de la columna
        var table = $('#values_report_table').DataTable(); // Obtiene la instancia de DataTable
        table
            .column(index)
            .search(this.value) // Busca el valor del input
            .draw(); // Redibuja la tabla
    });
    let values_report_table = $('#values_report_table').DataTable({
        order: [1, "asc"],
        colReorder: true,
        dom: '<"top"Bf>rt<"bottom"lip>',
        paging: true,
        pageLength: 100,
        buttons: [
            {
                extend: 'excel',
                className: 'btn btn-success',
                text: '<i class="fas fa-file-excel"></i> Excel',
                // 'export' no existe en render.number: Excel recibe el número crudo, no el texto "$1,234.50"
                exportOptions: { orthogonal: 'export' }
            },
        ],
        language: {
            search: 'Buscar:',
            lengthMenu: 'Mostrar _MENU_ renglones',
            info: '_START_–_END_ de _TOTAL_ renglones',
            infoEmpty: '0 renglones',
            infoFiltered: '(filtrados de _MAX_)',
            zeroRecords: 'Ningún renglón coincide con los filtros',
            emptyTable: 'Sin ingresos para la estación, fechas y valores elegidos',
            loadingRecords: 'Cargando…',
            paginate: { first: 'Primera', last: 'Última', next: 'Siguiente', previous: 'Anterior' }
        },
        ajax: {
            method: 'POST',
            data: {
                'fromDate': fromDate,
                'untilDate': untilDate,
                'codgas': codgas,
                'codVal': codVal
            },
            url: '/income/values_report_table',
            timeout: 600000,
            error: function() {
                $('.table-responsive').removeClass('loading');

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
        columns: [
            { data: 'Estacion', name: 'Estacion' },
            { data: 'Fecha' },
            { data: 'Isla' },
            { data: 'Turno' },
            { data: 'Valor', name: 'Valor' },
            { data: 'Cantidad', name: 'Cantidad', className: 'vr-num', render: $.fn.dataTable.render.number(',', '.', 3) },
            { data: 'Monto', name: 'Monto', className: 'vr-num', render: $.fn.dataTable.render.number(',', '.', 2, '$') },
        ],
        deferRender: true,
        initComplete: function () {
            $('.table-responsive').removeClass('loading');
        },
        // Totales de los renglones que quedan tras el buscador y los filtros por columna
        // Columnas por nombre (no por índice) porque colReorder puede moverlas
        footerCallback: function () {
            var api = this.api();
            var visibles = { search: 'applied' };
            var suma = function (col) {
                return api.column(col, visibles).data().reduce(function (a, b) { return a + (parseFloat(b) || 0); }, 0);
            };
            var filtrado = api.rows(visibles).count() < api.rows().count();
            $(api.column('Estacion:name').footer()).text(filtrado ? 'Total filtrado' : 'Total');

            // Cantidad solo se suma si todos los renglones son del mismo tipo de valor: mezclar tipos no da una cifra con sentido
            var tipos = api.column('Valor:name', visibles).data().unique().count();
            var $cantidad = $(api.column('Cantidad:name').footer());
            if (tipos <= 1) {
                $cantidad.text($.fn.dataTable.render.number(',', '.', 3).display(suma('Cantidad:name'))).removeAttr('title');
            } else {
                $cantidad.text('—').attr('title', 'Hay ' + tipos + ' tipos de valor; filtre uno para sumar la cantidad');
            }
            $(api.column('Monto:name').footer()).text($.fn.dataTable.render.number(',', '.', 2, '$').display(suma('Monto:name')));
        }
    });
}

async function clients_debit_table(){
    if ($.fn.DataTable.isDataTable('#clients_debit_table')) {
        $('#clients_debit_table').DataTable().destroy();
        $('#clients_debit_table thead .filter').remove();

    }
    var status = document.getElementById('status_debit')
        ? document.getElementById('status_debit').value
        : document.getElementById('status').value;

    $('#clients_debit_table thead').prepend($('#clients_debit_table thead tr').clone().addClass('filter'));
    $('#clients_debit_table thead tr.filter th').each(function (index) {
        col = $('#clients_debit_table thead th').length/2;
        if (index < col ) {
            var title = $(this).text(); // Obtiene el nombre de la columna
            $(this).html('<input type="text" class="form-control form-control-sm" placeholder=" ' + title + '" />');
        }
    });
    $('#clients_debit_table thead tr.filter th input').on('keyup change', function () {
        var index = $(this).parent().index(); // Obtiene el índice de la columna
        var table = $('#clients_debit_table').DataTable(); // Obtiene la instancia de DataTable
        table
            .column(index)
            .search(this.value) // Busca el valor del input
            .draw(); // Redibuja la tabla
    });
    let clients_debit_table =$('#clients_debit_table').DataTable({
        order: [0, "asc"],
        colReorder: true,
        dom: '<"top"Bf>rt<"bottom"lip>',
        paging: true,
        pageLength: 100,
        // processing: true,  // Agregar esta línea
        // serverSide: true,  // Agregar esta línea
        buttons: [
            {
                extend: 'excel',
                className: 'btn btn-success',
                text: ' Excel'
            },
        ], 
        ajax: {
            method: 'POST',
            data: {
                'status':status
            },
            url: '/income/clients_debit_table',
            timeout: 600000, 
            error: function() {
                $('#clients_debit_table').waitMe('hide');
                $('.table-responsive').removeClass('loading');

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
        columns: [
            {'data': 'cod'},
            {'data': 'den',className:'text-nowrap'},
            {'data': 'debsdo', render: $.fn.dataTable.render.number( ',', '.', 2, '$'), className:'text-nowrap text-end'},
            {'data': 'status', className:'text-nowrap text-center'},
            {'data': 'dom'},
            {'data': 'rfc'},
            {
                'data': 'cod', orderable: false, searchable: false, className: 'text-nowrap text-center',
                render: function (cod, type, row) {
                    if (type !== 'display') return cod;
                    return '<button type="button" class="btn btn-sm btn-outline-primary btn-client-vehicles" ' +
                           'data-codcli="' + cod + '" data-cliente="' + $('<div>').text(row.den).html() + '" ' +
                           'title="Ver vehículos y saldo"><i class="fas fa-car"></i></button>';
                }
            },

        ],
        deferRender: true,
        // destroy: true, 
        createdRow: function (row, data, dataIndex) {
           
        },
        initComplete: function () {
            $('.table-responsive').removeClass('loading');
            // addStationSummaryRow(dynamicColumns);  // Agregar fila de sumatoria por estación

        },
        footerCallback: function (row, data, start, end, display) {

        }
    });
}

// Tab "Vehículos Crédito" (/income/clients-credit/): límites de litros día/semana/mes y saldos por vehículo
function vehicles_credit_table(){
    var codcli = $('#cliente_vehicles_credit').val();
    if (!codcli) {
        alertify.warning('Selecciona un cliente.');
        return;
    }

    if ($.fn.DataTable.isDataTable('#vehicles_credit_table')) {
        $('#vehicles_credit_table').DataTable().destroy();
    }

    var litros = function (v) {
        var n = parseFloat(v) || 0;
        return n.toLocaleString('es-MX', { maximumFractionDigits: 2 }) + ' L';
    };
    // Límite 0 en ControlGas = sin límite
    var limite = function (v) {
        return (parseFloat(v) || 0) === 0 ? '<span class="text-muted">Sin límite</span>' : litros(v);
    };
    var dinero = $.fn.dataTable.render.number(',', '.', 2, '$').display;

    $('#vehicles_credit_table').DataTable({
        order: [0, 'asc'],
        dom: '<"top"Bf>rt<"bottom"lip>',
        scrollY: '400px',
        scrollX: true,
        scrollCollapse: true,
        paging: false,
        buttons: [{ extend: 'excel', className: 'btn btn-success', text: ' Excel' }],
        ajax: {
            method: 'POST',
            url: routeUrl('income.clients_credit_vehicles'),
            data: { codcli: codcli },
            timeout: 600000,
            error: function () {
                $('.table-responsive').removeClass('loading');
                alertify.error('No se pudieron cargar los vehículos del cliente.');
            },
            beforeSend: function () {
                $('.table-responsive').addClass('loading');
            }
        },
        columns: [
            { data: 'nroveh', className: 'text-end' },
            { data: 'tar' },
            { data: 'plc', render: $.fn.dataTable.render.text() },
            { data: 'den', render: $.fn.dataTable.render.text() },
            {
                data: 'estado', className: 'text-nowrap',
                render: function (v) {
                    var cls = v === 'Habilitado' ? 'bg-success' : (v === 'Suspendido' ? 'bg-danger' : 'bg-secondary');
                    return '<span class="badge ' + cls + '">' + $('<div>').text(v || '').html() + '</span>';
                }
            },
            { data: 'carmax', className: 'text-nowrap text-end', render: limite },
            { data: 'candia', className: 'text-nowrap text-end', render: limite },
            { data: 'cansem', className: 'text-nowrap text-end', render: limite },
            { data: 'canmes', className: 'text-nowrap text-end', render: limite },
            { data: 'acudia', className: 'text-nowrap text-end', render: litros },
            { data: 'acusem', className: 'text-nowrap text-end', render: litros },
            { data: 'acumes', className: 'text-nowrap text-end', render: litros },
            {
                data: 'ultima_carga', className: 'text-nowrap',
                render: function (v) { return v || '<span class="text-danger">Nunca</span>'; }
            },
            { data: 'ultcan', className: 'text-nowrap text-end', render: litros },
            { data: 'debsdo', className: 'text-nowrap text-end', render: dinero },
            {
                data: 'debglo', className: 'text-nowrap text-center',
                render: function (v) { return parseInt(v, 10) === 1 ? 'Sí' : 'No'; }
            },
            { data: 'saldo_global', className: 'text-nowrap text-end', render: dinero },
        ],
        deferRender: true,
        initComplete: function () {
            $('.table-responsive').removeClass('loading');
        },
        footerCallback: function () {
            var api = this.api();
            var suma = function (i) {
                return api.column(i, { search: 'applied' }).data().reduce(function (a, b) { return a + (parseFloat(b) || 0); }, 0);
            };
            [9, 10, 11, 13].forEach(function (i) { $(api.column(i).footer()).html(litros(suma(i))); });
            $(api.column(14).footer()).html(dinero(suma(14)));
        }
    });
}

async function vehicles_debit_table(){
    var codcli = $('#cliente_vehicles_debit').val();
    if (codcli === null || codcli === undefined || codcli === '') return;

    if ($.fn.DataTable.isDataTable('#vehicles_debit_table')) {
        $('#vehicles_debit_table').DataTable().destroy();
        $('#vehicles_debit_table thead .filter').remove();
    }

    $('#vehicles_debit_table thead').prepend($('#vehicles_debit_table thead tr').clone().addClass('filter'));
    $('#vehicles_debit_table thead tr.filter th').each(function (index) {
        if (index < 4) {
            var title = $(this).text(); // Obtiene el nombre de la columna
            $(this).html('<input type="text" class="form-control form-control-sm" placeholder=" ' + title + '" />');
        }
    });
    $('#vehicles_debit_table thead tr.filter th input').on('keyup change', function () {
        var index = $(this).parent().index(); // Obtiene el índice de la columna
        var table = $('#vehicles_debit_table').DataTable(); // Obtiene la instancia de DataTable
        table
            .column(index)
            .search(this.value) // Busca el valor del input
            .draw(); // Redibuja la tabla
    });

    $('#vehicles_debit_table').DataTable({
        order: [0, "asc"],
        colReorder: true,
        dom: '<"top"Bf>rt<"bottom"lip>',
        scrollY: '400px',
        scrollCollapse: true,
        paging: false,
        buttons: [
            {
                extend: 'excel',
                className: 'btn btn-success',
                text: ' Excel'
            },
        ],
        ajax: {
            method: 'POST',
            data: {
                'codcli': codcli
            },
            url: '/income/client_vehicles_balance',
            timeout: 600000,
            error: function() {
                $('.table-responsive').removeClass('loading');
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
        columns: [
            {'data': 'codcli'},
            {'data': 'cliente'},
            {'data': 'tar'},
            {'data': 'den'},
            {'data': 'debsdo', render: $.fn.dataTable.render.number( ',', '.', 2, '$'), className:'text-nowrap text-end'},
            {
                'data': 'debglo', className: 'text-nowrap text-center',
                render: function (v) {
                    return (parseInt(v, 10) === 1) ? 'Sí' : 'No';
                }
            },
            {'data': 'saldo_global', render: $.fn.dataTable.render.number( ',', '.', 2, '$'), className:'text-nowrap text-end'},
            {
                'data': 'ultima_carga', className: 'text-nowrap',
                render: function (v) {
                    return v || '<span class="text-danger">Nunca</span>';
                }
            },
            {
                'data': null, className: 'text-nowrap',
                render: function (row) {
                    if (!row.ultima_carga_serie || !row.ultima_carga_folio) return '';
                    return row.ultima_carga_serie + ' ' + row.ultima_carga_folio;
                }
            },
            {
                'data': 'ultimo_consumo', className: 'text-nowrap',
                render: function (v) {
                    return v || '<span class="text-danger">Nunca</span>';
                }
            },
            {
                'data': null, className: 'text-nowrap',
                render: function (row) {
                    if (!row.ultimo_consumo_serie || !row.ultimo_consumo_folio) return '';
                    return row.ultimo_consumo_serie + ' ' + row.ultimo_consumo_folio;
                }
            },
        ],
        deferRender: true,
        initComplete: function () {
            $('.table-responsive').removeClass('loading');
        },
        footerCallback: function (row, data, start, end, display) {
            var api = this.api();
            var total = api.column(4, { search: 'applied' }).data().reduce(function (a, b) {
                return (parseFloat(a) || 0) + (parseFloat(b) || 0);
            }, 0);
            $(api.column(4).footer()).html(
                $.fn.dataTable.render.number(',', '.', 2, '$').display(total)
            );
        }
    });
}

function debit_dashboard_table(){
    var money = function (v) {
        return '$' + (parseFloat(v) || 0).toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    };

    ['dashboard_saldo_global_negativo_table', 'dashboard_vehiculos_negativos_table', 'dashboard_ultima_carga_table', 'dashboard_factura_global_mal_ligada_table'].forEach(function (id) {
        if ($.fn.DataTable.isDataTable('#' + id)) {
            $('#' + id).DataTable().destroy();
        }
    });

    $('.table-responsive').addClass('loading');

    $.post('/income/debit_dashboard_table', {}, function (json) {
        $('.table-responsive').removeClass('loading');

        var sg = (json && json.saldo_global_negativo) || [];
        $('#count_saldo_global_negativo').text(sg.length);
        $('#dashboard_saldo_global_negativo_table').DataTable({
            data: sg,
            destroy: true,
            order: [[2, 'asc']],
            dom: '<"top"Bf>rt<"bottom"lip>',
            buttons: [{ extend: 'excel', className: 'btn btn-success', text: ' Excel' }],
            columns: [
                { data: 'CodCliente' },
                { data: 'Cliente' },
                { data: 'SaldoGlobal', className: 'text-nowrap text-end', render: $.fn.dataTable.render.number(',', '.', 2, '$') },
            ]
        });

        var vn = (json && json.vehiculos_negativos) || [];
        $('#count_vehiculos_negativos').text(vn.length);
        $('#dashboard_vehiculos_negativos_table').DataTable({
            data: vn,
            destroy: true,
            order: [[4, 'asc']],
            dom: '<"top"Bf>rt<"bottom"lip>',
            buttons: [{ extend: 'excel', className: 'btn btn-success', text: ' Excel' }],
            columns: [
                { data: 'CodCliente' },
                { data: 'Cliente' },
                { data: 'Tarjeta' },
                { data: 'Vehiculo' },
                { data: 'SaldoVehiculo', className: 'text-nowrap text-end', render: $.fn.dataTable.render.number(',', '.', 2, '$') },
            ]
        });

        var uc = (json && json.ultima_carga) || [];
        $('#dashboard_ultima_carga_table').DataTable({
            data: uc,
            destroy: true,
            order: [[4, 'desc']],
            dom: '<"top"Bf>rt<"bottom"lip>',
            scrollY: '400px',
            scrollCollapse: true,
            paging: false,
            buttons: [{ extend: 'excel', className: 'btn btn-success', text: ' Excel' }],
            columns: [
                { data: 'CodCliente' },
                { data: 'Cliente' },
                { data: 'SaldoGlobal', className: 'text-nowrap text-end', render: $.fn.dataTable.render.number(',', '.', 2, '$') },
                { data: 'UltimaCarga', render: function (v) { return v || '<span class="text-danger">Nunca</span>'; } },
                {
                    data: 'DiasSinCargar', className: 'text-nowrap text-end',
                    render: function (v) {
                        if (v === null || v === undefined) return '<span class="text-danger">—</span>';
                        var cls = v > 90 ? 'text-danger fw-bold' : (v > 30 ? 'text-warning' : '');
                        return '<span class="' + cls + '">' + v + '</span>';
                    }
                },
            ]
        });

        var fg = (json && json.factura_global_mal_ligada) || [];
        $('#count_factura_global_mal_ligada').text(new Set(fg.map(function (r) { return r.codcli; })).size);
        $('#dashboard_factura_global_mal_ligada_table').DataTable({
            data: fg,
            destroy: true,
            order: [[6, 'desc']],
            dom: '<"top"Bf>rt<"bottom"lip>',
            scrollY: '400px',
            scrollCollapse: true,
            paging: false,
            buttons: [{ extend: 'excel', className: 'btn btn-success', text: ' Excel' }],
            columns: [
                { data: 'codcli' },
                { data: 'cliente' },
                { data: 'nrotrn' },
                { data: 'nrofac' },
                {
                    data: 'tipo_error', className: 'text-nowrap',
                    render: function (v) {
                        return v === 'Factura Global'
                            ? '<span class="badge bg-danger">Factura Global</span>'
                            : '<span class="badge bg-warning text-dark">Otro cliente</span>';
                    }
                },
                { data: 'ligado_a_cliente', render: function (v) { return v || '<span class="text-muted">—</span>'; } },
                { data: 'fecha_despacho' },
            ]
        });
    }, 'json').fail(function () {
        $('.table-responsive').removeClass('loading');
        alertify.myAlert(
            `<div class="container text-center text-danger">
                <h4 class="mt-2 text-danger">¡Error!</h4>
            </div>
            <div class="text-dark">
                <p class="text-center">No se pudo generar el dashboard. Intentelo nuevamente.</p>
            </div>`
        );
    });
}

$('#dispatches_table_2').DataTable({
    order: [2, "desc"],  // Ordenar por Fecha de Transacción de manera descendente
    scrollY: '400px',
    scrollX: true,
    scrollCollapse: true,
    paging: true,
    dom: '<"top"Bf>rt<"bottom"lip>',
    buttons: [
        { extend: 'excel', className: 'btn btn-success', text: 'Exportar a Excel' }
    ],
    ajax: {
        method: 'POST',
        data: { from: $('#from').val(), until: $('#until').val() },
        url: 'income/datatables_dispatches_invoiced',
        error: function() {
            alert('Error al cargar los datos');
        }
    },
    columns: [
        { data: 'nrofac' },
        { data: 'nrotrn' },
        { data: 'fchtrn' },
        { data: 'cliente' },
        { data: 'islaDen' },
        { data: 'Estacion' },
        { data: 'serie' },
        { data: 'conceptofac' },
        { data: 'monto', render: $.fn.dataTable.render.number(',', '.', 2) }
    ]
});


async function invoice_client_desp(){
    if ($.fn.DataTable.isDataTable('#invoice_client_desp')) {
        $('#invoice_client_desp').DataTable().destroy();
        $('#invoice_client_desp thead .filter').remove();
    }
    const from  = $('#from2').val();
    const until = $('#until2').val();

    $('#invoice_client_desp thead').prepend($('#invoice_client_desp thead tr').clone().addClass('filter'));
    $('#invoice_client_desp thead tr.filter th').each(function (index) {
        const col = $('#invoice_client_desp thead th').length/2;
        if (index < col ) {
            const title = $(this).text();
            $(this).html('<input type="text" class="form-control form-control-sm" placeholder=" '+ title +'" />');
        }
    });
    $('#invoice_client_desp thead tr.filter th input').on('keyup change', function () {
        const index = $(this).parent().index();
        const table = $('#invoice_client_desp').DataTable();
        table.column(index).search(this.value).draw();
    });

    let dt = $('#invoice_client_desp').DataTable({
        order: [2, "desc"], // sigue ordenando por Cliente
        colReorder: true,
        dom: '<"top"Bf>rt<"bottom"lip>',
        pageLength: 100,
        buttons: [
            { extend: 'excel', className: 'btn btn-success', text: ' Excel' }
        ],
        ajax: {
            method: 'POST',
            data: { from, until },
            url: '/income/invoice_client_desp',
            timeout: 600000,
            dataSrc: function(json) {
                if (json.data && json.data.length > 0) {
                    generateClientStatsCards(json.data);
                }
                return json.data;
            },
            error: function() {
                $('#invoice_client_desp').waitMe('hide');
                $('.table-responsive').removeClass('loading');
                $('#client-stats-cards').html(`
                    <div class="col-12 text-center text-muted">
                        <p>No hay datos para mostrar estadísticas</p>
                    </div>
                `);
                alertify.myAlert(`
                    <div class="container text-center text-danger">
                        <h4 class="mt-2 text-danger">¡Error!</h4>
                    </div>
                    <div class="text-dark">
                        <p class="text-center">No existen registros con los parametros dados. Intentelo nuevamente.</p>
                    </div>
                `);
            },
            beforeSend: function() {
                $('.table-responsive').addClass('loading');
                $('#client-stats-cards').html(`
                    <div class="col-12 text-center">
                        <div class="spinner-border text-primary" role="status">
                            <span class="visually-hidden">Cargando...</span>
                        </div>
                        <p class="mt-2">Procesando estadísticas...</p>
                    </div>
                `);
            }
        },
        columns: [
            { data: 'fecha',       className:'text-nowrap' },
            { data: 'codcli',      className:'text-nowrap' },
            { data: 'cliente' },
            { data: 'monto',       render: $.fn.dataTable.render.number(',','.',2) },
            { data: 'metodo_pago' },
            { data: 'estacion' },
            { data: 'factura' }
        ],
        deferRender: true,
        createdRow: function (row, data, dataIndex) {},
        initComplete: function () {
            $('.table-responsive').removeClass('loading');
        },
        footerCallback: function (row, data, start, end, display) {}
    });
}




///////////////////

async function cargarGraficaDesdeController() {
  const response = await fetch('chartcontroller.php');
  const datos = await response.json();

  const estaciones = [...new Set(datos.map(d => d.estacion))].sort();
  const tipos = [...new Set(datos.map(d => d.tipo_combustible))];

  const colores = {
    Magna: 'rgba(75, 192, 192, 0.7)',
    Premium: 'rgba(255, 99, 132, 0.7)',
    Diesel: 'rgba(255, 206, 86, 0.7)'
  };

  const datasets = tipos.map(tipo => ({
    label: tipo,
    backgroundColor: colores[tipo] || 'rgba(150,150,150,0.7)',
    data: estaciones.map(est => {
      const entrada = datos.find(d => d.estacion === est && d.tipo_combustible === tipo);
      return entrada ? parseFloat(entrada.total_venta) : 0;
    })
  }));

  new Chart(document.getElementById('ventasChart'), {
    type: 'bar',
    data: {
      labels: estaciones.map(e => 'Estación ' + e),
      datasets: datasets
    },
    options: {
      responsive: true,
      plugins: {
        title: {
          display: true,
          text: 'Ventas por tipo de combustible por estación'
        },
        legend: {
          position: 'top'
        }
      },
      scales: {
        y: {
          beginAtZero: true,
          title: { display: true, text: 'Monto en MXN' }
        },
        x: {
          title: { display: true, text: 'Estación' }
        }
      }
    }
  });
}

// ── Clientes Crédito ────────────────────────────────────────────────────────

async function clients_credit_table() {
    if ($.fn.DataTable.isDataTable('#clients_credit_table')) {
        $('#clients_credit_table').DataTable().destroy();
        $('#clients_credit_table thead .filter').remove();
    }
    var status = document.getElementById('status_credit').value;

    $('#clients_credit_table thead').prepend($('#clients_credit_table thead tr').clone().addClass('filter'));
    $('#clients_credit_table thead tr.filter th').each(function (index) {
        var col = $('#clients_credit_table thead th').length / 2;
        if (index < col) {
            var title = $(this).text();
            $(this).html('<input type="text" class="form-control form-control-sm" placeholder=" ' + title + '" />');
        }
    });
    $('#clients_credit_table thead tr.filter th input').on('keyup change', function () {
        $('#clients_credit_table').DataTable()
            .column($(this).parent().index())
            .search(this.value).draw();
    });

    $('#clients_credit_table').DataTable({
        order: [[1, 'asc']],
        colReorder: true,
        dom: '<"top"Bf>rt<"bottom"lip>',
        paging: true,
        pageLength: 100,
        buttons: [{ extend: 'excel', className: 'btn btn-success', text: ' Excel' }],
        ajax: {
            method: 'POST',
            data: { 'status': status },
            url: '/income/clients_credit_table',
            timeout: 600000,
            error: function () {
                $('.table-responsive').removeClass('loading');
                alertify.myAlert('<div class="text-center text-danger"><h4>¡Error!</h4><p>No existen registros.</p></div>');
            },
            beforeSend: function () { $('.table-responsive').addClass('loading'); }
        },
        columns: [
            { data: 'cod' },
            { data: 'den', className: 'text-nowrap' },
            { data: 'cresdo', render: $.fn.dataTable.render.number(',', '.', 2, '$'), className: 'text-nowrap text-end' },
            { data: 'mtoasg', render: $.fn.dataTable.render.number(',', '.', 2, '$'), className: 'text-nowrap text-end' },
            { data: 'cndpag', className: 'text-center' },
            { data: 'status', className: 'text-center' },
            { data: 'dom' },
            { data: 'rfc' },
        ],
        deferRender: true,
        initComplete: function () { $('.table-responsive').removeClass('loading'); }
    });
}

// Consumo propio (TG.dbo.clientes_consumo_propio), débito y crédito: la categoría detallada no se muestra, solo "Propio"
function consumo_propio_render(d, type) {
    if (!d) return '';
    if (type !== 'display') return 'Propio';
    return '<span class="badge bg-info text-dark" title="Consumo propio">Propio</span>';
}

// ── Consumos por Cliente, sumatorias (Débito tipval=4 / Crédito tipval=3) ──

async function clients_summary_table(tipo) {
    var tableId = tipo + '_consumos_client_table';
    // Solo sumatorias: el detalle por cliente se ve en el modal (clic en Monto)
    var from    = $('#from_' + tipo).val();
    var until   = $('#until_' + tipo).val();
    var codcli  = parseInt($('#cliente_' + tipo).val(), 10) || 0;
    var empresa = parseInt($('#empresa_' + tipo).val(), 10) || 0;
    var tipval  = tipo === 'debit' ? 4 : 3;
    // Consumo propio (débito y crédito): columna Categoría + filtro incluir/excluir/solo
    var propio  = $('#propio_' + tipo).val() || 'incluir';
    // Índices: 0 Cód, 1 Cliente, 2 Consumo propio, 3 Primer, 4 Último, 5 Despachos, 6 Litros, 7 Monto, 8 Cortes, 9 Diferencia
    var C_DESP = 5, C_LIT = 6, C_MTO = 7, C_COR = 8, C_DIF = 9;

    if ($.fn.DataTable.isDataTable('#' + tableId)) {
        $('#' + tableId).DataTable().destroy();
        $('#' + tableId + ' thead .filter').remove();
    }

    $('#' + tableId + ' thead').prepend($('#' + tableId + ' thead tr').clone().addClass('filter'));
    $('#' + tableId + ' thead tr.filter th').each(function (index) {
        var col = $('#' + tableId + ' thead th').length / 2;
        if (index < col) {
            var title = $(this).text();
            $(this).html('<input type="text" class="form-control form-control-sm" placeholder=" ' + title + '" />');
        }
    });
    $('#' + tableId + ' thead tr.filter th input').on('keyup change', function () {
        $('#' + tableId).DataTable()
            .column($(this).parent().index())
            .search(this.value).draw();
    });

    var fmtMoney = function (v) {
        return '$' + (parseFloat(v) || 0).toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    };
    var sumCol = function (api, idx) {
        return api.column(idx, { search: 'applied' }).data()
            .reduce(function (a, b) { return (parseFloat(a) || 0) + (parseFloat(b) || 0); }, 0);
    };

    $('#' + tableId).DataTable({
        order: [[C_MTO, 'desc']],
        // Clientes cuyos despachos no cuadran con los cortes (p. ej. PUBLICO EN GENERAL débito)
        createdRow: function (tr, row) {
            if (Math.abs(parseFloat(row.Diferencia) || 0) >= 0.01) $(tr).addClass('table-warning');
        },
        colReorder: true,
        dom: '<"top"Bf>rt<"bottom"i>',
        paging: false,
        scrollY: '60vh',
        scrollX: true,
        scrollCollapse: true,
        buttons: [{ extend: 'excel', className: 'btn btn-success', text: ' Excel' }],
        ajax: {
            method: 'POST',
            data: { 'from': from, 'until': until, 'codcli': codcli, 'empresa': empresa, 'tipval': tipval, 'propio': propio },
            url: '/income/clients_dispatches_by_client',
            timeout: 600000,
            error: function () {
                $('.table-responsive').removeClass('loading');
                alertify.myAlert('<div class="text-center text-danger"><h4>¡Error!</h4><p>No existen registros con los parámetros dados.</p></div>');
            },
            beforeSend: function () { $('.table-responsive').addClass('loading'); }
        },
        columns: [
            { data: 'codcli', className: 'col-compact', width: '55px' },
            // El nombre sí parte en varias líneas para que la tabla quepa sin scroll horizontal;
            // las columnas chicas (col-compact) le dejan el resto del ancho
            { data: 'Cliente', className: 'text-wrap' },
        ].concat([{ data: 'Categoria', className: 'col-compact text-center', width: '50px', render: consumo_propio_render }]).concat([
            { data: 'PrimerConsumo',   className: 'col-compact text-center', width: '70px' },
            { data: 'UltimoConsumo',   className: 'col-compact text-center', width: '70px' },
            { data: 'Despachos',       render: $.fn.dataTable.render.number(',', '.', 0, ''), className: 'col-compact text-end', width: '50px' },
            { data: 'Litros',          render: $.fn.dataTable.render.number(',', '.', 3, ''), className: 'text-end' },
            { data: 'Monto', className: 'text-nowrap text-end', render: function (d, type) {
                if (type !== 'display') return d;
                return '<a href="#" class="client-drill" title="Ver despachos">' + fmtMoney(d) + ' <i class="fas fa-list-ul"></i></a>';
            }},
            { data: 'MontoCortes', className: 'text-nowrap text-end', render: function (d, type) {
                return type === 'display' ? fmtMoney(d) : d;
            }},
            { data: 'Diferencia', className: 'text-nowrap text-end', render: function (d, type) {
                if (type !== 'display') return d;
                if (Math.abs(parseFloat(d) || 0) < 0.01) return '<span class="text-muted">$0.00</span>';
                return '<a href="#" class="client-cortes-drill text-danger fw-bold" title="Ver cortes que no cuadran">' + fmtMoney(d) + ' <i class="fas fa-search"></i></a>';
            }},
        ]),
        deferRender: true,
        initComplete: function () { $('.table-responsive').removeClass('loading'); },
        footerCallback: function () {
            var api = this.api();
            var desp = sumCol(api, C_DESP), lit = sumCol(api, C_LIT), mto = sumCol(api, C_MTO), cor = sumCol(api, C_COR), dif = sumCol(api, C_DIF);
            $(api.column(C_DESP).footer()).html(desp.toLocaleString('es-MX'));
            $(api.column(C_LIT).footer()).html(lit.toLocaleString('es-MX', { minimumFractionDigits: 3, maximumFractionDigits: 3 }));
            $(api.column(C_MTO).footer()).html(fmtMoney(mto));
            $(api.column(C_COR).footer()).html(fmtMoney(cor));
            $(api.column(C_DIF).footer()).html(fmtMoney(dif));
            $('#sum_clientes_client_' + tipo).text(api.rows({ search: 'applied' }).count().toLocaleString('es-MX'));
            $('#sum_despachos_consumos_' + tipo).text(desp.toLocaleString('es-MX'));
            $('#sum_litros_consumos_' + tipo).text(lit.toLocaleString('es-MX', { minimumFractionDigits: 3, maximumFractionDigits: 3 }));
            $('#sum_monto_consumos_' + tipo).text(fmtMoney(mto));
            var propioMto = api.rows({ search: 'applied' }).data().toArray()
                .reduce(function (a, r) { return r.Categoria ? a + (parseFloat(r.Monto) || 0) : a; }, 0);
            $('#sum_propio_client_' + tipo).text(fmtMoney(propioMto));
            // Clientes en amarillo (Diferencia ≠ 0), para la leyenda del encabezado
            var noCuadran = api.rows({ search: 'applied' }).data().toArray()
                .filter(function (r) { return Math.abs(parseFloat(r.Diferencia) || 0) >= 0.01; }).length;
            $('#nocuadran_' + tipo).text(noCuadran.toLocaleString('es-MX'));
        }
    });
}

// ── Botón "Ver solo con diferencia" del Resumen por cliente (débito y crédito) ──
var soloDiferencia = { debit: false, credit: false };

$.fn.dataTable.ext.search.push(function (settings, searchData, dataIndex, row) {
    var m = /^(debit|credit)_consumos_client_table$/.exec(settings.nTable.id);
    if (!m || !soloDiferencia[m[1]]) return true;
    return Math.abs(parseFloat(row && row.Diferencia) || 0) >= 0.01;
});

$(document).on('click', '.btn-solo-dif', function () {
    var tipo = $(this).data('tipo');
    var activo = soloDiferencia[tipo] = !soloDiferencia[tipo];
    $(this).toggleClass('btn-warning', activo).toggleClass('btn-outline-warning', !activo)
        .attr('aria-pressed', activo ? 'true' : 'false')
        .find('span').text(activo ? 'Ver todos' : 'Ver solo con diferencia');
    var tableId = '#' + tipo + '_consumos_client_table';
    if ($.fn.DataTable.isDataTable(tableId)) $(tableId).DataTable().draw();
});

// ── Catálogo de consumo propio (débito y crédito): ver, quitar y clasificar nuevos ──

var cpSeleccionado = null;
var cpEsc = function (t) { return $('<div>').text(t == null ? '' : t).html(); };

function cp_cargar() {
    $.post('/income/consumo_propio_list', {}, function (json) {
        var rows = (json && json.data) || [];
        if ($.fn.DataTable.isDataTable('#cp_tabla')) $('#cp_tabla').DataTable().destroy();
        $('#cp_tabla tbody').html(rows.map(function (r) {
            return '<tr><td>' + r.codcli + '</td><td>' + cpEsc(r.cliente) + '</td>' +
                '<td>' + (parseInt(r.tipval, 10) === 3 ? 'Crédito' : 'Débito') + '</td>' +
                '<td>' + cpEsc(r.categoria) + '</td><td>' + cpEsc(r.alta) + '</td>' +
                '<td class="text-end"><button type="button" class="btn btn-sm btn-outline-danger cp-quitar" data-codcli="' + r.codcli + '" title="Quitar clasificación"><i class="fas fa-times"></i></button></td></tr>';
        }).join(''));
        $('#cp_tabla').DataTable({
            paging: false, scrollY: '40vh', scrollCollapse: true, order: [[2, 'asc'], [3, 'asc']],
            dom: '<"top"f>rt<"bottom"i>',
            language: { search: 'Filtrar:', info: '_TOTAL_ clasificados', infoEmpty: 'Sin clasificados', emptyTable: 'Sin clientes clasificados' }
        });
        var cats = {};
        rows.forEach(function (r) { cats[r.categoria] = 1; });
        $('#cp_categorias').html(Object.keys(cats).map(function (c) { return '<option value="' + cpEsc(c) + '">'; }).join(''));
    }, 'json');
}

function cp_reset_seleccion() {
    cpSeleccionado = null;
    $('#cp_buscar').val('');
    $('#cp_categoria').val('');
    $('#cp_resultados').empty();
    $('#cp_guardar').prop('disabled', true);
    $('#cp_seleccion').text('Ningún cliente seleccionado.');
}

$(document).on('click', '.btn-consumo-propio-catalogo', function () {
    cp_reset_seleccion();
    $('#modal_consumo_propio').modal('show');
    cp_cargar();
});

var cpTimer = null;
$(document).on('input', '#cp_buscar', function () {
    var q = $(this).val().trim();
    clearTimeout(cpTimer);
    cpSeleccionado = null;
    $('#cp_guardar').prop('disabled', true);
    $('#cp_seleccion').text('Ningún cliente seleccionado.');
    if (q.length < 2) { $('#cp_resultados').empty(); return; }
    cpTimer = setTimeout(function () {
        $.post('/income/consumo_propio_search', { q: q }, function (json) {
            var rows = (json && json.data) || [];
            $('#cp_resultados').html(rows.length ? rows.map(function (r) {
                return '<button type="button" class="list-group-item list-group-item-action py-1 cp-elegir" data-cod="' + r.cod + '" data-den="' + cpEsc(r.den) + '">' +
                    '<small class="text-muted">' + r.cod + ' · ' + (parseInt(r.tipval, 10) === 3 ? 'Crédito' : 'Débito') + '</small> ' + cpEsc(r.den) + '</button>';
            }).join('') : '<div class="list-group-item py-1 text-muted">Sin coincidencias (o ya están clasificados).</div>');
        }, 'json');
    }, 300);
});

$(document).on('click', '.cp-elegir', function () {
    cpSeleccionado = parseInt($(this).data('cod'), 10);
    $('#cp_buscar').val($(this).data('den'));
    $('#cp_resultados').empty();
    $('#cp_seleccion').text('Seleccionado: ' + cpSeleccionado + ' — ' + $(this).data('den'));
    $('#cp_guardar').prop('disabled', false);
    $('#cp_categoria').trigger('focus');
});

$(document).on('click', '#cp_guardar', function () {
    var categoria = $('#cp_categoria').val().trim();
    if (!cpSeleccionado || !categoria) {
        alertify.error('Selecciona un cliente y escribe la categoría.');
        return;
    }
    $.post('/income/consumo_propio_save', { codcli: cpSeleccionado, categoria: categoria }, function (json) {
        if (json && json.status === 'ok') {
            alertify.success('Cliente clasificado. Vuelve a consultar el reporte para ver el cambio.');
            cp_reset_seleccion();
            cp_cargar();
        } else {
            alertify.error((json && json.message) || 'No se pudo clasificar.');
        }
    }, 'json').fail(function () { alertify.error('Error al guardar.'); });
});

$(document).on('click', '.cp-quitar', function () {
    var codcli = $(this).data('codcli');
    if (!confirm('¿Quitar la clasificación de consumo propio del cliente ' + codcli + '?')) return;
    $.post('/income/consumo_propio_remove', { codcli: codcli }, function (json) {
        if (json && json.status === 'ok') {
            alertify.success('Clasificación quitada. Vuelve a consultar el reporte para ver el cambio.');
            cp_cargar();
        } else {
            alertify.error((json && json.message) || 'No se pudo quitar.');
        }
    }, 'json').fail(function () { alertify.error('Error al quitar.'); });
});

// Drill-down: despachos del cliente con la razón social del filtro
$(document).on('click', '#debit_consumos_client_table .client-drill, #credit_consumos_client_table .client-drill', function (e) {
    e.preventDefault();
    var tipo = $(this).closest('table').attr('id').indexOf('debit') === 0 ? 'debit' : 'credit';
    var row  = $('#' + tipo + '_consumos_client_table').DataTable().row($(this).closest('tr')).data();
    if (row) {
        edo_consumos_modal(row.codcli, row.Cliente, $('#from_' + tipo).val(), $('#until_' + tipo).val(),
            tipo === 'debit' ? 4 : 3, parseInt($('#empresa_' + tipo).val(), 10) || 0);
    }
});

// Drill-down de la diferencia: cortes (estación + fecha de corte + turno) donde despachos ≠ ValesR
$(document).on('click', '#debit_consumos_client_table .client-cortes-drill, #credit_consumos_client_table .client-cortes-drill', function (e) {
    e.preventDefault();
    var tipo = $(this).closest('table').attr('id').indexOf('debit') === 0 ? 'debit' : 'credit';
    var row  = $('#' + tipo + '_consumos_client_table').DataTable().row($(this).closest('tr')).data();
    if (row) cortes_diff_modal(tipo, row.codcli, row.Cliente);
});

// Modal "Cortes que no cuadran" con 3 tabs (mismos que el modal de Conciliación crédito):
// 1) cortes con diferencia, 2) despachos y su factura, 3) cada despacho contra su vale del corte (ValesR).
// Las tres tablas son DataTables (buscador, Excel y totales de las filas filtradas).
var CC_ESTADO_CLASE = {
    'Cuadra': 'bg-success', 'Facturado': 'bg-success',
    'Despacho sin vale': 'bg-danger', 'Vale sin despacho': 'bg-danger', 'Sin factura': 'bg-danger',
    'Factura cancelada': 'bg-danger', 'Factura no encontrada': 'bg-danger', 'Despacho de otro cliente': 'bg-danger',
    'Monto distinto': 'bg-warning text-dark', 'Vale duplicado': 'bg-warning text-dark', 'Facturado después': 'bg-warning text-dark',
    'Pagado con tarjeta bancaria': 'bg-secondary'
};
var CC_OK = { 'Cuadra': 1, 'Facturado': 1, 'Pagado con tarjeta bancaria': 1, 'Facturado después': 1 };
var ccVales = [];
var ccTitulo = '';

function cc_esc(v) { return $('<div>').text(v == null ? '' : String(v)).html(); }
function cc_money(v) { return '$' + (parseFloat(v) || 0).toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
function cc_lit(v) { return v === null || v === undefined || v === '' ? '' : (parseFloat(v) || 0).toLocaleString('es-MX', { minimumFractionDigits: 3, maximumFractionDigits: 3 }); }
function cc_badge(e) { return '<span class="badge ' + (CC_ESTADO_CLASE[e] || 'bg-secondary') + '">' + cc_esc(e) + '</span>'; }
function cc_turno(t) { return t === null || t === undefined || t === '' ? '' : String(parseInt(t, 10)).charAt(0); }

// Renders para DataTables: texto plano al buscar/exportar, formato al mostrar
var ccR = {
    txt:   function (d, t) { return t === 'display' ? cc_esc(d) : d; },
    money: function (d, t) { return t === 'display' ? cc_money(d) : (parseFloat(d) || 0); },
    lit:   function (d, t) { return t === 'display' ? cc_lit(d) : (d === null ? '' : parseFloat(d) || 0); },
    dif:   function (d, t) {
        if (t !== 'display') return parseFloat(d) || 0;
        var v = parseFloat(d) || 0;
        return '<span class="' + (Math.abs(v) >= 0.01 ? 'text-danger fw-bold' : 'text-muted') + '">' + cc_money(v) + '</span>';
    },
    estado: function (d, t) { return t === 'display' ? cc_badge(d) : d; },
    turno: function (d, t) { return cc_turno(d); }
};

// Mensaje dentro de la tabla (cargando / sin datos / error) sin DataTables
function cc_msg(sel, cols, html) {
    if ($.fn.DataTable.isDataTable(sel)) $(sel).DataTable().clear().destroy();
    $(sel + ' tbody').html('<tr><td colspan="' + cols + '" class="text-center py-3">' + html + '</td></tr>');
    $(sel + ' tfoot').html('<tr>' + new Array(cols + 1).join('<th></th>') + '</tr>');
}

// Crea la DataTable. sumas: { índiceColumna: 'money' | 'lit' | 'int' } que se totalizan con las filas filtradas.
function cc_tabla(sel, rows, columns, sumas, nombre, filaMal) {
    if ($.fn.DataTable.isDataTable(sel)) $(sel).DataTable().clear().destroy();
    $(sel + ' tbody').empty();
    $(sel + ' tfoot').html('<tr>' + new Array(columns.length + 1).join('<th></th>') + '</tr>');
    $(sel).DataTable({
        data: rows,
        columns: columns,
        order: [],
        paging: false,
        info: true,
        autoWidth: false,
        dom: '<"d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2"Bf>t<"small text-muted mt-1"i>',
        buttons: [{ extend: 'excel', className: 'btn btn-sm btn-success', text: '<i class="fas fa-file-excel"></i> Excel',
                    title: nombre + ' — ' + ccTitulo, footer: true }],
        language: {
            search: 'Buscar:', zeroRecords: 'Sin coincidencias', emptyTable: 'Sin datos',
            info: '_TOTAL_ renglones', infoEmpty: '0 renglones', infoFiltered: '(de _MAX_)'
        },
        createdRow: function (tr, r) { if (filaMal && filaMal(r)) $(tr).addClass('cc-mal'); },
        footerCallback: function () {
            var api = this.api();
            $(api.column(0).footer()).html('Total');
            Object.keys(sumas).forEach(function (i) {
                var tot = api.column(i, { search: 'applied' }).data()
                    .reduce(function (a, b) { return a + (parseFloat(b) || 0); }, 0);
                var f = sumas[i];
                $(api.column(i).footer()).html(f === 'money' ? cc_money(tot) : f === 'lit' ? cc_lit(tot) : tot.toLocaleString('es-MX'))
                    .addClass('text-end');
            });
        }
    });
}

// Chips por estado: cuántos renglones y cuánto monto hay en cada uno (los que no cuadran primero)
function cc_chips(sel, rows, campoMonto) {
    var g = {};
    rows.forEach(function (r) {
        g[r.estado] = g[r.estado] || { n: 0, m: 0 };
        g[r.estado].n++;
        g[r.estado].m += parseFloat(r[campoMonto]) || 0;
    });
    $(sel).html(Object.keys(g).sort(function (a, b) {
        return ((CC_OK[a] ? 1 : 0) - (CC_OK[b] ? 1 : 0)) || (g[b].n - g[a].n);
    }).map(function (k) {
        return '<span class="cc-chip">' + cc_badge(k) + ' <b>' + g[k].n.toLocaleString('es-MX') + '</b> · ' + cc_money(g[k].m) + '</span>';
    }).join(''));
}

function cc_pintar_vales() {
    if (ccPend.vales) return; // aún no consultada: se queda el botón "Consultar"
    var solo = $('#cc_solo_mal').is(':checked');
    var rows = solo ? ccVales.filter(function (r) { return !CC_OK[r.estado]; }) : ccVales;
    if (!rows.length) {
        cc_msg('#cc_tabla_vales', 13, solo && ccVales.length ? 'Todos los despachos cuadran con su vale.' : 'Sin despachos ni vales en el periodo.');
        return;
    }
    cc_tabla('#cc_tabla_vales', rows, [
        { data: 'estacion', render: ccR.txt },
        { data: 'despacho', render: ccR.txt },
        { data: 'fecha', className: 'text-nowrap', render: ccR.txt },
        { data: 'hora', render: ccR.txt },
        { data: 'turno_despacho', className: 'text-center', render: ccR.txt },
        { data: 'producto', render: ccR.txt },
        { data: 'litros', className: 'text-end', render: ccR.lit },
        { data: 'monto_despacho', className: 'text-end', render: ccR.money },
        { data: 'cliente_despacho', render: ccR.txt },
        { data: 'turno_vale', className: 'text-center', render: ccR.txt },
        { data: 'monto_vale', className: 'text-end', render: ccR.money },
        { data: 'diferencia', className: 'text-end', render: ccR.dif },
        { data: 'estado', render: ccR.estado }
    ], { 6: 'lit', 7: 'money', 10: 'money', 11: 'money' }, 'Despachos vs corte', function (r) { return !CC_OK[r.estado]; });
}
$(document).on('change', '#cc_solo_mal', cc_pintar_vales);

var ccDesp = [];
var ccCorrida = 0; // id de la última apertura del modal "Cortes que no cuadran" (descarta respuestas viejas)
var ccPend = { desp: false, vales: false }; // pestañas aún sin consultar (esperan el botón "Consultar")
var ccCargar = {};  // funciones que consultan cada pestaña pesada del modal, la última vez que se abrió

// Botón "Consultar" de las pestañas pesadas del modal "Cortes que no cuadran"
function cc_consultar(tab) {
    if (ccCargar[tab]) ccCargar[tab]();
}
function cc_pintar_desp() {
    if (ccPend.desp) return; // aún no consultada: se queda el botón "Consultar"
    var solo = $('#cc_solo_mal_desp').is(':checked');
    var rows = solo ? ccDesp.filter(function (r) { return !CC_OK[r.estado]; }) : ccDesp;
    if (!rows.length) {
        cc_msg('#cc_tabla_desp', 13, solo && ccDesp.length
            ? 'Todos los despachos están facturados correctamente (' + ccDesp.length.toLocaleString('es-MX') + ').'
            : 'Sin despachos en el periodo.');
        return;
    }
    cc_tabla('#cc_tabla_desp', rows, [
        { data: 'estacion', render: ccR.txt },
        { data: 'despacho', render: ccR.txt },
        { data: 'fecha', className: 'text-nowrap', render: ccR.txt },
        { data: 'hora', render: ccR.txt },
        { data: 'turno', className: 'text-center', render: ccR.txt },
        { data: 'producto', render: ccR.txt },
        { data: 'litros', className: 'text-end', render: ccR.lit },
        { data: 'monto', className: 'text-end', render: ccR.money },
        { data: 'factura', className: 'text-nowrap', render: ccR.txt },
        { data: 'emitida_en', render: ccR.txt },
        { data: 'fecha_factura', className: 'text-nowrap', render: ccR.txt },
        { data: 'estado', render: ccR.estado },
        { data: 'uuid', className: 'small text-muted', render: ccR.txt }
    ], { 6: 'lit', 7: 'money' }, 'Despachos y factura', function (r) { return !CC_OK[r.estado]; });
}
$(document).on('change', '#cc_solo_mal_desp', cc_pintar_desp);

// Ajusta anchos al cambiar de tab (DataTables no mide bien columnas ocultas)
$(document).on('shown.bs.tab', '#modal_cortes_cli [data-bs-toggle="tab"]', function () {
    $.fn.dataTable.tables({ visible: true, api: true }).columns.adjust();
});

function cortes_diff_modal(tipo, codcli, cliente) {
    var from  = $('#from_' + tipo).val();
    var until = $('#until_' + tipo).val();
    var datos = {
        codcli: codcli, from: from, until: until,
        tipval: tipo === 'debit' ? 4 : 3,
        empresa: parseInt($('#empresa_' + tipo).val(), 10) || 0
    };
    var cargando = '<i class="fas fa-spinner fa-spin"></i> Cargando…';
    var error = '<span class="text-danger">Error al consultar.</span>';

    ccTitulo = cliente + ' (' + from + ' a ' + until + ')';
    $('#cc_titulo').html('Cortes que no cuadran — ' + cc_esc(cliente) + ' <small class="text-muted">(' + cc_esc(from) + ' → ' + cc_esc(until) + ')</small>');
    $('#cc_cnt_cortes, #cc_cnt_desp, #cc_cnt_vales').text('–').removeClass('bg-danger bg-success').addClass('bg-secondary');
    $('#cc_chips_desp, #cc_chips_vales').empty();
    // Ninguna pestaña se consulta sola: cada una se pide con su botón "Consultar"
    var boton = function (tab) {
        return '<div class="text-muted mb-2">Esta consulta es pesada: se ejecuta solo cuando la pides.</div>' +
               '<button type="button" class="btn btn-sm btn-primary" onclick="cc_consultar(\'' + tab + '\')">' +
               '<i class="fas fa-search"></i> Consultar</button>';
    };
    cc_msg('#cc_tabla_cortes', 7, boton('cortes'));
    cc_msg('#cc_tabla_desp', 13, boton('desp'));
    cc_msg('#cc_tabla_vales', 13, boton('vales'));
    ccPend = { cortes: true, desp: true, vales: true };
    ccVales = [];
    ccDesp = [];
    bootstrap.Tab.getOrCreateInstance(document.querySelector('#modal_cortes_cli [data-bs-target="#cc_pane_cortes"]')).show();
    $('#modal_cortes_cli').modal('show');

    var contador = function (sel, n, malos) {
        $(sel).text(n.toLocaleString('es-MX')).removeClass('bg-secondary bg-danger bg-success').addClass(malos ? 'bg-danger' : 'bg-success');
    };

    // Al abrir el modal no se consulta nada: cada pestaña corre con su botón "Consultar" (antes las 3
    // salían juntas: ocupaban 3 procesos php-cgi del servidor y una lenta dejaba en cola a todos los
    // usuarios, 2026-12-03). Si se abre otro cliente mientras una consulta sigue en vuelo, su
    // respuesta se descarta.
    var corrida = ++ccCorrida;
    var vigente = function () { return corrida === ccCorrida; };

    // Tab 3: cada despacho contra su vale del corte
    ccCargar.vales = function () {
        if (!vigente()) return;
        ccPend.vales = false;
        cc_msg('#cc_tabla_vales', 13, cargando);
        $.post(routeUrl('income.clients_dispatches_vs_cuts'), datos, function (json) {
            if (!vigente()) return;
            ccVales = (json && json.data) || [];
            var malos = ccVales.filter(function (r) { return !CC_OK[r.estado]; }).length;
            contador('#cc_cnt_vales', malos, malos > 0);
            cc_chips('#cc_chips_vales', ccVales, 'diferencia');
            cc_pintar_vales();
        }, 'json').fail(function () { if (vigente()) { ccPend.vales = true; cc_msg('#cc_tabla_vales', 13, error + '<div class="mt-2">' + boton('vales') + '</div>'); } });
    };

    // Tab 2: despachos y su factura (por default solo los que tienen algo mal)
    ccCargar.desp = function () {
        if (!vigente()) return;
        ccPend.desp = false;
        cc_msg('#cc_tabla_desp', 13, cargando);
        $.post(routeUrl('income.clients_dispatches_invoice'), datos, function (json) {
            if (!vigente()) return;
            ccDesp = (json && json.data) || [];
            var malos = ccDesp.filter(function (r) { return !CC_OK[r.estado]; }).length;
            contador('#cc_cnt_desp', malos, malos > 0);
            cc_chips('#cc_chips_desp', ccDesp, 'monto');
            cc_pintar_desp();
        }, 'json').fail(function () { if (vigente()) { ccPend.desp = true; cc_msg('#cc_tabla_desp', 13, error + '<div class="mt-2">' + boton('desp') + '</div>'); } });
    };

    // Tab 1: cortes con diferencia
    ccCargar.cortes = function () {
    if (!vigente()) return;
    ccPend.cortes = false;
    cc_msg('#cc_tabla_cortes', 7, cargando);
    $.post('/income/clients_cortes_diff', datos, function (json) {
        if (!vigente()) return;
        var rows = (json && json.data) || [];
        contador('#cc_cnt_cortes', rows.length, rows.length > 0);
        if (!rows.length) {
            cc_msg('#cc_tabla_cortes', 7, 'Todos los cortes cuadran por fecha de corte; la diferencia viene de despachos cuya fecha de corte cae fuera del periodo.');
            return;
        }
        cc_tabla('#cc_tabla_cortes', rows, [
            { data: 'FechaCorte', className: 'text-nowrap', render: ccR.txt },
            { data: 'Turno', className: 'text-center', render: ccR.turno },
            { data: 'Estacion', render: ccR.txt },
            { data: 'Despachos', className: 'text-end' },
            { data: 'Monto', className: 'text-end', render: ccR.money },
            { data: 'MontoCortes', className: 'text-end', render: ccR.money },
            { data: 'Diferencia', className: 'text-end', render: ccR.dif }
        ], { 3: 'int', 4: 'money', 5: 'money', 6: 'money' }, 'Cortes que no cuadran');
    }, 'json').fail(function () { if (vigente()) { ccPend.cortes = true; cc_msg('#cc_tabla_cortes', 7, error + '<div class="mt-2">' + boton('cortes') + '</div>'); } });
    };
}

// ── Estado de Cuenta por Cliente (Débito / Crédito) ─────────────────────────

async function account_statement_table(tipo) {
    var sfx     = tipo === 'debit' ? 'debit' : 'credit';
    var from    = $('#from_edo_' + sfx).val();
    var until   = $('#until_edo_' + sfx).val();
    var codcli  = $('#cliente_edo_' + sfx).val();

    if (codcli === null || codcli === undefined || codcli === '') {
        alertify.myAlert('<div class="text-center text-warning"><h5>Selecciona un cliente</h5><p>Debes elegir un cliente (o "Todos") antes de consultar.</p></div>');
        return;
    }

    var allMode = codcli === '0';
    var tableId = 'edo_' + sfx + (allMode ? '_summary_table' : '_table');

    // Alternar entre la tabla de detalle y la de resumen
    $('#edo_' + sfx + '_detail_card').toggle(!allMode);
    $('#edo_' + sfx + '_summary_card').toggle(allMode);
    if (allMode) { $('#summary_edo_' + sfx).hide(); }

    if ($.fn.DataTable.isDataTable('#' + tableId)) {
        $('#' + tableId).DataTable().destroy();
        $('#' + tableId + ' thead .filter').remove();
    }

    $('#' + tableId + ' thead').prepend($('#' + tableId + ' thead tr').clone().addClass('filter'));
    $('#' + tableId + ' thead tr.filter th').each(function (index) {
        var col = $('#' + tableId + ' thead th').length / 2;
        if (index < col) {
            var title = $(this).text();
            $(this).html('<input type="text" class="form-control form-control-sm" placeholder=" ' + title + '" />');
        }
    });
    $('#' + tableId + ' thead tr.filter th input').on('keyup change', function () {
        $('#' + tableId).DataTable()
            .column($(this).parent().index())
            .search(this.value).draw();
    });

    var fmtMoney = function (v) {
        return '$' + (parseFloat(v) || 0).toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    };

    var columnsCredit = [
        { data: 'Fecha',        className: 'text-center' },
        { data: 'Vencimiento',  className: 'text-center' },
        { data: 'Movimiento',   className: 'text-nowrap' },
        { data: 'Documento',    className: 'text-nowrap' },
        { data: 'Estacion',     className: 'text-nowrap' },
        { data: 'Importe',      render: $.fn.dataTable.render.number(',', '.', 2, '$'), className: 'text-nowrap text-end' },
        { data: 'Pendiente',    render: $.fn.dataTable.render.number(',', '.', 2, '$'), className: 'text-nowrap text-end' },
        { data: 'Estatus',      className: 'text-center' },
        { data: 'SaldoCorrido', render: $.fn.dataTable.render.number(',', '.', 2, '$'), className: 'text-nowrap text-end' },
    ];
    // Detalle débito: importe con formato; vacío cuando es 0 (cada renglón es anticipo o consumo, no ambos)
    var montoOVacio = function (d, type) {
        if (type !== 'display') return d;
        var n = parseFloat(d) || 0;
        return n ? $.fn.dataTable.render.number(',', '.', 2, '$').display(n) : '';
    };
    var columnsDebit = [
        { data: 'Fecha',        className: 'text-center' },
        { data: 'Movimiento',   className: 'text-nowrap' },
        { data: 'Detalle',      className: 'text-nowrap' },
        { data: 'Estacion',     className: 'text-nowrap' },
        { data: 'Anticipo',     name: 'anticipo',     render: montoOVacio, className: 'text-nowrap text-end' },
        { data: 'Bonificacion', name: 'bonificacion', render: montoOVacio, className: 'text-nowrap text-end' },
        { data: 'Consumo',      name: 'consumo',      render: montoOVacio, className: 'text-nowrap text-end' },
        { data: 'SaldoCorrido', render: $.fn.dataTable.render.number(',', '.', 2, '$'), className: 'text-nowrap text-end' },
    ];
    // Monto clicable que abre el drill-down (solo si hay importe)
    var drillRender = function (drill) {
        var numFmt = $.fn.dataTable.render.number(',', '.', 2, '$');
        return function (d, type) {
            if (type !== 'display') return d;
            var f = numFmt.display(d);
            if (!parseFloat(d)) return f;
            return '<a href="#" class="edo-drill" data-drill="' + drill + '" title="Ver detalle">' + f + ' <i class="fas fa-list-ul"></i></a>';
        };
    };
    var columnsSummaryCredit = [
        { data: 'CodCliente' },
        { data: 'Cliente',      className: 'text-nowrap' },
        { data: 'SaldoInicial', render: $.fn.dataTable.render.number(',', '.', 2, '$'), className: 'text-nowrap text-end' },
        { data: 'Cargos',       render: drillRender('cargos'),   className: 'text-nowrap text-end' },
        { data: 'Consumos',     render: drillRender('consumos'), className: 'text-nowrap text-end' },
        { data: 'Abonos',       render: drillRender('abonos'),   className: 'text-nowrap text-end' },
        { data: 'Diferencia',   render: $.fn.dataTable.render.number(',', '.', 2, '$'), className: 'text-nowrap text-end' },
        { data: 'SaldoFinal',   render: $.fn.dataTable.render.number(',', '.', 2, '$'), className: 'text-nowrap text-end' },
        { data: 'SaldoSistema', render: $.fn.dataTable.render.number(',', '.', 2, '$'), className: 'text-nowrap text-end' },
        { data: 'PorVencer',    render: $.fn.dataTable.render.number(',', '.', 2, '$'), className: 'text-nowrap text-end' },
        { data: 'Vencido',      render: drillRender('vencido'), className: 'text-nowrap text-end' },
    ];
    var columnsSummaryDebit = [
        { data: 'CodCliente' },
        { data: 'Cliente',        className: 'text-nowrap' },
        { data: 'Anticipos',      render: drillRender('anticipos'), className: 'text-nowrap text-end' },
        { data: 'Bonificaciones', render: $.fn.dataTable.render.number(',', '.', 2, '$'), className: 'text-nowrap text-end' },
        { data: 'Consumos',       render: drillRender('consumos'),  className: 'text-nowrap text-end' },
        { data: 'Diferencia',     render: $.fn.dataTable.render.number(',', '.', 2, '$'), className: 'text-nowrap text-end' },
        { data: 'SaldoSistema',   render: $.fn.dataTable.render.number(',', '.', 2, '$'), className: 'text-nowrap text-end' },
        { data: 'SaldoVehiculos', render: $.fn.dataTable.render.number(',', '.', 2, '$'), className: 'text-nowrap text-end' },
    ];

    var columns;
    if (allMode) {
        columns = tipo === 'debit' ? columnsSummaryDebit : columnsSummaryCredit;
    } else {
        columns = tipo === 'debit' ? columnsDebit : columnsCredit;
    }
    // Columnas de dinero a totalizar en el pie (solo modo resumen)
    var moneyCols = tipo === 'debit' ? [2, 3, 4, 5, 6, 7] : [2, 3, 4, 5, 6, 7, 8, 9, 10];

    // Detalle débito: botones de filtro por tipo de movimiento junto al Excel.
    // Se combinan (cualquiera activo = muestra esos tipos); sin ninguno activo se ve todo.
    // Usan ext.search, así que los totales del pie (search: 'applied') los respetan.
    var edoButtons = [{ extend: 'excel', className: 'btn btn-success', text: ' Excel' }];
    if (!allMode && tipo === 'debit') {
        if (window._edoDebitTipoFiltro) {
            var posPrev = $.fn.dataTable.ext.search.indexOf(window._edoDebitTipoFiltro);
            if (posPrev >= 0) { $.fn.dataTable.ext.search.splice(posPrev, 1); }
        }
        var tiposActivos = {};
        window._edoDebitTipoFiltro = function (settings, data, dataIndex, rowData) {
            if (settings.nTable.id !== 'edo_debit_table') return true;
            var activos = Object.keys(tiposActivos).filter(function (k) { return tiposActivos[k]; });
            if (!activos.length) return true;
            var mov = String((rowData && rowData.Movimiento) || '');
            return activos.some(function (k) { return mov.indexOf(k) === 0; });
        };
        $.fn.dataTable.ext.search.push(window._edoDebitTipoFiltro);
        var filtroTipo = function (texto, prefijo, clase) {
            return {
                text: texto,
                className: 'btn btn-outline-' + clase,
                action: function (e, dt, node) {
                    tiposActivos[prefijo] = !tiposActivos[prefijo];
                    $(node).toggleClass('active', !!tiposActivos[prefijo]);
                    dt.draw();
                }
            };
        };
        edoButtons.push(
            filtroTipo('Cargos',         'CARGO',        'danger'),
            filtroTipo('Anticipos',      'ABONO',        'primary'),
            filtroTipo('Bonificaciones', 'BONIFICACION', 'info')
        );
    }

    $('#' + tableId).DataTable({
        ordering: allMode,      // en detalle, el orden cronológico es lo que da sentido al saldo corrido
        colReorder: true,
        dom: '<"top"Bf>rt<"bottom"lip>',
        paging: true,
        pageLength: 100,
        buttons: edoButtons,
        ajax: {
            method: 'POST',
            data: { 'tipo': tipo, 'codcli': codcli, 'from': from, 'until': until },
            url: '/income/account_statement_table',
            timeout: 600000,
            dataSrc: function (json) {
                var s = json.summary;
                if (s) {
                    $('#sum_ini_' + sfx).text(fmtMoney(s.saldo_inicial));
                    $('#sum_cargos_' + sfx).text(fmtMoney(s.cargos));
                    $('#sum_abonos_' + sfx).text(fmtMoney(s.abonos));
                    $('#sum_bonif_' + sfx).text(fmtMoney(s.bonificaciones));
                    $('#sum_final_' + sfx).text(fmtMoney(s.saldo_final));
                    $('#sum_sistema_' + sfx).text(fmtMoney(s.saldo_sistema));
                    $('#summary_edo_' + sfx).show();
                }
                var rows = json.data || [];
                if (tipo === 'debit' && !allMode) {
                    // Monto viene con signo (abono +, cargo −): se separa en columnas positivas.
                    // Bonificación = nota de crédito abierta (saldo a favor, no depósito).
                    rows = rows.map(function (r) {
                        var m = parseFloat(r.Monto) || 0;
                        var mov = String(r.Movimiento || '');
                        var esCargo = mov.indexOf('CARGO') === 0;
                        var esBonif = mov.indexOf('BONIFICACION') === 0;
                        r.Anticipo     = (esCargo || esBonif) ? 0 : m;
                        r.Bonificacion = esBonif ? m : 0;
                        r.Consumo      = esCargo ? -m : 0;
                        return r;
                    });
                    // Lo más nuevo primero. El saldo corrido ya viene calculado en orden
                    // cronológico desde el servidor, así que solo se invierte la lista.
                    rows.reverse();
                }
                return rows;
            },
            error: function () {
                $('.table-responsive').removeClass('loading');
                alertify.myAlert('<div class="text-center text-danger"><h4>¡Error!</h4><p>No existen registros con los parámetros dados.</p></div>');
            },
            beforeSend: function () { $('.table-responsive').addClass('loading'); }
        },
        columns: columns,
        deferRender: true,
        initComplete: function () { $('.table-responsive').removeClass('loading'); },
        footerCallback: function () {
            var api = this.api();
            if (!allMode && tipo === 'debit') {
                // Totales de lo que está a la vista: respetan los filtros de columna y el buscador
                ['anticipo', 'bonificacion', 'consumo'].forEach(function (nombre) {
                    var col = api.column(nombre + ':name');
                    var total = api.column(nombre + ':name', { search: 'applied' }).data()
                        .reduce(function (a, b) { return (parseFloat(a) || 0) + (parseFloat(b) || 0); }, 0);
                    $(col.footer()).html('$' + total.toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 }));
                });
                return;
            }
            if (!allMode) return;
            moneyCols.forEach(function (idx) {
                var total = api.column(idx, { search: 'applied' }).data()
                    .reduce(function (a, b) { return (parseFloat(a) || 0) + (parseFloat(b) || 0); }, 0);
                $(api.column(idx).footer()).html('$' + total.toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 }));
            });
        }
    });
}

// ── Drill-down del resumen débito: anticipos / consumos de un cliente ───────

$(document).on('click', '#edo_debit_summary_table .edo-drill', function (e) {
    e.preventDefault();
    var row = $('#edo_debit_summary_table').DataTable().row($(this).closest('tr')).data();
    if (row) edo_debit_drill($(this).data('drill'), row.CodCliente, row.Cliente);
});

// Modal de vehículos/tarjetas y su saldo asignado, para un cliente débito
$(document).on('click', '.btn-client-vehicles', function (e) {
    e.preventDefault();
    client_vehicles_modal($(this).data('codcli'), $(this).data('cliente'));
});

function client_vehicles_modal(codcli, cliente) {
    var money = function (v) {
        return '$' + (parseFloat(v) || 0).toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    };
    var headers = ['Tarjeta', 'Vehículo', 'Saldo'];

    $('#modal_edo_drill_title').html('Vehículos y saldo — ' + cliente);
    $('#modal_edo_drill_table thead').html('<tr><th>' + headers.join('</th><th>') + '</th></tr>');
    $('#modal_edo_drill_table tbody').html('<tr><td colspan="' + headers.length + '" class="text-center py-3"><i class="fas fa-spinner fa-spin"></i> Cargando…</td></tr>');
    $('#modal_edo_drill_table tfoot').empty();
    $('#modal_edo_drill').modal('show');

    $.post('/income/client_vehicles_balance', { codcli: codcli, ligero: 1 }, function (json) {
        var rows = (json && json.data) || [];
        if (!rows.length) {
            $('#modal_edo_drill_table tbody').html('<tr><td colspan="' + headers.length + '" class="text-center py-3">Sin vehículos registrados.</td></tr>');
            return;
        }
        $('#modal_edo_drill_table tbody').html(rows.map(function (r) {
            return '<tr><td>' + (r.tar || '') + '</td><td>' + (r.den || '') + '</td>' +
                   '<td class="text-end">' + money(r.debsdo) + '</td></tr>';
        }).join(''));
        var total = rows.reduce(function (a, r) { return a + (parseFloat(r.debsdo) || 0); }, 0);
        $('#modal_edo_drill_table tfoot').html(
            '<tr><th colspan="2" class="text-end">Total</th><th class="text-end">' + money(total) + '</th></tr>'
        );
    }, 'json').fail(function () {
        $('#modal_edo_drill_table tbody').html('<tr><td colspan="' + headers.length + '" class="text-center py-3 text-danger">Error al consultar.</td></tr>');
    });
}

// Datos del último modal de consumos abierto, para el botón "Descargar Excel"
var edo_consumos_export = null;
// DataTable del modal de consumos (con filtros en la cabecera); null cuando el modal muestra otro drill
var edo_consumos_dt = null;

function edo_consumos_destroy() {
    if (edo_consumos_dt) { edo_consumos_dt.destroy(); edo_consumos_dt = null; }
}

$('#modal_edo_drill').on('hidden.bs.modal', function () {
    $('#modal_edo_drill_excel').addClass('d-none');
    edo_consumos_export = null;
    edo_consumos_destroy();
});

$('#modal_edo_drill_excel').on('click', function () {
    var exp = edo_consumos_export;
    if (!exp) return;
    // El Excel respeta los filtros de la cabecera
    var rowsX = exp.rows;
    if (edo_consumos_dt) {
        rowsX = edo_consumos_dt.rows({ search: 'applied' }).indexes().toArray().map(function (i) { return exp.rows[i]; });
    }

    // Tabla temporal fuera del DOM visible: DataTables Buttons genera el .xlsx
    var $tmp = $('<table class="d-none"><tfoot><tr><th></th><th></th><th></th><th></th><th></th><th></th><th></th><th></th><th>Total</th><th></th><th></th></tr></tfoot></table>').appendTo('body');
    var dt = $tmp.DataTable({
        data: rowsX,
        columns: exp.headers.map(function (h) { return { title: h }; }),
        paging: false,
        dom: 'B',
        buttons: [{
            extend: 'excelHtml5',
            title: exp.title,
            filename: exp.filename,
            footer: true,
            exportOptions: { format: { footer: function (data, row, column) {
                if (column < 9) return column === 8 ? 'Total' : '';
                return rowsX.reduce(function (a, r) { return a + r[column]; }, 0);
            } } }
        }]
    });
    dt.button(0).trigger();
    dt.destroy();
    $tmp.remove();
});

// Modal de consumos (despachos) compartido: débito tipval=4 / crédito tipval=3
function edo_consumos_modal(codcli, cliente, from, until, tipval, empresa) {
    var money = function (v) {
        return '$' + (parseFloat(v) || 0).toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    };
    var headers = ['Fecha', 'Hora', 'Turno', 'Corte', 'Despacho', 'Estación', 'Producto', 'Vehículo', 'Tarjeta', 'Litros', 'Monto'];

    edo_consumos_destroy();
    $('#modal_edo_drill_title').html('Consumos (Despachos) — ' + cliente + ' <small class="text-muted">(' + from + ' → ' + until + ')</small>');
    $('#modal_edo_drill_table thead').html('<tr><th>' + headers.join('</th><th>') + '</th></tr>');
    $('#modal_edo_drill_table tbody').html('<tr><td colspan="' + headers.length + '" class="text-center py-3"><i class="fas fa-spinner fa-spin"></i> Cargando…</td></tr>');
    $('#modal_edo_drill_table tfoot').empty();
    $('#modal_edo_drill_excel').addClass('d-none');
    edo_consumos_export = null;
    $('#modal_edo_drill').modal('show');

    $.post('/income/clients_dispatches_table', { codcli: codcli, from: from, until: until, tipval: tipval, empresa: empresa || 0 }, function (json) {
        var rows = (json && json.data) || [];
        if (!rows.length) {
            $('#modal_edo_drill_table tbody').html('<tr><td colspan="' + headers.length + '" class="text-center py-3">Sin registros en el periodo.</td></tr>');
            return;
        }
        var horaDe = function (r) {
            var h = parseInt(r.hratrn, 10);
            if (isNaN(h)) return '';
            var hh = Math.floor(h / 100), mm = h % 100, ap = hh >= 12 ? 'PM' : 'AM';
            hh = hh % 12 || 12;
            return String(hh).padStart(2, '0') + ':' + String(mm).padStart(2, '0') + ' ' + ap;
        };
        edo_consumos_export = {
            title: 'Consumos (Despachos) — ' + cliente + ' (' + from + ' a ' + until + ')',
            filename: 'Consumos_' + String(cliente).replace(/[^\w\-]+/g, '_') + '_' + from + '_' + until,
            headers: headers,
            rows: rows.map(function (r) {
                return [r.Fecha, horaDe(r), r.Turno || '', r.FechaCorte || '', r.nrotrn, r.Estacion || '', r.producto || '',
                        r.Vehiculo || (parseInt(r.nroveh, 10) > 0 ? r.nroveh : ''), r.Tarjeta || '',
                        parseFloat(r.Litros) || 0, parseFloat(r.Monto) || 0];
            })
        };
        $('#modal_edo_drill_excel').removeClass('d-none');
        // Cabecera doble (como el resto del sistema): fila de filtros arriba y fila de títulos (ordenable) abajo
        var $thead = $('#modal_edo_drill_table thead');
        $thead.html(
            '<tr class="filter">' + headers.map(function (h) {
                return '<th><input type="text" class="form-control form-control-sm" placeholder="' + h + '" /></th>';
            }).join('') + '</tr>' +
            '<tr>' + headers.map(function (h) { return '<th>' + h + '</th>'; }).join('') + '</tr>'
        );
        $('#modal_edo_drill_table tbody').html(rows.map(function (r) {
            var hora = horaDe(r);
            var lit = parseFloat(r.Litros) || 0, mto = parseFloat(r.Monto) || 0;
            return '<tr><td>' + r.Fecha + '</td><td data-order="' + (parseInt(r.hratrn, 10) || 0) + '">' + hora + '</td>' +
                   '<td class="text-center">' + (r.Turno || '') + '</td><td>' + (r.FechaCorte || '') + '</td><td>' + r.nrotrn + '</td>' +
                   '<td>' + (r.Estacion || '') + '</td><td>' + (r.producto || '') + '</td>' +
                   '<td class="col-wrap">' + cpEsc(r.Vehiculo || (parseInt(r.nroveh, 10) > 0 ? r.nroveh : '')) + '</td>' +
                   '<td class="col-wrap">' + cpEsc(r.Tarjeta) + '</td>' +
                   '<td class="text-end" data-order="' + lit + '">' + lit.toLocaleString('es-MX', { minimumFractionDigits: 3 }) + '</td>' +
                   '<td class="text-end" data-order="' + mto + '">' + money(mto) + '</td></tr>';
        }).join(''));
        $('#modal_edo_drill_table tfoot').html(
            '<tr><th colspan="9" class="text-end">Total</th>' +
            '<th class="text-end" id="edo_c_lt"></th><th class="text-end" id="edo_c_mt"></th></tr>'
        );
        edo_consumos_dt = $('#modal_edo_drill_table').DataTable({
            paging: false, info: false, dom: 't', order: [],
            // El total sigue a los filtros: suma solo los renglones visibles
            footerCallback: function () {
                var lt = 0, mt = 0;
                this.api().rows({ search: 'applied' }).indexes().each(function (i) {
                    lt += parseFloat(rows[i].Litros) || 0;
                    mt += parseFloat(rows[i].Monto) || 0;
                });
                $('#edo_c_lt').text(lt.toLocaleString('es-MX', { minimumFractionDigits: 3 }));
                $('#edo_c_mt').text(money(mt));
            }
        });
        $thead.find('tr.filter input').on('keyup change', function () {
            edo_consumos_dt.column($(this).parent().index()).search(this.value).draw();
        });
        // Las dos filas de la cabecera quedan fijas al hacer scroll: la de títulos va debajo de la de filtros
        $thead.find('tr:not(.filter) th').css('top', $thead.find('tr.filter').outerHeight() + 'px');
    }, 'json').fail(function () {
        $('#modal_edo_drill_table tbody').html('<tr><td colspan="' + headers.length + '" class="text-center py-3 text-danger">Error al consultar.</td></tr>');
    });
}

// ── Drill-down del resumen crédito: cargos / consumos / abonos de un cliente ─

$(document).on('click', '#edo_credit_summary_table .edo-drill', function (e) {
    e.preventDefault();
    var row = $('#edo_credit_summary_table').DataTable().row($(this).closest('tr')).data();
    if (row) edo_credit_drill($(this).data('drill'), row.CodCliente, row.Cliente);
});

function edo_credit_drill(drill, codcli, cliente) {
    var from  = $('#from_edo_credit').val();
    var until = $('#until_edo_credit').val();

    if (drill === 'consumos') {
        edo_consumos_modal(codcli, cliente, from, until, 3);
        return;
    }

    var money = function (v) {
        return '$' + (parseFloat(v) || 0).toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    };

    if (drill === 'vencido') {
        var hdrs = ['Fecha', 'Vencimiento', 'Documento', 'Estación', 'Importe', 'Pendiente', 'Días Vencido'];
        $('#modal_edo_drill_title').html('Facturas vencidas — ' + cliente + ' <small class="text-muted">(al día de hoy)</small>');
        $('#modal_edo_drill_table thead').html('<tr><th>' + hdrs.join('</th><th>') + '</th></tr>');
        $('#modal_edo_drill_table tbody').html('<tr><td colspan="' + hdrs.length + '" class="text-center py-3"><i class="fas fa-spinner fa-spin"></i> Cargando…</td></tr>');
        $('#modal_edo_drill_table tfoot').empty();
        $('#modal_edo_drill').modal('show');

        $.post('/income/client_overdue_table', { codcli: codcli }, function (json) {
            var rows = (json && json.data) || [];
            if (!rows.length) {
                $('#modal_edo_drill_table tbody').html('<tr><td colspan="' + hdrs.length + '" class="text-center py-3">Sin facturas vencidas.</td></tr>');
                return;
            }
            $('#modal_edo_drill_table tbody').html(rows.map(function (r) {
                return '<tr><td>' + r.Fecha + '</td><td>' + r.Vencimiento + '</td><td>' + r.Documento + '</td>' +
                       '<td>' + (r.Estacion || '') + '</td>' +
                       '<td class="text-end">' + money(r.Importe) + '</td>' +
                       '<td class="text-end">' + money(r.Pendiente) + '</td>' +
                       '<td class="text-center">' + r.DiasVencido + '</td></tr>';
            }).join(''));
            var tp = rows.reduce(function (a, r) { return a + (parseFloat(r.Pendiente) || 0); }, 0);
            $('#modal_edo_drill_table tfoot').html(
                '<tr><th colspan="5" class="text-end">Total vencido</th>' +
                '<th class="text-end">' + money(tp) + '</th><th></th></tr>'
            );
        }, 'json').fail(function () {
            $('#modal_edo_drill_table tbody').html('<tr><td colspan="' + hdrs.length + '" class="text-center py-3 text-danger">Error al consultar.</td></tr>');
        });
        return;
    }
    var esCargos = drill === 'cargos';
    var titulo   = (esCargos ? 'Cargos (facturas) — ' : 'Abonos (pagos / notas de crédito) — ') + cliente;
    var headers  = esCargos
        ? ['Fecha', 'Vencimiento', 'Documento', 'Estación', 'Importe', 'Pendiente', 'Estatus']
        : ['Fecha', 'Vencimiento', 'Documento', 'Aplicada a Factura', 'Estación', 'Importe', 'Pendiente', 'Estatus'];

    $('#modal_edo_drill_title').html(titulo + ' <small class="text-muted">(' + from + ' → ' + until + ')</small>');
    $('#modal_edo_drill_table thead').html('<tr><th>' + headers.join('</th><th>') + '</th></tr>');
    $('#modal_edo_drill_table tbody').html('<tr><td colspan="' + headers.length + '" class="text-center py-3"><i class="fas fa-spinner fa-spin"></i> Cargando…</td></tr>');
    $('#modal_edo_drill_table tfoot').empty();
    $('#modal_edo_drill').modal('show');

    // Reutiliza el endpoint del estado de cuenta y filtra la clase de movimiento aquí
    $.post('/income/account_statement_table', { tipo: 'credit', codcli: codcli, from: from, until: until }, function (json) {
        var rows = ((json && json.data) || []).filter(function (r) {
            return (r.Movimiento || '').indexOf(esCargos ? 'CARGO' : 'ABONO') === 0;
        });
        if (!rows.length) {
            $('#modal_edo_drill_table tbody').html('<tr><td colspan="' + headers.length + '" class="text-center py-3">Sin registros en el periodo.</td></tr>');
            return;
        }
        $('#modal_edo_drill_table tbody').html(rows.map(function (r) {
            return '<tr><td>' + r.Fecha + '</td><td>' + r.Vencimiento + '</td><td>' + r.Documento + '</td>' +
                   (esCargos ? '' : '<td>' + (r.Referencia || '') + '</td>') +
                   '<td>' + (r.Estacion || '') + '</td>' +
                   '<td class="text-end">' + money(r.Importe) + '</td>' +
                   '<td class="text-end">' + money(r.Pendiente) + '</td>' +
                   '<td class="text-center">' + r.Estatus + '</td></tr>';
        }).join(''));
        var ti = rows.reduce(function (a, r) { return a + (parseFloat(r.Importe)   || 0); }, 0);
        var tp = rows.reduce(function (a, r) { return a + (parseFloat(r.Pendiente) || 0); }, 0);
        $('#modal_edo_drill_table tfoot').html(
            '<tr><th colspan="' + (esCargos ? 4 : 5) + '" class="text-end">Total</th>' +
            '<th class="text-end">' + money(ti) + '</th>' +
            '<th class="text-end">' + money(tp) + '</th><th></th></tr>'
        );
    }, 'json').fail(function () {
        $('#modal_edo_drill_table tbody').html('<tr><td colspan="' + headers.length + '" class="text-center py-3 text-danger">Error al consultar.</td></tr>');
    });
}

function edo_debit_drill(drill, codcli, cliente) {
    var from  = $('#from_edo_debit').val();
    var until = $('#until_edo_debit').val();
    var money = function (v) {
        return '$' + (parseFloat(v) || 0).toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    };

    if (drill === 'consumos') {
        edo_consumos_modal(codcli, cliente, from, until, 4);
        return;
    }

    var cfg = {
        titulo : 'Anticipos — ' + cliente,
        url    : '/income/client_anticipos_table',
        data   : { codcli: codcli, from: from, until: until },
        headers: ['Fecha', 'Factura', 'Estación', 'Subtotal', 'IVA', 'Total'],
        row    : function (r) {
            return '<tr><td>' + r.Fecha + '</td><td>' + r.Factura + '</td><td>' + (r.Estacion || '') + '</td>' +
                   '<td class="text-end">' + money(r.Subtotal) + '</td>' +
                   '<td class="text-end">' + money(r.IVA) + '</td>' +
                   '<td class="text-end">' + money(r.Total) + '</td></tr>';
        },
        total  : function (rows) {
            var t = rows.reduce(function (a, r) { return a + (parseFloat(r.Total) || 0); }, 0);
            return '<tr><th colspan="5" class="text-end">Total</th><th class="text-end">' + money(t) + '</th></tr>';
        }
    };

    $('#modal_edo_drill_title').html(cfg.titulo + ' <small class="text-muted">(' + from + ' → ' + until + ')</small>');
    $('#modal_edo_drill_table thead').html('<tr><th>' + cfg.headers.join('</th><th>') + '</th></tr>');
    $('#modal_edo_drill_table tbody').html('<tr><td colspan="' + cfg.headers.length + '" class="text-center py-3"><i class="fas fa-spinner fa-spin"></i> Cargando…</td></tr>');
    $('#modal_edo_drill_table tfoot').empty();
    $('#modal_edo_drill').modal('show');

    $.post(cfg.url, cfg.data, function (json) {
        var rows = (json && json.data) || [];
        if (!rows.length) {
            $('#modal_edo_drill_table tbody').html('<tr><td colspan="' + cfg.headers.length + '" class="text-center py-3">Sin registros en el periodo.</td></tr>');
            return;
        }
        $('#modal_edo_drill_table tbody').html(rows.map(cfg.row).join(''));
        $('#modal_edo_drill_table tfoot').html(cfg.total(rows));
    }, 'json').fail(function () {
        $('#modal_edo_drill_table tbody').html('<tr><td colspan="' + cfg.headers.length + '" class="text-center py-3 text-danger">Error al consultar.</td></tr>');
    });
}

// ── Anticipos Débito (reporte de facturas de anticipo) ──────────────────────

// ── Dashboard de anticipos (todas las razones sociales) ─────────────────────
// Se calcula en el navegador con las filas visibles de la tabla (respeta los filtros por columna).
var anticiposCharts = {};
var ANTICIPOS_PALETTE = ['#0095DA', '#009559', '#F59E0B', '#8B5CF6', '#EF4444', '#14B8A6', '#EC4899', '#64748B', '#A3A3A3'];

function anticipos_money(v) {
    return '$' + (v || 0).toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function anticipos_short(v) {
    if (v >= 1e6) { return '$' + (v / 1e6).toFixed(1).replace(/\.0$/, '') + ' M'; }
    if (v >= 1e3) { return '$' + (v / 1e3).toFixed(0) + ' k'; }
    return '$' + v;
}

function anticipos_chart(id, config) {
    if (anticiposCharts[id]) { anticiposCharts[id].destroy(); delete anticiposCharts[id]; }
    var el = document.getElementById(id);
    if (!el || typeof Chart === 'undefined') { return; }
    Chart.defaults.color = getComputedStyle(document.body).color;
    anticiposCharts[id] = new Chart(el, config);
}

function anticipos_dashboard_render(api) {
    var rows = api.rows({ search: 'applied' }).data().toArray();
    var $cards = $('#anticipos_all_cards').empty();
    var $kpis  = $('#anticipos_kpis').empty();

    if (!rows.length) {
        $('#anticipos_dashboard_content').hide();
        $('#anticipos_dashboard_empty').text('Sin anticipos en el periodo / filtros seleccionados.').show();
        Object.keys(anticiposCharts).forEach(function (k) { anticiposCharts[k].destroy(); delete anticiposCharts[k]; });
        return;
    }
    $('#anticipos_dashboard_empty').hide();
    $('#anticipos_dashboard_content').show();

    var rs = {}, cli = {}, dias = {}, totalSum = 0, max = null;
    rows.forEach(function (r) {
        var t = parseFloat(r.Total) || 0;
        var k = r.RazonSocial || '(Sin razón social)';
        var g = rs[k] || (rs[k] = { n: 0, sum: 0 });
        g.n++; g.sum += t;
        var c = cli[r.codcli] || (cli[r.codcli] = { name: r.Cliente, sum: 0 });
        c.sum += t;
        dias[r.Fecha] = (dias[r.Fecha] || 0) + t;
        totalSum += t;
        if (!max || t > max.t) { max = { t: t, cliente: r.Cliente }; }
    });
    var rsList  = Object.keys(rs).sort(function (a, b) { return rs[b].sum - rs[a].sum; });
    var cliList = Object.keys(cli).sort(function (a, b) { return cli[b].sum - cli[a].sum; });
    var nCli    = cliList.length;

    // KPIs
    var kpi = function (label, value, sub, accent) {
        var $c = $('<div class="col-6 col-md-4 col-xl-2"></div>');
        var $b = $('<div class="card h-100 mb-0"><div class="card-body py-2"></div></div>').appendTo($c).find('.card-body');
        if (accent) { $b.parent().css('border-left', '4px solid ' + accent); }
        $('<small class="text-muted d-block text-truncate"></small>').text(label).appendTo($b);
        $('<h5 class="mb-0 text-truncate"></h5>').text(value).attr('title', value).appendTo($b);
        $('<small class="text-muted d-block text-truncate"></small>').text(sub || ' ').attr('title', sub || '').appendTo($b);
        $kpis.append($c);
    };
    kpi('Total anticipado', anticipos_money(totalSum), 'en el periodo', '#0095DA');
    kpi('Facturas', rows.length.toLocaleString('es-MX'), rsList.length + ' razones sociales', '#009559');
    kpi('Clientes con anticipo', nCli.toLocaleString('es-MX'), 'clientes distintos', '#8B5CF6');
    kpi('Anticipo promedio', anticipos_money(totalSum / rows.length), 'por factura', '#F59E0B');
    kpi('Anticipo mayor', anticipos_money(max.t), max.cliente, '#EF4444');
    kpi('Razón social líder', (rs[rsList[0]].sum / totalSum * 100).toFixed(1) + '%', rsList[0], '#14B8A6');

    // Cards por razón social
    var card = function (title, n, sum, pct, color) {
        var $c = $('<div class="col-12 col-sm-6 col-lg-4 col-xl-3 mb-2"></div>');
        var $b = $('<div class="card h-100 mb-0"><div class="card-body py-2"></div></div>').appendTo($c).find('.card-body');
        $b.parent().css('border-left', '4px solid ' + color);
        $('<small class="text-muted d-block text-truncate"></small>').attr('title', title).text(title).appendTo($b);
        $('<h5 class="mb-0"></h5>').text(anticipos_money(sum)).appendTo($b);
        $('<small class="text-muted"></small>').text(n + (n === 1 ? ' factura' : ' facturas') + ' · ' + pct.toFixed(1) + '%').appendTo($b);
        $cards.append($c);
    };
    rsList.forEach(function (k, i) {
        card(k, rs[k].n, rs[k].sum, rs[k].sum / totalSum * 100, ANTICIPOS_PALETTE[Math.min(i, ANTICIPOS_PALETTE.length - 1)]);
    });

    // Dona: monto por razón social (top 8 + Otras)
    var dLabels = [], dData = [];
    rsList.forEach(function (k, i) {
        if (i < 8) { dLabels.push(k); dData.push(rs[k].sum); }
        else if (i === 8) { dLabels.push('Otras'); dData.push(rs[k].sum); }
        else { dData[8] += rs[k].sum; }
    });
    anticipos_chart('anticipos_chart_dona', {
        type: 'doughnut',
        data: { labels: dLabels, datasets: [{ data: dData, backgroundColor: ANTICIPOS_PALETTE, borderWidth: 1 }] },
        options: {
            responsive: true, maintainAspectRatio: false, cutout: '60%',
            plugins: {
                legend: { position: 'bottom', labels: { boxWidth: 10, font: { size: 11 } } },
                tooltip: { callbacks: { label: function (ctx) {
                    return ' ' + ctx.label + ': ' + anticipos_money(ctx.parsed) + ' (' + (ctx.parsed / totalSum * 100).toFixed(1) + '%)';
                } } }
            }
        }
    });

    // Top 10 clientes
    var top = cliList.slice(0, 10);
    anticipos_chart('anticipos_chart_top', {
        type: 'bar',
        data: {
            labels: top.map(function (k) { var n = cli[k].name || ''; return n.length > 24 ? n.substr(0, 23) + '…' : n; }),
            datasets: [{ data: top.map(function (k) { return cli[k].sum; }), backgroundColor: '#0095DA' }]
        },
        options: {
            indexAxis: 'y', responsive: true, maintainAspectRatio: false,
            plugins: { legend: { display: false }, tooltip: { callbacks: {
                title: function (items) { return cli[top[items[0].dataIndex]].name; },
                label: function (ctx) { return ' ' + anticipos_money(ctx.parsed.x); }
            } } },
            scales: { x: { ticks: { callback: anticipos_short } }, y: { ticks: { font: { size: 10 } } } }
        }
    });

    // Anticipos por día
    var fechas = Object.keys(dias).sort();
    anticipos_chart('anticipos_chart_dias', {
        type: 'bar',
        data: { labels: fechas.map(function (f) { return f.substr(8, 2) + '/' + f.substr(5, 2); }),
                datasets: [{ data: fechas.map(function (f) { return dias[f]; }), backgroundColor: '#009559' }] },
        options: {
            responsive: true, maintainAspectRatio: false,
            plugins: { legend: { display: false }, tooltip: { callbacks: {
                title: function (items) { return fechas[items[0].dataIndex]; },
                label: function (ctx) { return ' ' + anticipos_money(ctx.parsed.y); }
            } } },
            scales: { y: { ticks: { callback: anticipos_short } }, x: { ticks: { maxRotation: 60, font: { size: 10 } } } }
        }
    });
}

// Loader visible (bloque + botón) mientras carga la consulta de anticipos.
function anticipos_loading(mode, on) {
    $('#anticipos_' + mode + '_loader').toggle(!!on);
    $('#btn_anticipos_' + mode).prop('disabled', !!on)
        .html(on ? '<i class="fas fa-spinner fa-spin"></i> Consultando…' : '<i class="fas fa-search"></i> Consultar');
}

function anticipos_debit_table(mode) {
    // mode 'all' = todos los clientes por fecha; 'cli' = un cliente (obligatorio)
    var tbl = '#anticipos_' + mode + '_table';
    var codcli = mode === 'cli' ? parseInt($('#cliente_anticipos_cli').val(), 10) || 0 : 0;

    if (mode === 'cli' && codcli <= 0) {
        alertify.myAlert('<div class="text-center text-warning"><h4>Falta el cliente</h4><p>Selecciona un cliente para consultar.</p></div>');
        return;
    }

    if ($.fn.DataTable.isDataTable(tbl)) {
        $(tbl).DataTable().destroy();
        $(tbl + ' thead .filter').remove();
    }

    $(tbl + ' thead').prepend($(tbl + ' thead tr').clone().addClass('filter'));
    $(tbl + ' thead tr.filter th').each(function (index) {
        var col = $(tbl + ' thead th').length / 2;
        if (index < col) {
            var title = $(this).text();
            $(this).html('<input type="text" class="form-control form-control-sm" placeholder=" ' + title + '" />');
        }
    });
    $(tbl + ' thead tr.filter th input').on('keyup change', function () {
        $(tbl).DataTable()
            .column($(this).parent().index())
            .search(this.value).draw();
    });

    var numFmt = $.fn.dataTable.render.number(',', '.', 2, '$');
    var moneyCols = [7, 8, 9];

    if (mode === 'all') {
        $(tbl).off('draw.dt.cards').on('draw.dt.cards', function () {
            anticipos_dashboard_render($(tbl).DataTable());
        });
    }

    $(tbl).DataTable({
        ordering: true,
        colReorder: true,
        dom: '<"top"Bf>rt<"bottom"lip>',
        paging: true,
        pageLength: 100,
        buttons: [{ extend: 'excel', className: 'btn btn-success', text: ' Excel' }],
        ajax: {
            method: 'POST',
            url: '/income/debit_anticipos_table',
            timeout: 120000,
            data: function (d) {
                d.codcli = codcli;
                d.empresa = mode === 'all' ? (parseInt($('#empresa_anticipos_all').val(), 10) || 0) : 0;
                d.from   = $('#from_anticipos_' + mode).val();
                d.until  = $('#until_anticipos_' + mode).val();
            },
            dataSrc: function (json) { return json.data || []; },
            error: function () {
                anticipos_loading(mode, false);
                alertify.myAlert('<div class="text-center text-danger"><h4>¡Error!</h4><p>No se pudo consultar el reporte.</p></div>');
            },
            beforeSend: function () { anticipos_loading(mode, true); },
            complete: function () { anticipos_loading(mode, false); }
        },
        columns: [
            { data: 'codcli' },
            { data: 'Cliente',  className: 'text-nowrap' },
            { data: 'RFC',      className: 'text-nowrap' },
            { data: 'Fecha',    className: 'text-center text-nowrap' },
            { data: 'Factura',  className: 'text-nowrap' },
            { data: 'Estacion', className: 'text-nowrap' },
            { data: 'RazonSocial', className: 'text-nowrap' },
            { data: 'Subtotal', render: numFmt, className: 'text-nowrap text-end' },
            { data: 'IVA',      render: numFmt, className: 'text-nowrap text-end' },
            { data: 'Total',    render: numFmt, className: 'text-nowrap text-end' },
        ],
        deferRender: true,
        initComplete: function () { anticipos_loading(mode, false); },
        footerCallback: function () {
            var api = this.api();
            moneyCols.forEach(function (idx) {
                var total = api.column(idx, { search: 'applied' }).data()
                    .reduce(function (a, b) { return (parseFloat(a) || 0) + (parseFloat(b) || 0); }, 0);
                $(api.column(idx).footer()).html('$' + total.toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 }));
            });
        }
    });
}

// ── Estado de Cuenta Foto (snapshot diario, tab aislado) ────────────────────

function debit_snapshot_table() {
    // Foto v2: cierre del día elegido por cliente (TG.dbo.debit_clients_cierre).
    // Spec: docs/superpowers/specs/2026-11-11-debit-clients-cierre-diario-design.md
    if ($.fn.DataTable.isDataTable('#debit_snapshot_table')) {
        $('#debit_snapshot_table').DataTable().destroy();
        $('#debit_snapshot_table thead .filter').remove();
    }

    $('#debit_snapshot_table thead').prepend($('#debit_snapshot_table thead tr').clone().addClass('filter'));
    $('#debit_snapshot_table thead tr.filter th').each(function (index) {
        var col = $('#debit_snapshot_table thead th').length / 2;
        if (index < col) {
            var title = $(this).text();
            $(this).html('<input type="text" class="form-control form-control-sm" placeholder=" ' + title + '" />');
        }
    });
    $('#debit_snapshot_table thead tr.filter th input').on('keyup change', function () {
        $('#debit_snapshot_table').DataTable()
            .column($(this).parent().index())
            .search(this.value).draw();
    });

    var numFmt = $.fn.dataTable.render.number(',', '.', 2, '$');
    // NULL (sin dato: primera foto o día recuperado) se muestra como "—", no como $0.00
    var money = function (d, type) {
        if (d === null || d === undefined || d === '') return type === 'display' ? '<span class="text-muted">—</span>' : '';
        return type === 'display' ? numFmt.display(d) : d;
    };
    var m = function (key, visible) {
        return { data: key, render: money, className: 'text-nowrap text-end', visible: visible !== false };
    };
    // Índices de las columnas de monto (las de abajo, a partir de la 3)
    var moneyCols = [3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14, 15, 16];

    $('#debit_snapshot_table').DataTable({
        ordering: true,
        colReorder: true,
        dom: '<"top"Bf>rt<"bottom"lip>',
        paging: true,
        pageLength: 100,
        buttons: [
            { extend: 'excel', className: 'btn btn-success', text: ' Excel', exportOptions: { columns: ':visible' } },
            { extend: 'colvis', className: 'btn btn-secondary', text: 'Columnas' }
        ],
        ajax: {
            method: 'POST',
            url: routeUrl('income.debit_snapshot_table'),
            data: { fecha: $('#debit_snapshot_dia').val() },
            timeout: 60000,
            dataSrc: function (json) {
                $('#debit_snapshot_fecha').text(json.fecha || '—');
                $('#debit_snapshot_ultima').text(json.ultima_corrida || '—');
                if (json.message) {
                    alertify.myAlert('<div class="text-center text-warning"><h5>' + json.message + '</h5></div>');
                }
                return json.data || [];
            },
            error: function () {
                $('.table-responsive').removeClass('loading');
                alertify.myAlert('<div class="text-center text-danger"><h4>¡Error!</h4><p>No se pudo consultar la foto.</p></div>');
            },
            beforeSend: function () { $('.table-responsive').addClass('loading'); }
        },
        columns: [
            { data: 'codcli' },
            // El nombre viene de ControlGas (captura libre): se escapa para no inyectar HTML
            { data: 'cliente', className: 'text-nowrap', render: $.fn.dataTable.render.text() },
            { data: 'debglo', className: 'text-center', render: function (d) { return parseInt(d, 10) === 1 ? 'Sí' : 'No'; } },
            m('saldo_ini_sistema'),
            m('saldo_ini_calc_desp'),
            m('ajuste_retro_desp'),
            m('anticipos_dia'),
            m('bonificaciones_dia'),
            m('consumos_desp_dia'),
            m('consumos_cortes_dia'),
            m('desfase_dia'),
            m('saldo_fin_calc_desp'),
            m('saldo_fin_calc_cortes'),
            m('saldo_fin_sistema'),
            m('saldo_fin_vehiculos'),
            m('saldo_ini_calc_cortes', false),
            m('ajuste_retro_cortes', false),
            { data: 'fecha_desde', className: 'text-center', visible: false },
        ],
        deferRender: true,
        initComplete: function () { $('.table-responsive').removeClass('loading'); },
        footerCallback: function () {
            var api = this.api();
            moneyCols.forEach(function (idx) {
                var total = api.column(idx, { search: 'applied' }).data()
                    .reduce(function (a, b) { return a + (parseFloat(b) || 0); }, 0);
                $(api.column(idx).footer()).html('$' + total.toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 }));
            });
        }
    });
}

// Foto crédito: diferencia sistema − calc. por despachos, y si NO cuadra con despachos NI con cortes (>1 centavo)
function credit_foto_dif(r) {
    if (r.saldo_fin_sistema === null || r.saldo_fin_sistema === undefined) return 0;
    return parseFloat(r.saldo_fin_sistema) - parseFloat(r.saldo_fin_calc_desp);
}
function credit_foto_sin_cuadre(r) {
    if (r.saldo_fin_sistema === null || r.saldo_fin_sistema === undefined) return false;
    var s = parseFloat(r.saldo_fin_sistema);
    return Math.abs(s - parseFloat(r.saldo_fin_calc_desp)) > 0.01 && Math.abs(s - parseFloat(r.saldo_fin_calc_cortes)) > 0.01;
}
$(document).on('click', '#credit_snapshot_ver_dif', function (e) {
    e.preventDefault();
    var $t = $('#credit_snapshot_table');
    $.fn.dataTable.ext.search.push(function (settings, data, idx) {
        if (settings.nTable.id !== 'credit_snapshot_table') return true;
        return credit_foto_sin_cuadre($t.DataTable().row(idx).data());
    });
    $t.DataTable().draw();
    $(this).replaceWith('<a href="#" id="credit_snapshot_ver_todos" class="alert-link">Ver todos</a>');
});
$(document).on('click', '#credit_snapshot_ver_todos', function (e) {
    e.preventDefault();
    $.fn.dataTable.ext.search = $.fn.dataTable.ext.search.filter(function (f) { return !String(f).includes('credit_foto_sin_cuadre'); });
    $('#credit_snapshot_table').DataTable().draw();
    $(this).replaceWith('<a href="#" id="credit_snapshot_ver_dif" class="alert-link">Ver solo estos</a>');
});

function credit_snapshot_table() {
    // Al recargar la foto se quita cualquier filtro «solo con diferencia» anterior
    $.fn.dataTable.ext.search = $.fn.dataTable.ext.search.filter(function (f) { return !String(f).includes('credit_foto_sin_cuadre'); });
    // Foto diaria de crédito: cierre del día elegido por cliente (TG.dbo.credit_clients_cierre).
    // Spec: docs/superpowers/specs/2026-11-12-credit-clients-cierre-diario-design.md
    var $t = $('#credit_snapshot_table');
    if ($.fn.DataTable.isDataTable($t)) {
        $t.DataTable().destroy();
        $t.find('thead .filter').remove();
    }

    $t.find('thead').prepend($t.find('thead tr').clone().addClass('filter'));
    $t.find('thead tr.filter th').each(function () {
        $(this).html('<input type="text" class="form-control form-control-sm" placeholder=" ' + $(this).text() + '" />');
    });
    $t.find('thead tr.filter th input').on('keyup change', function () {
        $t.DataTable().column($(this).parent().index()).search(this.value).draw();
    });

    var numFmt = $.fn.dataTable.render.number(',', '.', 2, '$');
    var money = function (d, type) {
        if (d === null || d === undefined || d === '') return type === 'display' ? '<span class="text-muted">—</span>' : '';
        return type === 'display' ? numFmt.display(d) : d;
    };
    var m = function (key, visible) {
        return { data: key, render: money, className: 'text-nowrap text-end', visible: visible !== false };
    };
    // Índices de las columnas de monto (de Límite a Contador vehículos)
    var moneyCols = [2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14, 15, 16, 17, 18, 19];

    $t.DataTable({
        createdRow: function (row, data) { if (credit_foto_sin_cuadre(data)) $(row).addClass('table-danger'); },
        ordering: true,
        dom: '<"top"Bf>rt<"bottom"lip>',
        paging: true,
        pageLength: 100,
        buttons: [
            { extend: 'excel', className: 'btn btn-success', text: ' Excel', exportOptions: { columns: ':visible' } },
            { extend: 'colvis', className: 'btn btn-secondary', text: 'Columnas' }
        ],
        ajax: {
            method: 'POST',
            url: routeUrl('income.credit_snapshot_table'),
            data: { fecha: $('#credit_snapshot_dia').val() },
            timeout: 60000,
            dataSrc: function (json) {
                $('#credit_snapshot_fecha').text(json.fecha || '—');
                $('#credit_snapshot_ultima').text(json.ultima_corrida || '—');
                // Alerta: el saldo del sistema no coincide con NINGUNO de los dos cálculos (despachos / cortes)
                var malos = (json.data || []).filter(credit_foto_sin_cuadre);
                var $al = $('#credit_snapshot_alerta');
                if (malos.length) {
                    var tot = malos.reduce(function (a, r) { return a + Math.abs(credit_foto_dif(r)); }, 0);
                    $al.html('<strong><i class="fas fa-exclamation-triangle"></i> ' + malos.length +
                        ' cliente(s) no cuadran con el sistema</strong> (diferencia absoluta $' +
                        tot.toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) +
                        '). Filtra la columna «Dif. sistema − calc.» o busca las filas en rojo. ' +
                        '<a href="#" id="credit_snapshot_ver_dif" class="alert-link">Ver solo estos</a>').removeClass('d-none');
                } else {
                    $al.addClass('d-none').empty();
                }
                if (json.message) {
                    alertify.myAlert('<div class="text-center text-warning"><h5>' + json.message + '</h5></div>');
                }
                return json.data || [];
            },
            error: function () {
                $('.table-responsive').removeClass('loading');
                alertify.myAlert('<div class="text-center text-danger"><h4>¡Error!</h4><p>No se pudo consultar la foto.</p></div>');
            },
            beforeSend: function () { $('.table-responsive').addClass('loading'); }
        },
        columns: [
            { data: 'codcli' },
            // El nombre viene de ControlGas (captura libre): se escapa para no inyectar HTML
            { data: 'cliente', className: 'text-nowrap', render: $.fn.dataTable.render.text() },
            m('limite'),
            m('saldo_ini_sistema'),
            m('saldo_ini_calc_desp'),
            m('ajuste_retro_desp'),
            m('consumos_desp_dia'),
            m('consumos_cortes_dia'),
            m('desfase_dia'),
            m('cobros_dia'),
            m('notas_dia'),
            m('facturado_dia'),
            m('saldo_fin_calc_desp'),
            m('saldo_fin_calc_cortes'),
            m('saldo_fin_sistema'),
            {   // Diferencia entre ControlGas y el calculado por despachos (vacía sin saldo sistema)
                data: function (r) {
                    if (r.saldo_fin_sistema === null || r.saldo_fin_sistema === undefined) return null;
                    return Math.round((parseFloat(r.saldo_fin_sistema) - parseFloat(r.saldo_fin_calc_desp)) * 100) / 100;
                },
                render: money, className: 'text-nowrap text-end'
            },
            m('disponible'),
            m('saldo_ini_calc_cortes', false),
            m('ajuste_retro_cortes', false),
            m('saldo_fin_vehiculos', false),
            { data: 'debglo', className: 'text-center', visible: false, render: function (d) { return parseInt(d, 10) === 1 ? 'Sí' : 'No'; } },
            { data: 'fecha_desde', className: 'text-center', visible: false },
        ],
        deferRender: true,
        initComplete: function () { $('.table-responsive').removeClass('loading'); },
        footerCallback: function () {
            var api = this.api();
            moneyCols.forEach(function (idx) {
                var total = api.column(idx, { search: 'applied' }).data()
                    .reduce(function (a, b) { return a + (parseFloat(b) || 0); }, 0);
                $(api.column(idx).footer()).html('$' + total.toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 }));
            });
        }
    });
}

/* =====================================================================
 * Estado de cuenta (pestaña de /income/clients-debit/ y /income/clients-credit/)
 * Solo lee las fotos diarias: resumen por cliente en un rango, indicadores
 * sobre lo filtrado y, con clic en el cliente, su día por día.
 * Vista: views/income/_estado_cuenta.html. t = 'debit' | 'credit'.
 * ===================================================================== */
var EDOCTA = {
    debit: {
        url: 'income.debit_statement', urlDetalle: 'income.debit_statement_detail',
        // [clave, título, tipo, visible] — tipo: m = dinero (con total), t = texto, n = número, p = porcentaje
        cols: [
            ['codcli', 'Código', 't'], ['cliente', 'Cliente', 'cli'], ['debglo', 'Bolsa global', 'sn'],
            ['ini_sistema', 'Saldo inicial', 'm'], ['anticipos_dia', 'Anticipos', 'm'], ['bonificaciones_dia', 'Bonificaciones', 'm'],
            ['consumos_desp_dia', 'Consumos (despachos)', 'm'], ['consumos_cortes_dia', 'Consumos (cortes)', 'm'],
            ['desfase_dia', 'Desfase', 'm'], ['ajuste_retro_desp', 'Ajuste retro', 'm'],
            ['fin_sistema', 'Saldo final', 'm'], ['variacion', 'Variación', 'm'], ['dif_periodo', 'Dif. sin explicar', 'm'],
            ['fin_vehiculos', 'Saldo vehículos', 'm'], ['dias_mov', 'Días c/mov.', 'n'], ['ultimo_mov', 'Último mov.', 't'],
            ['ini_calc_desp', 'Saldo ini. calc.', 'm', false], ['fin_calc_desp', 'Saldo fin calc.', 'm', false],
            ['ajuste_retro_cortes', 'Ajuste retro (cortes)', 'm', false]
        ],
        detalle: [
            ['dia', 'Fecha', 't'], ['saldo_ini_sistema', 'Saldo inicial', 'm'], ['anticipos_dia', 'Anticipos', 'm'],
            ['bonificaciones_dia', 'Bonificaciones', 'm'],
            ['consumos_desp_dia', 'Consumos (despachos)', 'm'], ['consumos_cortes_dia', 'Consumos (cortes)', 'm'],
            ['desfase_dia', 'Desfase', 'm'], ['ajuste_retro_desp', 'Ajuste retro', 'm'],
            ['saldo_fin_sistema', 'Saldo final', 'm'], ['saldo_fin_vehiculos', 'Saldo vehículos', 'm'],
            ['dif_dia', 'Dif. sin explicar', 'm'], ['saldo_fin_calc_desp', 'Saldo fin calc.', 'm', false],
            ['fecha_desde', 'Foto del', 't', false]
        ],
        movimientoDia: ['anticipos_dia', 'bonificaciones_dia', 'consumos_desp_dia', 'consumos_cortes_dia', 'ajuste_retro_desp', 'ajuste_retro_cortes']
    },
    credit: {
        url: 'income.credit_statement', urlDetalle: 'income.credit_statement_detail',
        cols: [
            ['codcli', 'Código', 't'], ['cliente', 'Cliente', 'cli'], ['limite', 'Límite', 'm'],
            ['ini_sistema', 'Saldo inicial', 'm'], ['consumos_desp_dia', 'Consumos (despachos)', 'm'],
            ['consumos_cortes_dia', 'Consumos (cortes)', 'm'], ['desfase_dia', 'Desfase', 'm'],
            ['cobros_dia', 'Cobros', 'm'], ['notas_dia', 'Notas crédito', 'm'], ['facturado_dia', 'Facturado', 'm'],
            ['ajuste_retro_desp', 'Ajuste retro', 'm'], ['fin_sistema', 'Saldo final', 'm'],
            ['disponible', 'Disponible', 'm'], ['pct_uso', '% uso', 'p'], ['variacion', 'Variación', 'm'],
            ['dif_periodo', 'Dif. sin explicar', 'm'], ['dias_mov', 'Días c/mov.', 'n'], ['ultimo_mov', 'Último mov.', 't'],
            ['fin_vehiculos', 'Contador vehículos', 'm', false], ['ini_calc_desp', 'Saldo ini. calc.', 'm', false],
            ['fin_calc_desp', 'Saldo fin calc.', 'm', false], ['ajuste_retro_cortes', 'Ajuste retro (cortes)', 'm', false],
            ['debglo', 'Bolsa global', 'sn', false]
        ],
        detalle: [
            ['dia', 'Fecha', 't'], ['saldo_ini_sistema', 'Saldo inicial', 'm'],
            ['consumos_desp_dia', 'Consumos (despachos)', 'm'], ['consumos_cortes_dia', 'Consumos (cortes)', 'm'],
            ['desfase_dia', 'Desfase', 'm'], ['cobros_dia', 'Cobros', 'm'], ['notas_dia', 'Notas crédito', 'm'],
            ['facturado_dia', 'Facturado', 'm'], ['ajuste_retro_desp', 'Ajuste retro', 'm'],
            ['saldo_fin_sistema', 'Saldo final', 'm'], ['disponible', 'Disponible', 'm'],
            ['dif_dia', 'Dif. sin explicar', 'm'], ['saldo_fin_calc_desp', 'Saldo fin calc.', 'm', false],
            ['limite', 'Límite', 'm', false], ['fecha_desde', 'Foto del', 't', false]
        ],
        movimientoDia: ['consumos_desp_dia', 'consumos_cortes_dia', 'cobros_dia', 'notas_dia', 'facturado_dia', 'ajuste_retro_desp', 'ajuste_retro_cortes']
    }
};

function edocta_esc(v) { return $('<div>').text(v == null ? '' : String(v)).html(); }
function edocta_num(v) { var n = parseFloat(v); return isNaN(n) ? 0 : n; }
function edocta_money(n) {
    return '$' + (Math.round(n * 100) / 100).toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

/** Columnas de DataTables a partir de la definición [clave, título, tipo, visible]. */
function edocta_columns(defs, t) {
    var numFmt = $.fn.dataTable.render.number(',', '.', 2, '$');
    return defs.map(function (d) {
        var col = { data: d[0], title: d[1], visible: d[3] !== false, defaultContent: '' };
        if (d[2] === 'm') {
            col.className = 'text-nowrap text-end';
            col.render = function (v, type) {
                if (v === null || v === undefined || v === '') return type === 'display' ? '<span class="text-muted">—</span>' : '';
                if (type !== 'display') return parseFloat(v);
                var n = parseFloat(v);
                // Diferencias y ajustes en color solo cuando no son 0
                if ((d[0] === 'dif_periodo' || d[0] === 'dif_dia' || d[0].indexOf('ajuste_retro') === 0) && Math.abs(n) >= 0.01) {
                    return '<span class="fw-bold text-warning">' + numFmt.display(n) + '</span>';
                }
                if ((d[0] === 'disponible' || d[0] === 'fin_sistema' && t === 'debit') && n < 0) {
                    return '<span class="text-danger">' + numFmt.display(n) + '</span>';
                }
                return numFmt.display(n);
            };
        } else if (d[2] === 'p') {
            col.className = 'text-nowrap text-end';
            col.render = function (v, type) {
                if (v === null || v === undefined) return type === 'display' ? '<span class="text-muted">—</span>' : '';
                if (type !== 'display') return v;
                var cls = v > 100 ? 'text-danger fw-bold' : (v >= 90 ? 'text-warning fw-bold' : '');
                return '<span class="' + cls + '">' + v.toFixed(1) + '%</span>';
            };
        } else if (d[2] === 'n') {
            col.className = 'text-center';
        } else if (d[2] === 'sn') {
            col.className = 'text-center';
            col.render = function (v) { return parseInt(v, 10) === 1 ? 'Sí' : 'No'; };
        } else if (d[2] === 'cli') {
            // El nombre viene de ControlGas (captura libre): siempre escapado
            col.className = 'text-nowrap';
            col.render = function (v, type) {
                if (type !== 'display') return v;
                return '<a href="#" class="edocta-cli" title="Ver día por día">' + edocta_esc(v) + '</a>';
            };
        } else {
            col.className = 'text-nowrap';
            col.render = $.fn.dataTable.render.text();
        }
        return col;
    });
}

/** Encabezado con filtros por columna + pie para totales (DataTables pone los títulos). */
function edocta_preparar_tabla($t, defs) {
    if ($.fn.DataTable.isDataTable($t)) {
        $t.DataTable().destroy();
    }
    $t.empty();
    var ths = defs.map(function () { return '<th></th>'; }).join('');
    $t.append('<thead><tr>' + ths + '</tr></thead><tbody></tbody><tfoot><tr>' + ths + '</tr></tfoot>');
}

function edocta_rango(t, rango) {
    var hasta = new Date(); hasta.setDate(hasta.getDate() - 1);
    var desde = new Date(hasta);
    var fmt = function (d) { return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0'); };
    if (rango === '7') { desde.setDate(desde.getDate() - 6); }
    else if (rango === 'mes') { desde.setDate(1); }
    else if (rango === 'mes_ant') { desde = new Date(hasta.getFullYear(), hasta.getMonth() - 1, 1); hasta = new Date(hasta.getFullYear(), hasta.getMonth(), 0); }
    $('#edocta_' + t + '_desde').val(fmt(desde));
    $('#edocta_' + t + '_hasta').val(fmt(hasta));
}

/** Indicadores sobre las filas filtradas de la tabla. */
function edocta_kpis(t, rows) {
    var s = function (k) { return rows.reduce(function (a, r) { return a + edocta_num(r[k]); }, 0); };
    var conMov = rows.filter(function (r) { return parseInt(r.dias_mov, 10) > 0; }).length;
    var conDif = rows.filter(function (r) { return Math.abs(edocta_num(r.dif_periodo)) >= 0.01; });
    var card = function (titulo, valor, sub, cls) {
        return '<div class="col-6 col-md-4 col-xl"><div class="card mb-0 h-100"><div class="card-body py-2">'
            + '<div class="small text-muted">' + titulo + '</div>'
            + '<div class="fs-5 fw-bold ' + (cls || '') + '">' + valor + '</div>'
            + (sub ? '<div class="small text-muted">' + sub + '</div>' : '') + '</div></div></div>';
    };
    var html = card('Clientes', rows.length.toLocaleString('es-MX'), conMov.toLocaleString('es-MX') + ' con movimiento')
        + card('Saldo inicial', edocta_money(s('ini_sistema')));
    if (t === 'debit') {
        var neg = rows.filter(function (r) { return edocta_num(r.fin_sistema) < 0; });
        html += card('Anticipos', edocta_money(s('anticipos_dia')), 'Bonificaciones ' + edocta_money(s('bonificaciones_dia')))
            + card('Consumos', edocta_money(s('consumos_desp_dia')), 'Cortes ' + edocta_money(s('consumos_cortes_dia')))
            + card('Saldo final', edocta_money(s('fin_sistema')))
            + card('Saldo negativo', neg.length.toLocaleString('es-MX') + ' clientes',
                   edocta_money(neg.reduce(function (a, r) { return a + edocta_num(r.fin_sistema); }, 0)), neg.length ? 'text-danger' : '');
    } else {
        var exc = rows.filter(function (r) { return edocta_num(r.limite) > 0 && edocta_num(r.disponible) < 0; });
        html += card('Consumos', edocta_money(s('consumos_desp_dia')), 'Cortes ' + edocta_money(s('consumos_cortes_dia')))
            + card('Cobros + NC', edocta_money(s('cobros_dia') + s('notas_dia')), 'Facturado ' + edocta_money(s('facturado_dia')))
            + card('Saldo final', edocta_money(s('fin_sistema')), 'Límite ' + edocta_money(s('limite')))
            + card('Pasados del límite', exc.length.toLocaleString('es-MX') + ' clientes',
                   'Exceso ' + edocta_money(-exc.reduce(function (a, r) { return a + edocta_num(r.disponible); }, 0)), exc.length ? 'text-danger' : '');
    }
    html += card('Dif. sin explicar', conDif.length.toLocaleString('es-MX') + ' clientes',
                 edocta_money(conDif.reduce(function (a, r) { return a + edocta_num(r.dif_periodo); }, 0)), conDif.length ? 'text-warning' : '');
    $('#edocta_' + t + '_kpis').html(html);
}

function estado_cuenta_table(t) {
    var cfg = EDOCTA[t];
    var $t = $('#edocta_' + t + '_table');
    edocta_preparar_tabla($t, cfg.cols);
    var moneyIdx = [];
    cfg.cols.forEach(function (d, i) { if (d[2] === 'm') moneyIdx.push(i); });

    $t.DataTable({
        ordering: true,
        order: [[1, 'asc']],
        dom: '<"top"Bf>rt<"bottom"lip>',
        paging: true,
        pageLength: 100,
        lengthMenu: [[50, 100, 500, -1], [50, 100, 500, 'Todos']],
        deferRender: true,
        columns: edocta_columns(cfg.cols, t),
        buttons: [
            { extend: 'excel', className: 'btn btn-success', text: ' Excel', title: 'Estado de cuenta ' + (t === 'credit' ? 'crédito' : 'débito'),
              exportOptions: { columns: ':visible', orthogonal: 'export' } },
            { extend: 'colvis', className: 'btn btn-secondary', text: 'Columnas' }
        ],
        ajax: {
            method: 'POST',
            url: routeUrl(cfg.url),
            data: function () { return { desde: $('#edocta_' + t + '_desde').val(), hasta: $('#edocta_' + t + '_hasta').val() }; },
            timeout: 60000,
            dataSrc: function (json) {
                $('#edocta_' + t + '_primera').text(json.primera_corrida || '—');
                $('#edocta_' + t + '_ultima').text(json.ultima_corrida || '—');
                $('#edocta_' + t + '_periodo').text(json.desde ? json.desde + ' al ' + json.hasta : '—');
                if (json.desde) { $('#edocta_' + t + '_desde').val(json.desde); $('#edocta_' + t + '_hasta').val(json.hasta); }
                // Aviso del rango solo como mensaje dentro de la pestaña (sin ventana emergente)
                $('#edocta_' + t + '_aviso').toggleClass('d-none', !json.message).find('span').text(json.message || '');
                return (json.data || []).map(function (r) {
                    r.variacion = (r.ini_sistema === null || r.fin_sistema === null) ? null : edocta_num(r.fin_sistema) - edocta_num(r.ini_sistema);
                    if (t === 'credit') {
                        r.pct_uso = edocta_num(r.limite) > 0 && r.fin_sistema !== null ? edocta_num(r.fin_sistema) / edocta_num(r.limite) * 100 : null;
                    }
                    return r;
                });
            },
            error: function () {
                $('.table-responsive').removeClass('loading');
                alertify.myAlert('<div class="text-center text-danger"><h4>¡Error!</h4><p>No se pudo consultar el estado de cuenta.</p></div>');
            },
            beforeSend: function () { $('.table-responsive').addClass('loading'); }
        },
        initComplete: function () {
            $('.table-responsive').removeClass('loading');
            // Filtro por columna en una segunda fila del encabezado
            var api = this.api();
            var $f = $('<tr class="filter"></tr>');
            api.columns().every(function () {
                var c = this;
                var $in = $('<input type="text" class="form-control form-control-sm" placeholder="Filtrar">')
                    .on('keyup change', function () { if (c.search() !== this.value) c.search(this.value).draw(); });
                $f.append($('<th></th>').append($in).toggle(c.visible()));
            });
            $(api.table().header()).append($f);
            // Al mostrar/ocultar columnas (botón Columnas) el filtro sigue a su columna
            api.on('column-visibility.dt', function (e, s, col, vis) { $f.children().eq(col).toggle(vis); });
        },
        footerCallback: function () {
            var api = this.api();
            var rows = api.rows({ search: 'applied' }).data().toArray();
            moneyIdx.forEach(function (idx) {
                var key = cfg.cols[idx][0];
                var total = rows.reduce(function (a, r) { return a + edocta_num(r[key]); }, 0);
                $(api.column(idx).footer()).html(edocta_money(total));
            });
            $(api.column(1).footer()).html('Total');
            edocta_kpis(t, rows);
        }
    });
}

/** Día por día de un cliente en el periodo consultado. */
function estado_cuenta_detalle(t, row) {
    var cfg = EDOCTA[t];
    var $t = $('#edocta_' + t + '_detalle');
    $('#edocta_' + t + '_modal_titulo').text(row.codcli + ' · ' + row.cliente);
    $('#edocta_' + t + '_modal_periodo').text($('#edocta_' + t + '_desde').val() + ' al ' + $('#edocta_' + t + '_hasta').val());
    edocta_preparar_tabla($t, cfg.detalle);
    var modal = bootstrap.Modal.getOrCreateInstance(document.getElementById('edocta_' + t + '_modal'));
    $('#edocta_' + t + '_modal').one('shown.bs.modal', function () { if ($.fn.DataTable.isDataTable($t)) $t.DataTable().columns.adjust(); });
    modal.show();
    var hayMov = function (r) { return cfg.movimientoDia.some(function (k) { return Math.abs(edocta_num(r[k])) >= 0.01; }) || Math.abs(edocta_num(r.dif_dia)) >= 0.01; };
    var datos = [];
    var dt = $t.DataTable({
        ordering: true,
        order: [[0, t === 'debit' ? 'desc' : 'asc']],
        dom: '<"top"B>rt<"bottom"i>',
        paging: false,
        columns: edocta_columns(cfg.detalle, t),
        data: [],
        buttons: [{ extend: 'excel', className: 'btn btn-success btn-sm', text: ' Excel',
                    title: 'Estado de cuenta ' + row.codcli + ' ' + row.cliente, exportOptions: { columns: ':visible', orthogonal: 'export' } }],
        language: { emptyTable: 'Cargando…', info: '_TOTAL_ días' }
    });
    var pintar = function () {
        var solo = $('#edocta_' + t + '_modal_mov').is(':checked');
        dt.clear().rows.add(solo ? datos.filter(hayMov) : datos).draw();
    };
    $('#edocta_' + t + '_modal_mov').off('change').on('change', pintar);
    $.post(routeUrl(cfg.urlDetalle), {
        codcli: row.codcli, desde: $('#edocta_' + t + '_desde').val(), hasta: $('#edocta_' + t + '_hasta').val()
    }, function (json) {
        datos = (json.data || []).map(function (r) {
            // Lo que ControlGas movió ese día y la foto no explica: Δ sistema − (movimientos + ajuste)
            r.dif_dia = (r.saldo_ini_sistema === null || r.saldo_fin_sistema === null) ? null
                : Math.round(((edocta_num(r.saldo_fin_sistema) - edocta_num(r.saldo_ini_sistema))
                    - (edocta_num(r.saldo_fin_calc_desp) - edocta_num(r.saldo_ini_calc_desp) + edocta_num(r.ajuste_retro_desp))) * 100) / 100;
            return r;
        });
        dt.settings()[0].oLanguage.sEmptyTable = 'Sin movimientos en el periodo';
        pintar();
    }, 'json').fail(function () {
        alertify.myAlert('<div class="text-center text-danger"><h4>¡Error!</h4><p>No se pudo consultar el detalle.</p></div>');
    });
}

function estado_cuenta_init(t) {
    var $t = $('#edocta_' + t + '_table');
    $('#edocta_' + t + '_btn').on('click', function () { estado_cuenta_table(t); });
    $('.edocta-rango[data-t="' + t + '"]').on('click', function () { edocta_rango(t, $(this).data('rango')); estado_cuenta_table(t); });
    // Filtros de la tabla (solo afectan a esta tabla)
    $.fn.dataTable.ext.search.push(function (settings, _data, _i, r) {
        if (settings.nTable.id !== 'edocta_' + t + '_table') return true;
        if ($('#edocta_' + t + '_f_mov').is(':checked') && !(parseInt(r.dias_mov, 10) > 0)) return false;
        if ($('#edocta_' + t + '_f_dif').is(':checked') && !(Math.abs(edocta_num(r.dif_periodo)) >= 0.01)) return false;
        if ($('#edocta_' + t + '_f_lim').is(':checked') && !(r.pct_uso !== null && r.pct_uso >= 90)) return false;
        if ($('#edocta_' + t + '_f_neg').is(':checked') && !(edocta_num(r.fin_sistema) < 0)) return false;
        return true;
    });
    $('.edocta-filtro[data-t="' + t + '"]').on('change', function () { $t.DataTable().draw(); });
    $t.on('click', 'a.edocta-cli', function (e) {
        e.preventDefault();
        estado_cuenta_detalle(t, $t.DataTable().row($(this).closest('tr')).data());
    });
    estado_cuenta_table(t);
}

// cargarGraficaDesdeController();

/* =====================================================================
   Expediente de facturas  (/income/expediente_facturas)
   ---------------------------------------------------------------------
   Patrón A de este archivo: función invocada por el botón, que destruye
   y reconstruye la tabla. NO declarar la DataTable a nivel superior:
   income.js se carga en todas las páginas de Ingresos y esos bloques
   correrían aunque la tabla no exista en el DOM.

   Las columnas NO se listan aquí: vienen de window.EXPEDIENTE_COLS, que
   la plantilla emite desde Income::EXPEDIENTE_COLUMNS (una sola fuente
   de verdad para PHP, Twig y JS).
   ===================================================================== */
async function expediente_facturas_table() {
    var codgas = $('#codgas').val();
    var codopr = $('#codopr').val();
    var from   = $('#from').val();
    var until  = $('#until').val();

    if (!codgas || !codopr) {
        alertify.myAlert(
            `<div class="container text-center text-warning">
                <h4 class="mt-2 text-warning">Faltan datos</h4>
            </div>
            <div class="text-dark">
                <p class="text-center">Selecciona la estación y el cliente antes de consultar.</p>
            </div>`
        );
        return;
    }

    if (from && until && from > until) {
        alertify.myAlert(
            `<div class="container text-center text-warning">
                <h4 class="mt-2 text-warning">Rango inválido</h4>
            </div>
            <div class="text-dark">
                <p class="text-center">La fecha "Desde" no puede ser posterior a la fecha "Hasta".</p>
            </div>`
        );
        return;
    }

    if ($.fn.DataTable.isDataTable('#expediente_facturas_table')) {
        $('#expediente_facturas_table').DataTable().destroy();
    }

    var cols = (window.EXPEDIENTE_COLS || []).map(function (c) {
        // defaultContent: el SP devuelve NULL en varias columnas (satext,
        // satnro, MontoAplicado...). Sin esto DataTables lanza warning y pinta
        // "undefined" en la celda.
        // visible: solo arrancan prendidas las que el PHP marca con 'show'.
        // El resto se agrega desde el botón "Columnas" sin recargar nada,
        // porque DataTables ya recibió los 51 campos en el mismo ajax.
        var col = { data: c.key, defaultContent: '', visible: c.show === true };

        if (c.type === 'money') {
            col.render = $.fn.dataTable.render.number(',', '.', 2, '$');
            col.className = 'text-end text-nowrap';
        } else if (c.type === 'dec3') {
            col.render = $.fn.dataTable.render.number(',', '.', 3, '');
            col.className = 'text-end text-nowrap';
        } else if (c.type === 'dec2') {
            col.render = $.fn.dataTable.render.number(',', '.', 2, '');
            col.className = 'text-end text-nowrap';
        } else if (c.type === 'int' || c.type === 'date') {
            col.className = 'text-center text-nowrap';
        } else {
            // Columnas de texto: varias son listas separadas por comas y muy
            // largas, se dejan envolver en lugar de estirar la tabla.
            col.className = 'cell-list';
        }
        return col;
    });

    // El SP devuelve un renglón por DESPACHO, así que se ordena por factura y,
    // dentro de ella, por folio de despacho, para que los despachos de una misma
    // factura queden juntos. Los índices se resuelven contra EXPEDIENTE_COLS en
    // lugar de escribirse a mano: reordenar columnas en el PHP no rompe esto.
    var order = ['NumeroFactura', 'FolioDespacho'].map(function (key) {
        return cols.findIndex(function (c) { return c.data === key; });
    }).filter(function (i) { return i >= 0; }).map(function (i) { return [i, 'asc']; });

    if (!order.length) {
        order = [[0, 'asc']];
    }

    $('#expediente_facturas_table').DataTable({
        columns: cols,
        order: order,
        scrollX: true,
        colReorder: true,
        dom: '<"top"Bf>rt<"bottom"lip>',
        paging: true,
        pageLength: 50,
        deferRender: true,
        buttons: [
            {
                extend: 'excel',
                className: 'btn btn-success',
                text: ' Excel',
                title: 'Expediente de facturas',
                // Respeta lo que el usuario dejó visible con colvis: con 51
                // columnas, exportarlas todas produce un Excel ilegible.
                exportOptions: { columns: ':visible' }
            },
            {
                extend: 'colvis',
                className: 'btn btn-secondary',
                text: ' Columnas'
            },
            {
                className: 'btn btn-info',
                text: ' TXT',
                titleAttr: 'Archivo posicional de vales (69 caracteres por renglon)',
                action: function (e, dt, node, config) {
                    expediente_facturas_txt(dt);
                }
            }
        ],
        ajax: {
            method: 'POST',
            url: '/income/expediente_facturas_table',
            data: {
                'codgas': codgas,
                'codopr': codopr,
                'from': from,
                'until': until
            },
            timeout: 600000,
            beforeSend: function () {
                $('.table-responsive').addClass('loading');
            },
            error: function () {
                $('.table-responsive').removeClass('loading');
                alertify.myAlert(
                    `<div class="container text-center text-danger">
                        <h4 class="mt-2 text-danger">¡Error!</h4>
                    </div>
                    <div class="text-dark">
                        <p class="text-center">No se pudo obtener el expediente de facturas. Intentelo nuevamente.</p>
                    </div>`
                );
            }
        },
        initComplete: function () {
            $('.table-responsive').removeClass('loading');
            // scrollX calcula anchos antes de que la pestaña termine de pintar;
            // este ajuste alinea encabezados con el cuerpo.
            this.api().columns.adjust();
        }
    });
}

/* =====================================================================
   Expediente de facturas -> TXT posicional de vales
   ---------------------------------------------------------------------
   Archivo de ancho fijo, SIN separadores: cada campo ocupa un numero exacto
   de caracteres y se rellena con espacios (numeros a la derecha, textos a la
   izquierda). Renglon de 69 caracteres, terminador CRLF:

     pos 1-9    (9)  Unidad ............ digitos, ceros a la izquierda
     pos 10     (1)  Combustible ....... 1 = magna, 3 = diesel
     pos 11-17  (7)  Monto ............. derecha, 2 decimales
     pos 18     (1)  ESPACIO ........... separador fijo, SIEMPRE en blanco
     pos 19-23  (5)  Litros ............ derecha, 2 decimales
     pos 24-29  (6)  Vale .............. digitos, ceros a la izquierda
     pos 30-35  (6)  Kilometraje ....... digitos, ceros a la izquierda
     pos 36-43  (8)  Fecha ............. ddmmaaaa
     pos 44     (1)  ESPACIO ........... separador fijo, SIEMPRE en blanco
     pos 45-49  (5)  Precio unitario ... derecha, 2 decimales
     pos 50-69 (20)  Producto .......... izquierda, relleno con espacios

   Los dos ESPACIO son separadores y no se invaden nunca: por eso Litros y
   Precio miden 5 y no 6. Como "120.00" son 6 caracteres, un valor de 100 o mas
   se escribe con 1 decimal ("120.0") en lugar de comerse el separador; ver
   expediente_txt_dec().

   Se arma en el navegador con los renglones que ya trajo el ajax: el SP tarda
   minutos y volver a llamarlo solo para exportar no tiene sentido.
   ===================================================================== */

/* Deja solo digitos, toma los ultimos `largo` y rellena con ceros.
   ControlGas guarda unidades de 10 digitos que empiezan con 8 y el receptor
   del TXT las quiere en 9: por eso se recorta por la izquierda. */
function expediente_txt_num(valor, largo) {
    var digitos = String(valor === null || valor === undefined ? '' : valor).replace(/\D/g, '');
    return digitos.slice(-largo).padStart(largo, '0');
}

/* FechaDespacho puede llegar como texto (aaaa-mm-dd o dd/mm/aaaa) o como el
   entero de ControlGas (dias desde 1900-01-01, el mismo que dateToInt() en PHP),
   asi que se aceptan las tres formas y siempre sale ddmmaaaa. */
function expediente_txt_fecha(valor) {
    if (valor === null || valor === undefined || valor === '') return '00000000';
    var s = String(valor).trim();

    var m = s.match(/^(\d{4})-(\d{2})-(\d{2})/);
    if (m) return m[3] + m[2] + m[1];

    m = s.match(/^(\d{1,2})[\/-](\d{1,2})[\/-](\d{4})/);
    if (m) return m[1].padStart(2, '0') + m[2].padStart(2, '0') + m[3];

    if (/^\d+$/.test(s)) {
        var d = new Date(Date.UTC(1900, 0, 1));
        d.setUTCDate(d.getUTCDate() + (parseInt(s, 10) - 1));
        return String(d.getUTCDate()).padStart(2, '0')
             + String(d.getUTCMonth() + 1).padStart(2, '0')
             + String(d.getUTCFullYear());
    }
    return '00000000';
}

/* Combustible del renglon.

   El SP no trae el codprd del despacho, solo CodigosProducto de la FACTURA
   (lista separada por comas). Ese campo no llega igual en todas las estaciones:
   unas mandan el numero (179, 181...) y otras el nombre ("Diesel Automotriz"),
   asi que se intenta primero por codigo y luego por nombre contra el catalogo
   de Income::EXPEDIENTE_TXT_PRODUCTOS.

   Cuando la factura trae varios productos distintos se usa el primero y el
   renglon se cuenta como dudoso; cuando no se reconoce nada se devuelve el
   valor crudo para poder mostrarlo en el aviso final. */
function expediente_txt_producto(row) {
    var mapa = window.EXPEDIENTE_TXT_PRODUCTOS || {};
    var crudo = row.CodigosProducto === null || row.CodigosProducto === undefined ? '' : row.CodigosProducto;
    var codigos = String(crudo)
        .split(',')
        .map(function (c) { return c.trim(); })
        .filter(function (c) { return c !== ''; });

    var distintos = codigos.filter(function (c, i) { return codigos.indexOf(c) === i; });
    var token = codigos[0] || '';
    // Sin acentos y en mayusculas: el nombre del producto llega escrito de
    // varias formas segun la estacion.
    var texto = token.toUpperCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');

    for (var familia in mapa) {
        if (!Object.prototype.hasOwnProperty.call(mapa, familia)) continue;
        var f = mapa[familia];

        var porCodigo = /^\d+$/.test(token) && f.codprd.indexOf(parseInt(token, 10)) >= 0;
        var porNombre = !porCodigo && (f.texto || []).some(function (t) { return texto.indexOf(t) >= 0; });

        if (porCodigo || porNombre) {
            return {
                digito: f.digito,
                nombre: f.nombre,
                dudoso: distintos.length > 1,
                desconocido: false,
                crudo: token
            };
        }
    }
    // Sin producto o fuera del catalogo: el renglon sale con el combustible en
    // blanco para que salte a la vista en el archivo, y el valor crudo se
    // reporta al final para saber que hay que agregar al catalogo.
    return { digito: ' ', nombre: '', dudoso: false, desconocido: true, crudo: token };
}

/* Numero alineado a la derecha en `largo` posiciones.

   Con 2 decimales no siempre cabe: Litros mide 5 y "120.00" son 6 caracteres.
   Como el ESPACIO de la izquierda es un separador fijo que no se puede invadir,
   en ese caso se baja a 1 decimal ("120.0"), que es la precision real con la
   que se reportan los litros de todos modos. Si ni asi cabe, se devuelve el
   valor completo y expediente_facturas_txt() cuenta el renglon como fuera de
   rango en vez de entregar un archivo mal alineado en silencio. */
function expediente_txt_dec(valor, largo) {
    var n = Number(valor) || 0;
    var txt = n.toFixed(2);
    if (txt.length > largo) txt = n.toFixed(1);
    return txt.padStart(largo);
}

function expediente_txt_linea(row, prod) {
    var litros = Number(row.VolumenDespachado) || 0;
    var monto  = Number(row.MontoDespachado) || 0;
    // El precio se deduce del volumen SIN redondear: en el ejemplo del cliente
    // 952.79 / 40.287 = 23.65, mientras que dividirlo entre los litros ya
    // redondeados (40.30) daria 23.64.
    var precio = litros ? monto / litros : 0;
    // Los litros se reportan a 1 decimal aunque se escriban con 2 (40.287 -> 40.30).
    var litrosRedondeados = Math.round(litros * 10) / 10;

    return expediente_txt_num(row.PlacaVehiculo, 9)
         + prod.digito
         + expediente_txt_dec(monto, 7)
         + ' '
         + expediente_txt_dec(litrosRedondeados, 5)
         + expediente_txt_num(row.FolioDespacho, 6)
         + expediente_txt_num(row.OdometroVehiculo, 6)
         + expediente_txt_fecha(row.FechaDespacho)
         + ' '
         + expediente_txt_dec(precio, 5)
         + prod.nombre.padEnd(20);
}

/* Dispara la descarga de un Blob con el nombre dado. */
function expediente_txt_descargar(blob, nombre) {
    var a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = nombre;
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    URL.revokeObjectURL(a.href);
}

/* Nombre de archivo a partir del numero de factura: es el identificador con el
   que el receptor los procesa, asi que se deja tal cual quitando solo lo que no
   puede ir en un nombre de archivo. */
function expediente_txt_nombre_factura(valor) {
    var limpio = String(valor === null || valor === undefined ? '' : valor)
        .trim()
        .replace(/[^A-Za-z0-9_-]/g, '');
    return limpio === '' ? 'SIN_FACTURA' : limpio;
}

/* Un archivo TXT por factura, con sus despachos.

   Cuando hay varias facturas se entregan dentro de un ZIP: el navegador bloquea
   las descargas multiples automaticas, y aqui una consulta de un mes son
   decenas de facturas. Con una sola factura se descarga el .txt directo. */
function expediente_facturas_txt(dt) {
    // search: 'applied' respeta el buscador de la tabla; el orden es el que el
    // usuario tenga puesto en pantalla.
    var filas = dt.rows({ search: 'applied' }).data().toArray();

    var porFactura = {};   // numero de factura -> renglones del archivo
    var facturas = [];     // mismo orden en que aparecen en pantalla

    var totalVales = 0;
    var sinDespacho = 0, dudosos = 0, desconocidos = 0, largoRaro = 0, sinFactura = 0;
    // Valores de CodigosProducto que no estan en el catalogo, para mostrarlos
    // en el aviso: sin esto la unica pista es la posicion 10 en blanco.
    var noReconocidos = [];

    filas.forEach(function (row) {
        // Una factura sin despachos ocupa un renglon del SP con los campos del
        // despacho vacios: no es un vale y no va en el archivo.
        var folio  = expediente_txt_num(row.FolioDespacho, 6);
        var litros = Number(row.VolumenDespachado) || 0;
        if (folio === '000000' && litros === 0) { sinDespacho++; return; }

        var prod = expediente_txt_producto(row);
        if (prod.dudoso) dudosos++;
        if (prod.desconocido) {
            desconocidos++;
            var etiqueta = prod.crudo === '' ? '(vacio)' : prod.crudo;
            if (noReconocidos.indexOf(etiqueta) < 0) noReconocidos.push(etiqueta);
        }

        var linea = expediente_txt_linea(row, prod);
        // Red de seguridad: expediente_txt_dec() ya baja a 1 decimal lo que no
        // cabe, pero un valor absurdo (monto de 7 enteros, litros de 5)
        // recorreria el resto del renglon. Se cuenta y se avisa, en vez de
        // cortarlo en silencio y entregar un archivo que el receptor lee mal.
        if (linea.length !== 69) largoRaro++;

        var factura = expediente_txt_nombre_factura(row.NumeroFactura);
        if (factura === 'SIN_FACTURA') sinFactura++;
        if (!porFactura[factura]) {
            porFactura[factura] = [];
            facturas.push(factura);
        }
        porFactura[factura].push(linea);
        totalVales++;
    });

    if (!facturas.length) {
        alertify.myAlert(
            `<div class="container text-center text-warning">
                <h4 class="mt-2 text-warning">Sin despachos</h4>
            </div>
            <div class="text-dark">
                <p class="text-center">La consulta actual no tiene renglones con despacho para exportar.</p>
            </div>`
        );
        return;
    }

    var mostrarAvisos = function () {
        var avisos = [];
        if (sinDespacho)  avisos.push(sinDespacho + ' renglon(es) sin despacho que no se exportaron.');
        if (sinFactura)   avisos.push(sinFactura + ' despacho(s) sin numero de factura: quedaron en SIN_FACTURA.txt.');
        if (desconocidos) avisos.push(desconocidos + ' renglon(es) sin combustible identificable (posicion 10 en blanco). Codigos de producto no reconocidos: '
                                      + noReconocidos.slice(0, 5).join(' | ')
                                      + (noReconocidos.length > 5 ? ' ...y ' + (noReconocidos.length - 5) + ' mas' : ''));
        if (dudosos)      avisos.push(dudosos + ' renglon(es) de facturas con varios productos: se uso el primero.');
        if (largoRaro)    avisos.push(largoRaro + ' renglon(es) no miden 69 caracteres (monto o litros fuera de rango).');
        if (!avisos.length) return;

        alertify.myAlert(
            `<div class="container text-center text-warning">
                <h4 class="mt-2 text-warning">Archivo generado con avisos</h4>
            </div>
            <div class="text-dark">
                <p class="text-center">${facturas.length} archivo(s) con ${totalVales} vale(s) en total.</p>
                <ul>${avisos.map(function (a) { return '<li>' + a + '</li>'; }).join('')}</ul>
            </div>`
        );
    };

    var contenido = function (factura) {
        return porFactura[factura].join('\r\n') + '\r\n';
    };

    // Una sola factura: no tiene caso empaquetarla.
    if (facturas.length === 1) {
        expediente_txt_descargar(
            new Blob([contenido(facturas[0])], { type: 'text/plain;charset=utf-8' }),
            facturas[0] + '.txt'
        );
        mostrarAvisos();
        return;
    }

    if (typeof JSZip === 'undefined') {
        // base.html carga jszip en todas las paginas (lo necesita el boton de
        // Excel); si falta, avisar es mejor que soltar 30 descargas seguidas.
        alertify.myAlert(
            `<div class="container text-center text-danger">
                <h4 class="mt-2 text-danger">Falta JSZip</h4>
            </div>
            <div class="text-dark">
                <p class="text-center">No se pudo armar el ZIP con los ${facturas.length} archivos. Recarga la pagina e intentalo de nuevo.</p>
            </div>`
        );
        return;
    }

    var zip = new JSZip();
    facturas.forEach(function (factura) {
        zip.file(factura + '.txt', contenido(factura));
    });

    var nombreZip = 'vales_' + ($('#codgas').val() || '0') + '_' + ($('#codopr').val() || '0')
                  + ($('#from').val()  ? '_' + $('#from').val()  : '')
                  + ($('#until').val() ? '_' + $('#until').val() : '') + '.zip';

    zip.generateAsync({ type: 'blob' }).then(function (blob) {
        expediente_txt_descargar(blob, nombreZip);
        mostrarAvisos();
    });
}
