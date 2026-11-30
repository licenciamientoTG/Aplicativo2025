<?php
declare(strict_types=1);

/**
 * Pruebas de la lógica pura del monitor de tanques (fondeo, DTE, nivel y
 * agrupación por producto). Sin base de datos:
 *
 *     php tests/MonitorCalculoTest.php
 */
require __DIR__ . '/support.php';
require __DIR__ . '/../_assets/classes/MonitorCalculo.class.php';

function tanque(array $o): array
{
    return $o + [
        'tank_id' => 1, 'codigo' => 1, 'den' => '', 'producto' => 'Regular', 'volumen' => 0.0,
        'cap_operativa' => 0.0, 'cap_nominal' => 0.0, 'fondo' => 3000.0, 'minimo' => 0.0,
        'util' => 0.0, 'ullage' => 0.0, 'porcentaje' => null, 'venta_dia' => null, 'activo' => true,
    ];
}

// Familia de producto
check('familia: T-Maxima Regular', MonitorCalculo::familiaProducto('T-Maxima Regular') === 'Regular');
check('familia: T-Super Premium', MonitorCalculo::familiaProducto('T-Super Premium') === 'Premium');
check('familia: T.Super Premium', MonitorCalculo::familiaProducto('T.Super Premium') === 'Premium');
check('familia: Diesel', MonitorCalculo::familiaProducto('Diesel') === 'Diesel');
check('familia: Magna es Regular', MonitorCalculo::familiaProducto('Magna') === 'Regular');
check('familia: vacío es Otro', MonitorCalculo::familiaProducto('') === 'Otro');
check('familia: desconocido queda tal cual', MonitorCalculo::familiaProducto('Aditivo') === 'Aditivo');

// Fondo del tanque
check('fondo: valor válido', MonitorCalculo::fondoTanque(3507.0, 70148.0) === 3507.0);
check('fondo: null usa default', MonitorCalculo::fondoTanque(null, 70148.0) === 3000.0);
check('fondo: 0 usa default', MonitorCalculo::fondoTanque(0.0, 70148.0) === 3000.0);
check('fondo: negativo usa default', MonitorCalculo::fondoTanque(-62994.0, 70148.0) === 3000.0);
check('fondo: mayor al 15% usa default', MonitorCalculo::fondoTanque(49969.0, 70148.0) === 3000.0);
check('fondo: 10501 de 70000 usa default', MonitorCalculo::fondoTanque(10501.0, 70000.0) === 3000.0);
check('fondo: exactamente 15% es válido', MonitorCalculo::fondoTanque(10500.0, 70000.0) === 10500.0);

// Nivel
check('nivel: volumen = fondeo es CRITICO', MonitorCalculo::nivel(3500.0, 3500.0, null) === 'CRITICO');
check('nivel: bajo fondeo es CRITICO aunque haya DTE', MonitorCalculo::nivel(3000.0, 3500.0, 5.0) === 'CRITICO');
check('nivel: sin DTE es SIN_DATO', MonitorCalculo::nivel(9000.0, 3500.0, null) === 'SIN_DATO');
check('nivel: DTE 2.5 URGENTE', MonitorCalculo::nivel(9000.0, 3500.0, 2.5) === 'URGENTE');
check('nivel: DTE 2.5001 ATENDER', MonitorCalculo::nivel(9000.0, 3500.0, 2.5001) === 'ATENDER');
check('nivel: DTE 4.0 ATENDER', MonitorCalculo::nivel(9000.0, 3500.0, 4.0) === 'ATENDER');
check('nivel: DTE 4.01 REVISAR', MonitorCalculo::nivel(9000.0, 3500.0, 4.01) === 'REVISAR');
check('nivel: DTE 7.0 REVISAR', MonitorCalculo::nivel(9000.0, 3500.0, 7.0) === 'REVISAR');
check('nivel: DTE 7.01 OPTIMO', MonitorCalculo::nivel(9000.0, 3500.0, 7.01) === 'OPTIMO');

// Normalizar tanques
$tel = [[
    'tank_id' => 9, 'product_name' => 'T-Maxima Regular', 'CapacidadOpe' => 63133, 'capmax' => 70148,
    'current_volume' => 25787, 'average_daily_sales' => 10359,
]];
$cfg = [['cod' => 9, 'den' => 'T-Maxima Regular', 'est' => 0, 'capfon' => 3507, 'volmin' => 17537]];
$n = MonitorCalculo::normalizarTanques($tel, $cfg);
check('normalizar: un tanque', count($n) === 1);
$t = $n[0];
check('normalizar: tank_id y codigo', $t['tank_id'] === 9 && $t['codigo'] === 9);
check('normalizar: den', $t['den'] === 'T-Maxima Regular');
check('normalizar: familia', $t['producto'] === 'Regular');
check('normalizar: activo', $t['activo'] === true);
check('normalizar: fondo', $t['fondo'] === 3507.0);
check('normalizar: minimo', $t['minimo'] === 17537.0);
check('normalizar: porcentaje 40.8', $t['porcentaje'] === 40.8);
check('normalizar: util', $t['util'] === 22280.0);
check('normalizar: ullage', $t['ullage'] === 37346.0);
check('normalizar: capacidades', $t['cap_operativa'] === 63133.0 && $t['cap_nominal'] === 70148.0);
check('normalizar: volumen y venta_dia', $t['volumen'] === 25787.0 && $t['venta_dia'] === 10359.0);

$cfgBaja = [['cod' => 9, 'den' => 'T-Maxima Regular', 'est' => 1, 'capfon' => 3507, 'volmin' => 17537]];
check('normalizar: est=1 es inactivo', MonitorCalculo::normalizarTanques($tel, $cfgBaja)[0]['activo'] === false);

$sin = MonitorCalculo::normalizarTanques($tel, [])[0];
check('normalizar: sin config activo', $sin['activo'] === true);
check('normalizar: sin config fondo 3000', $sin['fondo'] === 3000.0);
check('normalizar: sin config minimo 0', $sin['minimo'] === 0.0);
check('normalizar: sin config den vacío', $sin['den'] === '');

// Agrupar productos
$t1 = tanque(['tank_id' => 1, 'volumen' => 20000.0, 'cap_operativa' => 63000.0, 'cap_nominal' => 70000.0, 'fondo' => 3500.0,
    'minimo' => 17500.0, 'util' => 16500.0, 'ullage' => 43000.0, 'venta_dia' => 12000.0]);
$t2 = tanque(['tank_id' => 2, 'volumen' => 10000.0, 'cap_operativa' => 36000.0, 'cap_nominal' => 40000.0, 'fondo' => 2000.0,
    'minimo' => 10000.0, 'util' => 8000.0, 'ullage' => 26000.0, 'venta_dia' => 12000.0]);
$t3 = tanque(['tank_id' => 3, 'volumen' => 99999.0, 'cap_operativa' => 50000.0, 'cap_nominal' => 50000.0, 'fondo' => 1000.0,
    'minimo' => 0.0, 'util' => 98999.0, 'ullage' => 0.0, 'venta_dia' => 12000.0, 'activo' => false]);
$g = MonitorCalculo::agruparProductos([$t1, $t2, $t3]);
check('agrupar: una familia', array_keys($g) === ['Regular']);
$r = $g['Regular'];
check('agrupar: producto', $r['producto'] === 'Regular');
check('agrupar: tanques activos', $r['tanques'] === 2);
check('agrupar: volumen', $r['volumen'] === 30000.0);
check('agrupar: cap_operativa', $r['cap_operativa'] === 99000.0);
check('agrupar: cap_nominal', $r['cap_nominal'] === 110000.0);
check('agrupar: fondeo', $r['fondeo'] === 5500.0);
check('agrupar: minimo', $r['minimo'] === 27500.0);
check('agrupar: util', $r['util'] === 24500.0);
check('agrupar: ullage', $r['ullage'] === 69000.0);
check('agrupar: porcentaje 30.3', $r['porcentaje'] === 30.3);
check('agrupar: venta_dia es MAX no suma', $r['venta_dia'] === 12000.0);
check('agrupar: dte 2.0', $r['dte'] === 2.0);
check('agrupar: nivel URGENTE', $r['nivel'] === 'URGENTE');
check('agrupar: no está bajo mínimo', $r['bajo_minimo'] === false);

$t1b = $t1;
$t1b['volumen'] = 17000.0;
$t1b['util'] = 13500.0;
$r2 = MonitorCalculo::agruparProductos([$t1b, $t2, $t3])['Regular'];
check('agrupar: volumen 27000', $r2['volumen'] === 27000.0);
check('agrupar: bajo mínimo', $r2['bajo_minimo'] === true);
check('agrupar: dte 1.8', $r2['dte'] === 1.8);

$sv = $t1;
$sv['venta_dia'] = null;
$sv2 = $t2;
$sv2['venta_dia'] = null;
$r3 = MonitorCalculo::agruparProductos([$sv, $sv2])['Regular'];
check('agrupar: sin venta dte null', $r3['dte'] === null);
check('agrupar: sin venta SIN_DATO', $r3['nivel'] === 'SIN_DATO');
check('agrupar: sin venta venta_dia null', $r3['venta_dia'] === null);

$c1 = $t1;
$c1['venta_dia'] = 0.0;
$c2 = $t2;
$c2['venta_dia'] = 0.0;
$r4 = MonitorCalculo::agruparProductos([$c1, $c2])['Regular'];
check('agrupar: venta 0 dte null', $r4['dte'] === null);
check('agrupar: venta 0 SIN_DATO', $r4['nivel'] === 'SIN_DATO');

$b1 = $t1;
$b1['volumen'] = 3000.0;
$b1['util'] = 0.0;
$b2 = $t2;
$b2['volumen'] = 2000.0;
$b2['util'] = 0.0;
$b1['venta_dia'] = 0.0;
$b2['venta_dia'] = 0.0;
$r5 = MonitorCalculo::agruparProductos([$b1, $b2])['Regular'];
check('agrupar: volumen <= fondeo con venta 0 es CRITICO', $r5['nivel'] === 'CRITICO');

// Un tanque bajo su fondo: util y DTE del grupo salen de Σvolumen − Σfondeo (no de la suma por tanque)
$f1 = tanque(['tank_id' => 1, 'volumen' => 2000.0, 'cap_operativa' => 63000.0, 'cap_nominal' => 70000.0, 'fondo' => 3500.0,
    'minimo' => 17500.0, 'util' => 0.0, 'ullage' => 61000.0, 'venta_dia' => 12000.0]);
$f2 = tanque(['tank_id' => 2, 'volumen' => 30000.0, 'cap_operativa' => 36000.0, 'cap_nominal' => 40000.0, 'fondo' => 2000.0,
    'minimo' => 10000.0, 'util' => 28000.0, 'ullage' => 6000.0, 'venta_dia' => 12000.0]);
$rf = MonitorCalculo::agruparProductos([$f1, $f2])['Regular'];
check('agrupar bajo fondo: volumen', $rf['volumen'] === 32000.0);
check('agrupar bajo fondo: fondeo', $rf['fondeo'] === 5500.0);
check('agrupar bajo fondo: util = Σvol − Σfondeo', $rf['util'] === 26500.0);
check('agrupar bajo fondo: dte 2.2', $rf['dte'] === 2.2);
check('agrupar bajo fondo: nivel URGENTE', $rf['nivel'] === 'URGENTE');

// Peor nivel
check('peor: URGENTE entre ATENDER y URGENTE', MonitorCalculo::peor(['ATENDER', 'URGENTE', 'SIN_DATO']) === 'URGENTE');
check('peor: solo SIN_DATO', MonitorCalculo::peor(['SIN_DATO']) === 'SIN_DATO');
check('peor: vacío', MonitorCalculo::peor([]) === 'SIN_DATO');
check('peor: CRITICO gana', MonitorCalculo::peor(['OPTIMO', 'CRITICO', 'REVISAR']) === 'CRITICO');

// Resumen de estación
$p1 = ['volumen' => 30000.0, 'cap_operativa' => 99000.0, 'ullage' => 69000.0, 'venta_dia' => 12000.0, 'dte' => 2.0, 'nivel' => 'URGENTE'];
$p2 = ['volumen' => 10000.0, 'cap_operativa' => 40000.0, 'ullage' => 30000.0, 'venta_dia' => 5000.0, 'dte' => 3.0, 'nivel' => 'ATENDER'];
$p3 = ['volumen' => 500.0, 'cap_operativa' => 20000.0, 'ullage' => 19500.0, 'venta_dia' => null, 'dte' => null, 'nivel' => 'SIN_DATO'];
$e = MonitorCalculo::resumenEstacion([$p1, $p2, $p3]);
check('resumen: inventario', $e['inventario'] === 40500.0);
check('resumen: capacidad', $e['capacidad'] === 159000.0);
check('resumen: ocupacion 25.5', $e['ocupacion'] === 25.5);
check('resumen: ullage', $e['ullage'] === 118500.0);
check('resumen: venta_dia', $e['venta_dia'] === 17000.0);
check('resumen: autonomia 2.5', $e['autonomia'] === 2.5);
check('resumen: nivel URGENTE', $e['nivel'] === 'URGENTE');

$v = MonitorCalculo::resumenEstacion([]);
check('resumen vacío: nivel SIN_DATO', $v['nivel'] === 'SIN_DATO');
check('resumen vacío: ocupacion null', $v['ocupacion'] === null);
check('resumen vacío: autonomia null', $v['autonomia'] === null);
check('resumen vacío: sumas 0',
    $v['inventario'] === 0.0 && $v['capacidad'] === 0.0 && $v['ullage'] === 0.0 && $v['venta_dia'] === 0.0);

// Constantes
check('constantes: ORDEN', MonitorCalculo::ORDEN === ['CRITICO', 'URGENTE', 'ATENDER', 'REVISAR', 'OPTIMO']);

// ---- Autonomía: ventas por familia, perfil semanal y simulación ----

/** Un día por fecha desde hoy − (dias + terminaHaceDias − 1) hasta hoy − terminaHaceDias, con litros = perfil[día ISO]. */
function ventasFixture(string $hoy, array $perfilDow, int $dias = 42, int $terminaHaceDias = 1): array
{
    $out = [];
    $h = new DateTimeImmutable($hoy);
    for ($i = $dias + $terminaHaceDias - 1; $i >= $terminaHaceDias; $i--) {
        $d = $h->modify("-$i days");
        $out[] = ['fecha' => $d->format('Y-m-d'), 'litros' => (float)$perfilDow[(int)$d->format('N')]];
    }
    return $out;
}

$HOY = '2026-11-27';
$P = [1 => 8000.0, 2 => 8000.0, 3 => 8000.0, 4 => 8000.0, 5 => 16000.0, 6 => 16000.0, 7 => 4000.0];

// ventasPorFamilia
$filas = [
    ['fecha' => '2026-11-26', 'producto' => '   T-Maxima Regular', 'litros' => 1000.0],
    ['fecha' => '2026-11-26', 'producto' => ' Gasolina Regular Menor a 91 Octanos', 'litros' => 500.0],
    ['fecha' => '2026-11-26', 'producto' => 'Diesel Automotriz', 'litros' => 300.0],
];
check('ventasPorFamilia: Regular suma por día', MonitorCalculo::ventasPorFamilia($filas, 'Regular') === [['fecha' => '2026-11-26', 'litros' => 1500.0]]);
check('ventasPorFamilia: Diesel', MonitorCalculo::ventasPorFamilia($filas, 'Diesel') === [['fecha' => '2026-11-26', 'litros' => 300.0]]);
$filas2 = [
    ['fecha' => '2026-11-26', 'producto' => 'MAXIMA', 'litros' => 100.0],
    ['fecha' => '2026-11-25', 'producto' => 'MAXIMA', 'litros' => 50.0],
];
check('ventasPorFamilia: MAXIMA es Regular y ordena por fecha',
    MonitorCalculo::ventasPorFamilia($filas2, 'Regular') === [['fecha' => '2026-11-25', 'litros' => 50.0], ['fecha' => '2026-11-26', 'litros' => 100.0]]);
check('ventasPorFamilia: familia sin filas', MonitorCalculo::ventasPorFamilia($filas, 'Premium') === []);

// perfilSemanal
check('fixture: 2026-11-27 es viernes', (new DateTimeImmutable($HOY))->format('N') === '5');
$pf = MonitorCalculo::perfilSemanal(ventasFixture($HOY, $P), $HOY);
check('perfil 42 días: viernes 16000', $pf['perfil'][5] === 16000.0);
check('perfil 42 días: domingo 4000', $pf['perfil'][7] === 4000.0);
check('perfil 42 días: lunes 8000', $pf['perfil'][1] === 8000.0);
check('perfil 42 días: dias_con_dato 42', $pf['dias_con_dato'] === 42);
check('perfil 42 días: ultimo_dia', $pf['ultimo_dia'] === '2026-11-26');
check('perfil 42 días: suficiente', $pf['suficiente'] === true);
check('perfil 42 días: ningún estimado', !in_array(true, $pf['estimado'], true));

$atipico = ventasFixture($HOY, $P);
foreach ($atipico as $k => $r) {
    if ($r['fecha'] === '2026-11-20') { // viernes más reciente con venta (el 27 es hoy)
        $atipico[$k]['litros'] = 90000.0;
    }
}
check('perfil: el viernes atípico es 2026-11-20', (new DateTimeImmutable('2026-11-20'))->format('N') === '5');
$pa = MonitorCalculo::perfilSemanal($atipico, $HOY);
check('perfil: mediana resiste viernes atípico', $pa['perfil'][5] === 16000.0);

$p14 = MonitorCalculo::perfilSemanal(ventasFixture($HOY, $P, 14), $HOY);
check('perfil 14 días: estimado en los 7', count(array_filter($p14['estimado'])) === 7);
check('perfil 14 días: suficiente', $p14['suficiente'] === true);
check('perfil 14 días: perfil = mediana global', $p14['perfil'][5] === 8000.0 && $p14['perfil'][7] === 8000.0 && $p14['perfil'][1] === 8000.0);
$p10 = MonitorCalculo::perfilSemanal(ventasFixture($HOY, $P, 10), $HOY);
check('perfil 10 días: no suficiente', $p10['suficiente'] === false && $p10['dias_con_dato'] === 10);
$p0 = MonitorCalculo::perfilSemanal([], $HOY);
check('perfil sin ventas: ultimo_dia null y no suficiente', $p0['ultimo_dia'] === null && $p0['suficiente'] === false && $p0['dias_con_dato'] === 0);
check('perfil sin ventas: perfil nulo', $p0['perfil'][1] === null && $p0['perfil'][7] === null);

$fuera = ventasFixture($HOY, $P, 14);
$fuera[] = ['fecha' => '2026-11-27', 'litros' => 999.0];   // hoy no cuenta
$fuera[] = ['fecha' => '2026-10-15', 'litros' => 999.0];   // anterior a hoy − 42 (2026-10-16)
$pfu = MonitorCalculo::perfilSemanal($fuera, $HOY);
check('perfil: fechas fuera de ventana no cuentan', $pfu['dias_con_dato'] === 14 && $pfu['ultimo_dia'] === '2026-11-26');
$borde = MonitorCalculo::perfilSemanal([['fecha' => '2026-10-16', 'litros' => 5.0]], $HOY);
check('perfil: hoy − 42 sí cuenta', $borde['dias_con_dato'] === 1);

// simularAutonomia
$s = MonitorCalculo::simularAutonomia(20000.0, $P, $HOY);
check('simular 20000: dias 1.25 y agota 11-28', $s['dias'] === 1.25 && $s['agota'] === '2026-11-28' && $s['tope'] === false);
$s = MonitorCalculo::simularAutonomia(40000.0, $P, $HOY);
check('simular 40000: dias 3.5 y agota 11-30', $s['dias'] === 3.5 && $s['agota'] === '2026-11-30');
$s = MonitorCalculo::simularAutonomia(16000.0, $P, $HOY);
check('simular 16000: dias 1.0 y agota hoy', $s['dias'] === 1.0 && $s['agota'] === '2026-11-27');
$s = MonitorCalculo::simularAutonomia(0.0, $P, $HOY);
check('simular 0: dias 0.0 y agota hoy', $s['dias'] === 0.0 && $s['agota'] === '2026-11-27' && $s['tope'] === false);
$s = MonitorCalculo::simularAutonomia(1e9, $P, $HOY);
check('simular 1e9: tope 14.0', $s['dias'] === 14.0 && $s['tope'] === true && $s['agota'] === null);
$ceros = array_fill(1, 7, 0.0);
$s = MonitorCalculo::simularAutonomia(5000.0, $ceros, $HOY);
check('simular perfil en cero: dias null', $s['dias'] === null && $s['tope'] === false && $s['agota'] === null);
$conNulos = [1 => null, 2 => null, 3 => null, 4 => null, 5 => 1000.0, 6 => null, 7 => null];
$s = MonitorCalculo::simularAutonomia(1500.0, $conNulos, $HOY);
check('simular: día nulo cuenta 0', $s['dias'] === 7.5 && $s['agota'] === '2026-12-04');

// autonomiaProducto
$prod = ['volumen' => 43000.0, 'fondeo' => 3000.0, 'util' => 40000.0];
$a = MonitorCalculo::autonomiaProducto($prod, ventasFixture($HOY, $P), $HOY);
check('autonomia: estado ok', $a['estado'] === 'ok' && $a['motivo'] === null);
check('autonomia: dias 3.5', $a['dias'] === 3.5);
check('autonomia: nivel ATENDER', $a['nivel'] === 'ATENDER');
check('autonomia: agota 11-30', $a['agota'] === '2026-11-30' && $a['tope'] === false);
check('autonomia: datos_al null con datos de ayer', $a['datos_al'] === null);
check('autonomia: hoy y ultimos 14', $a['hoy'] === $HOY && count($a['ultimos']) === 14);
check('autonomia: ultimos asc terminan en ayer', $a['ultimos'][13]['fecha'] === '2026-11-26' && $a['ultimos'][0]['fecha'] === '2026-11-13');
check('autonomia: perfil y estimado', $a['perfil'][5] === 16000.0 && $a['estimado'] === false && $a['dias_con_dato'] === 42);

$a = MonitorCalculo::autonomiaProducto($prod, ventasFixture($HOY, $P, 42, 4), $HOY);
check('autonomia: datos_al con ventas que terminan 11-23', $a['datos_al'] === '2026-11-23' && $a['estado'] === 'ok');

$a = MonitorCalculo::autonomiaProducto($prod, ventasFixture($HOY, $P, 14), $HOY);
check('autonomia: estimado con 14 días', $a['estimado'] === true && $a['estado'] === 'ok');

$a = MonitorCalculo::autonomiaProducto(['volumen' => 3000.0, 'fondeo' => 3000.0, 'util' => 0.0], [], $HOY);
check('autonomia util 0 sin ventas: ok, 0.0, CRITICO', $a['estado'] === 'ok' && $a['dias'] === 0.0 && $a['nivel'] === 'CRITICO');

$a = MonitorCalculo::autonomiaProducto($prod, [], $HOY);
check('autonomia sin ventas: sin_dato', $a['estado'] === 'sin_dato' && $a['nivel'] === 'SIN_DATO' && $a['dias'] === null && $a['motivo'] !== null);
$a = MonitorCalculo::autonomiaProducto($prod, ventasFixture($HOY, $P, 10), $HOY);
check('autonomia con 10 días: sin_dato', $a['estado'] === 'sin_dato' && $a['dias_con_dato'] === 10);
check('autonomia con 10 días: motivo de historial corto', $a['motivo'] === 'Menos de 14 días de venta registrada');
$ventasCero = ventasFixture($HOY, array_fill(1, 7, 0.0));
$a = MonitorCalculo::autonomiaProducto($prod, $ventasCero, $HOY);
check('autonomia 42 días todas en 0: sin_dato y SIN_DATO', $a['estado'] === 'sin_dato' && $a['nivel'] === 'SIN_DATO' && $a['dias'] === null && $a['dias_con_dato'] === 42);
check('autonomia 42 días todas en 0: motivo sin venta', $a['motivo'] === 'Sin venta en las últimas 6 semanas');

$a = MonitorCalculo::autonomiaProducto(['volumen' => 1e9 + 3000.0, 'fondeo' => 3000.0, 'util' => 1e9], ventasFixture($HOY, $P), $HOY);
check('autonomia tope: tope true y OPTIMO', $a['tope'] === true && $a['nivel'] === 'OPTIMO' && $a['dias'] === 14.0 && $a['agota'] === null);

// Constantes de autonomía
check('constantes autonomía', MonitorCalculo::AUT_DIAS_VENTANA === 42 && MonitorCalculo::AUT_MIN_OBS_DOW === 3
    && MonitorCalculo::AUT_MIN_DIAS === 14 && MonitorCalculo::AUT_TOPE_DIAS === 14);

finish();
