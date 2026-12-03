<?php
declare(strict_types=1);

/**
 * Pruebas de Tg6Sync (hasta qué día se sincroniza un mes):  php tests/Tg6SyncTest.php
 */
require __DIR__ . '/support.php';
require __DIR__ . '/../_assets/classes/Tg6Sync.class.php';

$d = static fn (string $s): DateTimeImmutable => new DateTimeImmutable($s);
$fmt = static fn (?DateTimeInterface $x): string => $x ? $x->format('Y-m-d') : 'null';

check('mes pasado: hasta el último día del mes', $fmt(Tg6Sync::hasta($d('2026-11-01'), $d('2026-12-03'))) === '2026-11-30');
check('mes pasado, un día después del cierre: hasta el último día', $fmt(Tg6Sync::hasta($d('2026-11-01'), $d('2026-12-01'))) === '2026-11-30');
check('mes en curso: hasta ayer', $fmt(Tg6Sync::hasta($d('2026-12-01'), $d('2026-12-03'))) === '2026-12-02');
check('mes en curso, día 2: hasta el día 1', $fmt(Tg6Sync::hasta($d('2026-12-01'), $d('2026-12-02'))) === '2026-12-01');
check('mes en curso, día 1: no hay días cerrados', Tg6Sync::hasta($d('2026-12-01'), $d('2026-12-01')) === null);
check('mes en curso, último día: hasta ayer', $fmt(Tg6Sync::hasta($d('2026-12-01'), $d('2026-12-31'))) === '2026-12-30');
check('mes futuro: no se sincroniza', Tg6Sync::hasta($d('2027-01-01'), $d('2026-12-03')) === null);
check('acepta cualquier día del mes como "mes"', $fmt(Tg6Sync::hasta($d('2026-12-17'), $d('2026-12-03'))) === '2026-12-02');
check('año nuevo: enero en curso el día 1 no tiene días cerrados', Tg6Sync::hasta($d('2027-01-01'), $d('2027-01-01')) === null);

// --- meses que sincroniza la tarea nocturna ---
$meses = static fn (string $hoy): string => implode(',', array_map(static fn ($m) => $m->format('Y-m'), Tg6Sync::mesesNocturnos($d($hoy))));
check('noche: día 1 solo cierra el mes anterior (el actual aún no tiene días cerrados)', $meses('2026-12-01') === '2026-11');
check('noche: días 2 y 3 repasan el mes anterior y siguen con el actual', $meses('2026-12-02') === '2026-11,2026-12' && $meses('2026-12-03') === '2026-11,2026-12');
check('noche: del día 4 en adelante solo el mes en curso', $meses('2026-12-04') === '2026-12' && $meses('2026-12-31') === '2026-12');
check('noche: enero repasa diciembre del año anterior', $meses('2027-01-02') === '2026-12,2027-01');
check('noche: el mes anterior sale primero (se cierra antes que el actual)', $meses('2026-03-03') === '2026-02,2026-03');

exit($GLOBALS['failures'] ? 1 : 0);
