/**
 * Abastos → Reportes → Incrementos.
 * Un día a la vez: los datos vienen de supply.incrementos_datos y todo el
 * filtrado (estado de compra, estación, alerta, búsqueda) es local.
 */
(function ($) {
    'use strict';

    var ESTADOS = {
        'SIN FACTURA':                         { key: 'sin',     label: 'Sin factura' },
        'FACTURA PARCIAL':                     { key: 'parcial', label: 'Parcial' },
        'FACTURADO DE MAS':                    { key: 'demas',   label: 'Facturado de más' },
        'REVISAR: FACTURA SOLO EN INCREMENTO': { key: 'revisar', label: 'Revisar' },
        'CON FACTURA':                         { key: 'con',     label: 'Con factura' }
    };
    var ALERTAS = {
        'VOLUMEN INVALIDO':    'Volumen inválido',
        'DUPLICADO':           'Duplicado',
        'SIN LECTURA INICIAL': 'Sin lectura inicial',
        'MENOR A 2,000 L':     'Menor a 2,000 L'
    };

    var nf0 = new Intl.NumberFormat('es-MX', { maximumFractionDigits: 0 });
    var nf2 = new Intl.NumberFormat('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    var fmtFecha = new Intl.DateTimeFormat('es-MX', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric', timeZone: 'UTC' });

    var state = {
        fecha: INC_CTX.fecha,
        estado: 'pendientes',
        estacion: '',
        soloAlertas: false,
        rows: [],
        cargando: false,
        error: null,
        peticion: 0
    };

    var $fecha = $('#inc_fecha');
    var dt;

    // ---------------------------------------------------------------- datos

    function num(v) {
        if (v === null || v === undefined || v === '') return null;
        var n = Number(v);
        return isNaN(n) ? null : n;
    }

    function preparar(r) {
        var est = ESTADOS[r.EstadoCompra] || { key: 'revisar', label: r.EstadoCompra || '—' };
        var sinFactura = num(r.VolumenSinFactura) || 0;
        return {
            codgas: String(r.codgas),
            estacion: r.Estacion || ('Estación ' + r.codgas),
            tanque: r.Tanque,
            producto: r.Producto || '',
            folio: r.FolioIncremento,
            horaIni: r.HoraInicio,
            horaFin: r.HoraFin,
            inicial: num(r.VolumenInicial),
            final: num(r.VolumenFinal),
            incremento: num(r.Incremento) || 0,
            incrementoCxT: num(r.IncrementoCxT),
            facturado: num(r.VolumenFacturado) || 0,
            sinFactura: sinFactura,
            numFacturas: num(r.NumFacturas) || 0,
            facturas: r.Facturas || '',
            enDocumentos: num(r.FacturasEnDocumentosC) || 0,
            conCfdi: num(r.FacturasConCFDI) || 0,
            estadoKey: est.key,
            estadoLabel: est.label,
            estadoOriginal: r.EstadoCompra || '',
            alerta: r.Alerta || '',
            alertaLabel: r.Alerta ? (ALERTAS[r.Alerta] || r.Alerta) : '',
            duplicado: r.Alerta === 'DUPLICADO'
        };
    }

    /** Litros que explican el estado: lo que falta facturar, lo que sobra o el incremento. */
    function litrosEstado(r) {
        if (r.estadoKey === 'sin' || r.estadoKey === 'parcial') return Math.max(r.sinFactura, 0);
        if (r.estadoKey === 'demas') return Math.abs(r.sinFactura);
        return r.incremento;
    }

    function coincideBase(r) {
        if (state.estacion && r.codgas !== state.estacion) return false;
        if (state.soloAlertas && !r.alerta) return false;
        return true;
    }

    function coincideEstado(r, estado) {
        if (estado === 'todos') return true;
        if (estado === 'pendientes') return r.estadoKey !== 'con';
        return r.estadoKey === estado;
    }

    // ------------------------------------------------------------ resumen

    function pintarResumen() {
        var base = state.rows.filter(coincideBase);
        $('#inc_estados .inc-estado').each(function () {
            var estado = this.getAttribute('data-estado');
            var filas = base.filter(function (r) { return coincideEstado(r, estado); });
            var lts = 0;
            filas.forEach(function (r) {
                if (r.duplicado) return;
                lts += estado === 'pendientes' ? litrosEstado(r)
                     : estado === 'todos' ? r.incremento
                     : litrosEstado(r);
            });
            var $b = $(this);
            $b.find('[data-num]').text(state.cargando ? '…' : nf0.format(filas.length));
            var sufijo = estado === 'pendientes' ? ' L por facturar'
                       : estado === 'demas' ? ' L de más'
                       : (estado === 'sin' || estado === 'parcial') ? ' L sin factura'
                       : ' L';
            $b.find('[data-lts]').text(state.cargando || !filas.length ? '' : nf0.format(lts) + sufijo);
            $b.toggleClass('is-vacio', !state.cargando && filas.length === 0);
        });

        var alertas = state.rows.filter(function (r) {
            return r.alerta && (!state.estacion || r.codgas === state.estacion);
        }).length;
        $('#inc_alertas_num').text(nf0.format(alertas)).toggleClass('is-cero', alertas === 0);
    }

    function pintarEstaciones() {
        var vistas = {};
        var lista = [];
        state.rows.forEach(function (r) {
            if (!vistas[r.codgas]) {
                vistas[r.codgas] = true;
                lista.push({ codgas: r.codgas, nombre: r.estacion });
            }
        });
        lista.sort(function (a, b) { return a.nombre.localeCompare(b.nombre, 'es'); });
        var $s = $('#inc_estacion');
        $s.find('option:not(:first)').remove();
        lista.forEach(function (e) {
            $s.append($('<option>').val(e.codgas).text(e.nombre));
        });
        if (state.estacion && !vistas[state.estacion]) state.estacion = '';
        $s.val(state.estacion);
    }

    // -------------------------------------------------------------- tabla

    function esc(s) {
        return String(s === null || s === undefined ? '' : s)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    function productoClase(p) {
        var t = (p || '').toLowerCase();
        if (t.indexOf('diesel') !== -1) return 'diesel';
        if (t.indexOf('super') !== -1 || t.indexOf('premium') !== -1) return 'super';
        if (t.indexOf('maxima') !== -1 || t.indexOf('máxima') !== -1 || t.indexOf('regular') !== -1 || t.indexOf('magna') !== -1) return 'maxima';
        return 'otro';
    }

    function litros(v, tipo) {
        if (v === null) return tipo === 'display' ? '<span class="inc-nulo">—</span>' : '';
        return tipo === 'display' ? '<span title="' + nf2.format(v) + ' L">' + nf0.format(v) + '</span>' : v;
    }

    var PRODUCTO_CORTO = { maxima: 'Maxima', super: 'Super', diesel: 'Diesel' };

    var columnas = [
        { data: 'estacion', className: 'inc-col-estacion' },
        {
            data: 'tanque',
            render: function (v, tipo, r) {
                if (tipo !== 'display') return tipo === 'export' ? v : 'T' + v + ' ' + r.producto;
                var clase = productoClase(r.producto);
                return '<span class="inc-tanque" title="' + esc(r.producto) + '"><span class="inc-prod inc-prod-' + clase + '" aria-hidden="true"></span>'
                    + '<span class="inc-tanque-num">T' + esc(v) + '</span>'
                    + '<span class="inc-tanque-prod">' + esc(PRODUCTO_CORTO[clase] || r.producto) + '</span></span>';
            }
        },
        {
            data: 'estadoKey',
            render: function (v, tipo, r) {
                if (tipo !== 'display') return r.estadoLabel + (tipo === 'export' ? '' : ' ' + r.alertaLabel);
                var html = '<span class="inc-badge inc-badge-' + v + '" title="' + esc(r.estadoOriginal) + '">' + esc(r.estadoLabel) + '</span>';
                if (r.alerta) {
                    html += '<span class="inc-alerta"><i class="fas fa-triangle-exclamation" aria-hidden="true"></i> ' + esc(r.alertaLabel) + '</span>';
                }
                return html;
            }
        },
        {
            data: 'sinFactura',
            className: 'num',
            render: function (v, tipo, r) {
                if (tipo !== 'display') return v;
                if (Math.abs(v) < 1) return '<span class="inc-nulo">0</span>';
                var cls = v > 0 ? 'inc-falta' : 'inc-sobra';
                var txt = (v < 0 ? '+' : '') + nf0.format(Math.abs(v));
                return '<span class="' + cls + '" title="' + (v > 0 ? 'Faltan ' : 'Sobran ') + nf2.format(Math.abs(v)) + ' L">' + txt + '</span>';
            }
        },
        { data: 'incremento', className: 'num inc-fuerte', render: litros },
        { data: 'facturado', className: 'num', render: function (v, tipo, r) { return r.numFacturas ? litros(v, tipo) : litros(tipo === 'display' ? null : 0, tipo); } },
        {
            data: 'facturas',
            render: function (v, tipo, r) {
                if (tipo !== 'display') return v;
                if (!r.numFacturas) return '<span class="inc-nulo">—</span>';
                var html = '<span class="inc-facturas">' + String(v).split(',').map(function (n) {
                    n = n.trim();
                    return '<button type="button" class="inc-factura" data-nro="' + esc(n) + '" title="Ver lo capturado de la factura ' + esc(n) + '">' + esc(n) + '</button>';
                }).join('') + '</span>';
                var cfdiOk = r.conCfdi >= r.numFacturas;
                html += '<span class="inc-cfdi ' + (cfdiOk ? 'is-ok' : 'is-falta') + '" title="'
                    + (cfdiOk ? 'Todas las facturas tienen UUID del SAT' : 'Facturas sin UUID del SAT en DocumentosC') + '">'
                    + '<i class="fas ' + (cfdiOk ? 'fa-circle-check' : 'fa-circle-exclamation') + '" aria-hidden="true"></i> CFDI '
                    + r.conCfdi + '/' + r.numFacturas + '</span>';
                if (r.enDocumentos < r.numFacturas) {
                    html += '<span class="inc-cfdi is-falta" title="Facturas asignadas que no existen en DocumentosC">'
                        + (r.numFacturas - r.enDocumentos) + ' sin documento</span>';
                }
                return html;
            }
        },
        { data: 'folio', className: 'num inc-secundario' },
        {
            data: 'horaFin',
            render: function (v, tipo, r) {
                if (tipo === 'sort' || tipo === 'type') return (r.horaIni || r.horaFin || '');
                var ini = r.horaIni || '—', fin = r.horaFin || '—';
                if (tipo !== 'display') return ini + ' - ' + fin;
                return '<span class="inc-hora">' + esc(ini) + '<span class="inc-hora-sep" aria-hidden="true">→</span>' + esc(fin) + '</span>';
            }
        },
        {
            data: 'final',
            className: 'num inc-secundario',
            orderable: false,
            render: function (v, tipo, r) {
                if (tipo !== 'display') return v;
                return litros(r.inicial, 'display') + '<span class="inc-hora-sep" aria-hidden="true">→</span>' + litros(r.final, 'display');
            }
        },
        // Solo para Excel
        { data: 'producto', visible: false },
        { data: 'alertaLabel', visible: false },
        { data: 'inicial', visible: false, render: function (v) { return v === null ? '' : v; } },
        { data: 'final', visible: false, render: function (v) { return v === null ? '' : v; } },
        { data: 'incrementoCxT', visible: false, render: function (v) { return v === null ? '' : v; } }
    ];

    function mensajeVacio() {
        var dia = fechaLarga(state.fecha);
        if (state.error) {
            return '<div class="inc-vacio is-error"><i class="fas fa-plug-circle-xmark" aria-hidden="true"></i>'
                + '<strong>No se pudo consultar el reporte.</strong><span>' + esc(state.error) + '</span>'
                + '<button type="button" class="inc-btn" data-accion="reintentar">Reintentar</button></div>';
        }
        if (state.cargando) {
            return '<div class="inc-vacio"><i class="fas fa-spinner fa-spin" aria-hidden="true"></i><span>Consultando incrementos del ' + esc(dia) + '…</span></div>';
        }
        if (!state.rows.length) {
            return '<div class="inc-vacio"><i class="fas fa-oil-can" aria-hidden="true"></i>'
                + '<strong>Sin incrementos el ' + esc(dia) + '.</strong>'
                + '<span>Ninguna estación registró descargas este día en ControlGas.</span>'
                + '<button type="button" class="inc-btn" data-accion="anterior"><i class="fas fa-chevron-left" aria-hidden="true"></i> Día anterior</button></div>';
        }
        if (state.estado === 'pendientes' && !$('#inc_buscar').val()) {
            return '<div class="inc-vacio is-ok"><i class="fas fa-circle-check" aria-hidden="true"></i>'
                + '<strong>Nada pendiente.</strong><span>Todos los incrementos ' + (state.estacion ? 'de esta estación ' : '') + 'tienen su factura completa.</span></div>';
        }
        return '<div class="inc-vacio"><i class="fas fa-filter-circle-xmark" aria-hidden="true"></i>'
            + '<strong>Ningún incremento coincide con los filtros.</strong>'
            + '<button type="button" class="inc-btn" data-accion="limpiar">Quitar filtros</button></div>';
    }

    function pintarPie(api) {
        var filas = api.rows({ search: 'applied' }).data().toArray();
        var inc = 0, fac = 0, sin = 0, dup = 0;
        filas.forEach(function (r) {
            if (r.duplicado) { dup++; return; }
            inc += r.incremento; fac += r.facturado; sin += r.sinFactura;
        });
        $('#inc_pie_label').text(filas.length
            ? nf0.format(filas.length) + (filas.length === 1 ? ' incremento' : ' incrementos') + (dup ? ' · ' + dup + ' duplicado' + (dup > 1 ? 's' : '') + ' fuera del total' : '')
            : 'Total');
        $('#inc_pie_inc').text(filas.length ? nf0.format(inc) : '–');
        $('#inc_pie_fac').text(filas.length ? nf0.format(fac) : '–');
        $('#inc_pie_sin').text(filas.length ? nf0.format(sin) : '–')
            .toggleClass('inc-falta', sin >= 1).toggleClass('inc-sobra', sin <= -1);
    }

    function iniciarTabla() {
        $.fn.dataTable.ext.search.push(function (settings, data, idx, r) {
            if (settings.nTable.id !== 'inc_table') return true;
            return coincideBase(r) && coincideEstado(r, state.estado);
        });

        dt = $('#inc_table').DataTable({
            data: [],
            columns: columnas,
            dom: 't',
            paging: false,
            info: false,
            autoWidth: false,
            order: [],
            language: { zeroRecords: ' ', emptyTable: ' ' },
            createdRow: function (tr, r) {
                if (r.duplicado) tr.classList.add('is-duplicado');
                if (r.estadoKey !== 'con') tr.classList.add('is-pendiente');
            },
            drawCallback: function () {
                var api = this.api();
                $(api.table().body()).find('td.dataTables_empty').html(mensajeVacio());
                pintarPie(api);
            }
        });

        new $.fn.dataTable.Buttons(dt, {
            buttons: [{
                extend: 'excelHtml5',
                title: null,
                filename: function () { return 'Incrementos_' + state.fecha; },
                // Estación, Producto, Tanque, Folio, Horario, Vol. inicial, Vol. final, Incremento,
                // Incremento 20 °C, Facturado, Sin factura, Facturas, Estado, Alerta
                exportOptions: { columns: [0, 10, 1, 7, 8, 12, 13, 4, 14, 5, 3, 6, 2, 11], orthogonal: 'export' },
                customizeData: function (d) {
                    d.header = ['Estación', 'Producto', 'Tanque', 'Folio', 'Horario', 'Vol. inicial', 'Vol. final',
                        'Incremento', 'Incremento 20 °C', 'Facturado', 'Sin factura', 'Facturas', 'Estado', 'Alerta'];
                }
            }]
        });
    }

    // -------------------------------------------------------------- fecha

    function fechaLarga(iso) {
        var d = new Date(iso + 'T00:00:00Z');
        return isNaN(d) ? iso : fmtFecha.format(d);
    }

    function moverDia(delta) {
        var d = new Date(state.fecha + 'T00:00:00Z');
        d.setUTCDate(d.getUTCDate() + delta);
        var iso = d.toISOString().slice(0, 10);
        if (iso > INC_CTX.hoy) return;
        cambiarFecha(iso);
    }

    function pintarFecha() {
        $fecha.val(state.fecha);
        $('#inc_fecha_larga').text(fechaLarga(state.fecha) + (state.fecha === INC_CTX.hoy ? ' · hoy, puede estar incompleto' : ''));
        $('#inc_next').prop('disabled', state.fecha >= INC_CTX.hoy);
        $('#inc_hoy').prop('disabled', state.fecha === INC_CTX.hoy);
    }

    function cambiarFecha(iso) {
        if (!/^\d{4}-\d{2}-\d{2}$/.test(iso) || iso > INC_CTX.hoy) { pintarFecha(); return; }
        state.fecha = iso;
        try { history.replaceState(null, '', INC_CTX.urlPagina + '?fecha=' + iso); } catch (e) { /* sin historial */ }
        cargar();
    }

    // -------------------------------------------------------------- carga

    function cargar() {
        var id = ++state.peticion;
        state.cargando = true;
        state.error = null;
        state.rows = [];
        pintarFecha();
        $('#inc_excel').prop('disabled', true);
        $('.inc-panel').attr('aria-busy', 'true');
        dt.clear().draw();
        pintarResumen();

        $.ajax({ url: INC_CTX.urlDatos, data: { fecha: state.fecha }, dataType: 'json', timeout: 120000 })
            .done(function (res) {
                if (id !== state.peticion) return;
                if (!res || !res.success) {
                    state.error = (res && res.message) || 'El servidor no devolvió datos.';
                    return;
                }
                state.rows = (res.data || []).map(preparar);
            })
            .fail(function (xhr, status) {
                if (id !== state.peticion) return;
                var msg = xhr.responseJSON && xhr.responseJSON.message;
                state.error = msg || (status === 'timeout'
                    ? 'La consulta tardó más de 2 minutos. Intenta de nuevo.'
                    : 'Error ' + (xhr.status || 'de red') + ' al consultar SG12.');
            })
            .always(function () {
                if (id !== state.peticion) return;
                state.cargando = false;
                $('.inc-panel').attr('aria-busy', 'false');
                pintarEstaciones();
                dt.rows.add(state.rows).draw();
                pintarResumen();
                $('#inc_excel').prop('disabled', !state.rows.length);
            });
    }

    function redibujar() {
        pintarResumen();
        dt.draw();
    }

    function elegirEstado(estado) {
        state.estado = estado;
        $('#inc_estados .inc-estado').each(function () {
            var activo = this.getAttribute('data-estado') === estado;
            $(this).toggleClass('is-activo', activo).attr('aria-checked', activo ? 'true' : 'false');
        });
        dt.draw();
    }

    // ------------------------------------------------------ factura (modal)

    var nfMoneda = new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' });
    var nf3 = new Intl.NumberFormat('es-MX', { minimumFractionDigits: 0, maximumFractionDigits: 3 });
    var nf4 = new Intl.NumberFormat('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 4 });
    var facturaPeticion = 0;

    function dato(etiqueta, valor, clase) {
        var vacio = valor === null || valor === undefined || valor === '';
        return '<div class="inc-dato' + (clase ? ' ' + clase : '') + '"><dt>' + esc(etiqueta) + '</dt><dd>'
            + (vacio ? '<span class="inc-nulo">Sin capturar</span>' : esc(valor)) + '</dd></div>';
    }

    function pintarFactura(f, fila) {
        var html = '';
        if (!f.EnDocumentosC) {
            html += '<div class="inc-aviso"><i class="fas fa-circle-exclamation" aria-hidden="true"></i>'
                + ' La factura está asignada al incremento, pero no existe en DocumentosC. No hay encabezado ni conceptos que mostrar.</div>';
        }

        var asignado = f.VolumenAsignado;
        html += '<div class="inc-asignacion"><span>Asignado al incremento <strong>' + esc(f.Incremento) + '</strong></span>'
            + '<strong class="inc-asignacion-lts">' + nf2.format(asignado) + ' L</strong>'
            + '<span class="inc-secundario">de ' + nf2.format(fila.incremento) + ' L medidos en el tanque T' + esc(fila.tanque) + '</span></div>';

        if (f.EnDocumentosC) {
            html += '<dl class="inc-datos">'
                + dato('Proveedor', f.Proveedor, 'is-ancho')
                + dato('RFC', f.ProveedorRFC)
                + dato('Permiso CRE', f.ProveedorCRE)
                + dato('Factura del proveedor', f.FacturaProveedor)
                + dato('Remisión', f.Remision)
                + dato('Vehículo', f.Vehiculo)
                + dato('Fecha del documento', f.Fecha)
                + dato('Capturada', f.Creada)
                + dato('Última modificación', f.Modificada)
                + '<div class="inc-dato is-ancho"><dt>UUID (CFDI)</dt><dd>'
                + (f.UUID
                    ? '<span class="inc-uuid">' + esc(f.UUID) + '</span> <button type="button" class="inc-copiar" data-copiar="' + esc(f.UUID) + '" title="Copiar UUID"><i class="far fa-copy" aria-hidden="true"></i><span class="visually-hidden">Copiar UUID</span></button>'
                    : '<span class="inc-falta-txt"><i class="fas fa-circle-exclamation" aria-hidden="true"></i> Sin UUID del SAT</span>')
                + '</dd></div>'
                + '</dl>';

            if (f.Conceptos.length) {
                html += '<div class="inc-conceptos-wrap"><table class="inc-conceptos"><thead><tr><th>Producto</th><th class="num">Litros</th><th class="num">Precio</th>'
                    + '<th class="num">Importe</th><th class="num">IEPS</th><th class="num">IVA</th></tr></thead><tbody>';
                f.Conceptos.forEach(function (c) {
                    html += '<tr><td>' + esc(c.Producto) + '</td><td class="num">' + nf3.format(c.Cantidad) + '</td>'
                        + '<td class="num">' + nf4.format(c.Precio) + '</td><td class="num">' + nfMoneda.format(c.Importe) + '</td>'
                        + '<td class="num">' + nfMoneda.format(c.IEPS) + '</td><td class="num">' + nfMoneda.format(c.IVA) + '</td></tr>';
                });
                html += '</tbody><tfoot>'
                    + '<tr><td colspan="3">Subtotal (incluye IEPS)</td><td class="num">' + nfMoneda.format(f.Subtotal) + '</td><td class="num">' + nfMoneda.format(f.IEPS) + '</td><td class="num">' + nfMoneda.format(f.IVA) + '</td></tr>'
                    + '<tr class="inc-conceptos-total"><td colspan="5">Total</td><td class="num">' + nfMoneda.format(f.Total) + '</td></tr>'
                    + '</tfoot></table></div>';
            } else {
                html += '<p class="inc-secundario mb-0">La factura no tiene conceptos en Documentos.</p>';
            }
        }
        return html;
    }

    function abrirFactura(fila, nro) {
        var id = ++facturaPeticion;
        $('#inc_factura_titulo').text('Factura ' + nro + ' · ' + fila.estacion);
        $('#inc_factura_cuerpo').html('<div class="inc-vacio"><i class="fas fa-spinner fa-spin" aria-hidden="true"></i><span>Consultando la factura…</span></div>');
        bootstrap.Modal.getOrCreateInstance(document.getElementById('inc_factura_modal')).show();

        var url;
        try {
            url = routeUrl('supply.incrementos_factura', { codgas: fila.codgas, folio: fila.folio, nro: nro });
        } catch (e) {
            $('#inc_factura_cuerpo').html('<div class="inc-vacio is-error"><strong>No se pudo abrir la factura.</strong><span>' + esc(e.message) + '</span></div>');
            return;
        }
        $.ajax({ url: url, dataType: 'json', timeout: 60000 })
            .done(function (res) {
                if (id !== facturaPeticion) return;
                if (!res || !res.success) {
                    $('#inc_factura_cuerpo').html('<div class="inc-vacio is-error"><strong>No se pudo consultar la factura.</strong><span>' + esc((res && res.message) || '') + '</span></div>');
                    return;
                }
                $('#inc_factura_cuerpo').html(pintarFactura(res.factura, fila));
            })
            .fail(function (xhr, status) {
                if (id !== facturaPeticion) return;
                var msg = (xhr.responseJSON && xhr.responseJSON.message)
                    || (status === 'timeout' ? 'La consulta tardó más de un minuto.' : 'Error ' + (xhr.status || 'de red') + '.');
                $('#inc_factura_cuerpo').html('<div class="inc-vacio is-error"><i class="fas fa-plug-circle-xmark" aria-hidden="true"></i><strong>No se pudo consultar la factura.</strong><span>' + esc(msg) + '</span>'
                    + '<button type="button" class="inc-btn" data-reintentar-factura="' + esc(nro) + '">Reintentar</button></div>');
                $('#inc_factura_cuerpo').data('fila', fila);
            });
    }

    // ------------------------------------------------------------- eventos

    $(function () {
        iniciarTabla();

        $('#inc_prev').on('click', function () { moverDia(-1); });
        $('#inc_next').on('click', function () { moverDia(1); });
        $('#inc_hoy').on('click', function () { cambiarFecha(INC_CTX.hoy); });
        $fecha.on('change', function () { cambiarFecha(this.value); });

        $('#inc_estados').on('click', '.inc-estado', function () {
            elegirEstado(this.getAttribute('data-estado'));
        }).on('keydown', '.inc-estado', function (e) {
            if (e.key !== 'ArrowRight' && e.key !== 'ArrowLeft') return;
            var $todos = $('#inc_estados .inc-estado');
            var i = $todos.index(this) + (e.key === 'ArrowRight' ? 1 : -1);
            var $sig = $todos.eq((i + $todos.length) % $todos.length);
            $sig.trigger('focus');
            elegirEstado($sig.attr('data-estado'));
            e.preventDefault();
        });

        $('#inc_estacion').on('change', function () { state.estacion = this.value; redibujar(); });
        $('#inc_solo_alertas').on('change', function () { state.soloAlertas = this.checked; redibujar(); });

        var buscarTimer;
        $('#inc_buscar').on('input', function () {
            var v = this.value;
            clearTimeout(buscarTimer);
            buscarTimer = setTimeout(function () { dt.search(v).draw(); }, 150);
        });

        $('#inc_excel').on('click', function () { dt.button(0).trigger(); });

        $('#inc_table').on('click', '.inc-factura', function () {
            var fila = dt.row($(this).closest('tr')).data();
            if (fila) abrirFactura(fila, this.getAttribute('data-nro'));
        });

        $('#inc_factura_cuerpo').on('click', '[data-reintentar-factura]', function () {
            abrirFactura($('#inc_factura_cuerpo').data('fila'), this.getAttribute('data-reintentar-factura'));
        }).on('click', '[data-copiar]', function () {
            var btn = this, texto = btn.getAttribute('data-copiar');
            var listo = function () {
                $(btn).find('i').attr('class', 'fas fa-check');
                setTimeout(function () { $(btn).find('i').attr('class', 'far fa-copy'); }, 1500);
            };
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(texto).then(listo);
            } else {
                var $t = $('<textarea>').val(texto).css({ position: 'fixed', opacity: 0 }).appendTo('body');
                $t[0].select();
                try { document.execCommand('copy'); listo(); } catch (e) { /* sin portapapeles */ }
                $t.remove();
            }
        });

        $('#inc_table').on('click', '[data-accion]', function () {
            var a = this.getAttribute('data-accion');
            if (a === 'reintentar') cargar();
            else if (a === 'anterior') moverDia(-1);
            else if (a === 'limpiar') {
                state.estacion = ''; state.soloAlertas = false;
                $('#inc_estacion').val(''); $('#inc_solo_alertas').prop('checked', false);
                $('#inc_buscar').val(''); dt.search('');
                pintarResumen();
                elegirEstado('todos');
            }
        });

        cargar();
    });
})(jQuery);
