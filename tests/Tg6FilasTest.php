<?php
declare(strict_types=1);

/**
 * Pruebas de Tg6Filas (qué filas de las tablas de TG6 se ocultan):  php tests/Tg6FilasTest.php
 */
require __DIR__ . '/support.php';
require __DIR__ . '/../_assets/classes/Tg6Filas.class.php';

$fila = static fn (?int $razon, array $meses): array => array_merge(
    ['CodigoCliente' => 1, 'Cliente' => 'X', 'razon_social_cod' => $razon, 'MaxValue' => 0.0, 'prediction' => 0.0],
    $meses
);

check('sin razón y todos los meses en cero: sin actividad',
    Tg6Filas::sinActividad($fila(null, ['2025_1' => 0.0, '2026_12' => 0.0])) === true);
check('sin razón pero con consumo en algún mes: se queda',
    Tg6Filas::sinActividad($fila(null, ['2025_1' => 0.0, '2026_11' => 12.5])) === false);
check('con razón asignada y todo en cero: se queda (alguien la asignó a propósito)',
    Tg6Filas::sinActividad($fila(16, ['2025_1' => 0.0, '2026_12' => 0.0])) === false);
check('consumo negativo (devolución) cuenta como actividad',
    Tg6Filas::sinActividad($fila(null, ['2026_5' => -3.0])) === false);
check('las columnas que no son meses no cuentan (Consumo Mayor, Proyección)',
    Tg6Filas::sinActividad(array_merge($fila(null, ['2026_12' => 0.0]), ['MaxValue' => 5.0, 'prediction' => 9.0])) === true);
check('una fila sin columnas de mes no se oculta (no hay datos para decidir)',
    Tg6Filas::sinActividad($fila(null, [])) === false);
check('meses como texto numérico (así llegan de la BD)',
    Tg6Filas::sinActividad($fila(null, ['2026_12' => '0.000'])) === true);

$filas = [$fila(null, ['2026_12' => 0.0]), $fila(null, ['2026_12' => 4.0]), $fila(7, ['2026_12' => 0.0])];
$res = Tg6Filas::sinInactivos($filas);
check('sinInactivos quita solo la primera y reindexa', count($res) === 2 && array_keys($res) === [0, 1] && $res[0]['2026_12'] === 4.0);

exit($GLOBALS['failures'] ? 1 : 0);
