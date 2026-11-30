// Pruebas de MonitorUtil:  node tests/monitor_util_test.js
const assert = require('node:assert/strict');
const U = require('../_assets/js/monitor_util.js');

const tests = [];
function test(nombre, fn) { tests.push({ nombre, fn }); }

test('pool: concurrencia <= 3 y procesa los 10', async () => {
    let activos = 0, pico = 0;
    const hechos = [];
    await U.pool([1, 2, 3, 4, 5, 6, 7, 8, 9, 10], 3, async (item) => {
        activos++;
        pico = Math.max(pico, activos);
        await new Promise((r) => setTimeout(r, 5));
        hechos.push(item);
        activos--;
    });
    assert.ok(pico <= 3, 'pico de concurrencia ' + pico);
    assert.equal(hechos.length, 10);
});

test('pool: un worker que rechaza no detiene a los demas', async () => {
    const hechos = [];
    await U.pool([1, 2, 3, 4, 5, 6, 7, 8, 9, 10], 3, async (item) => {
        await new Promise((r) => setTimeout(r, 2));
        if (item === 4) throw new Error('falla item 4');
        hechos.push(item);
    });
    assert.equal(hechos.length, 9);
    assert.ok(!hechos.includes(4));
});

test('pool: lista vacia resuelve', async () => {
    await U.pool([], 3, async () => {});
});

test('toCsv: BOM, escapes y CRLF', () => {
    const csv = U.toCsv([['a,b', 'x"y', 'l1\nl2']], ['c1', 'c2', 'c3']);
    assert.ok(csv.startsWith('﻿'));
    assert.ok(csv.includes('"a,b"'));
    assert.ok(csv.includes('"x""y"'));
    assert.ok(csv.includes('"l1\nl2"'));
    assert.ok(csv.includes('c1,c2,c3\r\n'));
});

test('tieneCoordenadas', () => {
    assert.equal(U.tieneCoordenadas({ lat: 31.7, lng: -106.4 }), true);
    assert.equal(U.tieneCoordenadas({ lat: '31.7', lng: '-106.4' }), true);
    assert.equal(U.tieneCoordenadas({ lat: null, lng: -106 }), false);
    assert.equal(U.tieneCoordenadas({ lat: 0, lng: 0 }), false);
    assert.equal(U.tieneCoordenadas({ lat: 'abc', lng: 1 }), false);
});

test('colorBarra', () => {
    assert.equal(U.colorBarra(9.9), '#DC2626');
    assert.equal(U.colorBarra(10), '#CA8A04');
    assert.equal(U.colorBarra(29.9), '#CA8A04');
    assert.equal(U.colorBarra(30), '#16A34A');
});

test('fmtL y fmtDias', () => {
    assert.equal(U.fmtL(25787.4), '25,787');
    assert.equal(U.fmtL(null), '—');
    assert.equal(U.fmtDias(2.2), '2.2 d');
    assert.equal(U.fmtDias(null), '—');
});

test('NIVELES', () => {
    assert.equal(U.NIVELES.CRITICO.color, '#DC2626');
    assert.equal(U.NIVELES.OPTIMO.label, 'Óptimo');
    assert.equal(U.NIVELES.SIN_DATO.orden, 5);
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
