<?php
declare(strict_types=1);

/**
 * Pruebas de la lógica pura de la foto diaria v2 de clientes débito:
 *     php tests/DebitCierreTest.php
 * Spec: docs/superpowers/specs/2026-11-11-debit-clients-cierre-diario-design.md
 */
require __DIR__ . '/support.php';
require __DIR__ . '/../_assets/classes/DebitCierre.class.php';

$calc = ['codcli'=>1,'cliente'=>'X','debglo'=>0,'saldo_ini_calc_desp'=>1000.0,'saldo_ini_calc_cortes'=>990.0,
         'anticipos_dia'=>500.0,'consumos_desp_dia'=>300.0,'consumos_cortes_dia'=>250.0,
         'lectura_debsdo'=>700.0,'lectura_vehiculos'=>700.0,'consumos_post_cierre'=>40.0,'lectura_at'=>'2026-11-12 08:00:00'];
$f = DebitCierre::armarFila($calc, null);
check('sin anterior: ini sistema NULL', $f['saldo_ini_sistema'] === null);
check('sin anterior: ajustes NULL', $f['ajuste_retro_desp'] === null && $f['ajuste_retro_cortes'] === null);
check('desfase = desp - cortes', $f['desfase_dia'] == 50.0);
check('fin calc desp = 1000+500-300', $f['saldo_fin_calc_desp'] == 1200.0);
check('fin calc cortes = 990+500-250', $f['saldo_fin_calc_cortes'] == 1240.0);
check('fin sistema = lectura + post', $f['saldo_fin_sistema'] == 740.0);
check('fin vehiculos sin bolsa global = lectura + post', $f['saldo_fin_vehiculos'] == 740.0);
check('bolsa global: vehiculos tambien suman post (medido 2026-11-11)', DebitCierre::reconstruir(700.0, 50.0, 40.0, 1)['saldo_fin_vehiculos'] == 90.0);
check('sin lectura: fin sistema NULL', DebitCierre::reconstruir(null, null, null, 0)['saldo_fin_sistema'] === null);
// Anticipo con fecha posterior al día capturado antes de la lectura (medido 2026-11-17:
// sube bolsa y vehículos): se le quita a los dos para no adelantarlo al cierre
$r = DebitCierre::reconstruir(5024.34, 5024.34, 0.0, 0, 5000.0);
check('anticipo posterior: se resta del sistema', $r['saldo_fin_sistema'] == 24.34);
check('anticipo posterior: se resta de vehiculos', $r['saldo_fin_vehiculos'] == 24.34);
check('anticipo posterior y despacho posterior juntos', DebitCierre::reconstruir(1000.0, 900.0, 40.0, 0, 300.0)['saldo_fin_sistema'] == 740.0);
check('sin anticipo posterior (null) = como antes', DebitCierre::reconstruir(700.0, 700.0, 40.0, 0, null)['saldo_fin_sistema'] == 740.0);
$fa = DebitCierre::armarFila(array_merge($calc, ['anticipos_post_cierre'=>100.0]), null);
check('armarFila usa anticipos posteriores', $fa['saldo_fin_sistema'] == 640.0 && $fa['anticipos_post_cierre'] == 100.0);
check('armarFila sin anticipos posteriores: NULL guardado', $f['anticipos_post_cierre'] === null);
// Bonificaciones (NC): suman al calculado y las posteriores ya capturadas se quitan del cierre
$fb = DebitCierre::armarFila(array_merge($calc, ['bonificaciones_dia'=>200.0,'bonificaciones_post_cierre'=>60.0]), null);
check('bonificaciones suman al fin calc desp', $fb['saldo_fin_calc_desp'] == 1400.0 && $fb['bonificaciones_dia'] == 200.0);
check('bonificaciones suman al fin calc cortes', $fb['saldo_fin_calc_cortes'] == 1440.0);
check('bonificaciones posteriores se restan del cierre', $fb['saldo_fin_sistema'] == 680.0 && $fb['saldo_fin_vehiculos'] == 680.0 && $fb['bonificaciones_post_cierre'] == 60.0);
check('sin bonificaciones (calc viejo): 0 y NULL guardado', $f['bonificaciones_dia'] == 0.0 && $f['bonificaciones_post_cierre'] === null);
check('reconstruir con anticipo y bonificacion posteriores', DebitCierre::reconstruir(1000.0, 1000.0, 40.0, 0, 300.0, 100.0)['saldo_fin_sistema'] == 640.0);
check('hayCambio: bonificaciones_dia distinto => cambio', DebitCierre::hayCambio($f, $fb) === true);
check('bonificaciones_dia es movimiento del dia', in_array('bonificaciones_dia', DebitCierre::MOVIMIENTOS, true));
check('conserva lecturas crudas', $f['lectura_debsdo'] == 700.0 && $f['consumos_post_cierre'] == 40.0 && $f['lectura_at'] === '2026-11-12 08:00:00');

$ant = $f + ['fecha_desde'=>'2026-11-10'];
$c2 = array_merge($calc, ['saldo_ini_calc_desp'=>1210.0,'saldo_ini_calc_cortes'=>1240.0]);
$f2 = DebitCierre::armarFila($c2, $ant);
check('ini sistema = fin sistema anterior', $f2['saldo_ini_sistema'] == 740.0);
check('ajuste desp = 1210 - 1200', $f2['ajuste_retro_desp'] == 10.0);
check('ajuste cortes = 0', $f2['ajuste_retro_cortes'] == 0.0);
check('anterior con fin sistema NULL => ini sistema NULL',
    DebitCierre::armarFila($c2, array_merge($ant, ['saldo_fin_sistema'=>null]))['saldo_ini_sistema'] === null);

check('igual => sin cambio', DebitCierre::hayCambio($f2, $f2) === false);
check('diferencia 0.004 => sin cambio', DebitCierre::hayCambio($f2, array_merge($f2, ['anticipos_dia'=>500.004])) === false);
check('diferencia 0.01 => cambio', DebitCierre::hayCambio($f2, array_merge($f2, ['anticipos_dia'=>500.01])) === true);
check('NULL vs numero => cambio', DebitCierre::hayCambio(array_merge($f2, ['saldo_fin_sistema'=>null]), $f2) === true);
check('NULL vs NULL => igual', DebitCierre::hayCambio(array_merge($f2, ['saldo_fin_sistema'=>null]), array_merge($f2, ['saldo_fin_sistema'=>null])) === false);
check('debglo distinto => cambio', DebitCierre::hayCambio($f2, array_merge($f2, ['debglo'=>1])) === true);
check('montos como string de la BD => sin cambio', DebitCierre::hayCambio($f2, array_map(fn($v) => is_float($v) ? number_format($v, 2, '.', '') : $v, $f2)) === false);

$fila = $f2 + ['fecha_desde'=>'2026-11-05','fecha_hasta'=>'2026-11-09'];
$dia = DebitCierre::filaParaDia($fila, '2026-11-07');
check('dia en medio: ini = fin', $dia['saldo_ini_calc_desp'] == $fila['saldo_fin_calc_desp'] && $dia['saldo_ini_sistema'] == $fila['saldo_fin_sistema']);
check('dia en medio: ini cortes = fin cortes', $dia['saldo_ini_calc_cortes'] == $fila['saldo_fin_calc_cortes']);
check('dia en medio: movimientos 0', $dia['anticipos_dia'] == 0 && $dia['bonificaciones_dia'] == 0 && $dia['consumos_desp_dia'] == 0 && $dia['consumos_cortes_dia'] == 0 && $dia['desfase_dia'] == 0);
check('dia en medio: ajustes 0', $dia['ajuste_retro_desp'] == 0 && $dia['ajuste_retro_cortes'] == 0);
check('dia en medio: saldos finales iguales', $dia['saldo_fin_calc_desp'] == $fila['saldo_fin_calc_desp'] && $dia['saldo_fin_sistema'] == $fila['saldo_fin_sistema']);
check('dia = fecha_desde: sin cambios', DebitCierre::filaParaDia($fila, '2026-11-05') == $fila);

check('pendientes: sin corridas => solo ayer', DebitCierre::diasPendientes(null, '2026-11-11') === ['2026-11-11']);
check('pendientes: ultimo = ayer => ayer (re-corrida)', DebitCierre::diasPendientes('2026-11-11', '2026-11-11') === ['2026-11-11']);
check('pendientes: hueco de 2 dias', DebitCierre::diasPendientes('2026-11-08', '2026-11-11') === ['2026-11-09','2026-11-10','2026-11-11']);
check('pendientes: cambio de mes', DebitCierre::diasPendientes('2026-10-30', '2026-11-01') === ['2026-10-31','2026-11-01']);
check('pendientes: mas de 31 => solo ayer', DebitCierre::diasPendientes('2026-09-01', '2026-11-11') === ['2026-11-11']);
finish();
