// Pruebas del filtro de razón social de TG6:  node tests/tg6_razon_test.js
const assert = require('node:assert/strict');
const R = require('../_assets/js/direction/tg6_razon.js');

const tests = [];
function test(nombre, fn) { tests.push({ nombre, fn }); }

test("match: '' (Todas) deja pasar a todos, también sin razón", () => {
    assert.equal(R.match('', 5), true);
    assert.equal(R.match('', null), true);
});

test('match: una razón solo coincide con su código', () => {
    assert.equal(R.match('5', 5), true);
    assert.equal(R.match('5', 6), false);
    assert.equal(R.match('5', null), false);
    assert.equal(R.match('5', undefined), false);
});

test("match: '0' (Sin asignar) solo deja pasar a los que no tienen razón", () => {
    assert.equal(R.match('0', null), true);
    assert.equal(R.match('0', undefined), true);
    assert.equal(R.match('0', 0), true);
    assert.equal(R.match('0', ''), true);
    assert.equal(R.match('0', 5), false);
});

test('match: el código llega como texto o número y da igual', () => {
    assert.equal(R.match('16', '16'), true);
    assert.equal(R.match('16', 16), true);
});

test('filterRows: filtra por razon_social_cod', () => {
    const rows = [{ razon_social_cod: 1 }, { razon_social_cod: null }, { razon_social_cod: 2 }];
    assert.equal(R.filterRows(rows, '').length, 3);
    assert.equal(R.filterRows(rows, '0').length, 1);
    assert.deepEqual(R.filterRows(rows, '2'), [{ razon_social_cod: 2 }]);
});

let fallas = 0;
(async () => {
    for (const t of tests) {
        try { await t.fn(); console.log('ok    ' + t.nombre); }
        catch (e) { fallas++; console.log('FALLA ' + t.nombre + '\n      ' + e.message); }
    }
    process.exit(fallas ? 1 : 0);
})();
