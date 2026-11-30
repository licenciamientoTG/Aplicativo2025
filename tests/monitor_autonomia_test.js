// Pruebas de la lógica pura de la matriz de autonomía:  node tests/monitor_autonomia_test.js
const assert = require('node:assert/strict');
const A = require('../_assets/js/monitor_autonomia.js');

const tests = [];
function test(nombre, fn) { tests.push({ nombre, fn }); }

const ESTACIONES = [
    { codigo: 2, nombre: 'Gemela Grande', tag: 'A' },
    { codigo: 3, nombre: 'Estacion con error', tag: '' },
    { codigo: 199, nombre: 'Sin telemetria', tag: '' },
    { codigo: 6, nombre: 'Estacion seis', tag: 'B' }
];

const INV = {
    '2': {
        estado: 'ok',
        data: {
            productos: {
                Regular: {
                    nivel: 'REVISAR', dte: 4.1,
                    autonomia: {
                        estado: 'ok', dias: 3.5, tope: false, agota: '2026-11-30', nivel: 'ATENDER',
                        datos_al: null, estimado: false, hoy: '2026-11-27'
                    }
                },
                Diesel: { nivel: 'URGENTE', dte: 2.2, autonomia: null }
            }
        }
    },
    '3': { estado: 'error', message: 'Sin respuesta' },
    '199': { estado: 'sin_telemetria', message: 'Sin telemetría' },
    '6': {
        estado: 'ok',
        data: {
            productos: {
                Premium: {
                    nivel: 'OPTIMO', dte: 9,
                    autonomia: { estado: 'sin_dato', nivel: 'SIN_DATO', dias: null }
                }
            }
        }
    }
};

function filaDe(filas, codigo) { return filas.find((f) => f.codigo === String(codigo)); }

test('celda Regular de la 2: empeora, nivel de autonomía vs actual', () => {
    const c = filaDe(A.construirFilas(ESTACIONES, INV, ''), 2).celdas.Regular;
    assert.equal(c.estado, 'ok');
    assert.equal(c.cambio, 'empeora');
    assert.equal(c.nivel, 'ATENDER');
    assert.equal(c.nivelActual, 'REVISAR');
    assert.equal(c.dias, 3.5);
    assert.equal(c.dteActual, 4.1);
    assert.equal(c.agota, '2026-11-30');
    assert.equal(c.hoy, '2026-11-27');
});

test('celda Diesel con autonomia null: sin_calculo con el nivel del monitor', () => {
    const c = filaDe(A.construirFilas(ESTACIONES, INV, ''), 2).celdas.Diesel;
    assert.equal(c.estado, 'sin_calculo');
    assert.equal(c.nivel, 'URGENTE');
    assert.equal(c.nivel, c.nivelActual);
    assert.equal(c.dias, null);
    assert.equal(c.cambio, null);
});

test('producto ausente en la estación: celda null', () => {
    const f = filaDe(A.construirFilas(ESTACIONES, INV, ''), 2);
    assert.equal(f.celdas.Premium, null);
});

test('Premium de la 6 con sin_dato: cambio null', () => {
    const c = filaDe(A.construirFilas(ESTACIONES, INV, ''), 6).celdas.Premium;
    assert.equal(c.estado, 'sin_dato');
    assert.equal(c.nivel, 'SIN_DATO');
    assert.equal(c.nivelActual, 'OPTIMO');
    assert.equal(c.cambio, null);
});

test('estaciones en error / sin telemetría: celdas null, peor null, nunca días', () => {
    const filas = A.construirFilas(ESTACIONES, INV, '');
    const e = filaDe(filas, 3);
    const s = filaDe(filas, 199);
    assert.equal(e.estado, 'error');
    assert.equal(e.message, 'Sin respuesta');
    assert.equal(s.estado, 'sin_telemetria');
    [e, s].forEach((f) => {
        assert.deepEqual(Object.keys(f.celdas).sort(), ['Diesel', 'Premium', 'Regular']);
        assert.ok(Object.values(f.celdas).every((c) => c === null));
        assert.equal(f.peor, null);
        assert.equal(f.minDias, null);
    });
});

test('estación sin entrada en inv: estado cargando, sin días', () => {
    const f = A.construirFilas([{ codigo: 50, nombre: 'Nueva' }], {}, '')[0];
    assert.equal(f.estado, 'cargando');
    assert.equal(f.peor, null);
    assert.ok(Object.values(f.celdas).every((c) => c === null));
});

test('peor y minDias de una fila ok', () => {
    const f2 = filaDe(A.construirFilas(ESTACIONES, INV, ''), 2);
    assert.equal(f2.peor, 'URGENTE');   // Diesel sin_calculo conserva URGENTE del monitor
    assert.equal(f2.minDias, 3.5);
    const f6 = filaDe(A.construirFilas(ESTACIONES, INV, ''), 6);
    assert.equal(f6.peor, null);        // solo SIN_DATO se ignora
    assert.equal(f6.minDias, null);
});

test('filtro producto = Regular deja solo esa celda', () => {
    const filas = A.construirFilas(ESTACIONES, INV, 'Regular');
    const f2 = filaDe(filas, 2);
    assert.deepEqual(Object.keys(f2.celdas), ['Regular']);
    assert.equal(f2.peor, 'ATENDER');
    assert.equal(filaDe(filas, 6).peor, null);
});

test('ordenar criticidad: peor primero, sin peor al final', () => {
    const filas = A.construirFilas(ESTACIONES, INV, '');
    const o = A.ordenar(filas, 'criticidad');
    assert.equal(o[0].codigo, '2');
    assert.deepEqual(o.slice(1).map((f) => f.peor), [null, null, null]);
    assert.deepEqual(o.slice(1).map((f) => f.codigo), ['3', '6', '199']);
});

test('ordenar criticidad: mismo nivel desempata por minDias y luego código', () => {
    const mk = (codigo, dias) => ({ codigo: String(codigo), peor: 'ATENDER', minDias: dias });
    const o = A.ordenar([mk(9, 3), mk(4, null), mk(7, 2), mk(5, 3)], 'criticidad');
    assert.deepEqual(o.map((f) => f.codigo), ['7', '5', '9', '4']);
});

test('ordenar estacion: por código numérico (2 antes de 10)', () => {
    const o = A.ordenar([{ codigo: '10' }, { codigo: '2' }, { codigo: '100' }], 'estacion');
    assert.deepEqual(o.map((f) => f.codigo), ['2', '10', '100']);
});

test('ordenar no muta el arreglo original', () => {
    const filas = [{ codigo: '10' }, { codigo: '2' }];
    A.ordenar(filas, 'estacion');
    assert.equal(filas[0].codigo, '10');
});

test('resumenCambios cuenta celdas', () => {
    const r = A.resumenCambios(A.construirFilas(ESTACIONES, INV, ''));
    assert.deepEqual(r, { mejora: 0, empeora: 1, igual: 0, sinDato: 2 });
    const filas = [{ celdas: { Regular: { cambio: 'mejora' }, Premium: { cambio: 'igual' }, Diesel: null } },
        { celdas: { Regular: { cambio: 'mejora' }, Premium: null, Diesel: { cambio: null } } }];
    assert.deepEqual(A.resumenCambios(filas), { mejora: 2, empeora: 0, igual: 1, sinDato: 1 });
});

test('cambio mejora e igual', () => {
    const inv = {
        '1': { estado: 'ok', data: { productos: {
            Regular: { nivel: 'URGENTE', dte: 2, autonomia: { estado: 'ok', dias: 6, nivel: 'REVISAR' } },
            Premium: { nivel: 'ATENDER', dte: 3, autonomia: { estado: 'ok', dias: 3, nivel: 'ATENDER' } }
        } } }
    };
    const f = A.construirFilas([{ codigo: 1, nombre: 'Uno' }], inv, '')[0];
    assert.equal(f.celdas.Regular.cambio, 'mejora');
    assert.equal(f.celdas.Premium.cambio, 'igual');
});

test('textoDias', () => {
    assert.equal(A.textoDias({ estado: 'ok', dias: 3.5, tope: false, nivel: 'ATENDER' }), '3.5 d');
    assert.equal(A.textoDias({ estado: 'ok', dias: 14, tope: true, nivel: 'OPTIMO' }), '>14 d');
    assert.equal(A.textoDias({ estado: 'ok', dias: 0.4, tope: false, nivel: 'CRITICO' }), 'Fondeo');
    assert.equal(A.textoDias({ estado: 'sin_dato', dias: null, tope: false, nivel: 'SIN_DATO' }), '—');
    assert.equal(A.textoDias({ estado: 'sin_calculo', dias: null, tope: false, nivel: 'URGENTE' }), '—');
});

test('textoAgota', () => {
    assert.equal(A.textoAgota('2026-11-30', '2026-11-27'), 'lun 30/11');
    assert.equal(A.textoAgota('2026-11-27', '2026-11-27'), 'hoy');
    assert.equal(A.textoAgota('2026-11-28', '2026-11-27'), 'mañana');
    assert.equal(A.textoAgota(null, '2026-11-27'), '');
    assert.equal(A.textoAgota('2026-12-06', '2026-11-27'), 'dom 06/12');
});

test('filasCsv: sin filas de estaciones sin datos y respeta csvHeaders', () => {
    const filas = A.ordenar(A.construirFilas(ESTACIONES, INV, ''), 'estacion');
    const csv = A.filasCsv(filas);
    // 2: Regular + Diesel; 6: Premium; 3 y 199 no emiten nada
    assert.equal(csv.length, 3);
    csv.forEach((r) => assert.equal(r.length, A.csvHeaders.length));
    assert.deepEqual(A.csvHeaders, ['Estación', 'Producto', 'Días (autonomía)', 'Autonomía (texto)', 'Se agota',
        'Nivel autonomía', 'Días (monitor)', 'Nivel monitor', 'Cambio', 'Datos al']);
    assert.equal(csv[0][0], '2 - Gemela Grande #A');
    assert.equal(csv[0][1], 'Regular');
    assert.strictEqual(csv[0][2], 3.5);          // número, ordenable en Excel
    assert.equal(csv[0][3], '3.5 d');
    assert.equal(csv[0][4], '2026-11-30');       // fecha ISO, no relativa
    assert.equal(csv[0][5], 'Atender');
    assert.equal(csv[0][7], 'Revisar');
    assert.equal(csv[0][8], 'Empeora');
    // Diesel de la 2 sin cálculo: sin días, sin texto, sin fecha
    assert.strictEqual(csv[1][2], '');
    assert.equal(csv[1][3], '');
    assert.equal(csv[1][4], '');
    assert.equal(csv[1][5], 'Sin cálculo');
    // Premium de la 6 sin_dato: sin días, texto "—", sin fecha
    assert.strictEqual(csv[2][2], '');
    assert.equal(csv[2][3], '—');
    assert.equal(csv[2][4], '');
    assert.ok(!csv.some((r) => /Estacion con error|Sin telemetria/.test(r[0])));
});

test('filasCsv: tope exporta 14 sin fecha; Fondeo exporta el número y la fecha', () => {
    const inv = {
        '1': { estado: 'ok', data: { productos: {
            Regular: { nivel: 'OPTIMO', dte: 20, autonomia: { estado: 'ok', dias: 14, tope: true, agota: null, nivel: 'OPTIMO', hoy: '2026-11-27' } },
            Premium: { nivel: 'URGENTE', dte: 1, autonomia: { estado: 'ok', dias: 0.4, tope: false, agota: '2026-11-27', nivel: 'CRITICO', hoy: '2026-11-27' } }
        } } }
    };
    const csv = A.filasCsv(A.construirFilas([{ codigo: 1, nombre: 'Uno' }], inv, ''));
    assert.equal(csv.length, 2);
    csv.forEach((r) => assert.equal(r.length, A.csvHeaders.length));
    assert.strictEqual(csv[0][2], 14);
    assert.equal(csv[0][3], '>14 d');
    assert.equal(csv[0][4], '');
    assert.strictEqual(csv[1][2], 0.4);
    assert.equal(csv[1][3], 'Fondeo');
    assert.equal(csv[1][4], '2026-11-27');
});

(async () => {
    let fallos = 0;
    for (const t of tests) {
        try {
            await t.fn();
            console.log('ok   - ' + t.nombre);
        } catch (e) {
            fallos++;
            console.log('FAIL - ' + t.nombre + '\n       ' + e.message);
        }
    }
    if (fallos) { console.log(fallos + ' prueba(s) fallaron'); process.exit(1); }
    console.log('Todo bien');
})();
