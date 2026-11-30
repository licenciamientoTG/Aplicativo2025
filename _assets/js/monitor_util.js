/**
 * Helpers puros del Monitor de tanques (/monitor/). Sin dependencias del DOM:
 * se prueban con node (tests/monitor_util_test.js).
 */
(function (global) {
    var NIVELES = {
        CRITICO:  { label: 'Crítico',  color: '#DC2626', orden: 0 },
        URGENTE:  { label: 'Urgente',  color: '#EA580C', orden: 1 },
        ATENDER:  { label: 'Atender',  color: '#CA8A04', orden: 2 },
        REVISAR:  { label: 'Revisar',  color: '#16A34A', orden: 3 },
        OPTIMO:   { label: 'Óptimo',   color: '#0284C7', orden: 4 },
        SIN_DATO: { label: 'Sin dato', color: '#94A3B8', orden: 5 }
    };

    /** Ejecuta worker(item) con a lo sumo `limit` en vuelo; un rechazo no detiene a los demás. */
    function pool(items, limit, worker) {
        var cola = items.slice();
        var n = Math.max(1, Math.min(limit || 1, cola.length || 1));

        function corredor() {
            if (!cola.length) return Promise.resolve();
            var item = cola.shift();
            var p;
            try {
                p = Promise.resolve(worker(item));
            } catch (e) {
                p = Promise.reject(e);
            }
            return p.catch(function () { /* el worker maneja sus errores */ }).then(corredor);
        }

        var corredores = [];
        for (var i = 0; i < n; i++) corredores.push(corredor());
        return Promise.all(corredores).then(function () {});
    }

    function celdaCsv(v) {
        if (v === null || v === undefined) return '';
        var s = String(v);
        return /[",\r\n]/.test(s) ? '"' + s.replace(/"/g, '""') + '"' : s;
    }

    /** CSV con BOM (Excel) y saltos \r\n. */
    function toCsv(rows, headers) {
        var lineas = [headers.map(celdaCsv).join(',')];
        rows.forEach(function (r) { lineas.push(r.map(celdaCsv).join(',')); });
        return '﻿' + lineas.join('\r\n') + '\r\n';
    }

    function numeroFinito(v) {
        if (v === null || v === undefined || v === '') return null;
        var n = typeof v === 'number' ? v : Number(v);
        return isFinite(n) ? n : null;
    }

    function tieneCoordenadas(est) {
        if (!est) return false;
        var lat = numeroFinito(est.lat);
        var lng = numeroFinito(est.lng);
        return lat !== null && lng !== null && lat !== 0 && lng !== 0;
    }

    function fmtL(n) {
        var v = numeroFinito(n);
        if (v === null) return '—';
        return Math.round(v).toString().replace(/\B(?=(\d{3})+(?!\d))/g, ',');
    }

    function fmtDias(d) {
        var v = numeroFinito(d);
        return v === null ? '—' : v + ' d';
    }

    function colorBarra(pct) {
        if (pct < 10) return '#DC2626';
        if (pct < 30) return '#CA8A04';
        return '#16A34A';
    }

    var api = {
        NIVELES: NIVELES,
        pool: pool,
        toCsv: toCsv,
        tieneCoordenadas: tieneCoordenadas,
        fmtL: fmtL,
        fmtDias: fmtDias,
        colorBarra: colorBarra
    };

    global.MonitorUtil = api;
    if (typeof module !== 'undefined' && module.exports) {
        module.exports = api;
    }
})(typeof window !== 'undefined' ? window : globalThis);
