/**
 * Monitor de tanques (/monitor/) — estado compartido, carga en paralelo del
 * inventario por estación, filtros comunes y pestañas. Cada pestaña vive en su
 * propio JS y se registra con Monitor.registrarTab(nombre, {render: fn}).
 *
 * Depende de: jQuery, routeUrl() (base.html) y window.MonitorUtil.
 */
(function (global, $) {
    'use strict';

    var U = global.MonitorUtil;
    var TABS = ['mapa', 'surtido', 'detalle', 'autonomia', 'eds'];
    var TAB_DEFAULT = 'mapa';
    var CONCURRENCIA = 6;
    var TIMEOUT_MS = 60000;
    var DEBOUNCE_MS = 150;
    var MSG_SIN_TELEMETRIA = 'La estación no tiene telemetría';

    var tabs = {};            // nombre -> {render}
    var iniciado = false;
    var timerRender = null;
    var cargaEnCurso = null;  // promesa de cargarTodo() mientras corre
    var progreso = { total: 0, hechas: 0 };

    var Monitor = {
        state: {
            estaciones: [],
            inv: {},
            filtros: { tag: '', zona: '', producto: '', texto: '', estado: '' },
            cargadoEn: null,
            errorLista: false   // true si la última carga de /monitor/estaciones/ falló
        }
    };

    // ---- Utilidades ----------------------------------------------------------

    function normalizar(s) {
        s = String(s === null || s === undefined ? '' : s).toLowerCase();
        return s.normalize ? s.normalize('NFD').replace(/[̀-ͯ]/g, '') : s;
    }

    function pad2(n) { return (n < 10 ? '0' : '') + n; }

    function urlInventario(codigo) {
        return global.routeUrl('monitor.inventario', { codgas: codigo });
    }

    function urlEstaciones() {
        return global.routeUrl('monitor.estaciones');
    }

    function hashActual() {
        var h = String(global.location.hash || '').replace(/^#/, '');
        return TABS.indexOf(h) !== -1 ? h : TAB_DEFAULT;
    }

    function estacionPorCodigo(codigo) {
        var lista = Monitor.state.estaciones;
        for (var i = 0; i < lista.length; i++) {
            if (String(lista[i].codigo) === String(codigo)) return lista[i];
        }
        return null;
    }

    // ---- Carga ---------------------------------------------------------------

    /** Convierte un fallo de $.ajax en un mensaje por estación (nunca lanza). */
    function mensajeDeFallo(xhr, textStatus) {
        var json = xhr && xhr.responseJSON;
        if (json && json.message) return String(json.message);
        if (textStatus === 'timeout') return 'Tardó demasiado';
        if (textStatus === 'parsererror') return 'Respuesta inválida del servidor';
        if (xhr && xhr.status >= 500) return 'Error del servidor (' + xhr.status + ')';
        if (xhr && xhr.status >= 400) return 'Error de solicitud (' + xhr.status + ')';
        return 'Sin conexión';
    }

    function resultadoDeRespuesta(resp) {
        if (resp && resp.success) return { estado: 'ok', data: resp };
        var msg = (resp && resp.message) || 'Sin respuesta';
        return { estado: msg === MSG_SIN_TELEMETRIA ? 'sin_telemetria' : 'error', message: msg };
    }

    /**
     * Pide el inventario de una estación y deja el resultado en state.inv.
     * Cualquier falla (HTTP, cuerpo no JSON, timeout, success:false) queda como
     * estado por estación; la promesa siempre resuelve.
     */
    Monitor.cargarEstacion = function (codigo) {
        var clave = String(codigo);
        Monitor.state.inv[clave] = { estado: 'cargando' };

        return new Promise(function (resolve) {
            var url;
            try {
                url = urlInventario(codigo);
            } catch (e) {
                Monitor.state.inv[clave] = { estado: 'error', message: 'Estación inválida' };
                resolve();
                return;
            }
            try {
                $.ajax({ url: url, dataType: 'json', timeout: TIMEOUT_MS }).then(
                    function (resp) {
                        Monitor.state.inv[clave] = resultadoDeRespuesta(resp);
                        resolve();
                    },
                    function (xhr, textStatus) {
                        Monitor.state.inv[clave] = { estado: 'error', message: mensajeDeFallo(xhr, textStatus) };
                        resolve();
                    }
                );
            } catch (e) {
                Monitor.state.inv[clave] = { estado: 'error', message: 'Sin conexión' };
                resolve();
            }
        }).then(function () {
            progreso.hechas++;
            programarRender();
        });
    };

    /** Reintenta una sola estación (botón "Reintentar" de las pestañas). */
    Monitor.reintentar = function (codigo) {
        // En plena carga se suma al avance en curso; fuera de ella arranca uno propio.
        if (cargaEnCurso) progreso.total++;
        else progreso = { total: 1, hechas: 0 };
        programarRender();
        return Monitor.cargarEstacion(codigo);
    };

    /** Pide /monitor/estaciones/ y luego el inventario de cada una (6 en paralelo). */
    Monitor.cargarTodo = function () {
        if (cargaEnCurso) return cargaEnCurso;

        $('#monActualizar').prop('disabled', true);
        Monitor.state.errorLista = false;
        setEstadoTexto('Cargando estaciones…');

        cargaEnCurso = new Promise(function (resolve) {
            var url;
            try {
                url = urlEstaciones();
            } catch (e) {
                resolve(null);
                return;
            }
            $.ajax({ url: url, dataType: 'json', timeout: TIMEOUT_MS }).then(
                function (resp) { resolve(resp && resp.success ? resp.estaciones || [] : null); },
                function () { resolve(null); }
            );
        }).then(function (estaciones) {
            if (estaciones === null) {
                Monitor.state.errorLista = true;
                setEstadoTexto('No se pudo cargar la lista de estaciones. Intenta actualizar.');
                return;
            }

            Monitor.state.errorLista = false;
            Monitor.state.estaciones = estaciones;
            Monitor.state.inv = {};
            try {
                llenarSelectores();
            } catch (e) {
                if (global.console) console.error('Monitor: no se pudieron llenar los filtros', e);
            }

            var conTelemetria = [];
            estaciones.forEach(function (e) {
                if (e.tiene_telemetria) {
                    Monitor.state.inv[String(e.codigo)] = { estado: 'cargando' };
                    conTelemetria.push(e.codigo);
                } else {
                    Monitor.state.inv[String(e.codigo)] = { estado: 'sin_telemetria', message: MSG_SIN_TELEMETRIA };
                }
            });

            progreso = { total: conTelemetria.length, hechas: 0 };
            Monitor.render();

            return U.pool(conTelemetria, CONCURRENCIA, Monitor.cargarEstacion).then(function () {
                Monitor.state.cargadoEn = new Date();
            });
        }).then(function () {
            cargaEnCurso = null;
            $('#monActualizar').prop('disabled', false);
            programarRender();
        }, function () {
            // Defensa: nada de lo anterior debería rechazar, pero la UI no se queda bloqueada.
            cargaEnCurso = null;
            $('#monActualizar').prop('disabled', false);
            programarRender();
        });

        return cargaEnCurso;
    };

    // ---- Filtros -------------------------------------------------------------

    function nivelDeEstacion(est) {
        var r = Monitor.state.inv[String(est.codigo)];
        if (r && r.estado === 'ok' && r.data && r.data.estacion) return r.data.estacion.nivel || 'SIN_DATO';
        return null;
    }

    /**
     * Estaciones que cumplen tag, zona, texto (código/nombre/estación/ciudad/tag)
     * y estado. `estado` acepta un nivel (CRITICO…SIN_DATO, de la estación) o un
     * estado de carga (cargando | ok | error | sin_telemetria).
     * Con opts.ignorarNivel === true no se aplica el filtro cuando `estado` es un
     * nivel (la pestaña lo interpreta por su cuenta); los estados de carga sí.
     */
    Monitor.estacionesFiltradas = function (opts) {
        var f = Monitor.state.filtros;
        var ignorarNivel = !!(opts && opts.ignorarNivel === true);
        var texto = normalizar(f.texto).trim();

        return Monitor.state.estaciones.filter(function (e) {
            if (f.tag && e.tag !== f.tag) return false;
            if (f.zona && e.zona !== f.zona) return false;

            if (texto) {
                var pajar = normalizar([e.codigo, e.nombre, e.estacion, e.ciudad, e.tag].join(' '));
                if (pajar.indexOf(texto) === -1) return false;
            }

            if (f.estado) {
                if (U.NIVELES[f.estado]) {
                    if (!ignorarNivel && nivelDeEstacion(e) !== f.estado) return false;
                } else {
                    var r = Monitor.state.inv[String(e.codigo)];
                    if ((r ? r.estado : 'cargando') !== f.estado) return false;
                }
            }
            return true;
        });
    };

    function llenarSelect(selector, valores, actual) {
        var $s = $(selector);
        var primero = $s.children().first().clone();
        $s.empty().append(primero);
        valores.forEach(function (v) {
            $s.append($('<option>').val(v).text(v));
        });
        if (actual && valores.indexOf(actual) !== -1) $s.val(actual);
        else $s.val('');
    }

    function valoresUnicos(campo) {
        var vistos = {};
        Monitor.state.estaciones.forEach(function (e) {
            var v = e[campo];
            if (v !== null && v !== undefined && String(v).trim() !== '') vistos[String(v)] = true;
        });
        return Object.keys(vistos).sort(function (a, b) { return a.localeCompare(b, 'es'); });
    }

    function llenarSelectores() {
        var f = Monitor.state.filtros;
        llenarSelect('#monFiltroTag', valoresUnicos('tag'), f.tag);
        llenarSelect('#monFiltroZona', valoresUnicos('zona'), f.zona);
        // Si el valor guardado ya no existe en el catálogo, el filtro se limpia.
        f.tag = $('#monFiltroTag').val() || '';
        f.zona = $('#monFiltroZona').val() || '';
    }

    // ---- Pestañas y render ---------------------------------------------------

    Monitor.registrarTab = function (nombre, def) {
        tabs[nombre] = def || {};
        if (iniciado && hashActual() === nombre) programarRender();
    };

    function setEstadoTexto(texto) {
        $('#monEstado').text(texto);
    }

    function pintarEstado() {
        var total = Monitor.state.estaciones.length;
        if (!total) {
            // Sin lista y con la carga fallida, el mensaje de error debe sobrevivir a los repintados.
            if (Monitor.state.errorLista) setEstadoTexto('No se pudo cargar la lista de estaciones. Intenta actualizar.');
            return;
        }
        // En la pestaña autonomía "Estado" es el nivel de autonomía; ella sabe qué filas muestra.
        var aut = global.MonitorAutonomia;
        var visibles = null;
        if (hashActual() === 'autonomia' && aut && typeof aut.estacionesVisibles === 'function') {
            try { visibles = aut.estacionesVisibles().length; } catch (e) { visibles = null; }
        }
        if (visibles === null) visibles = Monitor.estacionesFiltradas().length;
        var partes = [visibles === total
            ? total + ' estaciones'
            : visibles + ' de ' + total + ' estaciones'];

        if (progreso.total && progreso.hechas < progreso.total) {
            partes.push('cargando ' + progreso.hechas + '/' + progreso.total);
        } else if (Monitor.state.cargadoEn) {
            var d = Monitor.state.cargadoEn;
            partes.push('actualizado ' + pad2(d.getHours()) + ':' + pad2(d.getMinutes()));
        }

        var errores = 0;
        Object.keys(Monitor.state.inv).forEach(function (k) {
            if (Monitor.state.inv[k].estado === 'error') errores++;
        });
        if (errores) partes.push(errores + ' con error');
        if (Monitor.state.errorLista) partes.push('no se pudo actualizar la lista');

        setEstadoTexto(partes.join(' · '));
    }

    function marcarPestanaActiva() {
        var activa = hashActual();
        $('#monTabs a').each(function () {
            $(this).toggleClass('active', $(this).data('tab') === activa);
        });
        $('.mon-pane').each(function () {
            $(this).toggleClass('active', $(this).data('tab') === activa);
        });
        return activa;
    }

    /** Repinta indicadores comunes y la pestaña activa (tolera pestañas sin registrar). */
    Monitor.render = function () {
        if (timerRender) { clearTimeout(timerRender); timerRender = null; }
        var activa = marcarPestanaActiva();
        pintarEstado();

        var tab = tabs[activa];
        if (tab && typeof tab.render === 'function') {
            try {
                tab.render();
            } catch (e) {
                if (global.console) console.error('Monitor: error al pintar la pestaña ' + activa, e);
            }
        }
    };

    function programarRender() {
        if (timerRender) clearTimeout(timerRender);
        timerRender = setTimeout(Monitor.render, DEBOUNCE_MS);
    }

    // ---- Arranque ------------------------------------------------------------

    function enlazarEventos() {
        $('[data-filtro]').on('input change', function () {
            var campo = $(this).data('filtro');
            Monitor.state.filtros[campo] = String($(this).val() || '');
            programarRender();
        });
        $('#monActualizar').on('click', function () { Monitor.cargarTodo(); });
        $(global).on('hashchange', function () { Monitor.render(); });
    }

    Monitor.init = function () {
        if (iniciado) return;
        iniciado = true;
        enlazarEventos();
        Monitor.render();
        Monitor.cargarTodo();
    };

    Monitor.estacionPorCodigo = estacionPorCodigo;

    global.Monitor = Monitor;
    $(function () { Monitor.init(); });
})(window, window.jQuery);
