// TG6: filtro por razón social de las tablas de consumo (lógica pura, sin DOM).
// Valores del select: '' = Todas, '0' = Sin asignar, otro = código de la razón social.
(function (global) {
    'use strict';

    function sinRazon(cod) {
        return cod === null || cod === undefined || cod === '' || Number(cod) === 0;
    }

    // ¿Una fila con esta razón (cod) se muestra con el filtro elegido?
    function match(selected, cod) {
        if (selected === '' || selected === null || selected === undefined) { return true; }
        if (String(selected) === '0') { return sinRazon(cod); }
        return !sinRazon(cod) && String(cod) === String(selected);
    }

    function filterRows(rows, selected) {
        return (rows || []).filter(function (r) { return match(selected, r.razon_social_cod); });
    }

    var api = { match: match, filterRows: filterRows };
    global.Tg6Razon = api;
    if (typeof module !== 'undefined' && module.exports) {
        module.exports = api;
    }
})(typeof window !== 'undefined' ? window : globalThis);
