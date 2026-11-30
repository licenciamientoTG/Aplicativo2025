/**
 * Monitor de tanques (/monitor/) — pestaña "Vista detallada".
 * Directorio tabular de estaciones: código, estación (+ #tag), chips de autonomía
 * por producto, estado de la carga, nº de tanques activos y una fila desplegable
 * con la tabla de tanques de cada estación.
 *
 * Depende de: jQuery, window.MonitorUtil y window.Monitor (monitor.js se carga
 * antes). Usa los filtros comunes de la página (Tag, Zona, Producto, Estado,
 * texto); el de producto se aplica aquí (Monitor.estacionesFiltradas() no lo
 * considera). No agrega un segundo panel de filtros.
 */
(function (global, $) {
    'use strict';

    var U = global.MonitorUtil;
    var M = global.Monitor;

    var PRODUCTOS = ['Regular', 'Premium', 'Diesel'];
    var PROD_ABREV = { Regular: 'Reg', Premium: 'Prem', Diesel: 'Dsl' };
    var ORDEN_CAMPOS = ['codigo', 'nombre'];
    var ORDEN_CAMPO_DEFAULT = 'codigo';
    var ORDEN_DIR_DEFAULT = 'asc';
    var COLUMNAS = 6;

    var ordenCampo = ORDEN_CAMPO_DEFAULT;   // codigo | nombre
    var ordenDir = ORDEN_DIR_DEFAULT;       // asc | desc
    var expandidas = new Set();             // códigos con la fila de tanques abierta (sobrevive a los repintados)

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

    function nivelValido(nivel) {
        return nivel && U.NIVELES[nivel] ? nivel : 'SIN_DATO';
    }

    function nombreDe(est) {
        return est.nombre || est.estacion || ('Estación ' + est.codigo);
    }

    function claseProducto(prod) {
        return PRODUCTOS.indexOf(prod) !== -1 ? String(prod).toLowerCase() : 'otro';
    }

    // ---- Lógica pura (sin DOM) -----------------------------------------------

    /** Chip de autonomía de un producto: "Reg: 2.2 d" / "Reg: Fondeo" / "Reg: —". */
    function chipDeProducto(prod, p) {
        var nivel = nivelValido(p.nivel);
        var dte = numOrNull(p.dte);
        var valor = nivel === 'CRITICO' ? 'Fondeo' : U.fmtDias(dte);
        return {
            producto: prod,
            abrev: PROD_ABREV[prod] || prod,
            nivel: nivel,
            dte: dte,
            texto: (PROD_ABREV[prod] || prod) + ': ' + valor
        };
    }

    /** "Bajo mínimo": solo tanques activos con mínimo configurado y volumen por debajo. */
    function esBajoMinimo(t) {
        if (t.activo === false) return false;
        var minimo = num(t.minimo);
        return minimo > 0 && num(t.volumen) < minimo;
    }

    /**
     * Tanques de la estación (activos e inactivos) listos para pintar. `producto`
     * ('' = todos) restringe a ese combustible. El DTE y el nivel son del PRODUCTO.
     */
    function construirTanques(data, producto) {
        var productos = (data && data.productos) || {};
        var lista = (data && data.tanques) || [];
        var filas = [];
        lista.forEach(function (t) {
            if (producto && t.producto !== producto) return;
            var p = productos[t.producto] || null;
            var activo = t.activo !== false;
            filas.push({
                codigo: t.codigo === null || t.codigo === undefined ? String(t.tank_id) : String(t.codigo),
                den: t.den ? String(t.den) : '',
                producto: String(t.producto || ''),
                activo: activo,
                volumen: numOrNull(t.volumen),
                capOperativa: numOrNull(t.cap_operativa),
                porcentaje: numOrNull(t.porcentaje),
                // Venta del PRODUCTO (la misma con la que se calcula el DTE); el tanque solo es respaldo sin producto.
                venta: p ? numOrNull(p.venta_dia) : numOrNull(t.venta_dia),
                // Un tanque inactivo no aporta autonomía: sin DTE y con chip neutro.
                nivel: activo && p ? nivelValido(p.nivel) : 'SIN_DATO',
                dte: activo && p ? numOrNull(p.dte) : null,
                bajoMinimo: esBajoMinimo(t)
            });
        });
        return filas;
    }

    /** Estación excluida por el filtro de producto: con telemetría ok y sin ese producto. */
    function excluidaPorProducto(r, producto) {
        if (!producto || !r || r.estado !== 'ok' || !r.data) return false;
        return !(r.data.productos && r.data.productos[producto]);
    }

    /**
     * Una fila por estación (ya filtrada por tag/zona/texto/estado). Con `producto`
     * se excluyen las estaciones con telemetría que no lo tienen; las que aún no
     * tienen datos (cargando, error, sin telemetría) se conservan: no se sabe si
     * lo manejan y el error debe poder reintentarse.
     */
    function construirFilas(estaciones, inv, producto) {
        var filas = [];
        estaciones.forEach(function (est) {
            var r = inv[String(est.codigo)];
            if (excluidaPorProducto(r, producto)) return;

            var estado = r && r.estado ? r.estado : 'cargando';
            var fila = {
                codigo: String(est.codigo),
                nombre: nombreDe(est),
                tag: est.tag ? String(est.tag) : '',
                estado: estado,
                mensaje: r && r.message ? String(r.message) : '',
                chips: [],
                tanques: [],
                nTanques: 0
            };

            if (estado === 'ok' && r.data) {
                var productos = r.data.productos || {};
                PRODUCTOS.forEach(function (prod) {
                    if (producto && prod !== producto) return;
                    if (productos[prod]) fila.chips.push(chipDeProducto(prod, productos[prod]));
                });
                fila.tanques = construirTanques(r.data, producto);
                fila.nTanques = fila.tanques.filter(function (t) { return t.activo; }).length;
            }
            filas.push(fila);
        });
        return filas;
    }

    function cmpCodigo(a, b) {
        var na = Number(a), nb = Number(b);
        if (isFinite(na) && isFinite(nb) && na !== nb) return na - nb;
        if (isFinite(na) && isFinite(nb)) return 0;
        return String(a).localeCompare(String(b), 'es');
    }

    /** Ordena por código (numérico) o por nombre; `dir` = asc | desc. No muta la entrada. */
    function ordenar(filas, campo, dir) {
        var copia = filas.slice();
        var signo = dir === 'desc' ? -1 : 1;
        if (campo === 'nombre') {
            copia.sort(function (a, b) {
                return signo * (String(a.nombre).localeCompare(String(b.nombre), 'es') || cmpCodigo(a.codigo, b.codigo));
            });
        } else {
            copia.sort(function (a, b) { return signo * cmpCodigo(a.codigo, b.codigo); });
        }
        return copia;
    }

    function textoConteo(n, total) {
        return 'Mostrando ' + n + ' de ' + total + ' estaciones registradas';
    }

    function textoTanques(n) {
        return n + (n === 1 ? ' tanque' : ' tanques');
    }

    function textoPorcentaje(pct) {
        return pct === null ? '—' : pct.toFixed(1) + '%';
    }

    /** Siguiente (campo, dir) al pulsar un encabezado: el mismo campo invierte, otro empieza asc. */
    function siguienteOrden(campo, dir, pulsado) {
        if (ORDEN_CAMPOS.indexOf(pulsado) === -1) return { campo: campo, dir: dir };
        if (pulsado === campo) return { campo: campo, dir: dir === 'asc' ? 'desc' : 'asc' };
        return { campo: pulsado, dir: 'asc' };
    }

    /** Alterna un código en el conjunto de expandidas; devuelve true si quedó abierto. */
    function alternar(set, codigo) {
        var clave = String(codigo);
        if (set.has(clave)) { set.delete(clave); return false; }
        set.add(clave);
        return true;
    }

    function calcular() {
        var estaciones = M.estacionesFiltradas();
        var filas = construirFilas(estaciones, M.state.inv, M.state.filtros.producto || '');
        return {
            filas: ordenar(filas, ordenCampo, ordenDir),
            mostradas: filas.length,
            total: M.state.estaciones.length
        };
    }

    // ---- HTML (todo texto de BD pasa por esc) --------------------------------

    function htmlChips(f) {
        if (f.estado !== 'ok') return '<span class="mon-det-nd">—</span>';
        if (!f.chips.length) return '<span class="mon-det-nd">Sin datos</span>';
        return f.chips.map(function (c) {
            return '<span class="mon-chip mon-chip-' + esc(c.nivel.toLowerCase()) + ' mon-det-pchip" title="' +
                esc(U.NIVELES[c.nivel].label) + '">' + esc(c.texto) + '</span>';
        }).join(' ');
    }

    function htmlEstado(f) {
        if (f.estado === 'ok') {
            return '<span class="mon-det-estado mon-det-estado-ok"><i class="far fa-circle-check"></i> Activa</span>';
        }
        if (f.estado === 'sin_telemetria') {
            return '<span class="mon-det-estado mon-det-estado-off"><i class="fas fa-plug-circle-xmark"></i> Sin telemetría</span>';
        }
        if (f.estado === 'error') {
            return '<span class="mon-det-estado mon-det-estado-err" title="' + esc(f.mensaje) + '">' +
                '<i class="fas fa-triangle-exclamation"></i> Sin conexión</span> ' +
                '<button type="button" class="btn btn-sm mon-btn mon-det-retry" data-det-retry="' + esc(f.codigo) + '">' +
                '<i class="fas fa-rotate-right"></i> Reintentar</button>';
        }
        return '<span class="mon-det-estado mon-det-estado-load"><i class="fas fa-spinner fa-spin"></i> Cargando…</span>';
    }

    function htmlAccion(f, abierta) {
        var ok = f.estado === 'ok';
        return '<button type="button" class="btn btn-sm mon-btn mon-det-toggle" data-det-toggle="' + esc(f.codigo) + '"' +
            ' aria-expanded="' + (abierta ? 'true' : 'false') + '"' + (ok ? '' : ' disabled') + '>' +
            '<i class="fas fa-layer-group"></i> ' + (abierta ? 'Ocultar tanques' : 'Ver tanques') + '</button>';
    }

    function htmlFilaEstacion(f, abierta) {
        var h = '<tr class="mon-det-row' + (abierta ? ' mon-det-row-abierta' : '') + '">';
        h += '<td><span class="mon-det-cod">' + esc(f.codigo) + '</span></td>';
        h += '<td><div class="mon-det-nom">' + esc(f.nombre) + '</div>' +
            (f.tag ? '<span class="mon-est-tag">#' + esc(f.tag) + '</span>' : '') + '</td>';
        h += '<td>' + htmlChips(f) + '</td>';
        h += '<td>' + htmlEstado(f) + '</td>';
        h += '<td><span class="mon-det-ntq">' + esc(f.estado === 'ok' ? textoTanques(f.nTanques) : '—') + '</span></td>';
        h += '<td class="mon-det-acc">' + htmlAccion(f, abierta) + '</td>';
        return h + '</tr>';
    }

    function htmlFilaTanque(t) {
        var def = U.NIVELES[t.nivel];
        var pct = t.porcentaje;
        var ancho = pct === null ? 0 : Math.max(0, Math.min(100, pct));
        var h = '<tr class="mon-det-tq' + (t.activo ? '' : ' mon-det-tq-inactivo') + '">';

        h += '<td><div class="mon-det-tq-cod">' + esc(t.codigo) + '</div>' +
            (t.den ? '<div class="mon-det-tq-den">' + esc(t.den) + '</div>' : '') +
            '<span class="mon-det-tq-badge ' + (t.activo ? 'mon-det-tq-act' : 'mon-det-tq-ina') + '">' +
            (t.activo ? 'Activo' : 'Inactivo') + '</span></td>';

        h += '<td><span class="mon-prod mon-prod-' + esc(claseProducto(t.producto)) + '">' + esc(t.producto || '—') + '</span></td>';
        h += '<td class="mon-det-n">' + esc(U.fmtL(t.volumen)) + ' <small>L</small></td>';
        h += '<td class="mon-det-n">' + esc(U.fmtL(t.capOperativa)) + ' <small>L</small></td>';

        h += '<td>' + (pct === null ? '<span class="mon-det-nd">—</span>' :
            '<span class="mon-det-pct"><span class="mon-sur-bar"><i style="width:' + ancho + '%;background:' + esc(U.colorBarra(pct)) + '"></i></span>' +
            '<b>' + esc(textoPorcentaje(pct)) + '</b></span>') + '</td>';

        h += '<td class="mon-det-n">' + esc(U.fmtL(t.venta)) + ' <small>L/d</small></td>';

        var dteTxt = t.nivel === 'CRITICO' ? 'Fondeo' : U.fmtDias(t.dte);
        h += '<td class="mon-det-c"><span class="mon-chip mon-chip-' + esc(t.nivel.toLowerCase()) + '" title="' + esc(def.label) + '">' +
            esc(dteTxt) + '</span>' +
            (t.bajoMinimo ? ' <span class="mon-det-bm" title="Volumen por debajo del mínimo operativo">Bajo mínimo</span>' : '') + '</td>';
        return h + '</tr>';
    }

    function htmlTanques(f) {
        var h = '<tr class="mon-det-exp"><td colspan="' + COLUMNAS + '">';
        h += '<div class="mon-det-exp-tit"><i class="fas fa-gas-pump"></i> Tanques de la estación ' +
            esc(f.codigo) + ' — ' + esc(f.nombre) + '</div>';
        if (!f.tanques.length) {
            h += '<div class="mon-est-vacio">Sin tanques para mostrar.</div>';
            return h + '</td></tr>';
        }
        h += '<div class="mon-det-tq-wrap"><table class="mon-det-tq-tabla"><thead><tr>' +
            '<th>Tanque</th><th>Producto</th><th class="mon-det-n">Volumen actual</th>' +
            '<th class="mon-det-n">Capacidad operativa</th><th>% llenado</th>' +
            '<th class="mon-det-n">Venta diaria</th><th class="mon-det-c">DTE del producto</th>' +
            '</tr></thead><tbody>' + f.tanques.map(htmlFilaTanque).join('') + '</tbody></table></div>';
        return h + '</td></tr>';
    }

    /** Cuerpo de la tabla: fila de estación y, si está abierta (y con datos), su fila de tanques. */
    function htmlCuerpo(filas, abiertas) {
        return filas.map(function (f) {
            var abierta = abiertas.has(f.codigo) && f.estado === 'ok';
            return htmlFilaEstacion(f, abierta) + (abierta ? htmlTanques(f) : '');
        }).join('');
    }

    // ---- Pintado -------------------------------------------------------------

    function pintarOrden() {
        $('#tab-detalle [data-det-orden]').each(function () {
            var campo = $(this).attr('data-det-orden');
            var activo = campo === ordenCampo;
            var icono = !activo ? 'fa-sort' : (ordenDir === 'asc' ? 'fa-arrow-up' : 'fa-arrow-down');
            $(this).toggleClass('activa', activo).find('i').attr('class', 'fas ' + icono);
            $(this).closest('th').attr('aria-sort', !activo ? 'none' : (ordenDir === 'asc' ? 'ascending' : 'descending'));
        });
    }

    function render() {
        if (!document.getElementById('monDetBody')) return;
        var c = calcular();
        $('#monDetConteo').text(textoConteo(c.mostradas, c.total));
        pintarOrden();

        var $b = $('#monDetBody');
        if (!c.total) {
            $b.html('<tr><td colspan="' + COLUMNAS + '" class="mon-est-vacio">' +
                (M.state.errorLista ? 'No se pudo cargar la lista de estaciones' : 'Cargando estaciones…') + '</td></tr>');
        } else if (!c.filas.length) {
            $b.html('<tr><td colspan="' + COLUMNAS + '" class="mon-est-vacio">No hay estaciones con los filtros actuales.</td></tr>');
        } else {
            $b.html(htmlCuerpo(c.filas, expandidas));
        }
    }

    // ---- Eventos (delegados, una sola vez, acotados a la pestaña) --------------

    $(document).on('click', '#tab-detalle [data-det-toggle]', function () {
        var codigo = String($(this).attr('data-det-toggle'));
        alternar(expandidas, codigo);
        render();
        // El repintado reemplaza el botón: se devuelve el foco al nuevo (sin armar un selector con texto de BD).
        $('#tab-detalle [data-det-toggle]').filter(function () {
            return $(this).attr('data-det-toggle') === codigo;
        }).first().trigger('focus');
    });

    $(document).on('click', '#tab-detalle [data-det-orden]', function () {
        var s = siguienteOrden(ordenCampo, ordenDir, String($(this).attr('data-det-orden') || ''));
        ordenCampo = s.campo;
        ordenDir = s.dir;
        render();
    });

    $(document).on('click', '#tab-detalle [data-det-retry]', function () {
        var $b = $(this);
        $b.prop('disabled', true);
        M.reintentar($b.attr('data-det-retry'));
    });

    // ---- Registro ------------------------------------------------------------

    // Utilidades puras expuestas para pruebas (no las usa otra pestaña).
    M.detalle = {
        construirFilas: construirFilas,
        construirTanques: construirTanques,
        chipDeProducto: chipDeProducto,
        esBajoMinimo: esBajoMinimo,
        ordenar: ordenar,
        siguienteOrden: siguienteOrden,
        alternar: alternar,
        textoConteo: textoConteo,
        textoTanques: textoTanques,
        htmlCuerpo: htmlCuerpo,
        expandidas: expandidas,
        esc: esc
    };

    M.registrarTab('detalle', { render: render });
})(window, window.jQuery);
