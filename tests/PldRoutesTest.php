<?php
declare(strict_types=1);

/**
 * Rutas del módulo Cumplimiento LFPIORPI (routes/pld.php):  php tests/PldRoutesTest.php
 *
 * Cada fila: [nombre, verbos, URL, handler, args, parámetros de reverse, alias de ejemplo o null]
 */
require __DIR__ . '/support.php';
require __DIR__ . '/../_assets/classes/Router.class.php';

Router::load(require __DIR__ . '/../routes.php');

$rows = [
    ['pld.index',              ['GET'],  'pld',                              ['Pld', 'index'],              [],                      [],                                   null],
    ['pld.mes',                ['GET'],  'pld/mes/2026-11',                  ['Pld', 'mes'],                ['2026-11'],             ['mes' => '2026-11'],                 null],
    ['pld.anual',              ['GET'],  'pld/anual/2026',                   ['Pld', 'anual'],              [2026],                  ['anio' => '2026'],                   null],
    ['pld.matriz_expedientes', ['GET'],  'pld/matriz-expedientes/2026',      ['Pld', 'matriz_expedientes'], [2026],                  ['anio' => '2026'],                   null],
    ['pld.detalle',            ['GET'],  'pld/detalle/2026-11',              ['Pld', 'detalle'],            ['2026-11'],             ['mes' => '2026-11'],                 null],
    ['pld.control_guardar',    ['POST'], 'pld/control-aviso',                ['Pld', 'control_guardar'],    [],                      [],                                   null],
    ['pld.liquidacion_guardar', ['POST'], 'pld/liquidacion',                 ['Pld', 'liquidacion_guardar'], [],                     [],                                   null],
    ['pld.todos',              ['GET'],  'pld/expedientes',                  ['Pld', 'todos'],              [],                      [],                                   null],
    ['pld.expediente_guardar', ['POST'], 'pld/guardar-expediente',           ['Pld', 'expediente_guardar'], [],                      [],                                   null],
    ['pld.expediente',         ['GET'],  'pld/expediente',                   ['Pld', 'expediente'],         [],                      [],                                   null],
    ['pld.documento_subir',    ['POST'], 'pld/documento/subir',              ['Pld', 'documento_subir'],    [],                      [],                                   null],
    ['pld.documento_baja',     ['POST'], 'pld/documento/baja',               ['Pld', 'documento_baja'],     [],                      [],                                   null],
    ['pld.documento_historial', ['GET'], 'pld/documento/historial/7/poderes', ['Pld', 'documento_historial'], [7, 'poderes'],         ['expediente_id' => '7', 'tipo' => 'poderes'], null],
    ['pld.documento_descargar', ['GET'], 'pld/documento/15',                 ['Pld', 'documento_descargar'], [15],                   ['id' => '15'],                       null],
];

check_routes($rows);

// Todas llevan el permiso del módulo (118), sin alias
foreach ($rows as [$name, $verbs, $url]) {
    $m = Router::match($url, $verbs[0]);
    check("$name: permission 118", ($m['route']['permission'] ?? null) === 118);
}

// "guardar-expediente" no comparte prefijo con expediente/<rfc> (un GET ahí sería 405, no un RFC "guardar")
check('POST pld/guardar-expediente resuelve a expediente_guardar', (Router::match('pld/guardar-expediente', 'POST')['route']['handler'][1] ?? '') === 'expediente_guardar');
check('GET pld/documento/subir => 405 (solo POST)', (Router::match('pld/documento/subir', 'GET')['error'] ?? 0) === 405);

check('lint limpio', Router::lint() === []);

finish();
