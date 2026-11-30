/**
 * Monitor de tanques (/monitor/) — pestaña "Datos por EDS".
 * Vista de una sola estación: selector, resumen (nivel, inventario, capacidad,
 * ocupación, espacio libre, venta diaria, autonomía) y una tarjeta por tanque con
 * cilindro de nivel y las líneas de referencia de fondo y mínimo.
 *
 * Depende de: jQuery, window.MonitorUtil y window.Monitor (monitor.js se carga
 * antes). Usa los filtros comunes de la página (Tag, Zona, Estado, texto) para la
 * lista de estaciones y el de producto para los tanques; no agrega otro panel de
 * filtros. Expone Monitor.seleccionarEstacion(codigo) para "Ver tanques".
 */
(function (global, $) {
    'use strict';

    var U = global.MonitorUtil;
    var M = global.Monitor;

    var PRODUCTOS = ['Regular', 'Premium', 'Diesel'];
    var COLOR_INACTIVO = '#CBD5E1';

    var edsCodigo = '';        // código de la estación seleccionada ('' = ninguna)
    var ordenEds = 'az';       // orden del selector: az (por nombre) | codigo
    var opcionesPrevias = null; // HTML de las <option> pintadas (evita rehacer el <select> sin cambios)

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

    /** Número acotado a 0-100 (para anchos/alturas en %). */
    function acotar(v) {
        var n = num(v);
        return Math.max(0, Math.min(100, n));
    }

    /** Número ya sanitizado para interpolar en CSS (siempre dígitos y punto). */
    function css2(n) {
        return Number(n).toFixed(2);
    }

    function nivelValido(nivel) {
        return nivel && U.NIVELES[nivel] ? nivel : 'SIN_DATO';
    }

    function nombreDe(est) {
        return est.nombre || est.estacion || ('Estación ' + est.codigo);
    }

    function claseProducto(prod) {
        return PRODUCTOS.indexOf(prod) !== -1 ? String(prod).toLowerCase() : 'otro';
    }

    function textoPorcentaje(pct) {
        return pct === null ? '—' : pct.toFixed(1) + '%';
    }

    // ---- Lógica pura (sin DOM) -----------------------------------------------

    /**
     * Código de estación que debe quedar seleccionado: el actual si sigue en la
     * lista filtrada; si no, el primero; '' si la lista está vacía.
     */
    function seleccionarCodigo(estaciones, actual) {
        var a = actual === null || actual === undefined ? '' : String(actual);
        for (var i = 0; i < estaciones.length; i++) {
            if (String(estaciones[i].codigo) === a) return a;
        }
        return estaciones.length ? String(estaciones[0].codigo) : '';
    }

    /**
     * Altura (en % de la capacidad operativa) de una línea de referencia. Solo se
     * dibuja con valor > 0 y <= capacidad operativa; si no, null.
     */
    function alturaLinea(valor, capOperativa) {
        var v = num(valor);
        var c = num(capOperativa);
        if (!(v > 0 && c > 0 && v <= c)) return null;
        return Math.round(v / c * 10000) / 100;
    }

    /** Geometría del cilindro: relleno (0-100) y líneas de fondo y mínimo (% o null). */
    function geometriaCilindro(t) {
        return {
            fill: acotar(t.porcentaje),
            fondo: alturaLinea(t.fondo, t.cap_operativa),
            minimo: alturaLinea(t.minimo, t.cap_operativa)
        };
    }

    /** "Bajo mínimo": solo tanques activos con mínimo configurado y volumen por debajo. */
    function esBajoMinimo(t) {
        if (t.activo === false) return false;
        var minimo = num(t.minimo);
        return minimo > 0 && num(t.volumen) < minimo;
    }

    /**
     * Tarjetas de tanque listas para pintar: activos primero, inactivos después
     * (cada grupo en su orden original). `producto` ('' = todos) restringe a ese
     * combustible. Venta, DTE y nivel son del PRODUCTO.
     */
    function construirTanques(data, producto) {
        var productos = (data && data.productos) || {};
        var lista = (data && data.tanques) || [];
        var activos = [];
        var inactivos = [];

        lista.forEach(function (t) {
            if (producto && t.producto !== producto) return;
            var p = productos[t.producto] || null;
            var activo = t.activo !== false;
            var tarjeta = {
                codigo: t.codigo === null || t.codigo === undefined ? String(t.tank_id) : String(t.codigo),
                den: t.den ? String(t.den) : '',
                producto: String(t.producto || ''),
                activo: activo,
                volumen: numOrNull(t.volumen),
                capOperativa: numOrNull(t.cap_operativa),
                capNominal: numOrNull(t.cap_nominal),
                porcentaje: numOrNull(t.porcentaje),
                util: numOrNull(t.util),
                ullage: numOrNull(t.ullage),
                // Venta del PRODUCTO (la misma con la que se calcula el DTE); el tanque solo es respaldo sin producto.
                venta: p ? numOrNull(p.venta_dia) : numOrNull(t.venta_dia),
                // Un tanque inactivo no aporta autonomía: sin DTE y con chip neutro.
                nivel: activo && p ? nivelValido(p.nivel) : 'SIN_DATO',
                dte: activo && p ? numOrNull(p.dte) : null,
                bajoMinimo: esBajoMinimo(t),
                geo: geometriaCilindro(t)
            };
            (activo ? activos : inactivos).push(tarjeta);
        });
        return activos.concat(inactivos);
    }

    /** Resumen de la estación (null si no hay datos de inventario). */
    function construirResumen(data) {
        var e = data && data.estacion;
        if (!e) return null;
        return {
            nivel: nivelValido(e.nivel),
            inventario: numOrNull(e.inventario),
            capacidad: numOrNull(e.capacidad),
            ocupacion: numOrNull(e.ocupacion),
            ullage: numOrNull(e.ullage),
            venta: numOrNull(e.venta_dia),
            autonomia: numOrNull(e.autonomia)
        };
    }

    /** Texto del DTE: "Fondeo" en CRITICO, "—" sin dato, "2.2 d" en los demás. */
    function textoDte(nivel, dte) {
        return nivel === 'CRITICO' ? 'Fondeo' : U.fmtDias(dte);
    }

    /** Texto del chip del consolidado: "2.2 d (Urgente)"; "Fondeo"; "—". */
    function textoChipProducto(nivel, dte) {
        var base = textoDte(nivel, dte);
        if (nivel === 'CRITICO' || numOrNull(dte) === null) return base;
        return base + ' (' + U.NIVELES[nivel].label + ')';
    }

    /**
     * Tarjetas del consolidado por producto, desde data.productos (en el orden
     * Regular, Premium, Diesel). `producto` ('' = todos) restringe a ese combustible;
     * un producto ausente en data.productos no genera tarjeta.
     */
    function construirConsolidado(data, producto) {
        var productos = (data && data.productos) || {};
        var tarjetas = [];
        PRODUCTOS.forEach(function (prod) {
            if (producto && prod !== producto) return;
            var p = productos[prod];
            if (!p) return;
            var nivel = nivelValido(p.nivel);
            var dte = numOrNull(p.dte);
            tarjetas.push({
                producto: prod,
                tanques: num(p.tanques),
                volumen: numOrNull(p.volumen),
                capOperativa: numOrNull(p.cap_operativa),
                porcentaje: numOrNull(p.porcentaje),
                nivel: nivel,
                dte: dte,
                texto: textoChipProducto(nivel, dte)
            });
        });
        return tarjetas;
    }

    function cmpCodigo(a, b) {
        var na = Number(a), nb = Number(b);
        if (isFinite(na) && isFinite(nb) && na !== nb) return na - nb;
        if (isFinite(na) && isFinite(nb)) return 0;
        return String(a).localeCompare(String(b), 'es');
    }

    /**
     * Copia de `estaciones` ordenada por nombre (A–Z, por defecto) o por código.
     * No muta la lista recibida (viene de Monitor.estacionesFiltradas()).
     */
    function ordenarEstaciones(estaciones, criterio) {
        var copia = estaciones.slice();
        if (criterio === 'codigo') {
            copia.sort(function (a, b) { return cmpCodigo(a.codigo, b.codigo); });
        } else {
            copia.sort(function (a, b) {
                return String(nombreDe(a)).localeCompare(String(nombreDe(b)), 'es') || cmpCodigo(a.codigo, b.codigo);
            });
        }
        return copia;
    }

    // ---- HTML (todo texto de BD pasa por esc; números por sanitizadores) -------

    /** Opciones "código — nombre" (la selección se fija con .val(), no en el HTML). */
    function htmlOpciones(estaciones) {
        return estaciones.map(function (e) {
            var cod = String(e.codigo);
            return '<option value="' + esc(cod) + '">' + esc(cod + ' — ' + nombreDe(e)) + '</option>';
        }).join('');
    }

    function htmlCilindro(t) {
        var g = t.geo;
        var etiqueta = t.activo
            ? '<div class="mon-eds-cil-lbl"><b>' + esc(textoPorcentaje(t.porcentaje)) + '</b><small>' +
                esc(U.fmtL(t.volumen)) + ' L</small></div>'
            : '<div class="mon-eds-cil-lbl mon-eds-cil-lbl-ina"><b>Inactivo</b></div>';
        var color = t.activo ? U.colorBarra(num(t.porcentaje)) : COLOR_INACTIVO;

        var h = '<div class="mon-eds-cil" role="img" aria-label="' +
            esc('Nivel del tanque ' + t.codigo + ': ' + textoPorcentaje(t.porcentaje)) + '">';
        h += '<div class="mon-eds-cil-fill" style="height:' + css2(g.fill) + '%;background:' + esc(color) + '"></div>';
        if (t.activo) {
            if (g.fondo !== null) {
                h += '<div class="mon-eds-linea mon-eds-linea-fondo" style="bottom:' + css2(g.fondo) + '%"><span>Fondo</span></div>';
            }
            if (g.minimo !== null) {
                h += '<div class="mon-eds-linea mon-eds-linea-min" style="bottom:' + css2(g.minimo) + '%"><span>Mínimo</span></div>';
            }
        }
        return h + etiqueta + '</div>';
    }

    function htmlFila(etiqueta, valor, extra) {
        return '<div class="mon-eds-fila"><span>' + esc(etiqueta) + '</span><b>' + valor + '</b>' + (extra || '') + '</div>';
    }

    function htmlLitros(v) {
        return esc(U.fmtL(v)) + ' <small>L</small>';
    }

    function htmlTarjeta(t) {
        var def = U.NIVELES[t.nivel];
        var h = '<div class="mon-eds-tanque' + (t.activo ? '' : ' mon-eds-tanque-inactivo') + '">';

        h += '<div class="mon-eds-tq-top"><div><div class="mon-eds-tq-cod">Tanque ' + esc(t.codigo) + '</div>' +
            (t.den ? '<div class="mon-eds-tq-den">' + esc(t.den) + '</div>' : '') + '</div>' +
            '<span class="mon-prod mon-prod-' + esc(claseProducto(t.producto)) + '">' + esc(t.producto || '—') + '</span></div>';

        h += htmlCilindro(t);

        h += '<div class="mon-eds-filas">';
        h += htmlFila('Volumen actual', htmlLitros(t.volumen));
        h += htmlFila('Capacidad operativa', htmlLitros(t.capOperativa));
        h += '<div class="mon-eds-nominal">Nominal: ' + esc(U.fmtL(t.capNominal)) + ' L</div>';
        h += htmlFila('% llenado', esc(textoPorcentaje(t.porcentaje)));
        h += htmlFila('Útil bombeable', htmlLitros(t.util));
        h += htmlFila('Espacio libre', htmlLitros(t.ullage));
        h += htmlFila('Venta diaria', esc(U.fmtL(t.venta)) + ' <small>L/d</small>');
        h += '</div>';

        h += '<div class="mon-eds-pie"><span class="mon-eds-pie-lbl">Autonomía (DTE)</span>' +
            '<span class="mon-chip mon-chip-' + esc(t.nivel.toLowerCase()) + '" title="' + esc(def.label) + '">' +
            esc(textoDte(t.nivel, t.dte)) + '</span>' +
            (t.bajoMinimo ? '<span class="mon-det-bm" title="Volumen por debajo del mínimo operativo">Bajo mínimo</span>' : '') +
            '</div>';
        return h + '</div>';
    }

    function htmlKpi(etiqueta, valor) {
        return '<div class="mon-eds-kpi"><span class="mon-eds-kpi-lbl">' + esc(etiqueta) + '</span>' +
            '<span class="mon-eds-kpi-val">' + valor + '</span></div>';
    }

    /** Botón "Actualizar" de la estación: reutiliza el handler delegado de data-eds-retry. */
    function htmlBotonActualizar(est) {
        return '<button type="button" class="btn btn-sm mon-btn mon-eds-actualizar" data-eds-retry="' + esc(est.codigo) + '">' +
            '<i class="fas fa-sync"></i> Actualizar</button>';
    }

    function htmlEncabezado(est, extraNivel, accion) {
        return '<div class="mon-eds-titulo"><span class="mon-det-cod">' + esc(est.codigo) + '</span>' +
            '<span class="mon-eds-nombre">' + esc(nombreDe(est)) + '</span>' +
            (est.tag ? '<span class="mon-est-tag">#' + esc(est.tag) + '</span>' : '') +
            (extraNivel || '') + (accion || '') + '</div>';
    }

    function htmlTarjetaConsolidado(c) {
        var def = U.NIVELES[c.nivel];
        var h = '<div class="mon-eds-cons-card mon-eds-cons-' + esc(claseProducto(c.producto)) + '">';
        h += '<div class="mon-eds-cons-top"><span class="mon-prod mon-prod-' + esc(claseProducto(c.producto)) + '">' +
            esc(c.producto) + '</span>' +
            '<span class="mon-det-ntq">' + esc(c.tanques + (c.tanques === 1 ? ' tanque' : ' tanques')) + '</span>' +
            '<span class="mon-chip mon-chip-' + esc(c.nivel.toLowerCase()) + ' mon-eds-cons-chip" title="' + esc(def.label) + '">' +
            esc(c.texto) + '</span></div>';
        h += '<div class="mon-eds-cons-lbl">Volumen actual sumado</div>';
        h += '<div class="mon-eds-cons-vol">' + esc(U.fmtL(c.volumen)) + ' <small>L</small></div>';
        h += '<div class="mon-eds-cons-meta"><span>Ocupación: ' + esc(textoPorcentaje(c.porcentaje)) + '</span>' +
            '<span>Cap: ' + esc(U.fmtL(c.capOperativa)) + ' L</span></div>';
        h += '<span class="mon-sur-bar"><i style="width:' + css2(acotar(c.porcentaje)) + '%;background:' +
            esc(U.colorBarra(num(c.porcentaje))) + '"></i></span>';
        return h + '</div>';
    }

    /** Sección "Consolidado por producto" ('' si no hay tarjetas que mostrar). */
    function htmlConsolidado(tarjetas) {
        if (!tarjetas.length) return '';
        return '<div class="mon-eds-consol"><div class="mon-eds-sec-tit"><i class="fas fa-oil-can"></i> ' +
            'Consolidado de inventario por producto</div><div class="mon-eds-cons-grid">' +
            tarjetas.map(htmlTarjetaConsolidado).join('') + '</div></div>';
    }

    function htmlResumen(est, resumen) {
        var def = U.NIVELES[resumen.nivel];
        var chip = '<span class="mon-chip mon-chip-' + esc(resumen.nivel.toLowerCase()) + '">' + esc(def.label) + '</span>';
        var h = '<div class="mon-card mon-eds-resumen">' + htmlEncabezado(est, chip, htmlBotonActualizar(est));
        h += '<div class="mon-eds-kpis">';
        h += htmlKpi('Inventario total', htmlLitros(resumen.inventario));
        h += htmlKpi('Capacidad operativa', htmlLitros(resumen.capacidad));
        h += htmlKpi('% ocupación', esc(textoPorcentaje(resumen.ocupacion)));
        h += htmlKpi('Espacio libre', htmlLitros(resumen.ullage));
        h += htmlKpi('Venta diaria', esc(U.fmtL(resumen.venta)) + ' <small>L/d</small>');
        h += htmlKpi('Autonomía', esc(U.fmtDias(resumen.autonomia)));
        return h + '</div></div>';
    }

    function htmlEstadoVacio(est, icono, titulo, detalle, boton) {
        return '<div class="mon-card mon-eds-resumen">' + htmlEncabezado(est) + '</div>' +
            '<div class="mon-card mon-eds-aviso"><i class="' + esc(icono) + '"></i> <b>' + esc(titulo) + '</b>' +
            (detalle ? '<div class="mon-eds-aviso-det">' + esc(detalle) + '</div>' : '') + (boton || '') + '</div>';
    }

    /**
     * HTML de la estación seleccionada según el estado de su carga:
     * {resumen, tanques}. Cargando / Sin conexión (con reintento) / Sin telemetría
     * no generan cilindros.
     */
    function construirVista(est, r, producto) {
        var estado = r && r.estado ? r.estado : 'cargando';

        if (estado === 'sin_telemetria') {
            return { resumen: htmlEstadoVacio(est, 'fas fa-plug-circle-xmark', 'Sin telemetría',
                'La estación no tiene sondas de tanques conectadas.'), tanques: '' };
        }
        if (estado === 'error') {
            var boton = '<div><button type="button" class="btn btn-sm mon-btn mon-eds-retry" data-eds-retry="' +
                esc(est.codigo) + '"><i class="fas fa-rotate-right"></i> Reintentar</button></div>';
            return { resumen: htmlEstadoVacio(est, 'fas fa-triangle-exclamation', 'Sin conexión',
                r && r.message ? String(r.message) : '', boton), tanques: '' };
        }
        if (estado !== 'ok' || !r.data) {
            return { resumen: htmlEstadoVacio(est, 'fas fa-spinner fa-spin', 'Cargando…', ''), tanques: '' };
        }

        var resumen = construirResumen(r.data);
        var tanques = construirTanques(r.data, producto);
        var head = resumen
            ? htmlResumen(est, resumen)
            : '<div class="mon-card mon-eds-resumen">' + htmlEncabezado(est, '', htmlBotonActualizar(est)) + '</div>';
        head += htmlConsolidado(construirConsolidado(r.data, producto));
        var cuerpo;
        if (!tanques.length) {
            cuerpo = '<div class="mon-est-vacio">' + (producto
                ? 'Sin tanques de ' + esc(producto) + ' en esta estación.'
                : 'Sin tanques para mostrar.') + '</div>';
        } else {
            cuerpo = '<div class="mon-eds-grid">' + tanques.map(htmlTarjeta).join('') + '</div>';
        }
        return { resumen: head, tanques: cuerpo };
    }

    // ---- Pintado -------------------------------------------------------------

    function pintarSelect(estaciones, seleccionado) {
        var html = htmlOpciones(estaciones);
        var $s = $('#tab-eds #monEdsSelect');
        if (html !== opcionesPrevias) {
            $s.html(html);
            opcionesPrevias = html;
        }
        $s.prop('disabled', !estaciones.length);
        if (seleccionado !== '') $s.val(seleccionado);
    }

    function pintarOrden() {
        $('#tab-eds [data-eds-orden]').each(function () {
            var activo = $(this).attr('data-eds-orden') === ordenEds;
            $(this).toggleClass('active', activo).attr('aria-pressed', activo ? 'true' : 'false');
        });
    }

    function render() {
        if (!document.getElementById('monEdsResumen')) return;

        // Copia ordenada (A–Z o por código); la lista de Monitor no se muta.
        var estaciones = ordenarEstaciones(M.estacionesFiltradas(), ordenEds);
        // `codigo` es solo lo que se pinta; la selección del usuario (edsCodigo) se conserva
        // aunque la estación salga un momento de la lista filtrada (p. ej. al recargarla con un filtro de Estado).
        var codigo = seleccionarCodigo(estaciones, edsCodigo);
        M.state.edsCodigo = edsCodigo;

        pintarSelect(estaciones, codigo);
        pintarOrden();
        $('#monEdsConteo').text(estaciones.length + (estaciones.length === 1 ? ' estación' : ' estaciones'));

        var $res = $('#monEdsResumen');
        var $tq = $('#monEdsTanques');
        if (!M.state.estaciones.length) {
            $res.html('<div class="mon-est-vacio">' + (M.state.errorLista
                ? 'No se pudo cargar la lista de estaciones'
                : 'Cargando estaciones…') + '</div>');
            $tq.html('');
            return;
        }
        if (!codigo) {
            $res.html('<div class="mon-est-vacio">No hay estaciones con los filtros actuales.</div>');
            $tq.html('');
            return;
        }

        var est = M.estacionPorCodigo(codigo);
        if (!est) {
            $res.html('<div class="mon-est-vacio">Estación no encontrada.</div>');
            $tq.html('');
            return;
        }
        var vista = construirVista(est, M.state.inv[codigo], M.state.filtros.producto || '');
        $res.html(vista.resumen);
        $tq.html(vista.tanques);
    }

    // ---- Selección pública ---------------------------------------------------

    /** Selecciona una estación (la usan "Ver tanques" de Surtido y Detalle) y repinta esta pestaña. */
    M.seleccionarEstacion = function (codigo) {
        edsCodigo = codigo === null || codigo === undefined ? '' : String(codigo);
        M.state.edsCodigo = edsCodigo;
        render();
    };

    // ---- Eventos (delegados, una sola vez, acotados a la pestaña) --------------

    $(document).on('change', '#tab-eds #monEdsSelect', function () {
        edsCodigo = String($(this).val() || '');
        render();
    });

    $(document).on('click', '#tab-eds [data-eds-orden]', function () {
        var criterio = String($(this).attr('data-eds-orden') || '');
        if (criterio !== 'az' && criterio !== 'codigo') return;
        ordenEds = criterio;   // la estación seleccionada (edsCodigo) no cambia
        render();
    });

    $(document).on('click', '#tab-eds [data-eds-retry]', function () {
        var $b = $(this);
        $b.prop('disabled', true);
        M.reintentar($b.attr('data-eds-retry'));
    });

    // ---- Registro ------------------------------------------------------------

    // Utilidades puras expuestas para pruebas (no las usa otra pestaña).
    M.eds = {
        seleccionarCodigo: seleccionarCodigo,
        alturaLinea: alturaLinea,
        geometriaCilindro: geometriaCilindro,
        esBajoMinimo: esBajoMinimo,
        construirTanques: construirTanques,
        construirResumen: construirResumen,
        construirConsolidado: construirConsolidado,
        ordenarEstaciones: ordenarEstaciones,
        construirVista: construirVista,
        htmlOpciones: htmlOpciones,
        htmlTarjeta: htmlTarjeta,
        textoDte: textoDte,
        esc: esc
    };

    M.registrarTab('eds', { render: render });
})(window, window.jQuery);
