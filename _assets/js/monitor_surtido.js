/**
 * Monitor de tanques (/monitor/) — pestaña "Surtido sugerido".
 * Planificador por autonomía: (Inventario − Fondeo) / Venta diaria. Una fila por
 * estación + producto, tarjetas por nivel, filtros rápidos, orden, copiar reporte
 * y exportar CSV.
 *
 * Depende de: jQuery, window.MonitorUtil y window.Monitor (monitor.js se carga
 * antes). Usa los filtros comunes de la página (Tag, Zona, Producto, texto); el de
 * producto se aplica aquí (Monitor.estacionesFiltradas() no lo considera).
 */
(function (global, $) {
    'use strict';

    var U = global.MonitorUtil;
    var M = global.Monitor;

    var PRODUCTOS = ['Regular', 'Premium', 'Diesel'];
    var PROD_ABREV = { Regular: 'Reg', Premium: 'Prem', Diesel: 'Dsl' };
    var NIVELES_TARJETA = ['CRITICO', 'URGENTE', 'ATENDER', 'REVISAR', 'OPTIMO'];
    var NIVELES_ALERTA = { CRITICO: true, URGENTE: true };
    var SUB_NIVEL = {
        CRITICO: '≤ fondeo', URGENTE: '≤ 2.5 días', ATENDER: '≤ 4 días',
        REVISAR: '≤ 7 días', OPTIMO: '> 7 días'
    };

    // Filtro rápido -> niveles que muestra (null = todos, incluido SIN_DATO).
    var RAPIDOS = {
        req:    ['CRITICO', 'URGENTE', 'ATENDER'],
        fondeo: ['CRITICO'],
        u25:    ['URGENTE'],
        u4:     ['ATENDER'],
        u7:     ['REVISAR'],
        o7:     ['OPTIMO'],
        todos:  null
    };
    var RAPIDO_DEFAULT = 'req';
    var ORDEN_DEFAULT = 'criticidad';
    var FEEDBACK_MS = 2000;
    var TXT_COPIAR = 'Copiar reporte';

    var CSV_HEADERS = [
        'Estación', 'Combustible', 'Tanques', 'Inventario (L)', 'Inv − Fondeo (L)',
        'Venta diaria prom. (L/d)', 'Autonomía DTE', '% nivel', 'Espacio libre (L)'
    ];

    var rapido = RAPIDO_DEFAULT;   // filtro rápido activo (exactamente uno)
    var orden = ORDEN_DEFAULT;     // criticidad | estacion

    // ---- Utilidades ----------------------------------------------------------

    /** Escapa texto de BD antes de meterlo en HTML. */
    function esc(v) {
        return String(v === null || v === undefined ? '' : v)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function numOrNull(v) {
        if (v === null || v === undefined || v === '') return null;
        var n = Number(v);
        return isFinite(n) ? n : null;
    }

    function num(v) {
        var n = numOrNull(v);
        return n === null ? 0 : n;
    }

    function pad2(n) { return (n < 10 ? '0' : '') + n; }

    function nivelValido(nivel) {
        return nivel && U.NIVELES[nivel] ? nivel : 'SIN_DATO';
    }

    function nombreDe(est) {
        return est.nombre || est.estacion || ('Estación ' + est.codigo);
    }

    function fechaIso(d) {
        return d.getFullYear() + '-' + pad2(d.getMonth() + 1) + '-' + pad2(d.getDate());
    }

    function horaHm(d) {
        return pad2(d.getHours()) + ':' + pad2(d.getMinutes());
    }

    // ---- Lógica pura (sin DOM) -----------------------------------------------

    /** Una fila por estación + producto, a partir de los datos del producto. */
    function construirFila(est, prod, p) {
        return {
            codigo: String(est.codigo),
            nombre: nombreDe(est),
            tag: est.tag ? String(est.tag) : '',
            producto: prod,
            tanques: num(p.tanques),
            volumen: num(p.volumen),
            util: numOrNull(p.util),
            venta: numOrNull(p.venta_dia),
            dte: numOrNull(p.dte),
            nivel: nivelValido(p.nivel),
            porcentaje: numOrNull(p.porcentaje),
            ullage: numOrNull(p.ullage),
            bajoMinimo: !!p.bajo_minimo
        };
    }

    /**
     * Filas de las estaciones con telemetría ok (loading/error/sin telemetría no
     * generan filas). `producto` ('' = todos) restringe a ese combustible.
     */
    function construirFilas(estaciones, inv, producto) {
        var filas = [];
        estaciones.forEach(function (est) {
            var r = inv[String(est.codigo)];
            if (!r || r.estado !== 'ok' || !r.data) return;
            var productos = r.data.productos || {};
            PRODUCTOS.forEach(function (prod) {
                if (producto && prod !== producto) return;
                var p = productos[prod];
                if (p) filas.push(construirFila(est, prod, p));
            });
        });
        return filas;
    }

    /** Estaciones del conjunto filtrado que no aportan filas (cargando, error, sin telemetría). */
    function contarSinDatos(estaciones, inv) {
        var n = 0;
        estaciones.forEach(function (est) {
            var r = inv[String(est.codigo)];
            if (!r || r.estado !== 'ok') n++;
        });
        return n;
    }

    /** Conteo por nivel (solo los 5 de tarjeta) y, dentro de cada uno, por producto. */
    function contarPorNivel(filas) {
        var c = {};
        NIVELES_TARJETA.forEach(function (n) {
            c[n] = { total: 0, productos: { Regular: 0, Premium: 0, Diesel: 0 } };
        });
        filas.forEach(function (f) {
            if (!c[f.nivel]) return;
            c[f.nivel].total++;
            if (c[f.nivel].productos.hasOwnProperty(f.producto)) c[f.nivel].productos[f.producto]++;
        });
        return c;
    }

    /** Filas en CRITICO o URGENTE (número del badge de la pestaña). */
    function contarAlertas(filas) {
        return filas.filter(function (f) { return NIVELES_ALERTA[f.nivel]; }).length;
    }

    function filtrarRapido(filas, clave) {
        var niveles = RAPIDOS.hasOwnProperty(clave) ? RAPIDOS[clave] : RAPIDOS[RAPIDO_DEFAULT];
        if (niveles === null) return filas.slice();
        return filas.filter(function (f) { return niveles.indexOf(f.nivel) !== -1; });
    }

    function cmpCodigo(a, b) {
        var na = Number(a), nb = Number(b);
        if (isFinite(na) && isFinite(nb) && na !== nb) return na - nb;
        if (isFinite(na) && isFinite(nb)) return 0;
        return String(a).localeCompare(String(b), 'es');
    }

    function cmpProducto(a, b) {
        return PRODUCTOS.indexOf(a.producto) - PRODUCTOS.indexOf(b.producto);
    }

    /** criticidad = orden del nivel, luego DTE ascendente (null al final); estacion = por código. */
    function ordenar(filas, criterio) {
        var copia = filas.slice();
        if (criterio === 'estacion') {
            copia.sort(function (a, b) { return cmpCodigo(a.codigo, b.codigo) || cmpProducto(a, b); });
            return copia;
        }
        copia.sort(function (a, b) {
            var d = U.NIVELES[a.nivel].orden - U.NIVELES[b.nivel].orden;
            if (d) return d;
            if (a.dte === null && b.dte !== null) return 1;
            if (a.dte !== null && b.dte === null) return -1;
            if (a.dte !== null && b.dte !== null && a.dte !== b.dte) return a.dte - b.dte;
            return cmpCodigo(a.codigo, b.codigo) || cmpProducto(a, b);
        });
        return copia;
    }

    /** DTE corto: "Fondeo" en CRITICO, "—" sin dato, "2.2 d" en los demás. */
    function dteCorto(f) {
        if (f.nivel === 'CRITICO') return 'Fondeo';
        return U.fmtDias(f.dte);
    }

    /** Texto del chip de autonomía: "2.2 d (Urgente)"; "Fondeo"; "—". */
    function dteTexto(f) {
        if (f.nivel === 'CRITICO') return 'Fondeo';
        if (f.dte === null) return '—';
        return U.fmtDias(f.dte) + ' (' + U.NIVELES[f.nivel].label + ')';
    }

    function textoEstacion(f) {
        return f.codigo + ' - ' + f.nombre + (f.tag ? ' #' + f.tag : '');
    }

    function textoPorcentaje(f) {
        return f.porcentaje === null ? '—' : f.porcentaje.toFixed(1) + '%';
    }

    /** Filas del CSV: mismas columnas que la tabla (números sin separador de miles). */
    function filasCsv(filas) {
        function entero(v) { return v === null ? '' : Math.round(v); }
        return filas.map(function (f) {
            return [
                textoEstacion(f), f.producto, f.tanques, entero(f.volumen), entero(f.util),
                entero(f.venta), dteTexto(f), f.porcentaje === null ? '' : f.porcentaje, entero(f.ullage)
            ];
        });
    }

    /** Reporte en texto plano: título con fecha/hora y una línea por fila. */
    function textoReporte(filas, fecha) {
        var lineas = [
            'Surtido sugerido por autonomía — ' + fechaIso(fecha) + ' ' + horaHm(fecha),
            'Estación | Producto | Inv L | DTE | Nivel'
        ];
        if (!filas.length) {
            lineas.push('(sin renglones con los filtros actuales)');
        }
        filas.forEach(function (f) {
            lineas.push([
                f.codigo + ' ' + f.nombre, f.producto, U.fmtL(f.volumen), dteCorto(f), U.NIVELES[f.nivel].label
            ].join(' | '));
        });
        return lineas.join('\n');
    }

    /** Todo lo que necesita un render a partir del estado de Monitor. */
    function calcular() {
        var estaciones = M.estacionesFiltradas();
        var base = construirFilas(estaciones, M.state.inv, M.state.filtros.producto || '');
        return {
            base: base,
            visibles: ordenar(filtrarRapido(base, rapido), orden),
            sinDatos: contarSinDatos(estaciones, M.state.inv),
            alertas: contarAlertas(base),
            estaciones: estaciones.length
        };
    }

    // ---- HTML (todo texto de BD pasa por esc) --------------------------------

    function htmlChipsProductos(porProducto) {
        var h = '';
        PRODUCTOS.forEach(function (prod) {
            var n = porProducto[prod];
            if (!n) return;
            h += '<span class="mon-sur-pchip mon-prod-' + prod.toLowerCase() + '-suave">' +
                esc(PROD_ABREV[prod]) + ': ' + n + '</span> ';
        });
        return h;
    }

    function htmlTarjeta(nivel, c) {
        var def = U.NIVELES[nivel];
        var h = '<div class="mon-nivel-card mon-sur-card">';
        h += '<span class="mon-nivel-lbl"><span class="mon-dot mon-dot-' + nivel.toLowerCase() + '"></span>' + esc(def.label) + '</span>';
        h += '<span class="mon-nivel-n" style="color:' + esc(def.color) + '">' + c.total + '</span>';
        h += '<span class="mon-nivel-sub">' + esc(SUB_NIVEL[nivel]) + '</span>';
        h += '<span class="mon-sur-prods">' +
            (c.total ? htmlChipsProductos(c.productos) : '<span class="mon-sur-cero">0 productos</span>') + '</span>';
        return h + '</div>';
    }

    function htmlFila(f) {
        var def = U.NIVELES[f.nivel];
        var pct = f.porcentaje;
        var ancho = pct === null ? 0 : Math.max(0, Math.min(100, pct));
        var h = '<tr class="mon-sur-row">';

        h += '<td class="mon-sur-est" style="border-left:4px solid ' + esc(def.color) + '">' +
            '<div class="mon-sur-cod">' + esc(f.codigo) + '</div>' +
            '<div class="mon-sur-nom">' + esc(f.nombre) + '</div>' +
            (f.tag ? '<span class="mon-est-tag">#' + esc(f.tag) + '</span>' : '') + '</td>';

        h += '<td><span class="mon-prod mon-prod-' + esc(f.producto.toLowerCase()) + '">' + esc(f.producto) + '</span></td>';
        h += '<td class="mon-sur-c"><span class="mon-sur-tq">' + f.tanques + '</span></td>';
        h += '<td class="mon-sur-n">' + esc(U.fmtL(f.volumen)) + ' <small>L</small></td>';
        h += '<td class="mon-sur-n">' + esc(U.fmtL(f.util)) + ' <small>L</small></td>';
        h += '<td class="mon-sur-n">' + esc(U.fmtL(f.venta)) + ' <small>L/d</small></td>';

        h += '<td class="mon-sur-c"><span class="mon-chip mon-chip-' + esc(f.nivel.toLowerCase()) + '">' + esc(dteTexto(f)) + '</span>' +
            (f.bajoMinimo ? '<div class="mon-sur-bm" title="Volumen por debajo del mínimo operativo">bajo mínimo</div>' : '') + '</td>';

        h += '<td class="mon-sur-c">' + (pct === null ? '—' :
            '<span class="mon-sur-pct"><span class="mon-sur-bar"><i style="width:' + ancho + '%;background:' + esc(U.colorBarra(pct)) + '"></i></span>' +
            '<b>' + esc(textoPorcentaje(f)) + '</b></span>') + '</td>';

        h += '<td class="mon-sur-n">' + esc(U.fmtL(f.ullage)) + ' <small>L</small></td>';
        h += '<td class="mon-sur-c"><button type="button" class="btn btn-sm mon-btn mon-sur-ver" data-codigo="' + esc(f.codigo) + '">' +
            'Ver tanques <i class="fas fa-chevron-right"></i></button></td>';
        return h + '</tr>';
    }

    // ---- Pintado -------------------------------------------------------------

    function pintarBadge(n) {
        $('#monSurtidoBadge').text(n).prop('hidden', n === 0);
    }

    function pintarTarjetas(base) {
        var c = contarPorNivel(base);
        $('#monSurCards').html(NIVELES_TARJETA.map(function (n) { return htmlTarjeta(n, c[n]); }).join(''));
    }

    function pintarControles() {
        $('#tab-surtido [data-rapido]').each(function () {
            var activo = $(this).attr('data-rapido') === rapido;
            $(this).toggleClass('activa', activo).attr('aria-pressed', activo ? 'true' : 'false');
        });
        $('#monSurOrden').val(orden);
    }

    function pintarTabla(visibles, hayEstaciones) {
        $('#monSurConteo').text(visibles.length + (visibles.length === 1 ? ' renglón' : ' renglones'));
        var $b = $('#monSurBody');
        if (!hayEstaciones) {
            $b.html('<tr><td colspan="10" class="mon-est-vacio">' +
                (M.state.errorLista ? 'No se pudo cargar la lista de estaciones' : 'Cargando estaciones…') + '</td></tr>');
            return;
        }
        if (!visibles.length) {
            $b.html('<tr><td colspan="10" class="mon-est-vacio">No hay renglones con los filtros actuales.</td></tr>');
            return;
        }
        $b.html(visibles.map(htmlFila).join(''));
    }

    function pintarNota(sinDatos) {
        $('#monSurNota').text(sinDatos ? sinDatos + (sinDatos === 1 ? ' estación sin datos' : ' estaciones sin datos') : '');
    }

    function render() {
        if (!document.getElementById('monSurBody')) return;
        var c = calcular();
        pintarBadge(c.alertas);
        pintarTarjetas(c.base);
        pintarControles();
        pintarTabla(c.visibles, M.state.estaciones.length > 0);
        pintarNota(c.sinDatos);
    }

    // ---- Copiar y exportar ---------------------------------------------------

    function copiarConTextarea(texto) {
        var ta = document.createElement('textarea');
        ta.value = texto;
        ta.setAttribute('readonly', '');
        ta.style.position = 'fixed';
        ta.style.top = '-1000px';
        ta.style.opacity = '0';
        document.body.appendChild(ta);
        ta.select();
        var ok = false;
        try {
            ok = document.execCommand('copy');
        } catch (e) {
            ok = false;
        }
        document.body.removeChild(ta);
        return ok;
    }

    /** Copia al portapapeles; la promesa resuelve true/false (nunca rechaza). */
    function copiarTexto(texto) {
        var nav = global.navigator;
        if (nav && nav.clipboard && typeof nav.clipboard.writeText === 'function') {
            return nav.clipboard.writeText(texto).then(
                function () { return true; },
                function () { return copiarConTextarea(texto); }
            );
        }
        return Promise.resolve(copiarConTextarea(texto));
    }

    function feedbackCopiar(ok) {
        var $b = $('#monSurCopiar');
        var $t = $b.find('.mon-sur-btn-txt');
        var previo = $b.data('monTimer');
        if (previo) clearTimeout(previo);
        $t.text(ok ? '¡Copiado!' : 'No se pudo copiar');
        $b.toggleClass('mon-btn-ok', !!ok).toggleClass('mon-btn-err', !ok);
        $b.data('monTimer', setTimeout(function () {
            $t.text(TXT_COPIAR);
            $b.removeClass('mon-btn-ok mon-btn-err');
            $b.removeData('monTimer');
        }, FEEDBACK_MS));
    }

    function descargarCsv(contenido, nombre) {
        var blob = new Blob([contenido], { type: 'text/csv;charset=utf-8;' });
        var url = global.URL.createObjectURL(blob);
        var a = document.createElement('a');
        a.href = url;
        a.download = nombre;
        a.style.display = 'none';
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
        setTimeout(function () { global.URL.revokeObjectURL(url); }, 1000);
    }

    // ---- Eventos (delegados, una sola vez, acotados a la pestaña) --------------

    $(document).on('click', '#tab-surtido [data-rapido]', function () {
        var clave = String($(this).attr('data-rapido') || '');
        if (!RAPIDOS.hasOwnProperty(clave)) return;
        rapido = clave;
        render();
    });

    $(document).on('change', '#tab-surtido #monSurOrden', function () {
        orden = $(this).val() === 'estacion' ? 'estacion' : 'criticidad';
        render();
    });

    $(document).on('click', '#tab-surtido .mon-sur-ver', function () {
        var codigo = $(this).attr('data-codigo');
        if (M.seleccionarEstacion) M.seleccionarEstacion(codigo);
        global.location.hash = 'eds';
    });

    $(document).on('click', '#tab-surtido #monSurCopiar', function () {
        var texto = textoReporte(calcular().visibles, new Date());
        copiarTexto(texto).then(feedbackCopiar);
    });

    $(document).on('click', '#tab-surtido #monSurCsv', function () {
        var csv = U.toCsv(filasCsv(calcular().visibles), CSV_HEADERS);
        descargarCsv(csv, 'surtido_sugerido_' + fechaIso(new Date()) + '.csv');
    });

    $(document).on('click', '#tab-surtido #monSurActualizar', function () {
        var $b = $(this);
        $b.prop('disabled', true);
        var p = M.cargarTodo();
        var liberar = function () { $b.prop('disabled', false); };
        if (p && typeof p.then === 'function') p.then(liberar, liberar);
        else liberar();
    });

    // ---- Registro ------------------------------------------------------------

    // monitor.js solo repinta la pestaña activa: se envuelve Monitor.render para
    // que el badge rojo del nav se mantenga al día aunque otra pestaña esté abierta.
    var renderBase = M.render;
    M.render = function () {
        renderBase.apply(M, arguments);
        if (!$('#tab-surtido').hasClass('active') && document.getElementById('monSurtidoBadge')) {
            try {
                pintarBadge(calcular().alertas);
            } catch (e) {
                if (global.console) console.error('Monitor: no se pudo actualizar el badge de surtido', e);
            }
        }
    };

    // Utilidades puras expuestas para pruebas (no las usa otra pestaña).
    M.surtido = {
        construirFilas: construirFilas,
        contarSinDatos: contarSinDatos,
        contarPorNivel: contarPorNivel,
        contarAlertas: contarAlertas,
        filtrarRapido: filtrarRapido,
        ordenar: ordenar,
        dteTexto: dteTexto,
        filasCsv: filasCsv,
        textoReporte: textoReporte,
        csvHeaders: CSV_HEADERS,
        esc: esc
    };

    M.registrarTab('surtido', { render: render });
})(window, window.jQuery);
