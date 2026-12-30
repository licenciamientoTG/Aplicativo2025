/**
 * Cumplimiento LFPIORPI — pestañas Avisos, Eventos por mes, Control de avisos y Detalle CFDI.
 * Nada se consulta hasta presionar Buscar. Todo texto dinámico pasa por escHtml.
 */
(function ($) {
    'use strict';

    var U = window.PldUtil, esc = U.escHtml, dinero = U.dinero;
    var MESES = ['Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'];
    var ESTATUS = { pendiente: 'Pendiente', enviado: 'Enviado - falta acuse', presentado: 'Presentado' };
    var POR_PAGINA = 200;

    var anual = { filas: [], control: [], captura: false, pedido: 0, listo: false, entidades: [] };
    var det = { filas: [], umbral: 0, captura: false, pagina: 0, pedido: 0, listo: false };
    var CAT = window.PLD_CATALOGOS || { instrumentos: {}, monedas: {} };
    var liq = null; // { op, captura } de la operación abierta en el modal

    function texto(sel) { return ($(sel).val() || '').toLowerCase().trim(); }
    function cuerpo($t, cab, filas, cols) {
        $t.html('<thead><tr>' + cab + '</tr></thead><tbody>' +
            (filas || '<tr><td colspan="' + cols + '" class="text-center text-muted py-3">Sin resultados.</td></tr>') + '</tbody>');
    }
    function opciones(catalogo, actual, vacio) {
        return (vacio ? '<option value="">' + vacio + '</option>' : '') + Object.keys(catalogo).map(function (k) {
            return '<option value="' + esc(k) + '"' + (String(actual) === k ? ' selected' : '') + '>' + esc(k + ', ' + catalogo[k]) + '</option>';
        }).join('');
    }
    function formaCobro(o) {
        var nombres = [];
        (o.pagos || []).forEach(function (p) {
            var n = CAT.instrumentos[p.instrumento] || p.instrumento;
            if (nombres.indexOf(n) === -1) { nombres.push(n); }
        });
        return nombres.join(', ');
    }
    function botonFactura(o, origen, i, j) {
        var hecho = o.pagos && o.pagos.length;
        return '<button type="button" class="btn btn-sm ' + (hecho ? 'btn-outline-success' : 'btn-outline-secondary') + ' py-0 px-1 me-1 mb-1 pld-liq" data-origen="' + origen +
            '" data-i="' + i + '" data-j="' + j + '" title="' + esc(hecho ? formaCobro(o) : 'Sin datos de liquidación') + '">' +
            (hecho ? '<i class="fas fa-check"></i> ' : '') + esc(U.facturaSerie(o.tip, o.nro)) + '</button>';
    }
    function tarjetas($c, lista) {
        $c.html(lista.map(function (x) {
            return '<div class="pld-card' + (x[2] ? ' alerta' : '') + '"><div class="n">' + esc(x[1]) + '</div><div class="t">' + esc(x[0]) + '</div></div>';
        }).join('')).toggleClass('d-none', !lista.length);
    }
    function cardsAnual(control) {
        var presentados = 0, vencidos = 0, monto = 0, ops = 0, sinPago = 0, sinExp = {}, hoy = new Date().toLocaleDateString('en-CA');
        control.forEach(function (c) {
            if (c.estatus === 'presentado') { presentados++; } else if (c.limite < hoy) { vencidos++; }
            monto += U.sinIva() ? c.subtotal : c.total;
            c.facturas.forEach(function (o) { ops++; if (!o.pagos.length) { sinPago++; } });
            if (c.expediente !== 'completo' && c.expediente !== 'gestionado_fuera') { sinExp[c.clave] = true; }
        });
        tarjetas($('#pld_cards_anual'), [
            ['Avisos del año', control.length], ['Presentados', presentados], ['Por presentar', control.length - presentados],
            ['Plazo vencido', vencidos, vencidos > 0], ['Monto en avisos (' + (U.sinIva() ? 'sin' : 'con') + ' IVA)', dinero(monto)], ['Operaciones a declarar', ops],
            ['Sin forma de cobro', sinPago, sinPago > 0], ['Clientes sin expediente completo', Object.keys(sinExp).length, Object.keys(sinExp).length > 0]
        ]);
    }
    // -------------------------------------------------- Modal de liquidación
    function filaPago(p) {
        var dis = liq.captura ? '' : ' disabled';
        return '<tr><td><input type="date" name="fecha_pago" class="form-control form-control-sm" max="' + new Date().toLocaleDateString('en-CA') + '" value="' + esc(p.fecha_pago) + '"' + dis + '></td>' +
            '<td><select name="instrumento" class="form-select form-select-sm"' + dis + '>' + opciones(CAT.instrumentos, p.instrumento, 'Por definir') + '</select></td>' +
            '<td><select name="moneda" class="form-select form-select-sm"' + dis + '>' + opciones(CAT.monedas, p.moneda) + '</select></td>' +
            '<td><input type="number" name="monto" step="0.01" min="0.01" class="form-control form-control-sm text-end" value="' + esc(Number(p.monto).toFixed(2)) + '"' + dis + '></td>' +
            '<td><button type="button" class="btn btn-sm btn-link text-danger pld-liq-quitar" title="Quitar pago"' + dis + '><i class="fas fa-times"></i></button></td></tr>';
    }
    function abrirLiquidacion(o, captura) {
        liq = { op: o, captura: captura };
        var pagos = o.pagos && o.pagos.length ? o.pagos : [{ fecha_pago: o.fecha, instrumento: '', moneda: 1, monto: o.monto }];
        $('#pld_liq_titulo').text('· ' + U.facturaSerie(o.tip, o.nro) + ' · ' + dinero(o.monto));
        $('#pld_liq_filas').html(pagos.map(filaPago).join(''));
        $('#pld_liq_agregar, #pld_liq_guardar').prop('disabled', !captura);
        $('#pld_liq_nota').text(captura ? 'Fecha y monto se proponen con los de la factura: confirma contra el depósito real.' :
            'Solo consulta: falta correr docs/sql/pld_avisos_control.sql.');
        $('#modal_pld_liq').modal('show');
    }
    function guardarLiquidacion() {
        var o = liq.op, $b = $('#pld_liq_guardar');
        var pagos = $('#pld_liq_filas tr').map(function () {
            var p = {};
            $(this).find('input, select').each(function () { p[this.name] = this.value; });
            return p;
        }).get();
        U.ocupado($b, true);
        U.ajaxPost(routeUrl('pld.liquidacion_guardar'), { codgas: o.codgas, tip: o.tip, nro: o.nro, pagos: JSON.stringify(pagos) }, false)
            .done(function (r) {
                // La misma operación puede estar cargada en Control de avisos y en Detalle
                var copias = det.filas.slice();
                anual.control.forEach(function (c) { copias = copias.concat(c.facturas); });
                copias.forEach(function (x) {
                    if (x.codgas === o.codgas && x.tip === o.tip && x.nro === o.nro) { x.pagos = r.pagos; }
                });
                pintarAnual();
                pintarDetalle();
                $('#modal_pld_liq').modal('hide');
                alertify.success('Liquidación guardada');
            })
            .fail(function (xhr) { alertify.error(esc(U.errorDe(xhr, 'No se pudo guardar'))); })
            .always(function () { U.ocupado($b, false); });
    }

    // ------------------------------------------------------------ Vistas anuales
    var TABLAS_ANUALES = '#pld_tabla_avisos, #pld_tabla_eventos, #pld_tabla_control';

    function visibles(lista) {
        var e = anual.entidades;
        return lista.filter(function (f) { return !e.length || e.indexOf(String(f.codemp)) !== -1; });
    }

    // Quita DataTables (si lo tiene) y devuelve lo que había escrito en su buscador
    function soltarTabla($t) {
        if (!$.fn.DataTable.isDataTable($t)) { return ''; }
        var buscado = $t.DataTable().search();
        $t.DataTable().destroy();
        return buscado;
    }
    function vaciarAnual() {
        $(TABLAS_ANUALES).each(function () { soltarTabla($(this)); $(this).empty(); });
    }
    // Tabla anual con buscador y orden de DataTables; solo la tabla hace scroll, el buscador se queda fijo
    function tablaBuscable($t, cab, filas) {
        var buscado = soltarTabla($t);
        $t.html('<thead><tr>' + cab + '</tr></thead><tbody>' + filas + '</tbody>');
        $t.DataTable({
            paging: false, info: false, order: [], autoWidth: false, search: { search: buscado },
            dom: '<"pld-dt-buscar"f><"pld-scroll"t>',
            language: { search: 'Buscar:', zeroRecords: 'Sin resultados.', emptyTable: 'Sin resultados.' }
        });
    }

    // Renglones de totales al pie (los mismos que el Excel trae debajo de Avisos y de Eventos),
    // sobre las filas que el buscador deja visibles
    function pieMatriz($t, filas, campo) {
        var visiblesDt = $t.DataTable().rows({ search: 'applied' }).nodes().toArray().map(function (tr) { return filas[Number($(tr).data('i'))]; });
        function porMes(valor) {
            return MESES.map(function (m, i) { return visiblesDt.reduce(function (s, f) { return s + valor(f, i); }, 0); });
        }
        function renglon(etiqueta, meses, formato, total) {
            return '<tr><td colspan="4">' + etiqueta + '</td>' + meses.map(function (v) { return '<td class="num">' + (v ? esc(formato(v)) : '') + '</td>'; }).join('') +
                '<td class="num">' + (total === null ? '' : esc(formato(total))) + '</td><td></td></tr>';
        }
        function suma(lista) { return lista.reduce(function (s, v) { return s + v; }, 0); }
        var html;
        if (campo === 'ev') {
            var eventos = porMes(function (f, i) { return f.ev[i]; });
            html = renglon('Total eventos por mes', eventos, String, suma(eventos));
        } else {
            var actividad = porMes(function (f, i) { return f.dep[i] > 0 ? 1 : 0; });
            var avisos = porMes(function (f, i) { return f.meses_aviso[i + 1] ? 1 : 0; });
            var depositos = porMes(function (f, i) { return U.sinIva() ? f.dep_sub[i] : f.dep[i]; });
            var anio = Number($('#pld_anio').val());
            // Día 17 del mes siguiente, la misma regla que PldCumplimiento::limiteAviso
            var limites = MESES.map(function (m, i) { return new Date(anio, i + 1, 17).toLocaleDateString('en-CA'); });
            html = renglon('Clientes con actividad', actividad, String, null) +
                renglon('Avisos a presentar', avisos, String, suma(avisos)) +
                renglon('Suma de depósitos', depositos, dinero, suma(depositos)) +
                renglon('Fecha límite del aviso', limites, U.fechaMx, null);
        }
        $t.children('tfoot').remove();
        $t.append('<tfoot>' + html + '</tfoot>');
    }

    function matriz($t, filas, campo, formato, etiquetaTotal) {
        var cab = '<th>Razón social</th><th>Cliente</th><th>RFC</th><th>Persona</th>' +
            MESES.map(function (m) { return '<th class="text-end">' + m + '</th>'; }).join('') +
            '<th class="text-end">' + etiquetaTotal + '</th><th class="text-center">Meses con aviso</th>';
        var html = filas.map(function (f, indice) {
            var sub = campo === 'dep' && U.sinIva();
            var celdas = f[sub ? 'dep_sub' : campo].map(function (v, i) {
                var n = f.meses_aviso[i + 1];
                return '<td class="num' + (n ? ' pld-rojo" title="' + esc('La suma del mes llega al umbral (' + n + ' operación(es))') : '') + '">' +
                    (v ? esc(formato(v)) : '') + '</td>';
            }).join('');
            var avisos = Object.keys(f.meses_aviso).length;
            return '<tr data-i="' + indice + '"><td>' + esc(f.entidad) + '</td><td class="cli" title="' + esc(f.cliente) + '">' + esc(f.cliente) + '</td>' +
                '<td class="pld-rfc">' + esc(f.rfc) + '</td><td>' + U.persona(f.persona) + '</td>' + celdas +
                '<td class="num"><strong>' + esc(formato(campo === 'dep' ? (sub ? f.total_sub : f.total) : f.eventos)) + '</strong></td>' +
                '<td class="text-center">' + (avisos ? '<strong class="text-danger">' + avisos + '</strong>' : '0') + '</td></tr>';
        }).join('');
        $t.off('draw.dt.pld');
        tablaBuscable($t, cab, html);
        $t.on('draw.dt.pld', function () { pieMatriz($t, filas, campo); });
        pieMatriz($t, filas, campo);
    }

    function pintarControl(filas) {
        var cab = '<th>Mes</th><th>Fecha límite</th><th>Razón social</th><th>Cliente</th><th class="text-end">Depósito del mes (<span class="pld-iva-txt">' + (U.sinIva() ? 'sin IVA' : 'con IVA') + '</span>)</th>' +
            '<th class="text-center">Operaciones</th><th class="text-end">Subtotal</th><th class="text-end">IVA</th><th class="text-end">Total</th>' +
            '<th>Facturas (clic: liquidación)</th><th>Expediente</th><th>No. de tarjetas</th><th>Referencia (contrato)</th><th>Fecha de envío</th><th>Folio de acuse</th><th>Folio portal</th><th>Observaciones</th><th>Estatus</th><th></th>';
        var hoy = new Date().toLocaleDateString('en-CA');
        var html = filas.map(function (c) {
            var i = anual.control.indexOf(c);
            var dis = anual.captura ? '' : ' disabled';
            function campo(n, tipo, ancho, max) {
                return '<td><input type="' + tipo + '" name="' + n + '" class="form-control form-control-sm" style="min-width:' + ancho + '" maxlength="' + max + '" value="' + esc(c[n]) + '"' + dis + '></td>';
            }
            var vencido = c.estatus !== 'presentado' && c.limite < hoy;
            return '<tr data-i="' + i + '"><td data-order="' + esc(c.mes) + '">' + esc(MESES[Number(c.mes.slice(5)) - 1]) + '</td>' +
                '<td data-order="' + esc(c.limite) + '"' + (vencido ? ' class="pld-rojo" title="Plazo vencido sin acuse"' : '') + '>' + esc(U.fechaMx(c.limite)) + '</td>' +
                '<td>' + esc(c.entidad) + '</td><td>' + esc(c.cliente) + '<div class="pld-rfc">' + esc(c.rfc) + '</div></td>' +
                '<td class="pld-monto pld-dep">' + esc(dinero(U.sinIva() ? c.deposito_sub : c.deposito)) + '</td><td class="text-center">' + esc(c.n_ops) + '</td>' +
                '<td class="pld-monto">' + esc(dinero(c.subtotal)) + '</td><td class="pld-monto">' + esc(dinero(c.iva)) + '</td>' +
                '<td class="pld-monto">' + esc(dinero(c.total)) + '</td><td style="min-width:14rem">' +
                c.facturas.map(function (o, j) { return botonFactura(o, 'control', i, j); }).join('') + '</td>' +
                '<td><span class="pld-badge est-' + esc(c.expediente) + '">' + esc(U.ETIQUETAS[c.expediente] || c.expediente) + '</span></td>' +
                campo('num_tarjetas', 'number', '6rem', 7) + campo('referencia', 'text', '10rem', 60) +
                campo('fecha_envio', 'date', '9rem', 10) + campo('folio_acuse', 'text', '9rem', 60) +
                campo('folio_portal', 'text', '9rem', 60) + campo('observaciones', 'text', '14rem', 500) +
                '<td><span class="pld-badge est-' + esc(c.estatus) + '">' + esc(ESTATUS[c.estatus]) + '</span></td>' +
                '<td>' + (anual.captura ? '<button type="button" class="btn btn-sm btn-outline-primary pld-guardar-control">Guardar</button>' : '') + '</td></tr>';
        }).join('');
        tablaBuscable($('#pld_tabla_control'), cab, html);
    }

    // Lista desplegable de razones sociales con selección múltiple (ninguna marcada = todas).
    // Solo se arma al consultar el año: repintarla al marcar una casilla cerraría el menú.
    function pintarRazones() {
        var nombres = {}, avisos = {};
        anual.filas.forEach(function (f) { nombres[f.codemp] = f.entidad; });
        anual.control.forEach(function (c) { avisos[c.codemp] = (avisos[c.codemp] || 0) + 1; });
        var claves = Object.keys(nombres).sort(function (a, b) { return (avisos[b] || 0) - (avisos[a] || 0) || nombres[a].localeCompare(nombres[b]); });
        // Se conservan las marcadas que sigan existiendo en el año consultado
        anual.entidades = anual.entidades.filter(function (k) { return nombres[k] !== undefined; });
        var opciones = claves.map(function (k) {
            return '<li><label class="dropdown-item d-flex align-items-center gap-2 mb-0"><input type="checkbox" class="form-check-input mt-0" value="' + esc(k) + '"' +
                (anual.entidades.indexOf(k) !== -1 ? ' checked' : '') + '><span class="pld-rs-nombre">' + esc(nombres[k]) + '</span>' +
                '<span class="badge bg-secondary ms-auto">' + esc(avisos[k] || 0) + '</span></label></li>';
        }).join('');
        $('#pld_razones').html('<div class="dropdown"><button type="button" class="btn btn-sm btn-outline-primary dropdown-toggle" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" style="min-width:18rem;text-align:left;"></button>' +
            '<ul class="dropdown-menu shadow" style="min-width:18rem;max-height:20rem;overflow:auto;">' +
            '<li><button type="button" class="dropdown-item small text-primary pld-rs-todas">Mostrar todas</button></li><li><hr class="dropdown-divider"></li>' +
            opciones + '</ul></div>').removeClass('d-none');
        etiquetaRazones();
    }
    function etiquetaRazones() {
        var marcadas = $('#pld_razones input:checked').map(function () { return $(this).closest('label').find('.pld-rs-nombre').text(); }).get();
        var t = !marcadas.length ? 'Todas las razones sociales' : (marcadas.length <= 2 ? marcadas.join(', ') : marcadas.length + ' razones sociales');
        $('#pld_razones .dropdown-toggle').text(t);
    }

    function pintarAnual() {
        if (!anual.listo) { return; }
        var solo = $('#pld_solo_aviso').is(':checked');
        var filas = visibles(anual.filas).filter(function (f) { return !solo || Object.keys(f.meses_aviso).length; });
        var control = visibles(anual.control);
        matriz($('#pld_tabla_avisos'), filas, 'dep', dinero, 'Total del año');
        matriz($('#pld_tabla_eventos'), filas, 'ev', String, 'Total eventos');
        pintarControl(control);
        cardsAnual(control);
        $('#pld_sin_captura').toggleClass('d-none', anual.captura);
        $('#pld_conteo_anual').text(filas.length + ' cliente(s) · ' + control.length + ' aviso(s)');
    }

    // Al cambiar con/sin IVA. Control de avisos se actualiza celda por celda para no perder lo capturado sin guardar
    function cambiarIva() {
        pintarDetalle();
        if (!anual.listo) { return; }
        var solo = $('#pld_solo_aviso').is(':checked');
        var filas = visibles(anual.filas).filter(function (f) { return !solo || Object.keys(f.meses_aviso).length; });
        matriz($('#pld_tabla_avisos'), filas, 'dep', dinero, 'Total del año');
        var $c = $('#pld_tabla_control');
        if ($.fn.DataTable.isDataTable($c)) {
            $c.DataTable().rows().nodes().to$().each(function () {
                var c = anual.control[Number($(this).data('i'))];
                if (c) { $(this).children('.pld-dep').text(dinero(U.sinIva() ? c.deposito_sub : c.deposito)); }
            });
        }
        cardsAnual(visibles(anual.control));
    }

    function limpiarAnual(mensaje) {
        anual.pedido++;
        anual.listo = false;
        vaciarAnual();
        tarjetas($('#pld_cards_anual'), []);
        $('#pld_razones').empty().addClass('d-none');
        $('#pld_conteo_anual').text(mensaje);
        U.ocupado($('#pld_btn_anio'), false);
    }

    function cargarAnual() {
        limpiarAnual('Consultando ControlGas…');
        var pedido = anual.pedido;
        var $b = $('#pld_btn_anio');
        U.ocupado($b, true);
        $(TABLAS_ANUALES)
            .html('<tbody><tr><td>' + U.cargador('Consultando el año en ControlGas, puede tardar unos segundos…') + '</td></tr></tbody>');
        $.getJSON(routeUrl('pld.anual', { anio: $('#pld_anio').val() }))
            .done(function (r) {
                if (pedido !== anual.pedido) { return; }
                anual.filas = r.filas || [];
                anual.control = r.control || [];
                anual.captura = !!r.captura;
                anual.listo = true;
                pintarRazones();
                pintarAnual();
            })
            .fail(function (xhr) {
                if (pedido !== anual.pedido) { return; }
                vaciarAnual();
                $('#pld_conteo_anual').text(U.errorDe(xhr, 'No se pudo consultar el año'));
            })
            .always(function () { if (pedido === anual.pedido) { U.ocupado($b, false); } });
    }

    // -------------------------------------------------------------- Detalle CFDI
    function pintarDetalle() {
        if (!det.listo) { return; }
        var t = texto('#pld_buscar_det'), solo = $('#pld_det_sobre').is(':checked');
        var filas = det.filas.filter(function (o) {
            if (solo && !o.aviso) { return false; }
            return !t || (o.cliente + ' ' + o.rfc + ' ' + U.facturaSerie(o.tip, o.nro) + ' ' + (o.uuid || '')).toLowerCase().indexOf(t) !== -1;
        });
        var paginas = Math.max(1, Math.ceil(filas.length / POR_PAGINA));
        det.pagina = Math.min(Math.max(det.pagina, 0), paginas - 1);
        var total = filas.reduce(function (s, o) { return s + (U.sinIva() ? o.subtotal : o.monto); }, 0);
        var html = filas.slice(det.pagina * POR_PAGINA, (det.pagina + 1) * POR_PAGINA).map(function (o) {
            return '<tr><td>' + esc(o.entidad) + '</td><td>' + esc(o.cliente) + '</td><td class="pld-rfc">' + esc(o.rfc) + '</td>' +
                '<td>' + esc(U.facturaSerie(o.tip, o.nro)) + '</td><td>' + esc(U.fechaMx(o.fecha)) + '</td>' +
                '<td class="pld-monto' + (o.aviso ? ' pld-rojo' : '') + '">' + esc(dinero(o.subtotal)) + '</td>' +
                '<td class="pld-monto">' + esc(dinero(o.monto - o.subtotal)) + '</td><td class="pld-monto">' + esc(dinero(o.monto)) + '</td>' +
                '<td class="pld-uuid">' + esc(o.uuid || '') + '</td>' +
                '<td class="small">' + (formaCobro(o) ? esc(formaCobro(o)) : '<span class="text-muted">Por definir</span>') + '</td>' +
                '<td>' + botonFactura(o, 'detalle', det.filas.indexOf(o), 0) + '</td></tr>';
        }).join('');
        cuerpo($('#pld_tabla_det'), '<th>Razón social</th><th>Cliente</th><th>RFC</th><th>Factura</th><th>Fecha</th>' +
            '<th class="text-end">Subtotal</th><th class="text-end">IVA</th><th class="text-end">Total</th><th>UUID</th>' +
            '<th>Forma de cobro</th><th>Liquidación</th>', html, 11);
        $('#pld_conteo_det').text(filas.length + ' movimiento(s) · ' + dinero(total) + (U.sinIva() ? ' sin IVA' : ' con IVA') + ' · umbral ' + dinero(det.umbral) + ' sobre la suma del mes');
        $('#pld_pag').toggleClass('d-none', paginas < 2).find('span').text('Página ' + (det.pagina + 1) + ' de ' + paginas);
    }

    function limpiarDetalle(mensaje) {
        det.pedido++;
        det.listo = false;
        $('#pld_tabla_det').empty();
        $('#pld_pag').addClass('d-none');
        $('#pld_conteo_det').text(mensaje);
        U.ocupado($('#pld_btn_det'), false);
    }

    function cargarDetalle() {
        var mes = $('#pld_mes_det').val();
        if (!/^\d{4}-\d{2}$/.test(mes)) { return; }
        limpiarDetalle('Consultando ControlGas…');
        var pedido = det.pedido;
        var $b = $('#pld_btn_det');
        U.ocupado($b, true);
        $('#pld_tabla_det').html('<tbody><tr><td>' + U.cargador('Consultando los anticipos del mes…') + '</td></tr></tbody>');
        $.getJSON(routeUrl('pld.detalle', { mes: mes }))
            .done(function (r) {
                if (pedido !== det.pedido) { return; }
                det.filas = r.filas || [];
                det.umbral = r.umbral;
                det.captura = !!r.captura;
                det.pagina = 0;
                det.listo = true;
                pintarDetalle();
            })
            .fail(function (xhr) {
                if (pedido !== det.pedido) { return; }
                $('#pld_tabla_det').empty();
                $('#pld_conteo_det').text(U.errorDe(xhr, 'No se pudo consultar el mes'));
            })
            .always(function () { if (pedido === det.pedido) { U.ocupado($b, false); } });
    }

    // --------------------------- Pestaña Expedientes (física / moral)
    var refPedido = 0, refListo = false, ref = null;
    var TABLAS = { fisica: '#pld_tabla_pf', moral: '#pld_tabla_pm', derecho_publico: '#pld_tabla_dp' };
    var SEMAFORO = { sin_registro: ['Sin registro', 'sin_expediente'], vigente: ['Vigente', 'completo'], por_vencer: ['Por vencer', 'por_actualizar'], vencida: ['Vencida', 'incompleto'] };
    var DOC = { si: ['Sí', 'text-success'], no: ['No', 'text-danger'], na: ['N/A', 'text-muted'] };

    function tablaExpedientes($t, columnas, filas) {
        var cab = '<th>No.</th><th>Cliente</th><th>RFC</th><th>Persona</th><th>Razón social que le vende</th>' +
            columnas.map(function (c) { return '<th class="text-center" style="white-space:normal;min-width:7rem">' + esc(c.nombre) + '</th>'; }).join('') +
            '<th class="text-end">% completo</th><th>Estatus</th><th class="text-center">Superó umbral</th><th>Última actualización</th><th>Próxima</th>' +
            '<th class="text-end">Días</th><th>Vigencia</th><th></th>';
        var html = filas.map(function (f, i) {
            var s = SEMAFORO[f.semaforo];
            return '<tr><td>' + (i + 1) + '</td><td class="cli" title="' + esc(f.cliente) + '">' + esc(f.cliente) + '</td><td class="pld-rfc">' + esc(f.rfc) + '</td><td>' + U.persona(f.persona) + '</td>' +
                '<td class="small">' + esc(f.entidades.join(', ')) + '</td>' +
                columnas.map(function (c) { var d = DOC[f.docs[c.codigo]]; return '<td class="text-center ' + d[1] + '">' + d[0] + '</td>'; }).join('') +
                '<td class="num">' + esc(f.avance) + ' %</td>' +
                '<td><span class="pld-badge est-' + esc(f.estado) + '">' + esc(U.ETIQUETAS[f.estado] || f.estado) + '</span></td>' +
                '<td class="text-center">' + (f.supero ? 'Sí' : 'No') + '</td><td>' + esc(U.fechaMx(f.ultima)) + '</td><td>' + esc(U.fechaMx(f.proxima)) + '</td>' +
                '<td class="num">' + esc(f.dias === null ? '' : f.dias) + '</td><td><span class="pld-badge est-' + s[1] + '">' + s[0] + '</span></td>' +
                '<td><button type="button" class="btn btn-sm btn-outline-primary pld-abrir-ref" data-rfc="' + esc(f.rfc) + '">Abrir</button></td></tr>';
        }).join('');
        cuerpo($t, cab, html, columnas.length + 13);
    }

    function cardsExpedientes(r) {
        var filas = r.fisica.concat(r.moral, r.derecho_publico);
        function cuenta(f) { return filas.filter(f).length; }
        var avance = filas.length ? Math.round(filas.reduce(function (s, x) { return s + Number(x.avance); }, 0) / filas.length) : 0;
        var vencidos = cuenta(function (x) { return x.semaforo === 'vencida'; });
        var lista = [['Expedientes', filas.length], ['Personas físicas', r.fisica.length], ['Personas morales', r.moral.length]];
        if (r.derecho_publico.length) { lista.push(['Derecho público', r.derecho_publico.length]); }
        tarjetas($('#pld_cards_ref'), lista.concat([
            ['Completos', cuenta(function (x) { return x.estado === 'completo'; })],
            ['Incompletos o por actualizar', cuenta(function (x) { return x.estado === 'incompleto' || x.estado === 'por_actualizar'; })],
            ['Sin iniciar', cuenta(function (x) { return x.estado === 'sin_expediente'; })], ['Avance global', avance + ' %'],
            ['Por vencer (30 días)', cuenta(function (x) { return x.semaforo === 'por_vencer'; })],
            ['Vencidos', vencidos, vencidos > 0]
        ]));
    }

    function pintarExpedientes() {
        if (!refListo) { return; }
        var mes = Number($('#pld_mes_ref').val()), t = texto('#pld_buscar_ref'), vista = {};
        Object.keys(TABLAS).forEach(function (tipo) {
            vista[tipo] = ref.filas[tipo].filter(function (f) {
                return (!mes || f.meses.indexOf(mes) !== -1) && (!t || (f.rfc + ' ' + f.cliente).toLowerCase().indexOf(t) !== -1);
            });
            tablaExpedientes($(TABLAS[tipo]), ref.columnas[tipo], vista[tipo]);
            $('#pld_n_' + tipo).text(vista[tipo].length).removeClass('d-none');
        });
        $('#pld_li_dp').toggleClass('d-none', !ref.filas.derecho_publico.length);
        cardsExpedientes(vista);
        var sinRfc = ref.sin_rfc.filter(function (x) { return !mes || x.meses.indexOf(mes) !== -1; }).map(function (x) { return x.cliente; });
        var total = vista.fisica.length + vista.moral.length + vista.derecho_publico.length;
        var nota = total + ' cliente(s)';
        if (mes && !total && !sinRfc.length && !t) { nota = 'Sin operaciones en el criterio este mes: corresponde informe en cero.'; }
        if (sinRfc.length) { nota += ' · Sin RFC válido (corregir en el catálogo de clientes): ' + sinRfc.join(', '); }
        if (ref.otros) { nota += ' · ' + ref.otros + ' de tipo "Otro" sin tabla'; }
        $('#pld_conteo_ref').text(nota);
    }

    function limpiarMatrizExpedientes() {
        refPedido++;
        refListo = false;
        $('#pld_tabla_pf, #pld_tabla_pm, #pld_tabla_dp').empty();
        $('#pld_n_fisica, #pld_n_moral').addClass('d-none');
        $('#pld_li_dp').addClass('d-none');
        tarjetas($('#pld_cards_ref'), []);
        $('#pld_conteo_ref').text('Elige el año y presiona Buscar.');
        U.ocupado($('#pld_btn_ref'), false);
    }

    function cargarMatrizExpedientes() {
        var pedido = ++refPedido, $b = $('#pld_btn_ref');
        U.ocupado($b, true);
        $('#pld_tabla_pf, #pld_tabla_pm, #pld_tabla_dp').html('<tbody><tr><td>' + U.cargador('Consultando clientes y expedientes…') + '</td></tr></tbody>');
        $('#pld_conteo_ref').text('Consultando ControlGas…');
        $.getJSON(routeUrl('pld.matriz_expedientes', { anio: $('#pld_anio_ref').val() }))
            .done(function (r) {
                if (pedido !== refPedido) { return; }
                ref = r;
                refListo = true;
                pintarExpedientes();
            })
            .fail(function (xhr) {
                if (pedido !== refPedido) { return; }
                $('#pld_tabla_pf, #pld_tabla_pm, #pld_tabla_dp').empty();
                $('#pld_conteo_ref').text(U.errorDe(xhr, 'No se pudo consultar'));
            })
            .always(function () { if (pedido === refPedido) { U.ocupado($b, false); } });
    }

    // ------------------------------------------------------------------ Eventos
    $(function () {
        $(document).on('pld:iva', cambiarIva);
        $('#pld_btn_ref').on('click', cargarMatrizExpedientes);
        $('#pld_anio_ref').on('change', limpiarMatrizExpedientes);
        $('#pld_mes_ref').on('change', pintarExpedientes);
        var t3;
        $('#pld_buscar_ref').on('input', function () { clearTimeout(t3); t3 = setTimeout(pintarExpedientes, 200); });
        $('#pld_tabla_pf, #pld_tabla_pm, #pld_tabla_dp').on('click', '.pld-abrir-ref', function () { U.abrirModal($(this).data('rfc')); });
        // Si se sube o cambia algo en un expediente, la matriz ya consultada se vuelve a pedir
        $(document).on('pld:cambio', function () { if (refListo) { cargarMatrizExpedientes(); } });
        $('[data-bs-toggle="tab"]').on('shown.bs.tab', function () {
            $('#pld_barra_anual').toggleClass('d-none', !$(this).hasClass('pld-tab-anual'));
            $('#pld_cards_anual, #pld_razones').toggleClass('d-none', !$(this).hasClass('pld-tab-anual') || !anual.listo);
        });
        $('#pld_btn_anio').on('click', cargarAnual);
        $('#pld_anio').on('change', function () { limpiarAnual('Elige el año y presiona Buscar.'); });
        $('#pld_solo_aviso').on('change', pintarAnual);
        $('#pld_razones').on('change', 'input', function () {
            anual.entidades = $('#pld_razones input:checked').map(function () { return this.value; }).get();
            etiquetaRazones();
            pintarAnual();
        });
        $('#pld_razones').on('click', '.pld-rs-todas', function () {
            $('#pld_razones input').prop('checked', false);
            anual.entidades = [];
            etiquetaRazones();
            pintarAnual();
        });
        $('#pld_btn_det').on('click', cargarDetalle);
        $('#pld_mes_det').on('change', function () { limpiarDetalle('Elige el mes y presiona Buscar.'); });
        $('#pld_det_sobre').on('change', function () { det.pagina = 0; pintarDetalle(); });
        $('#pld_pag').on('click', 'button', function () { det.pagina += Number($(this).data('paso')); pintarDetalle(); });

        $('#pld_tabla_control, #pld_tabla_det').on('click', '.pld-liq', function () {
            var $b = $(this);
            if ($b.data('origen') === 'control') {
                abrirLiquidacion(anual.control[$b.data('i')].facturas[$b.data('j')], anual.captura);
            } else {
                abrirLiquidacion(det.filas[$b.data('i')], det.captura);
            }
        });
        $('#pld_liq_agregar').on('click', function () {
            $('#pld_liq_filas').append(filaPago({ fecha_pago: liq.op.fecha, instrumento: '', moneda: 1, monto: 0 }));
        });
        $('#pld_liq_filas').on('click', '.pld-liq-quitar', function () { $(this).closest('tr').remove(); });
        $('#pld_liq_guardar').on('click', guardarLiquidacion);

        var t2;
        $('#pld_buscar_det').on('input', function () { clearTimeout(t2); t2 = setTimeout(function () { det.pagina = 0; pintarDetalle(); }, 200); });

        // Lo escrito se guarda en memoria para que un filtro no lo borre al repintar
        $('#pld_tabla_control').on('input change', 'input', function () {
            var c = anual.control[$(this).closest('tr').data('i')];
            if (c) { c[this.name] = this.value; }
        });
        $('#pld_tabla_control').on('click', '.pld-guardar-control', function () {
            var c = anual.control[$(this).closest('tr').data('i')];
            var $b = $(this);
            U.ocupado($b, true);
            U.ajaxPost(routeUrl('pld.control_guardar'), {
                codemp: c.codemp, clave: c.clave, mes: c.mes, fecha_envio: c.fecha_envio,
                folio_acuse: c.folio_acuse, folio_portal: c.folio_portal, observaciones: c.observaciones,
                num_tarjetas: c.num_tarjetas, referencia: c.referencia
            }, false)
                .done(function (r) { c.estatus = r.estatus; alertify.success('Seguimiento guardado'); pintarControl(visibles(anual.control)); })
                .fail(function (xhr) { alertify.error(esc(U.errorDe(xhr, 'No se pudo guardar'))); U.ocupado($b, false); });
        });
    });
})(jQuery);
