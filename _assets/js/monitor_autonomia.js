/**
 * Monitor de tanques (/monitor/) — pestaña "Matriz de autonomía".
 * Compara la autonomía calculada con el perfil de ventas por día de la semana
 * contra el método actual del monitor (DTE), una fila por estación con una celda
 * por producto.
 *
 * Este archivo tiene dos partes: la lógica pura (sin DOM, se prueba con node en
 * tests/monitor_autonomia_test.js) y, al final, el bloque de navegador que usa
 * jQuery, window.MonitorUtil y window.Monitor.
 */
(function (global) {
    'use strict';

    var U = (typeof module !== 'undefined' && module.exports && typeof require === 'function')
        ? require('./monitor_util.js')
        : global.MonitorUtil;

    var PRODUCTOS = ['Regular', 'Premium', 'Diesel'];
    var ESTADOS_ESTACION = { ok: true, cargando: true, error: true, sin_telemetria: true };
    var DIAS_SEMANA = ['dom', 'lun', 'mar', 'mié', 'jue', 'vie', 'sáb'];
    var CAMBIO_TEXTO = { mejora: 'Mejora', empeora: 'Empeora', igual: 'Igual' };

    var CSV_HEADERS = [
        'Estación', 'Producto', 'Días (autonomía)', 'Autonomía (texto)', 'Se agota', 'Nivel autonomía',
        'Días (monitor)', 'Nivel monitor', 'Cambio', 'Datos al'
    ];

    // ---- Utilidades ----------------------------------------------------------

    function numOrNull(v) {
        if (v === null || v === undefined || v === '') return null;
        var n = Number(v);
        return isFinite(n) ? n : null;
    }

    function pad2(n) { return (n < 10 ? '0' : '') + n; }

    function nivelValido(nivel) {
        return nivel && U.NIVELES[nivel] ? nivel : 'SIN_DATO';
    }

    function nombreDe(est) {
        return est.nombre || est.estacion || ('Estación ' + est.codigo);
    }

    // ---- Lógica pura (sin DOM) -----------------------------------------------

    /** Celda de un producto: autonomía calculada vs nivel actual del monitor. */
    function construirCelda(prod, p) {
        var aut = p.autonomia === undefined ? null : p.autonomia;
        var nivelActual = nivelValido(p.nivel);
        var celda = {
            producto: prod,
            estado: 'sin_calculo',
            nivel: nivelActual,
            nivelActual: nivelActual,
            dteActual: numOrNull(p.dte),
            dias: null,
            tope: false,
            agota: null,
            datosAl: null,
            estimado: false,
            hoy: null,
            cambio: null,
            aut: aut
        };
        if (aut === null) return celda;   // falló la consulta de ventas: nunca "0 días"

        celda.estado = aut.estado === 'ok' ? 'ok' : 'sin_dato';
        celda.nivel = nivelValido(aut.nivel);
        celda.dias = numOrNull(aut.dias);
        celda.tope = !!aut.tope;
        celda.agota = aut.agota || null;
        celda.datosAl = aut.datos_al || null;
        celda.estimado = !!aut.estimado;
        celda.hoy = aut.hoy || null;

        if (celda.nivel !== 'SIN_DATO' && nivelActual !== 'SIN_DATO') {
            var d = U.NIVELES[celda.nivel].orden - U.NIVELES[nivelActual].orden;
            celda.cambio = d > 0 ? 'mejora' : (d < 0 ? 'empeora' : 'igual');
        }
        return celda;
    }

    /** Peor nivel (menor orden) y menor `dias` de las celdas; ignora SIN_DATO. */
    function resumirFila(celdas) {
        var peor = null;
        var minDias = null;
        Object.keys(celdas).forEach(function (prod) {
            var c = celdas[prod];
            if (!c) return;
            if (c.nivel !== 'SIN_DATO' && (peor === null || U.NIVELES[c.nivel].orden < U.NIVELES[peor].orden)) {
                peor = c.nivel;
            }
            if (c.estado === 'ok' && c.dias !== null && (minDias === null || c.dias < minDias)) {
                minDias = c.dias;
            }
        });
        return { peor: peor, minDias: minDias };
    }

    /**
     * Una fila por estación. Solo las estaciones con telemetría ok llevan celdas;
     * cargando / error / sin telemetría quedan con todas las celdas null (nunca días).
     * `producto` ('' = todos) deja solo esa columna.
     */
    function construirFilas(estaciones, inv, producto) {
        var columnas = producto ? PRODUCTOS.filter(function (p) { return p === producto; }) : PRODUCTOS;
        return estaciones.map(function (est) {
            var r = inv[String(est.codigo)];
            var estado = !r ? 'cargando' : (ESTADOS_ESTACION[r.estado] ? r.estado : 'error');
            var productos = (estado === 'ok' && r.data && r.data.productos) || {};
            var celdas = {};
            columnas.forEach(function (prod) {
                var p = estado === 'ok' ? productos[prod] : null;
                celdas[prod] = p ? construirCelda(prod, p) : null;
            });
            var res = resumirFila(celdas);
            return {
                codigo: String(est.codigo),
                nombre: nombreDe(est),
                tag: est.tag ? String(est.tag) : '',
                estado: estado,
                message: (r && r.message) || '',
                celdas: celdas,
                peor: res.peor,
                minDias: res.minDias
            };
        });
    }

    function cmpCodigo(a, b) {
        var na = Number(a), nb = Number(b);
        if (isFinite(na) && isFinite(nb) && na !== nb) return na - nb;
        if (isFinite(na) && isFinite(nb)) return 0;
        return String(a).localeCompare(String(b), 'es');
    }

    /** criticidad = peor nivel (sin peor al final), luego minDias asc (null al final), luego código. */
    function ordenar(filas, criterio) {
        var copia = filas.slice();
        if (criterio === 'estacion') {
            copia.sort(function (a, b) { return cmpCodigo(a.codigo, b.codigo); });
            return copia;
        }
        copia.sort(function (a, b) {
            if (a.peor === null && b.peor !== null) return 1;
            if (a.peor !== null && b.peor === null) return -1;
            if (a.peor !== null && b.peor !== null) {
                var d = U.NIVELES[a.peor].orden - U.NIVELES[b.peor].orden;
                if (d) return d;
            }
            if (a.minDias === null && b.minDias !== null) return 1;
            if (a.minDias !== null && b.minDias === null) return -1;
            if (a.minDias !== null && b.minDias !== null && a.minDias !== b.minDias) return a.minDias - b.minDias;
            return cmpCodigo(a.codigo, b.codigo);
        });
        return copia;
    }

    /** Conteo de celdas por cambio; las que no se pueden comparar (cambio null) van en sinDato. */
    function resumenCambios(filas) {
        var r = { mejora: 0, empeora: 0, igual: 0, sinDato: 0 };
        filas.forEach(function (f) {
            Object.keys(f.celdas).forEach(function (prod) {
                var c = f.celdas[prod];
                if (!c) return;
                if (c.cambio === 'mejora' || c.cambio === 'empeora' || c.cambio === 'igual') r[c.cambio]++;
                else r.sinDato++;
            });
        });
        return r;
    }

    /** "Fondeo" en CRITICO, ">14 d" con tope, "3.5 d"; "—" sin dato o sin cálculo. */
    function textoDias(celda) {
        if (celda.nivel === 'CRITICO') return 'Fondeo';
        if (celda.estado !== 'ok' || celda.dias === null) return '—';
        if (celda.tope) return '>14 d';
        return U.fmtDias(celda.dias);
    }

    function utcDeIso(iso) {
        var m = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(iso || ''));
        return m ? Date.UTC(Number(m[1]), Number(m[2]) - 1, Number(m[3])) : null;
    }

    /** "hoy", "mañana" o "lun 30/11"; '' si no hay fecha. Date.UTC: no depende de la zona horaria. */
    function textoAgota(agota, hoy) {
        var t = utcDeIso(agota);
        if (t === null) return '';
        var h = utcDeIso(hoy);
        if (h !== null) {
            var dias = Math.round((t - h) / 86400000);
            if (dias === 0) return 'hoy';
            if (dias === 1) return 'mañana';
        }
        var d = new Date(t);
        return DIAS_SEMANA[d.getUTCDay()] + ' ' + pad2(d.getUTCDate()) + '/' + pad2(d.getUTCMonth() + 1);
    }

    function textoEstacion(f) {
        return f.codigo + ' - ' + f.nombre + (f.tag ? ' #' + f.tag : '');
    }

    function nivelTexto(nivel) {
        return U.NIVELES[nivel] ? U.NIVELES[nivel].label : '';
    }

    /** Días como número para el CSV (ordenable en Excel); '' sin dato o sin cálculo; con tope, 14. */
    function diasNumero(celda) {
        if (celda.estado !== 'ok' || celda.dias === null) return '';
        return celda.tope ? 14 : celda.dias;
    }

    /**
     * Filas del CSV: una por estación + producto; las estaciones sin datos no emiten nada.
     * "Se agota" va como fecha ISO (el texto relativo "hoy/mañana" no sobrevive a abrir el archivo otro día).
     */
    function filasCsv(filas) {
        var out = [];
        filas.forEach(function (f) {
            PRODUCTOS.forEach(function (prod) {
                var c = f.celdas[prod];
                if (!c) return;
                out.push([
                    textoEstacion(f),
                    prod,
                    diasNumero(c),
                    c.estado === 'sin_calculo' ? '' : textoDias(c),
                    c.agota && !c.tope ? c.agota : '',
                    c.estado === 'sin_calculo' ? 'Sin cálculo' : nivelTexto(c.nivel),
                    c.dteActual === null ? '' : c.dteActual,
                    nivelTexto(c.nivelActual),
                    CAMBIO_TEXTO[c.cambio] || '',
                    c.datosAl || ''
                ]);
            });
        });
        return out;
    }

    var api = {
        construirFilas: construirFilas,
        ordenar: ordenar,
        resumenCambios: resumenCambios,
        textoDias: textoDias,
        textoAgota: textoAgota,
        filasCsv: filasCsv,
        csvHeaders: CSV_HEADERS
    };

    global.MonitorAutonomia = api;
    if (typeof module !== 'undefined' && module.exports) {
        module.exports = api;
    }

    // En node no hay DOM: la lógica pura termina aquí.
    if (typeof window === 'undefined') return;

    // ---- Bloque de navegador: render, eventos y registro de la pestaña -------------
    // Usa jQuery, window.MonitorUtil y window.Monitor (monitor.js se carga antes).

    var $ = global.jQuery;
    var M = global.Monitor;
    if (!$ || !M || !U) return;

    var ORDEN_DEFAULT = 'criticidad';
    var DIAS_LARGO = ['Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'];
    var DIAS_CORTO = ['L', 'M', 'X', 'J', 'V', 'S', 'D'];
    var COLOR_NEUTRO = '#CBD5E1';

    var orden = ORDEN_DEFAULT;    // criticidad | estacion
    var seleccion = null;         // {codigo, producto} de la celda con el detalle abierto

    /** Escapa texto de BD antes de meterlo en HTML (también valores de atributos). */
    function esc(v) {
        return String(v === null || v === undefined ? '' : v)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function fechaIso(d) {
        return d.getFullYear() + '-' + pad2(d.getMonth() + 1) + '-' + pad2(d.getDate());
    }

    /** "2026-11-27" -> "27/11"; '' si no es una fecha. */
    function fechaCorta(iso) {
        var m = /^\d{4}-(\d{2})-(\d{2})/.exec(String(iso || ''));
        return m ? m[2] + '/' + m[1] : '';
    }

    /** Día ISO de la semana (1 = lunes ... 7 = domingo) de 'Y-m-d'; null si no es fecha. */
    function diaIso(iso) {
        var t = utcDeIso(iso);
        if (t === null) return null;
        var d = new Date(t).getUTCDay();
        return d === 0 ? 7 : d;
    }

    function claseNivel(nivel) {
        return esc(nivelValido(nivel).toLowerCase());
    }

    /** Todo lo que necesita un render a partir del estado de Monitor. */
    function calcular() {
        var f = M.state.filtros;
        var estaciones = M.estacionesFiltradas({ ignorarNivel: true });
        var filas = construirFilas(estaciones, M.state.inv, f.producto || '');
        // En esta pestaña "Estado" es el nivel de autonomía de la estación (su peor celda).
        if (f.estado && U.NIVELES[f.estado]) {
            filas = filas.filter(function (r) {
                return f.estado === 'SIN_DATO' ? (r.estado === 'ok' && r.peor === null) : r.peor === f.estado;
            });
        }
        var sinDatos = filas.filter(function (r) { return r.estado !== 'ok'; }).length;
        return {
            filas: filas,
            visibles: ordenar(filas, orden),
            resumen: resumenCambios(filas),
            sinDatos: sinDatos,
            columnas: f.producto ? PRODUCTOS.filter(function (p) { return p === f.producto; }) : PRODUCTOS
        };
    }

    /** Filas visibles de esta pestaña (las mismas que pinta render); la barra superior las cuenta. */
    api.estacionesVisibles = function () {
        return calcular().visibles;
    };

    // ---- HTML (todo texto de BD pasa por esc) --------------------------------

    function htmlCambio(c) {
        if (c.cambio !== 'mejora' && c.cambio !== 'empeora') return '';
        var def = U.NIVELES[c.nivelActual];
        var txt = (c.cambio === 'mejora' ? '▲' : '▼') + ' monitor: ' + def.label +
            (c.dteActual !== null ? ' ' + U.fmtDias(c.dteActual) : '');
        return '<div class="mon-aut-cambio mon-aut-' + c.cambio + '">' + esc(txt) + '</div>';
    }

    /** Chip de la celda: sin cálculo usa el nivel del monitor; sin dato, el chip neutro. */
    function htmlChip(c) {
        if (c.estado === 'sin_calculo') {
            return '<span class="mon-chip mon-chip-' + claseNivel(c.nivelActual) +
                '" title="Sin cálculo de autonomía: se muestra el nivel del monitor">—</span>';
        }
        if (c.estado === 'sin_dato') {
            var motivo = c.aut && c.aut.motivo ? ' title="' + esc(c.aut.motivo) + '"' : '';
            return '<span class="mon-chip mon-chip-sin_dato"' + motivo + '>—</span>';
        }
        return '<span class="mon-chip mon-chip-' + claseNivel(c.nivel) + '">' + esc(textoDias(c)) + '</span>';
    }

    function htmlCelda(f, prod, c) {
        if (!c) return '<td class="mon-sur-c mon-aut-vacio">—</td>';
        var activa = seleccion && seleccion.codigo === f.codigo && seleccion.producto === prod;
        var h = '<td class="mon-sur-c mon-aut-td"><button type="button" class="mon-aut-cel' + (activa ? ' activa' : '') +
            '" data-codigo="' + esc(f.codigo) + '" data-producto="' + esc(prod) + '" aria-pressed="' + (activa ? 'true' : 'false') + '">';
        h += htmlChip(c);
        if (c.estado === 'ok') {
            var agota = textoAgota(c.agota, c.hoy);
            if (agota) h += '<div class="mon-aut-linea">se agota ' + esc(agota) + '</div>';
            var pie = [];
            if (c.datosAl) pie.push('datos al ' + fechaCorta(c.datosAl));
            if (c.estimado) pie.push('estimado');
            if (pie.length) h += '<div class="mon-aut-pie">' + esc(pie.join(' · ')) + '</div>';
        }
        h += htmlCambio(c);
        return h + '</button></td>';
    }

    function htmlEstacion(f) {
        var color = f.peor ? U.NIVELES[f.peor].color : COLOR_NEUTRO;
        return '<td class="mon-sur-est" style="border-left:4px solid ' + esc(color) + '">' +
            '<div class="mon-sur-cod">' + esc(f.codigo) + '</div>' +
            '<div class="mon-sur-nom">' + esc(f.nombre) + '</div>' +
            (f.tag ? '<span class="mon-est-tag">#' + esc(f.tag) + '</span>' : '') + '</td>';
    }

    function htmlEstadoEstacion(f, ncol) {
        var h = '<td class="mon-sur-c mon-aut-vacio" colspan="' + ncol + '">';
        if (f.estado === 'cargando') {
            h += '<i class="fas fa-spinner fa-spin"></i> Cargando…';
        } else if (f.estado === 'sin_telemetria') {
            h += '<i class="fas fa-plug-circle-xmark"></i> Sin telemetría';
        } else {
            h += '<span class="mon-aut-err"><i class="fas fa-triangle-exclamation"></i> ' + esc(f.message || 'Error') + '</span> ' +
                '<button type="button" class="btn btn-sm mon-btn mon-aut-retry" data-codigo="' + esc(f.codigo) + '">' +
                '<i class="fas fa-rotate-right"></i> Reintentar</button>';
        }
        return h + '</td>';
    }

    function htmlFila(f, columnas) {
        var h = '<tr class="mon-sur-row">' + htmlEstacion(f);
        if (f.estado !== 'ok') return h + htmlEstadoEstacion(f, columnas.length) + '</tr>';
        columnas.forEach(function (prod) { h += htmlCelda(f, prod, f.celdas[prod]); });
        return h + '</tr>';
    }

    function htmlTarjeta(nombre, n, sub, clase) {
        return '<div class="mon-nivel-card mon-aut-card ' + clase + '">' +
            '<span class="mon-nivel-lbl">' + esc(nombre) + '</span>' +
            '<span class="mon-nivel-n">' + n + '</span>' +
            '<span class="mon-nivel-sub">' + esc(sub) + '</span></div>';
    }

    function htmlResumen(r) {
        return htmlTarjeta('▲ Mejoran', r.mejora, 'más autonomía que el monitor', 'mon-aut-card-mejora') +
            htmlTarjeta('▼ Empeoran', r.empeora, 'menos autonomía que el monitor', 'mon-aut-card-empeora') +
            htmlTarjeta('= Igual', r.igual, 'mismo nivel que el monitor', '') +
            htmlTarjeta('No comparables', r.sinDato, 'sin historial o sin cálculo', '');
    }

    // ---- Detalle de una celda ----------------------------------------------

    function maximo(valores) {
        var m = 0;
        valores.forEach(function (v) { if (v !== null && v > m) m = v; });
        return m;
    }

    function pct(v, max) {
        return v === null || !max ? 0 : Math.max(0, Math.min(100, Math.round(v / max * 100)));
    }

    function htmlPerfil(aut, clase) {
        var perfil = aut.perfil || {};
        var valores = [];
        for (var d = 1; d <= 7; d++) valores.push(numOrNull(perfil[d]));
        if (!valores.some(function (v) { return v !== null; })) return '';   // sin perfil: nada que graficar
        var max = maximo(valores);
        var hoyDia = diaIso(aut.hoy);
        var h = '<div class="mon-aut-sec"><div class="mon-aut-sec-tit">Venta mediana por día de la semana (L/día)</div>';
        valores.forEach(function (v, i) {
            h += '<div class="mon-aut-hbar' + (hoyDia === i + 1 ? ' mon-aut-hoy' : '') + '">' +
                '<span class="mon-aut-hbar-lbl">' + esc(DIAS_LARGO[i]) + (hoyDia === i + 1 ? ' (hoy)' : '') + '</span>' +
                '<span class="mon-aut-hbar-pista"><i class="' + clase + '" style="width:' + pct(v, max) + '%"></i></span>' +
                '<span class="mon-aut-hbar-val">' + (v === null ? '—' : esc(U.fmtL(v))) + '</span></div>';
        });
        if (aut.estimado) {
            h += '<div class="mon-aut-nota">Perfil estimado con la mediana global en algún día de la semana.</div>';
        }
        return h + '</div>';
    }

    function htmlUltimos(aut, clase) {
        var lista = (aut.ultimos || []).slice().sort(function (a, b) {
            return String(a.fecha).localeCompare(String(b.fecha));
        });
        if (!lista.length) return '';
        var litros = lista.map(function (u) { return numOrNull(u.litros); });
        var max = maximo(litros);
        var h = '<div class="mon-aut-sec"><div class="mon-aut-sec-tit">Últimos ' + lista.length + ' días (L/día)</div>' +
            '<div class="mon-aut-vbars">';
        lista.forEach(function (u, i) {
            var v = litros[i];
            var dia = diaIso(u.fecha);
            h += '<div class="mon-aut-vbar" title="' + esc(fechaCorta(u.fecha) + ': ' + (v === null ? 'sin dato' : U.fmtL(v) + ' L')) + '">' +
                '<span class="mon-aut-vbar-pista"><i class="' + clase + '" style="height:' + pct(v, max) + '%"></i></span>' +
                '<span class="mon-aut-vbar-lbl">' + esc(dia ? DIAS_CORTO[dia - 1] : '') + '</span>' +
                '<span class="mon-aut-vbar-fch">' + esc(fechaCorta(u.fecha)) + '</span></div>';
        });
        return h + '</div></div>';
    }

    function htmlHecho(etiqueta, valor) {
        return '<span class="mon-aut-hecho"><small>' + esc(etiqueta) + '</small> <b>' + esc(valor) + '</b></span>';
    }

    function htmlDetalle(f, prod, c, p) {
        var h = '<div class="mon-aut-det-head"><div>' +
            '<div class="mon-aut-det-tit">' + esc(f.codigo + ' - ' + f.nombre) + (f.tag ? ' <span class="mon-est-tag">#' + esc(f.tag) + '</span>' : '') + '</div>' +
            '<div class="mon-aut-det-sub"><span class="mon-prod mon-prod-' + esc(prod.toLowerCase()) + '">' + esc(prod) + '</span> ' +
            htmlChip(c) + (c.estado === 'ok' && textoAgota(c.agota, c.hoy) ? ' <span class="mon-aut-linea">se agota ' + esc(textoAgota(c.agota, c.hoy)) + '</span>' : '') + '</div></div>' +
            '<div class="mon-mapa-acciones">' +
            '<button type="button" class="btn btn-sm mon-btn mon-aut-ver" data-codigo="' + esc(f.codigo) + '">Ver tanques <i class="fas fa-chevron-right"></i></button>' +
            '<button type="button" class="btn btn-sm mon-btn mon-aut-cerrar"><i class="fas fa-xmark"></i> Cerrar</button></div></div>';

        var hechos = '';
        if (p) {
            if (numOrNull(p.volumen) !== null) hechos += htmlHecho('Inventario', U.fmtL(p.volumen) + ' L');
            if (numOrNull(p.fondeo) !== null) hechos += htmlHecho('Fondeo', U.fmtL(p.fondeo) + ' L');
            if (numOrNull(p.util) !== null) hechos += htmlHecho('Inventario útil (Inv − Fondeo)', U.fmtL(p.util) + ' L');
        }
        if (c.dteActual !== null) hechos += htmlHecho('Monitor', U.NIVELES[c.nivelActual].label + ' ' + U.fmtDias(c.dteActual));
        if (hechos) h += '<div class="mon-aut-hechos">' + hechos + '</div>';

        var aut = c.aut;
        if (!aut) {
            return h + '<div class="mon-aut-nota">Sin cálculo de autonomía: se muestra el nivel del monitor.</div>';
        }
        if (aut.estado !== 'ok' && aut.motivo) {
            h += '<div class="mon-aut-nota">' + esc(aut.motivo) + '</div>';
        }
        var clase = 'mon-aut-bar-' + claseNivel(c.nivel);
        var graficas = htmlPerfil(aut, clase) + htmlUltimos(aut, clase);
        if (graficas) h += '<div class="mon-aut-graficas">' + graficas + '</div>';

        var n = numOrNull(aut.dias_con_dato);
        var pie = [];
        if (n !== null) pie.push(n + (n === 1 ? ' día con dato' : ' días con dato') + ' en las últimas 6 semanas');
        if (c.datosAl) pie.push('datos al ' + fechaCorta(c.datosAl));
        if (pie.length) h += '<div class="mon-aut-nota">' + esc(pie.join(' · ')) + '</div>';
        h += '<div class="mon-aut-nota">Simulación: se resta la venta mediana de cada día de la semana, hoy completo.</div>';
        return h;
    }

    // ---- Pintado -------------------------------------------------------------

    function pintarControles(columnas) {
        $('#monAutOrden').val(orden);
        $('#tab-autonomia thead th[data-prod]').each(function () {
            $(this).prop('hidden', columnas.indexOf($(this).attr('data-prod')) === -1);
        });
    }

    function pintarTabla(c) {
        $('#monAutConteo').text(c.visibles.length + (c.visibles.length === 1 ? ' estación' : ' estaciones'));
        var $b = $('#monAutBody');
        var ncol = c.columnas.length + 1;
        if (!M.state.estaciones.length) {
            $b.html('<tr><td colspan="' + ncol + '" class="mon-est-vacio">' +
                (M.state.errorLista ? 'No se pudo cargar la lista de estaciones' : 'Cargando estaciones…') + '</td></tr>');
            return;
        }
        if (!c.visibles.length) {
            $b.html('<tr><td colspan="' + ncol + '" class="mon-est-vacio">No hay estaciones con los filtros actuales.</td></tr>');
            return;
        }
        $b.html(c.visibles.map(function (f) { return htmlFila(f, c.columnas); }).join(''));
    }

    function pintarNota(sinDatos) {
        $('#monAutNota').text(sinDatos
            ? sinDatos + (sinDatos === 1 ? ' estación sin datos (cargando, con error o sin telemetría)' : ' estaciones sin datos (cargando, con error o sin telemetría)')
            : '');
    }

    /** Repinta el panel de detalle; si la celda ya no tiene datos (recarga, error) lo cierra. */
    function pintarDetalle() {
        var $d = $('#monAutDetalle');
        if (!seleccion) { $d.prop('hidden', true).empty(); return; }
        var est = M.estacionPorCodigo ? M.estacionPorCodigo(seleccion.codigo) : null;
        var r = M.state.inv[seleccion.codigo];
        var f = est ? construirFilas([est], M.state.inv, seleccion.producto)[0] : null;
        var c = f && f.celdas[seleccion.producto];
        if (!f || !c || f.estado !== 'ok') { seleccion = null; $d.prop('hidden', true).empty(); return; }
        var productos = (r && r.data && r.data.productos) || {};
        $d.html(htmlDetalle(f, seleccion.producto, c, productos[seleccion.producto] || null)).prop('hidden', false);
    }

    function render() {
        if (!document.getElementById('monAutBody')) return;
        var c = calcular();
        pintarControles(c.columnas);
        $('#monAutResumen').html(htmlResumen(c.resumen));
        pintarTabla(c);
        pintarNota(c.sinDatos);
        pintarDetalle();
    }

    // ---- Exportar ------------------------------------------------------------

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

    $(document).on('change', '#tab-autonomia #monAutOrden', function () {
        orden = $(this).val() === 'estacion' ? 'estacion' : 'criticidad';
        render();
    });

    $(document).on('click', '#tab-autonomia .mon-aut-cel', function () {
        var codigo = String($(this).attr('data-codigo') || '');
        var producto = String($(this).attr('data-producto') || '');
        if (!codigo || PRODUCTOS.indexOf(producto) === -1) return;
        seleccion = { codigo: codigo, producto: producto };
        render();
        var el = document.getElementById('monAutDetalle');
        if (el && typeof el.scrollIntoView === 'function') {
            try { el.scrollIntoView({ behavior: 'smooth', block: 'nearest' }); } catch (e) { /* navegador sin opciones */ }
        }
    });

    $(document).on('click', '#tab-autonomia .mon-aut-cerrar', function () {
        seleccion = null;
        render();
    });

    $(document).on('click', '#tab-autonomia .mon-aut-ver', function () {
        var codigo = $(this).attr('data-codigo');
        if (M.seleccionarEstacion) M.seleccionarEstacion(codigo);
        global.location.hash = 'eds';
    });

    $(document).on('click', '#tab-autonomia .mon-aut-retry', function () {
        M.reintentar($(this).attr('data-codigo'));
    });

    $(document).on('click', '#tab-autonomia #monAutCsv', function () {
        var csv = U.toCsv(filasCsv(calcular().visibles), CSV_HEADERS);
        descargarCsv(csv, 'matriz_autonomia_' + fechaIso(new Date()) + '.csv');
    });

    $(document).on('click', '#tab-autonomia #monAutActualizar', function () {
        var $b = $(this);
        $b.prop('disabled', true);
        var p = M.cargarTodo();
        var liberar = function () { $b.prop('disabled', false); };
        if (p && typeof p.then === 'function') p.then(liberar, liberar);
        else liberar();
    });

    // ---- Registro ------------------------------------------------------------

    M.registrarTab('autonomia', { render: render });
})(typeof window !== 'undefined' ? window : globalThis);
