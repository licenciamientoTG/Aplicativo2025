/**
 * Cumplimiento LFPIORPI — pantalla mensual, vigilancia de expedientes y modal del expediente.
 * Las URLs salen de routeUrl() (window.ROUTES); todo texto dinámico pasa por escHtml.
 */
(function ($) {
    'use strict';

    var MAX_BYTES = 10 * 1024 * 1024;
    var ETIQUETAS = {
        completo: 'Completo', incompleto: 'Incompleto', por_actualizar: 'Por actualizar',
        sin_expediente: 'Sin expediente', gestionado_fuera: 'Gestionado fuera', rfc_generico: 'RFC genérico', rfc_invalido: 'RFC inválido'
    };
    var TIPOS = { fisica: 'Persona física', moral: 'Persona moral', derecho_publico: 'Derecho público', otro: 'Otro' };
    var CARDS = [
        ['todos', 'Clientes en el criterio'], ['sin_expediente', 'Sin expediente'], ['incompleto', 'Incompletos'],
        ['por_actualizar', 'Por actualizar'], ['completo', 'Completos'], ['gestionado_fuera', 'Gestionados fuera'], ['rfc_generico', 'RFC genérico'],
        ['rfc_invalido', 'RFC inválido']
    ];
    var NOMBRES_COMPLETOS = {
        representante_nombre: 'nombre del representante', representante_rfc_curp: 'RFC/CURP del representante',
        representante_fecha_nacimiento: 'fecha de nacimiento', id_tipo: 'tipo de identificación', id_autoridad: 'autoridad emisora',
        id_numero: 'número de identificación', id_vencimiento: 'vencimiento de la identificación'
    };

    var estado = { filas: [], nombres: {}, filtro: 'todos', texto: '', mes: '' };

    function escHtml(s) {
        return String(s === null || s === undefined ? '' : s)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }
    function errorDe(xhr, porDefecto) {
        return (xhr && xhr.responseJSON && xhr.responseJSON.message) || porDefecto;
    }
    function dinero(n) {
        return '$' + Number(n).toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }
    function fechaMx(iso) {
        var m = /^(\d{4})-(\d{2})-(\d{2})/.exec(iso || '');
        return m ? m[3] + '/' + m[2] + '/' + m[1] : '';
    }
    function badge(est) {
        return '<span class="pld-badge est-' + escHtml(est) + '">' + escHtml(ETIQUETAS[est] || est) + '</span>';
    }
    function csrf() { return $('meta[name="csrf"]').attr('content') || ''; }
    function ajaxPost(url, data, esForm) {
        var o = { url: url, type: 'POST', data: data, dataType: 'json', headers: { 'X-CSRF-Token': csrf() } };
        if (esForm) { o.processData = false; o.contentType = false; }
        return $.ajax(o);
    }

    // ---------------------------------------------------------------- Loaders
    function cargador(texto) {
        return '<div class="text-center text-muted py-4" role="status"><div class="spinner-border text-primary mb-2" aria-hidden="true"></div>' +
            '<div class="small">' + escHtml(texto) + '</div></div>';
    }
    function filaCargando(cols, texto) { return '<tr><td colspan="' + cols + '">' + cargador(texto) + '</td></tr>'; }
    // Botón ocupado: se deshabilita y muestra un spinner en lugar de su icono
    function ocupado($b, si) {
        $b.prop('disabled', si).find('.pld-spin').remove();
        $b.children('i').toggleClass('d-none', si);
        if (si) { $b.prepend('<span class="pld-spin spinner-border spinner-border-sm me-1" aria-hidden="true"></span>'); }
    }

    // ------------------------------------------------------------ Vista del mes
    function limpiarMes() {
        estado.mes = '';
        estado.filas = [];
        $('#pld_encabezado').html('<span class="text-muted">Elige el mes y presiona <strong>Buscar</strong>.</span>');
        $('#pld_cards, #pld_filas').empty();
        ocupado($('#pld_btn_buscar'), false);
        $('#pld_conteo').text('');
        $('#pld_vacio').addClass('d-none');
    }

    function cargarMes() {
        var mes = $('#pld_mes').val();
        if (!/^\d{4}-\d{2}$/.test(mes)) { return; }
        estado.mes = mes;
        $('#pld_encabezado').html('<span class="text-muted">Consultando ControlGas…</span>');
        $('#pld_cards').empty();
        $('#pld_conteo').text('');
        $('#pld_vacio').addClass('d-none');
        $('#pld_filas').html(filaCargando(9, 'Consultando las operaciones del mes…'));
        var $b = $('#pld_btn_buscar');
        ocupado($b, true);
        $.getJSON(routeUrl('pld.mes', { mes: mes }))
            .done(function (r) {
                if (estado.mes !== mes) { return; } // cambió el mes mientras respondía
                estado.filas = r.filas || [];
                estado.nombres = r.nombres || {};
                pintarEncabezado(r);
                pintarCards(r.resumen || {});
                pintarFilas();
            })
            .fail(function (xhr) {
                estado.filas = [];
                $('#pld_encabezado').html('<span class="text-danger">' + escHtml(errorDe(xhr, 'No se pudo cargar el mes')) + '</span>');
                $('#pld_cards').empty();
                pintarFilas();
            })
            .always(function () { if (estado.mes === mes) { ocupado($b, false); } });
    }

    function pintarEncabezado(r) {
        var h = '<span><span class="text-muted">UMA vigente</span> <strong>' + escHtml(dinero(r.uma)) + '</strong></span>' +
            '<span><span class="text-muted">Umbral (645 UMA)</span> <strong>' + escHtml(dinero(r.umbral)) + '</strong> sobre la suma del mes</span>' +
            '<span><span class="text-muted">Fecha límite del aviso</span> <strong>' + escHtml(fechaMx(r.limite_aviso)) + '</strong></span>';
        if (r.informe_en_cero) {
            h += '<span class="text-success"><i class="fas fa-check-circle"></i> Sin operaciones en el criterio: corresponde <strong>informe en cero</strong>.</span>';
        } else if (!r.mes_cerrado) {
            h += '<span class="text-muted"><i class="fas fa-hourglass-half"></i> Mes en curso: las operaciones se siguen acumulando hasta el cierre.</span>';
        }
        $('#pld_encabezado').html(h);
        $('#pld_info_uma').text(dinero(r.uma));
        $('#pld_info_umbral').text(dinero(r.umbral));
    }

    function pintarCards(resumen) {
        var html = '';
        CARDS.forEach(function (c) {
            var n = c[0] === 'todos' ? resumen.clientes : resumen[c[0]];
            html += '<button type="button" class="pld-card' + (estado.filtro === c[0] ? ' activo' : '') + '" data-filtro="' + escHtml(c[0]) + '">' +
                '<div class="n">' + escHtml(n || 0) + '</div><div class="t">' + escHtml(c[1]) + '</div></button>';
        });
        $('#pld_cards').html(html);
    }

    function coincide(f) {
        if (estado.filtro !== 'todos' && f.estado !== estado.filtro) { return false; }
        var t = estado.texto;
        return !t || (f.rfc + ' ' + f.razon_social).toLowerCase().indexOf(t) !== -1;
    }

    function pendiente(f) {
        var p = [];
        (f.faltan || []).forEach(function (c) { p.push('falta ' + (estado.nombres[c] || c)); });
        (f.por_actualizar || []).forEach(function (c) { p.push('actualizar ' + (estado.nombres[c] || c)); });
        (f.datos_faltantes || []).forEach(function (c) { p.push('dato: ' + (NOMBRES_COMPLETOS[c] || c)); });
        if (f.id_vencida) { p.push('identificación vencida'); }
        return p;
    }

    function pintarFilas() {
        var visibles = estado.filas.filter(coincide);
        var html = '';
        visibles.forEach(function (f, i) {
            var pend = pendiente(f);
            html += '<tr class="pld-fila" data-i="' + i + '">' +
                '<td><button type="button" class="pld-exp-btn" title="Ver operaciones"><i class="fas fa-chevron-right"></i></button></td>' +
                '<td>' + escHtml(f.razon_social) + (pend.length ? '<div class="small text-muted">' + escHtml(pend.join(' · ')) + '</div>' : '') + '</td>' +
                '<td class="pld-rfc">' + escHtml(f.rfc || '(vacío)') + '</td>' +
                '<td>' + persona(f.persona) + '</td>' +
                '<td class="text-center">' + escHtml(f.cuentas.length) + '</td>' +
                '<td class="text-center">' + escHtml(f.n_ops) + '</td>' +
                '<td class="pld-monto">' + escHtml(dinero(f.suma)) + '</td>' +
                '<td>' + badge(f.estado) + '</td>' +
                '<td class="text-end">' + (f.rfc_valido
                    ? '<button type="button" class="btn btn-sm btn-outline-primary pld-abrir" data-rfc="' + escHtml(f.rfc) + '"><i class="fas fa-folder-open"></i> Abrir</button>'
                    : '<span class="small text-muted">Corrige el RFC en el catálogo de clientes</span>') + '</td>' +
                '</tr>';
        });
        $('#pld_filas').html(html);
        $('#pld_filas').data('visibles', visibles);
        var fisicas = visibles.filter(function (f) { return f.tipo_persona === 'fisica'; }).length;
        var morales = visibles.filter(function (f) { return f.tipo_persona === 'moral'; }).length;
        $('#pld_conteo').text(visibles.length + ' de ' + estado.filas.length + ' cliente(s) · ' + fisicas + ' física(s) · ' + morales + ' moral(es)');
        var $v = $('#pld_vacio');
        if (!visibles.length) {
            $v.removeClass('d-none').text(estado.filas.length ? 'Ningún cliente coincide con el filtro.' : 'No hay clientes con operaciones en el criterio este mes.');
        } else { $v.addClass('d-none'); }
    }

    // Misma lectura que el Estado de cuenta de clientes (ClientesModel): la serie es el rango del
    // número de documento (1200000000-1299999999 = D) y el folio son los dígitos desde el 4.º.
    function facturaSerie(tip, nro) {
        var n = parseInt(nro, 10);
        var series = [[1100000000, 'C'], [1200000000, 'D'], [1300000000, 'E'], [1500000000, 'G'],
                      [1700000000, 'I'], [1900000000, 'K'], [2000000000, 'T'], [2100000000, 'Z']];
        var tope = {1100000000: 1199999999, 1200000000: 1299999999, 1300000000: 1399999999, 1500000000: 1599999999,
                    1700000000: 1799999999, 1900000000: 1999999999, 2000000000: 2099999999, 2100000000: 2499999999};
        if (parseInt(tip, 10) === 3 && n > 0) {
            for (var i = 0; i < series.length; i++) {
                if (n >= series[i][0] && n <= tope[series[i][0]]) { return series[i][1] + ' ' + String(n).substring(3); }
            }
        }
        return tip + '-' + nro;
    }

    // Tipo de persona pintado según de dónde salió el dato
    var ORIGEN_PERSONA = {
        cg: ['completo', 'ControlGas (régimen fiscal del cliente)'],
        tg: ['gestionado_fuera', 'Expediente capturado en TG (ControlGas no tiene régimen fiscal)'],
        rfc: ['por_actualizar', 'Deducido del RFC: falta capturar el régimen fiscal en ControlGas']
    };
    var PERSONA = { fisica: 'Física', moral: 'Moral', derecho_publico: 'Derecho público', otro: 'Otro' };
    function persona(p) {
        var o = p && ORIGEN_PERSONA[p.origen];
        if (!o) { return '<span class="text-muted" title="RFC genérico o inválido">—</span>'; }
        return '<span class="pld-badge est-' + o[0] + '" title="' + escHtml(o[1] + (p.nota ? '. Ojo: ' + p.nota : '')) + '">' +
            escHtml(PERSONA[p.tipo] || p.tipo) + (p.nota ? ' <i class="fas fa-exclamation-triangle"></i>' : '') + '</span>';
    }

    window.PldUtil = { persona: persona, facturaSerie: facturaSerie, escHtml: escHtml, dinero: dinero, fechaMx: fechaMx, errorDe: errorDe, ajaxPost: ajaxPost, ETIQUETAS: ETIQUETAS,
        cargador: cargador, filaCargando: filaCargando, ocupado: ocupado,
        abrirModal: function (rfc) { abrirModal(rfc, null); } };

    function filaOperaciones(f) {
        var h = '<tr class="pld-ops"><td></td><td colspan="8"><table class="table table-sm mb-0"><thead><tr>' +
            '<th>Fecha</th><th>Estación</th><th>Factura</th><th>Cuenta</th><th>UUID</th><th class="text-end">Subtotal</th><th class="text-end">Total con IVA</th></tr></thead><tbody>';
        f.operaciones.forEach(function (o) {
            h += '<tr><td>' + escHtml(fechaMx(o.fecha)) + '</td><td>' + escHtml(o.estacion || o.codgas) + '</td>' +
                '<td title="Documento ' + escHtml(o.tip + '-' + o.nro) + '">' + escHtml(facturaSerie(o.tip, o.nro)) + '</td><td>' + escHtml(o.codcli) + '</td>' +
                '<td class="pld-uuid">' + escHtml(o.uuid || '') + '</td><td class="pld-monto">' + escHtml(dinero(o.subtotal)) + '</td><td class="pld-monto">' + escHtml(dinero(o.monto)) + '</td></tr>';
        });
        return h + '</tbody></table></td></tr>';
    }

    // ------------------------------------------------------- Vigilancia (todos)
    function cargarTodos() {
        var $tb = $('#pld_filas_todos').html(filaCargando(6, 'Cargando expedientes…'));
        $.getJSON(routeUrl('pld.todos'))
            .done(function (r) {
                var nombres = r.nombres || {};
                var html = '';
                (r.filas || []).forEach(function (f) {
                    var p = [];
                    (f.faltan || []).forEach(function (c) { p.push('falta ' + (nombres[c] || c)); });
                    (f.por_actualizar || []).forEach(function (c) { p.push('actualizar ' + (nombres[c] || c)); });
                    (f.datos_faltantes || []).forEach(function (c) { p.push('dato: ' + (NOMBRES_COMPLETOS[c] || c)); });
                    if (f.id_vencida) { p.push('identificación vencida'); }
                    html += '<tr><td>' + escHtml(f.razon_social) + '</td><td class="pld-rfc">' + escHtml(f.rfc) + '</td>' +
                        '<td>' + escHtml(TIPOS[f.tipo_persona] || f.tipo_persona) + '</td><td>' + badge(f.estado) + '</td>' +
                        '<td class="small">' + escHtml(p.join(' · ')) + '</td>' +
                        '<td class="text-end"><button type="button" class="btn btn-sm btn-outline-primary pld-abrir" data-rfc="' + escHtml(f.rfc) + '"><i class="fas fa-folder-open"></i> Abrir</button></td></tr>';
                });
                $tb.html(html || '<tr><td colspan="6" class="text-muted">Aún no hay expedientes.</td></tr>');
            })
            .fail(function (xhr) { $tb.html('<tr><td colspan="6" class="text-danger">' + escHtml(errorDe(xhr, 'No se pudo cargar')) + '</td></tr>'); });
    }

    // ----------------------------------------------------------------- Modal
    var rfcAbierto = '';
    function abrirModal(rfc, despues) {
        rfcAbierto = rfc;
        $('#modal_pld_content').html('<div class="modal-body"><button type="button" class="btn-close float-end" data-bs-dismiss="modal" aria-label="Cerrar"></button>' + cargador('Abriendo expediente…') + '</div>');
        $('#modal_pld').modal('show');
        $.ajax({ url: routeUrl('pld.expediente'), data: { rfc: rfc }, type: 'GET', dataType: 'html' })
            .done(function (html) {
                $('#modal_pld_content').html(html);
                if (despues) { despues(); }
            })
            .fail(function (xhr) { $('#modal_pld').modal('hide'); alertify.error(escHtml((xhr.responseText || 'No se pudo abrir el expediente').substring(0, 200))); });
    }
    function refrescarTrasCambio() {
        $(document).trigger('pld:cambio');
        if ($('#pld_vista_mes').hasClass('d-none')) { cargarTodos(); } else if (estado.mes) { cargarMes(); }
    }

    // ---------------------------------------------------------------- Eventos
    $(function () {
        // No se consulta nada hasta presionar Buscar; al cambiar de mes se limpia lo anterior
        $('#pld_btn_buscar').on('click', cargarMes);
        $('#pld_mes').on('change', limpiarMes);

        $('#pld_cards').on('click', '.pld-card', function () {
            estado.filtro = $(this).data('filtro');
            $('#pld_cards .pld-card').removeClass('activo');
            $(this).addClass('activo');
            pintarFilas();
        });
        var timer;
        $('#pld_buscar').on('input', function () {
            var v = (this.value || '').toLowerCase().trim();
            clearTimeout(timer);
            timer = setTimeout(function () { estado.texto = v; pintarFilas(); }, 150);
        });
        $('#pld_filas').on('click', '.pld-exp-btn', function () {
            var $tr = $(this).closest('tr');
            var $sig = $tr.next('.pld-ops');
            if ($sig.length) { $sig.remove(); $(this).find('i').attr('class', 'fas fa-chevron-right'); return; }
            var f = ($('#pld_filas').data('visibles') || [])[$tr.data('i')];
            if (f) { $tr.after(filaOperaciones(f)); $(this).find('i').attr('class', 'fas fa-chevron-down'); }
        });
        $('#pld_ver_todos').on('click', function () {
            var $todos = $('#pld_vista_todos'), $mes = $('#pld_vista_mes');
            var mostrarTodos = $todos.hasClass('d-none');
            $todos.toggleClass('d-none', !mostrarTodos);
            $mes.toggleClass('d-none', mostrarTodos);
            $(this).html(mostrarTodos ? '<i class="fas fa-calendar"></i> Volver al mes' : '<i class="fas fa-folder-open"></i> Ver todos los expedientes');
            if (mostrarTodos) { cargarTodos(); }
        });
        $(document).on('click', '.pld-abrir', function () { abrirModal($(this).data('rfc')); });

        // --- Modal: datos del expediente
        $(document).on('change', '#pld_tipo_persona', function () {
            $('.pld-solo-moral').toggleClass('d-none', this.value !== 'moral');
        });
        $(document).on('submit', '#pld_form_datos', function (e) {
            e.preventDefault();
            var $b = $(this).find('button[type=submit]');
            ocupado($b, true);
            ajaxPost(routeUrl('pld.expediente_guardar'), $(this).serialize(), false)
                .done(function () {
                    alertify.success('Expediente guardado');
                    abrirModal(rfcAbierto, null);
                    refrescarTrasCambio();
                })
                .fail(function (xhr) { alertify.error(escHtml(errorDe(xhr, 'No se pudo guardar'))); })
                .always(function () { ocupado($b, false); });
        });

        // --- Modal: subir / reemplazar
        $(document).on('click', '.pld-subir', function () {
            var codigo = $(this).data('codigo');
            var reemplaza = Number($(this).data('reemplaza')) === 1;
            var $fila = $('tr[data-extra="' + codigo + '"]');
            if (!$fila.hasClass('d-none') && $fila.data('modo') === 'subir') { $fila.addClass('d-none'); return; }
            $('.pld-fila-extra').addClass('d-none');
            $fila.data('modo', 'subir').removeClass('d-none').children('td').html(
                '<form class="row g-2 pld-form-subir" data-codigo="' + escHtml(codigo) + '">' +
                '<div class="col-md-4"><label class="form-label small mb-0">Archivo (PDF, JPG o PNG)</label><input type="file" name="archivo" class="form-control form-control-sm" accept=".pdf,.jpg,.jpeg,.png" required></div>' +
                '<div class="col-md-2"><label class="form-label small mb-0">Fecha de emisión</label><input type="date" name="fecha_emision" class="form-control form-control-sm"></div>' +
                '<div class="col-md-2"><label class="form-label small mb-0">Vence (si aplica)</label><input type="date" name="fecha_vencimiento" class="form-control form-control-sm"></div>' +
                '<div class="col-md-4"><label class="form-label small mb-0">Motivo' + (reemplaza ? ' del reemplazo' : ' (opcional)') + '</label>' +
                '<input type="text" name="motivo" class="form-control form-control-sm" maxlength="255"' + (reemplaza ? ' required' : '') + '></div>' +
                '<div class="col-12"><button type="submit" class="btn btn-sm btn-primary"><i class="fas fa-upload"></i> ' + (reemplaza ? 'Reemplazar' : 'Subir') + '</button></div>' +
                '</form>');
        });
        $(document).on('change', '.pld-form-subir input[type=file]', function () {
            var f = this.files && this.files[0];
            if (!f) { return; }
            var ext = (f.name.split('.').pop() || '').toLowerCase();
            if (['pdf', 'jpg', 'jpeg', 'png'].indexOf(ext) === -1) { alertify.error('Tipo de archivo no permitido. Use PDF, JPG o PNG'); this.value = ''; return; }
            if (f.size > MAX_BYTES) { alertify.error('El archivo excede el máximo de 10 MB'); this.value = ''; }
        });
        $(document).on('submit', '.pld-form-subir', function (e) {
            e.preventDefault();
            var fd = new FormData(this);
            fd.append('expediente_id', $('#pld_modal_body').data('expediente-id'));
            fd.append('tipo_codigo', $(this).data('codigo'));
            var $b = $(this).find('button[type=submit]');
            ocupado($b, true);
            ajaxPost(routeUrl('pld.documento_subir'), fd, true)
                .done(function () {
                    alertify.success('Documento guardado');
                    abrirModal(rfcAbierto, null);
                    refrescarTrasCambio();
                })
                .fail(function (xhr) { alertify.error(escHtml(errorDe(xhr, 'No se pudo subir el documento'))); ocupado($b, false); });
        });

        // --- Modal: baja
        $(document).on('click', '.pld-baja', function () {
            var docId = $(this).data('doc');
            alertify.prompt('Dar de baja el documento', 'Motivo de la baja (el archivo se conserva en el historial):', '',
                function (ev, motivo) {
                    if (!(motivo || '').trim()) { alertify.error('Escribe el motivo'); return; }
                    ajaxPost(routeUrl('pld.documento_baja'), { documento_id: docId, motivo: motivo }, false)
                        .done(function () { alertify.success('Documento dado de baja'); abrirModal(rfcAbierto, null); refrescarTrasCambio(); })
                        .fail(function (xhr) { alertify.error(escHtml(errorDe(xhr, 'No se pudo dar de baja'))); });
                }, function () {});
        });

        // --- Modal: historial
        $(document).on('click', '.pld-historial', function () {
            var codigo = $(this).data('codigo');
            var $fila = $('tr[data-extra="' + codigo + '"]');
            if (!$fila.hasClass('d-none') && $fila.data('modo') === 'historial') { $fila.addClass('d-none'); return; }
            $('.pld-fila-extra').addClass('d-none');
            $fila.data('modo', 'historial').removeClass('d-none').children('td').html(cargador('Cargando historial…'));
            $.getJSON(routeUrl('pld.documento_historial', { expediente_id: $('#pld_modal_body').data('expediente-id'), tipo: codigo }))
                .done(function (r) {
                    var h = '<table class="table table-sm mb-0"><thead><tr><th>Subido</th><th>Archivo</th><th>Emisión</th><th>Vence</th><th>Estado</th><th>Motivo</th><th></th></tr></thead><tbody>';
                    (r.versiones || []).forEach(function (v) {
                        h += '<tr><td>' + escHtml(fechaMx(v.subido_at) + ' ' + String(v.subido_at || '').substring(11, 16)) + '</td><td>' + escHtml(v.nombre_archivo) + '</td>' +
                            '<td>' + escHtml(fechaMx(v.fecha_emision)) + '</td><td>' + escHtml(fechaMx(v.fecha_vencimiento)) + '</td>' +
                            '<td>' + (Number(v.vigente) === 1 ? '<span class="pld-badge est-completo">Vigente</span>' : '<span class="pld-badge est-sin_expediente">Reemplazado ' + escHtml(fechaMx(v.reemplazado_at)) + '</span>') + '</td>' +
                            '<td class="small">' + escHtml(v.motivo_reemplazo || '') + '</td>' +
                            '<td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="' + escHtml(routeUrl('pld.documento_descargar', { id: v.id })) + '" title="Descargar"><i class="fas fa-download"></i></a></td></tr>';
                    });
                    $fila.children('td').html(h + '</tbody></table>');
                })
                .fail(function (xhr) { $fila.children('td').html('<span class="text-danger small">' + escHtml(errorDe(xhr, 'No se pudo cargar el historial')) + '</span>'); });
        });
    });
})(jQuery);
