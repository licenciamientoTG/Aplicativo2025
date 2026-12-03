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

exit($GLOBALS['failures'] ? 1 : 0);
