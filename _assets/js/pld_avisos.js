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

    var anual = { filas: [], control: [], captura: false, pedido: 0, listo: false };
    var det = { filas: [], umbral: 0, pagina: 0, pedido: 0, listo: false };

    function texto(sel) { return ($(sel).val() || '').toLowerCase().trim(); }
    function cuerpo($t, cab, filas, cols) {
        $t.html('<thead><tr>' + cab + '</tr></thead><tbody>' +
            (filas || '<tr><td colspan="' + cols + '" class="text-center text-muted py-3">Sin resultados.</td></tr>') + '</tbody>');
    }
    function facturas(lista) {
        return lista.map(function (o) { return U.facturaSerie(o.tip, o.nro); }).join(', ');
    }

    // ------------------------------------------------------------ Vistas anuales
    function visibles(lista) {
        var t = texto('#pld_buscar_anual'), e = $('#pld_entidad').val();
        return lista.filter(function (f) {
            return (!e || String(f.codemp) === e) && (!t || (f.rfc + ' ' + f.cliente).toLowerCase().indexOf(t) !== -1);
        });
    }

    function matriz($t, filas, campo, formato, etiquetaTotal) {
        var cab = '<th>Razón social</th><th>Cliente</th><th>RFC</th>' +
            MESES.map(function (m) { return '<th class="text-end">' + m + '</th>'; }).join('') +
            '<th class="text-end">' + etiquetaTotal + '</th><th class="text-center">Meses con aviso</th>';
        var html = filas.map(function (f) {
            var celdas = f[campo].map(function (v, i) {
                var n = f.meses_aviso[i + 1];
                return '<td class="num' + (n ? ' pld-rojo" title="' + esc(n + ' operación(es) sobre el umbral') : '') + '">' +
                    (v ? esc(formato(v)) : '') + '</td>';
            }).join('');
            var avisos = Object.keys(f.meses_aviso).length;
            return '<tr><td>' + esc(f.entidad) + '</td><td class="cli" title="' + esc(f.cliente) + '">' + esc(f.cliente) + '</td>' +
                '<td class="pld-rfc">' + esc(f.rfc) + '</td>' + celdas +
                '<td class="num"><strong>' + esc(formato(campo === 'dep' ? f.total : f.eventos)) + '</strong></td>' +
                '<td class="text-center">' + (avisos ? '<strong class="text-danger">' + avisos + '</strong>' : '0') + '</td></tr>';
        }).join('');
        cuerpo($t, cab, html, 17);
    }

    function pintarControl(filas) {
        var cab = '<th>Mes</th><th>Fecha límite</th><th>Razón social</th><th>Cliente</th><th class="text-end">Depósito del mes</th>' +
            '<th class="text-center">Operaciones</th><th class="text-end">Subtotal</th><th class="text-end">IVA</th><th class="text-end">Total</th>' +
            '<th>Facturas</th><th>Expediente</th><th>Fecha de envío</th><th>Folio de acuse</th><th>Folio portal</th><th>Observaciones</th><th>Estatus</th><th></th>';
        var hoy = new Date().toLocaleDateString('en-CA');
        var html = filas.map(function (c) {
            var i = anual.control.indexOf(c);
            var dis = anual.captura ? '' : ' disabled';
            function campo(n, tipo, ancho, max) {
                return '<td><input type="' + tipo + '" name="' + n + '" class="form-control form-control-sm" style="min-width:' + ancho + '" maxlength="' + max + '" value="' + esc(c[n]) + '"' + dis + '></td>';
            }
            var vencido = c.estatus !== 'presentado' && c.limite < hoy;
            return '<tr data-i="' + i + '"><td>' + esc(MESES[Number(c.mes.slice(5)) - 1]) + '</td>' +
                '<td' + (vencido ? ' class="pld-rojo" title="Plazo vencido sin acuse"' : '') + '>' + esc(U.fechaMx(c.limite)) + '</td>' +
                '<td>' + esc(c.entidad) + '</td><td>' + esc(c.cliente) + '<div class="pld-rfc">' + esc(c.rfc) + '</div></td>' +
                '<td class="pld-monto">' + esc(dinero(c.deposito)) + '</td><td class="text-center">' + esc(c.n_ops) + '</td>' +
                '<td class="pld-monto">' + esc(dinero(c.subtotal)) + '</td><td class="pld-monto">' + esc(dinero(c.iva)) + '</td>' +
                '<td class="pld-monto">' + esc(dinero(c.total)) + '</td><td class="small" style="min-width:12rem">' + esc(facturas(c.facturas)) + '</td>' +
                '<td><span class="pld-badge est-' + esc(c.expediente) + '">' + esc(U.ETIQUETAS[c.expediente] || c.expediente) + '</span></td>' +
                campo('fecha_envio', 'date', '9rem', 10) + campo('folio_acuse', 'text', '9rem', 60) +
                campo('folio_portal', 'text', '9rem', 60) + campo('observaciones', 'text', '14rem', 500) +
                '<td><span class="pld-badge est-' + esc(c.estatus) + '">' + esc(ESTATUS[c.estatus]) + '</span></td>' +
                '<td>' + (anual.captura ? '<button type="button" class="btn btn-sm btn-outline-primary pld-guardar-control">Guardar</button>' : '') + '</td></tr>';
        }).join('');
        cuerpo($('#pld_tabla_control'), cab, html, 17);
    }

    function pintarAnual() {
        if (!anual.listo) { return; }
        var solo = $('#pld_solo_aviso').is(':checked');
        var filas = visibles(anual.filas).filter(function (f) { return !solo || Object.keys(f.meses_aviso).length; });
        var control = visibles(anual.control);
        matriz($('#pld_tabla_avisos'), filas, 'dep', dinero, 'Total del año');
        matriz($('#pld_tabla_eventos'), filas, 'ev', String, 'Total eventos');
        pintarControl(control);
        $('#pld_sin_captura').toggleClass('d-none', anual.captura);
        $('#pld_conteo_anual').text(filas.length + ' cliente(s) · ' + control.length + ' aviso(s)');
    }

    function limpiarAnual(mensaje) {
        anual.pedido++;
        anual.listo = false;
        $('#pld_tabla_avisos, #pld_tabla_eventos, #pld_tabla_control').empty();
        $('#pld_conteo_anual').text(mensaje);
        U.ocupado($('#pld_btn_anio'), false);
    }

    function cargarAnual() {
        limpiarAnual('Consultando ControlGas…');
        var pedido = anual.pedido;
        var $b = $('#pld_btn_anio');
        U.ocupado($b, true);
        $('#pld_tabla_avisos, #pld_tabla_eventos, #pld_tabla_control')
            .html('<tbody><tr><td>' + U.cargador('Consultando el año en ControlGas, puede tardar unos segundos…') + '</td></tr></tbody>');
        $.getJSON(routeUrl('pld.anual', { anio: $('#pld_anio').val() }))
            .done(function (r) {
                if (pedido !== anual.pedido) { return; }
                anual.filas = r.filas || [];
                anual.control = r.control || [];
                anual.captura = !!r.captura;
                anual.listo = true;
                var ent = {}, actual = $('#pld_entidad').val();
                anual.filas.forEach(function (f) { ent[f.codemp] = f.entidad; });
                $('#pld_entidad').html('<option value="">Todas las razones sociales</option>' + Object.keys(ent).map(function (k) {
                    return '<option value="' + esc(k) + '">' + esc(ent[k]) + '</option>';
                }).join('')).val(ent[actual] ? actual : '');
                pintarAnual();
            })
            .fail(function (xhr) {
                if (pedido !== anual.pedido) { return; }
                $('#pld_tabla_avisos, #pld_tabla_eventos, #pld_tabla_control').empty();
                $('#pld_conteo_anual').text(U.errorDe(xhr, 'No se pudo consultar el año'));
            })
            .always(function () { if (pedido === anual.pedido) { U.ocupado($b, false); } });
    }

    // -------------------------------------------------------------- Detalle CFDI
    function pintarDetalle() {
        if (!det.listo) { return; }
        var t = texto('#pld_buscar_det'), solo = $('#pld_det_sobre').is(':checked');
        var filas = det.filas.filter(function (o) {
            if (solo && o.subtotal < det.umbral) { return false; }
            return !t || (o.cliente + ' ' + o.rfc + ' ' + U.facturaSerie(o.tip, o.nro) + ' ' + (o.uuid || '')).toLowerCase().indexOf(t) !== -1;
        });
        var paginas = Math.max(1, Math.ceil(filas.length / POR_PAGINA));
        det.pagina = Math.min(Math.max(det.pagina, 0), paginas - 1);
        var total = filas.reduce(function (s, o) { return s + o.monto; }, 0);
        var html = filas.slice(det.pagina * POR_PAGINA, (det.pagina + 1) * POR_PAGINA).map(function (o) {
            return '<tr><td>' + esc(o.entidad) + '</td><td>' + esc(o.cliente) + '</td><td class="pld-rfc">' + esc(o.rfc) + '</td>' +
                '<td>' + esc(U.facturaSerie(o.tip, o.nro)) + '</td><td>' + esc(U.fechaMx(o.fecha)) + '</td>' +
                '<td class="pld-monto' + (o.subtotal >= det.umbral ? ' pld-rojo' : '') + '">' + esc(dinero(o.subtotal)) + '</td>' +
                '<td class="pld-monto">' + esc(dinero(o.monto - o.subtotal)) + '</td><td class="pld-monto">' + esc(dinero(o.monto)) + '</td>' +
                '<td class="pld-uuid">' + esc(o.uuid || '') + '</td></tr>';
        }).join('');
        cuerpo($('#pld_tabla_det'), '<th>Razón social</th><th>Cliente</th><th>RFC</th><th>Factura</th><th>Fecha</th>' +
            '<th class="text-end">Subtotal</th><th class="text-end">IVA</th><th class="text-end">Total</th><th>UUID</th>', html, 9);
        $('#pld_conteo_det').text(filas.length + ' movimiento(s) · ' + dinero(total) + ' · umbral ' + dinero(det.umbral));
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

    // -------------------------------------- Pestañas Expediente PF y PM
    var refPedido = 0, refListo = false;
    var SEMAFORO = { sin_registro: ['Sin registro', 'sin_expediente'], vigente: ['Vigente', 'completo'], por_vencer: ['Por vencer', 'por_actualizar'], vencida: ['Vencida', 'incompleto'] };
    var DOC = { si: ['Sí', 'text-success'], no: ['No', 'text-danger'], na: ['N/A', 'text-muted'] };

    function tablaExpedientes($t, columnas, filas) {
        var cab = '<th>No.</th><th>Cliente</th><th>RFC</th><th>Razón social que le vende</th>' +
            columnas.map(function (c) { return '<th class="text-center" style="white-space:normal;min-width:7rem">' + esc(c.nombre) + '</th>'; }).join('') +
            '<th class="text-end">% completo</th><th>Estatus</th><th class="text-center">Superó umbral</th><th>Última actualización</th><th>Próxima</th>' +
            '<th class="text-end">Días</th><th>Vigencia</th><th></th>';
        var html = filas.map(function (f, i) {
            var s = SEMAFORO[f.semaforo];
            return '<tr><td>' + (i + 1) + '</td><td class="cli" title="' + esc(f.cliente) + '">' + esc(f.cliente) + '</td><td class="pld-rfc">' + esc(f.rfc) + '</td>' +
                '<td class="small">' + esc(f.entidades.join(', ')) + '</td>' +
                columnas.map(function (c) { var d = DOC[f.docs[c.codigo]]; return '<td class="text-center ' + d[1] + '">' + d[0] + '</td>'; }).join('') +
                '<td class="num">' + esc(f.avance) + ' %</td>' +
                '<td><span class="pld-badge est-' + esc(f.estado) + '">' + esc(U.ETIQUETAS[f.estado] || f.estado) + '</span></td>' +
                '<td class="text-center">' + (f.supero ? 'Sí' : 'No') + '</td><td>' + esc(U.fechaMx(f.ultima)) + '</td><td>' + esc(U.fechaMx(f.proxima)) + '</td>' +
                '<td class="num">' + esc(f.dias === null ? '' : f.dias) + '</td><td><span class="pld-badge est-' + s[1] + '">' + s[0] + '</span></td>' +
                '<td><button type="button" class="btn btn-sm btn-outline-primary pld-abrir-ref" data-rfc="' + esc(f.rfc) + '">Abrir</button></td></tr>';
        }).join('');
        cuerpo($t, cab, html, columnas.length + 12);
    }

    function limpiarMatrizExpedientes() {
        refPedido++;
        refListo = false;
        $('#pld_tabla_pf, #pld_tabla_pm').empty();
        $('#pld_conteo_ref').text('Elige el año y presiona Buscar.');
        U.ocupado($('#pld_btn_ref'), false);
    }

    function cargarMatrizExpedientes() {
        var pedido = ++refPedido, $b = $('#pld_btn_ref');
        U.ocupado($b, true);
        $('#pld_tabla_pf, #pld_tabla_pm').html('<tbody><tr><td>' + U.cargador('Consultando clientes y expedientes…') + '</td></tr></tbody>');
        $.getJSON(routeUrl('pld.matriz_expedientes', { anio: $('#pld_anio_ref').val() }))
            .done(function (r) {
                if (pedido !== refPedido) { return; }
                refListo = true;
                tablaExpedientes($('#pld_tabla_pf'), r.columnas.fisica, r.filas.fisica);
                tablaExpedientes($('#pld_tabla_pm'), r.columnas.moral, r.filas.moral);
                $('#pld_conteo_ref').text(r.filas.fisica.length + ' persona(s) física(s) · ' + r.filas.moral.length + ' moral(es)' +
                    (r.otros ? ' · ' + r.otros + ' de otro tipo (ver "Ver todos los expedientes")' : ''));
            })
            .fail(function (xhr) {
                if (pedido !== refPedido) { return; }
                $('#pld_tabla_pf, #pld_tabla_pm').empty();
                $('#pld_conteo_ref').text(U.errorDe(xhr, 'No se pudo consultar'));
            })
            .always(function () { if (pedido === refPedido) { U.ocupado($b, false); } });
    }

    // ------------------------------------------------------------------ Eventos
    $(function () {
        $('#pld_btn_ref').on('click', cargarMatrizExpedientes);
        $('#pld_anio_ref').on('change', limpiarMatrizExpedientes);
        $('#pld_tabla_pf, #pld_tabla_pm').on('click', '.pld-abrir-ref', function () { U.abrirModal($(this).data('rfc')); });
        // Si se sube o cambia algo en un expediente, la matriz ya consultada se vuelve a pedir
        $(document).on('pld:cambio', function () { if (refListo) { cargarMatrizExpedientes(); } });
        $('[data-bs-toggle="tab"]').on('shown.bs.tab', function () {
            $('#pld_barra_anual').toggleClass('d-none', !$(this).hasClass('pld-tab-anual'));
            $('#pld_barra_ref').toggleClass('d-none', !$(this).hasClass('pld-tab-ref'));
        });
        $('#pld_btn_anio').on('click', cargarAnual);
        $('#pld_anio').on('change', function () { limpiarAnual('Elige el año y presiona Buscar.'); });
        $('#pld_entidad, #pld_solo_aviso').on('change', pintarAnual);
        $('#pld_btn_det').on('click', cargarDetalle);
        $('#pld_mes_det').on('change', function () { limpiarDetalle('Elige el mes y presiona Buscar.'); });
        $('#pld_det_sobre').on('change', function () { det.pagina = 0; pintarDetalle(); });
        $('#pld_pag').on('click', 'button', function () { det.pagina += Number($(this).data('paso')); pintarDetalle(); });

        var t1, t2;
        $('#pld_buscar_anual').on('input', function () { clearTimeout(t1); t1 = setTimeout(pintarAnual, 200); });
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
                folio_acuse: c.folio_acuse, folio_portal: c.folio_portal, observaciones: c.observaciones
            }, false)
                .done(function (r) { c.estatus = r.estatus; alertify.success('Seguimiento guardado'); pintarControl(visibles(anual.control)); })
                .fail(function (xhr) { alertify.error(esc(U.errorDe(xhr, 'No se pudo guardar'))); U.ocupado($b, false); });
        });
    });
})(jQuery);
