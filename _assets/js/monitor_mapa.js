/**
 * Monitor de tanques (/monitor/) — pestaña "Mapa Geoespacial" (Leaflet).
 * Tarjetas por nivel, mapa con pines agrupados, leyenda y lista lateral.
 *
 * Depende de: jQuery, Leaflet + markercluster, window.MonitorUtil y window.Monitor
 * (monitor.js se carga antes). Usa los filtros comunes de la página; el filtro de
 * producto se aplica aquí (Monitor.estacionesFiltradas() no lo considera).
 */
(function (global, $) {
    'use strict';

    var U = global.MonitorUtil;
    var M = global.Monitor;

    var PRODUCTOS = ['Regular', 'Premium', 'Diesel'];
    var NIVELES_TARJETA = ['CRITICO', 'URGENTE', 'ATENDER', 'REVISAR', 'OPTIMO'];
    var NIVELES_ALERTA = { CRITICO: true, URGENTE: true, ATENDER: true };
    var CENTRO_INICIAL = [25.5, -102];   // norte de México, mientras no hay pines
    var ZOOM_INICIAL = 5;
    var ZOOM_ESTACION = 14;
    var CAPA_DEFAULT = 'osm';

    var CAPAS = {
        osm: {
            url: 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
            opciones: { maxZoom: 19, attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors' }
        },
        carto: {
            url: 'https://{s}.basemaps.cartocdn.com/light_all/{z}/{x}/{y}{r}.png',
            opciones: {
                maxZoom: 19, subdomains: 'abcd',
                attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors &copy; <a href="https://carto.com/attributions">CARTO</a>'
            }
        },
        esri: {
            url: 'https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}',
            opciones: { maxZoom: 19, attribution: 'Tiles &copy; Esri &mdash; Source: Esri, i-cubed, USDA, USGS, AEX, GeoEye, Getmapping, Aerogrid, IGN, IGP, UPR-EGP, and the GIS User Community' }
        },
        topo: {
            url: 'https://{s}.tile.opentopomap.org/{z}/{x}/{y}.png',
            opciones: {
                maxNativeZoom: 17, maxZoom: 19, subdomains: 'abc',
                attribution: 'Map data: &copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors, <a href="http://viewfinder.panoramas.org/">SRTM</a> | Style: &copy; <a href="https://opentopomap.org">OpenTopoMap</a> (<a href="https://creativecommons.org/licenses/by-sa/3.0/">CC-BY-SA</a>)'
            }
        }
    };

    var mapa = null;            // instancia L.Map (se crea una sola vez)
    var grupo = null;           // L.markerClusterGroup
    var capasTile = {};         // clave -> L.tileLayer (perezoso)
    var capaActual = CAPA_DEFAULT;
    var capaVisible = null;     // clave de la capa puesta en el mapa
    var marcadores = {};        // codigo -> L.marker
    var iconos = {};            // nivel -> L.divIcon
    var ajustado = false;       // ya se encuadraron los pines la primera vez
    var nivelSel = '';          // filtro de nivel local a esta pestaña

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

    function num(v) {
        var n = Number(v);
        return isFinite(n) ? n : 0;
    }

    function nivelValido(nivel) {
        return nivel && U.NIVELES[nivel] ? nivel : 'SIN_DATO';
    }

    function nombreDe(est) {
        return est.nombre || est.estacion || ('Estación ' + est.codigo);
    }

    // ---- Clasificación (pura: sin DOM) ---------------------------------------

    /**
     * Nivel y estado de una estación para esta pestaña.
     * - Con `producto`, el nivel es el de ese producto y la estación sin ese
     *   producto queda `excluida`.
     * - cargando / error / sin telemetría -> nivel SIN_DATO con una etiqueta
     *   explícita; no cuentan en las tarjetas de nivel.
     */
    function clasificar(est, producto) {
        var r = M.state.inv[String(est.codigo)];
        var info = { est: est, nivel: 'SIN_DATO', ok: false, excluida: false, etiqueta: '', detalle: '', data: null, prod: null };

        if (!r || r.estado === 'cargando') {
            info.etiqueta = 'Cargando…';
            return info;
        }
        if (r.estado === 'sin_telemetria') {
            info.etiqueta = 'Sin telemetría';
            info.detalle = r.message || '';
            return info;
        }
        if (r.estado !== 'ok' || !r.data) {
            info.etiqueta = 'Sin conexión';
            info.detalle = r.message || '';
            return info;
        }

        info.ok = true;
        info.data = r.data;
        var productos = r.data.productos || {};
        if (producto) {
            var p = productos[producto];
            if (!p) {
                info.excluida = true;
                return info;
            }
            info.prod = p;
            info.nivel = nivelValido(p.nivel);
        } else {
            info.nivel = nivelValido(r.data.estacion && r.data.estacion.nivel);
        }
        info.etiqueta = U.NIVELES[info.nivel].label;
        return info;
    }

    /**
     * Totales de las tarjetas. `total` = estaciones con telemetría ok; los
     * contadores por nivel solo cuentan las ok con nivel real; llenado global =
     * Σinventario / Σcapacidad (del producto elegido si hay filtro de producto).
     */
    function contar(infos) {
        var c = { total: 0, inventario: 0, capacidad: 0, pctLlenado: null, niveles: {} };
        NIVELES_TARJETA.forEach(function (n) { c.niveles[n] = 0; });

        infos.forEach(function (info) {
            if (!info.ok || info.excluida) return;
            c.total++;
            if (c.niveles.hasOwnProperty(info.nivel)) c.niveles[info.nivel]++;

            if (info.prod) {
                c.inventario += num(info.prod.volumen);
                c.capacidad += num(info.prod.cap_operativa);
            } else if (info.data && info.data.estacion) {
                c.inventario += num(info.data.estacion.inventario);
                c.capacidad += num(info.data.estacion.capacidad);
            }
        });

        if (c.capacidad > 0) c.pctLlenado = Math.round(c.inventario / c.capacidad * 100);
        return c;
    }

    // ---- HTML (todo texto de BD pasa por esc) --------------------------------

    function chipNivel(nivel, texto, titulo) {
        var n = nivelValido(nivel);
        return '<span class="mon-chip mon-chip-' + n.toLowerCase() + '"' +
            (titulo ? ' title="' + esc(titulo) + '"' : '') + '>' + esc(texto) + '</span>';
    }

    function htmlChipsProductos(data, soloProducto) {
        var h = '';
        PRODUCTOS.forEach(function (prod) {
            if (soloProducto && prod !== soloProducto) return;
            var p = data.productos && data.productos[prod];
            if (!p) return;
            h += chipNivel(p.nivel, prod + ' · ' + U.fmtDias(p.dte)) + ' ';
        });
        return h;
    }

    function htmlPopup(info) {
        var est = info.est;
        var h = '<div class="mon-popup">';
        h += '<div class="mon-popup-nombre">' + esc(nombreDe(est)) + '</div>';
        h += '<div class="mon-popup-sub">' + esc(est.codigo) +
            (est.ciudad ? ' · ' + esc(est.ciudad) : '') +
            (est.tag ? ' · ' + esc(est.tag) : '') + '</div>';
        h += '<div class="mon-popup-nivel">' + chipNivel(info.nivel, info.etiqueta, info.detalle) + '</div>';

        if (info.ok && info.data) {
            var e = info.data.estacion || {};
            h += '<div class="mon-popup-chips">' + htmlChipsProductos(info.data, '') + '</div>';
            h += '<div class="mon-popup-datos">Inventario: <b>' + esc(U.fmtL(e.inventario)) + ' L</b>' +
                ' · Autonomía: <b>' + esc(U.fmtDias(e.autonomia)) + '</b></div>';
        } else if (info.detalle) {
            h += '<div class="mon-popup-msg">' + esc(info.detalle) + '</div>';
        }
        return h + '</div>';
    }

    function htmlItemLista(info) {
        var est = info.est;
        var coords = U.tieneCoordenadas(est);
        var h = '<div class="mon-est' + (coords ? '' : ' mon-est-sin-coord') + '" role="button" tabindex="0" data-codigo="' + esc(est.codigo) + '">';
        h += '<div class="mon-est-top">';
        h += '<span class="mon-est-cod">' + esc(est.codigo) + '</span>';
        if (est.ciudad) h += '<span class="mon-est-ciudad"><i class="fas fa-location-dot"></i> ' + esc(est.ciudad) + '</span>';
        h += '<span class="mon-est-chip">' + chipNivel(info.nivel, info.etiqueta, info.detalle) + '</span>';
        h += '</div>';
        h += '<div class="mon-est-nombre">' + esc(nombreDe(est)) + '</div>';

        if (est.tag) h += '<span class="mon-est-tag">' + esc(est.tag) + '</span> ';
        if (!coords) h += '<span class="mon-est-aviso"><i class="fas fa-circle-exclamation"></i> Sin ubicación en el mapa</span>';

        if (info.ok && info.data) {
            var alertas = '';
            PRODUCTOS.forEach(function (prod) {
                if (info.prod && prod !== (M.state.filtros.producto || '')) return;
                var p = info.data.productos && info.data.productos[prod];
                if (!p || !NIVELES_ALERTA[p.nivel]) return;
                alertas += chipNivel(p.nivel, prod + ' · ' + U.NIVELES[p.nivel].label + ' · ' + U.fmtDias(p.dte)) + ' ';
            });
            if (alertas) h += '<div class="mon-est-alertas"><span class="mon-est-alerta-lbl">Alerta:</span> ' + alertas + '</div>';
        } else if (info.detalle) {
            h += '<div class="mon-est-msg">' + esc(info.detalle) + '</div>';
        }
        return h + '</div>';
    }

    // ---- Mapa ----------------------------------------------------------------

    function icono(nivel) {
        var n = nivelValido(nivel);
        if (!iconos[n]) {
            iconos[n] = L.divIcon({
                className: 'mon-pin-wrap',
                html: '<span class="mon-pin" style="background:' + U.NIVELES[n].color + '"></span>',
                iconSize: [26, 26],
                iconAnchor: [13, 31],
                popupAnchor: [0, -28]
            });
        }
        return iconos[n];
    }

    function aplicarCapa(clave) {
        if (!CAPAS[clave]) clave = CAPA_DEFAULT;
        capaActual = clave;
        $('#monCapas button').each(function () {
            var activa = $(this).data('capa') === clave;
            $(this).toggleClass('active', activa).attr('aria-pressed', activa ? 'true' : 'false');
        });
        if (!mapa || capaVisible === clave) return;

        if (capaVisible && capasTile[capaVisible]) mapa.removeLayer(capasTile[capaVisible]);
        if (!capasTile[clave]) capasTile[clave] = L.tileLayer(CAPAS[clave].url, CAPAS[clave].opciones);
        capasTile[clave].addTo(mapa);
        capaVisible = clave;
    }

    /** Crea el mapa una sola vez, cuando el contenedor ya es visible. */
    function crearMapa() {
        if (mapa) return true;
        var el = document.getElementById('monMapa');
        if (!el) return false;

        if (typeof L === 'undefined' || !L.markerClusterGroup) {
            $(el).text('No se pudo cargar la librería del mapa (Leaflet).');
            return false;
        }
        if (!el.offsetWidth || !el.offsetHeight) return false;   // pestaña oculta

        L.Icon.Default.imagePath = '/_assets/vendor/leaflet/images/';
        mapa = L.map(el, { center: CENTRO_INICIAL, zoom: ZOOM_INICIAL, minZoom: 3, maxZoom: 19 });
        grupo = L.markerClusterGroup({ maxClusterRadius: 50, showCoverageOnHover: false });
        mapa.addLayer(grupo);
        aplicarCapa(capaActual);
        return true;
    }

    function centrar() {
        if (!mapa) return;
        var hayPines = Object.keys(marcadores).length > 0;
        if (!hayPines) {
            mapa.setView(CENTRO_INICIAL, ZOOM_INICIAL);
            return;
        }
        var b = grupo.getBounds();
        if (b && b.isValid()) mapa.fitBounds(b.pad(0.1), { maxZoom: 12 });
    }

    function pintarMapa(visibles) {
        if (!crearMapa()) return;
        mapa.invalidateSize();

        var vistos = {};
        var nuevos = [];
        visibles.forEach(function (info) {
            var est = info.est;
            if (!U.tieneCoordenadas(est)) return;      // sin coordenadas: sin pin
            var c = String(est.codigo);
            var ll = [Number(est.lat), Number(est.lng)];
            vistos[c] = true;

            var m = marcadores[c];
            if (!m) {
                m = L.marker(ll, { icon: icono(info.nivel), title: nombreDe(est) });
                m._monNivel = info.nivel;
                m.bindPopup(htmlPopup(info), { maxWidth: 280 });
                marcadores[c] = m;
                nuevos.push(m);
            } else {
                var cur = m.getLatLng();
                if (cur.lat !== ll[0] || cur.lng !== ll[1]) m.setLatLng(ll);
                if (m._monNivel !== info.nivel) {
                    m.setIcon(icono(info.nivel));
                    m._monNivel = info.nivel;
                }
                m.setPopupContent(htmlPopup(info));
            }
        });

        var quitar = [];
        Object.keys(marcadores).forEach(function (c) {
            if (!vistos[c]) {
                quitar.push(marcadores[c]);
                delete marcadores[c];
            }
        });
        if (quitar.length) grupo.removeLayers(quitar);
        if (nuevos.length) grupo.addLayers(nuevos);

        if (!ajustado && Object.keys(marcadores).length) {
            ajustado = true;
            centrar();
        }
    }

    // ---- Tarjetas y lista ----------------------------------------------------

    function pintarTarjetas(cont) {
        $('#monMapaTotal').text(cont.total);
        $('#monMapaLlenado').text(cont.pctLlenado === null ? 'Sin dato de llenado' : cont.pctLlenado + '% llenado');
        NIVELES_TARJETA.forEach(function (n) {
            $('[data-n="' + n + '"]').text(cont.niveles[n]);
        });
        $('#tab-mapa .mon-nivel-card[data-nivel]').each(function () {
            var activa = $(this).data('nivel') === nivelSel;
            $(this).toggleClass('activa', activa).attr('aria-pressed', activa ? 'true' : 'false');
        });
    }

    function pintarLista(visibles) {
        var ordenadas = visibles.slice().sort(function (a, b) {
            var d = U.NIVELES[a.nivel].orden - U.NIVELES[b.nivel].orden;
            return d || String(nombreDe(a.est)).localeCompare(String(nombreDe(b.est)), 'es');
        });

        $('#monMapaListaN').text(ordenadas.length);
        var $lista = $('#monMapaLista');
        if (!M.state.estaciones.length) {
            $lista.html('<div class="mon-est-vacio">' + (M.state.errorLista
                ? 'No se pudo cargar la lista de estaciones'
                : 'Cargando estaciones…') + '</div>');
            return;
        }
        if (!ordenadas.length) {
            $lista.html('<div class="mon-est-vacio">No hay estaciones con los filtros actuales.</div>');
            return;
        }
        $lista.html(ordenadas.map(htmlItemLista).join(''));
    }

    function render() {
        if (!document.getElementById('monMapa')) return;
        var producto = M.state.filtros.producto || '';

        var infos = M.estacionesFiltradas()
            .map(function (e) { return clasificar(e, producto); })
            .filter(function (i) { return !i.excluida; });

        pintarTarjetas(contar(infos));

        var visibles = nivelSel
            ? infos.filter(function (i) { return i.nivel === nivelSel; })
            : infos;

        pintarLista(visibles);
        pintarMapa(visibles);
    }

    // ---- Eventos (delegados: no dependen de que el DOM esté listo) ------------

    function abrirEstacion(codigo) {
        var m = marcadores[String(codigo)];
        if (!mapa || !m) return;            // sin coordenadas: nada que centrar
        mapa.setView(m.getLatLng(), Math.max(mapa.getZoom(), ZOOM_ESTACION), { animate: false });
        grupo.zoomToShowLayer(m, function () { m.openPopup(); });
        var el = document.getElementById('monMapa');
        if (el && el.scrollIntoView) el.scrollIntoView({ block: 'nearest' });
    }

    $(document).on('click', '#tab-mapa .mon-nivel-card[data-nivel]', function () {
        var n = String($(this).data('nivel') || '');
        nivelSel = nivelSel === n ? '' : n;     // segundo clic quita el filtro
        render();
    });

    $(document).on('click', '#monMapaLista .mon-est', function () {
        abrirEstacion($(this).attr('data-codigo'));
    });

    $(document).on('keydown', '#monMapaLista .mon-est', function (ev) {
        if (ev.key === 'Enter' || ev.key === ' ') {
            ev.preventDefault();
            abrirEstacion($(this).attr('data-codigo'));
        }
    });

    $(document).on('click', '#monCapas button', function () {
        aplicarCapa(String($(this).data('capa')));
    });

    $(document).on('click', '#monMapaCentrar', function () { centrar(); });

    $(document).on('click', '#monMapaActualizar', function () {
        var $b = $(this);
        $b.prop('disabled', true);
        var p = M.cargarTodo();
        var liberar = function () { $b.prop('disabled', false); };
        if (p && typeof p.then === 'function') p.then(liberar, liberar);
        else liberar();
    });

    $(document).on('click', '#monMapaPantalla', function () {
        var el = document.getElementById('tab-mapa');
        if (!el) return;
        if (document.fullscreenElement) {
            document.exitFullscreen();
        } else if (el.requestFullscreen) {
            var p = el.requestFullscreen();
            if (p && p.catch) p.catch(function () { /* el navegador lo rechazó */ });
        }
    });

    $(document).on('fullscreenchange', function () {
        var activo = !!document.fullscreenElement;
        $('#monMapaPantalla i').toggleClass('fa-expand', !activo).toggleClass('fa-compress', activo);
        // El contenedor cambió de tamaño: Leaflet debe recalcular.
        setTimeout(function () { if (mapa) mapa.invalidateSize(); }, 150);
    });

    // ---- Registro ------------------------------------------------------------

    // Utilidades puras expuestas para pruebas (no las usa otra pestaña).
    M.mapa = { clasificar: clasificar, contar: contar, esc: esc };

    M.registrarTab('mapa', { render: render });
})(window, window.jQuery);
