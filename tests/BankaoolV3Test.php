<?php
declare(strict_types=1);

/**
 * Layout v3 de Bankaool (.xls BIFF2 sin encabezados, con la cuenta dentro):
 *
 *     php tests/BankaoolV3Test.php
 *
 * Usa un .xls sintético armado aquí mismo; si existe el archivo real
 * (Descargas\VILLA1.xls) además lo verifica de punta a punta.
 */
require __DIR__ . '/support.php';
if (!class_exists('Model')) { class Model {} }
require __DIR__ . '/../_assets/models/MovimientosBancariosModel.php';

/** Registro BIFF2: tipo, longitud y datos. */
function rec(int $tipo, string $datos): string { return pack('vv', $tipo, strlen($datos)) . $datos; }
function num(int $f, int $c, float $v): string { return rec(3, pack('vv', $f, $c) . "\0\0\0" . pack('e', $v)); }
function lab(int $f, int $c, string $t): string
{
    $t = mb_convert_encoding($t, 'Windows-1252', 'UTF-8');
    return rec(4, pack('vv', $f, $c) . "\0\0\0" . chr(strlen($t)) . $t);
}

/** Fila de 37 columnas como la del export real. */
function fila_v3(int $f, int $id, string $fecha, string $dc, float $cargo, float $abono, float $saldo, string $ref, string $tipo, string $desc, string $cuenta = '02300174330'): string
{
    $out  = num($f, 0, (float)$id) . lab($f, 1, '111') . lab($f, 2, '001') . lab($f, 3, $fecha) . lab($f, 4, $dc);
    $out .= num($f, 5, max($cargo, $abono)) . lab($f, 6, $tipo) . num($f, 7, $cargo) . num($f, 8, $abono) . num($f, 9, $saldo);
    $out .= lab($f, 10, $ref) . lab($f, 11, $tipo) . num($f, 12, 0) . lab($f, 17, $desc);
    $out .= lab($f, 22, 'GASOLINERA VILLA AHUMADA, S.A. DE C.V.') . lab($f, 23, '147152023001743303') . lab($f, 26, $cuenta);
    return $out;
}

function xls(string ...$filas): string
{
    return rec(9, pack('vv', 2, 0x10)) . implode('', $filas) . rec(0x0A, '');
}

$tmp = sys_get_temp_dir() . '/bankaool_v3_' . getmypid() . '.xls';
$parse = function (string $bytes, string $cuenta = '') use ($tmp): array {
    file_put_contents($tmp, $bytes);
    return MovimientosBancariosModel::parse_bankaool_xlsx($tmp, $cuenta);
};

$ok = xls(
    fila_v3(0, 100, '03/11/2026 09:34:24.397', 'D', 121000.0, 0.0, 967.61, '17341111', 'CARGO POR SPEI', 'CARGO POR SPEI Cuenta: 072150001960794757 TRASPASOS'),
    fila_v3(1, 101, '03/11/2026 09:53:01', 'C', 0.0, 103692.71, 104660.32, '3940859', 'VENTAS ADQ', 'CREDITO 9990624-20261103'),
    fila_v3(2, 102, '03/11/2026 10:06:28.31', 'D', 100.0, 0.0, 104560.32, '274720', 'COMISION MANEJO BANCA ELECTRÓNICA', 'COMISION POR SERVICIO'),
);

// --- parseo ---
$r = $parse($ok);
check('v3: reconoce el .xls BIFF2 y devuelve 3 movimientos', count($r['movimientos']) === 3 && $r['errores'] === []);
$m = $r['movimientos'][0] ?? [];
check('v3: la cuenta sale del archivo', ($m['cuenta'] ?? '') === '02300174330');
check('v3: D => cargo, abono null', ($m['cargo'] ?? null) === 121000.0 && array_key_exists('abono', $m) && $m['abono'] === null);
check('v3: fecha y hora (sin segundos)', ($m['fecha'] ?? '') === '2026-11-03' && ($m['hora'] ?? '') === '09:34');
check('v3: referencia y saldo', ($m['referencia'] ?? '') === '17341111' && ($m['saldo'] ?? 0) === 967.61);
check('v3: contraparte de la descripción', ($m['cuenta_contraparte'] ?? '') === '072150001960794757');
check('v3: C => abono, cargo null', ($r['movimientos'][1]['abono'] ?? 0) === 103692.71 && $r['movimientos'][1]['cargo'] === null);
check('v3: acentos Windows-1252 a UTF-8', ($r['movimientos'][2]['concepto'] ?? '') === 'COMISION MANEJO BANCA ELECTRÓNICA');
check('v3: la cadena de saldos cuadra', ($r['info']['cuadra'] ?? null) === true);
check('v3: rango de fechas en info', ($r['info']['desde'] ?? '') === '2026-11-03' && ($r['info']['razon_social'] ?? '') === 'GASOLINERA VILLA AHUMADA, S.A. DE C.V.');

// --- la huella es la misma que usan v1 y v2 ---
$huella = new ReflectionMethod(MovimientosBancariosModel::class, 'huella_bankaool');
$huella->setAccessible(true);
check('v3: huella igual a la de v1/v2 (cargo con signo negativo)',
    ($m['huella'] ?? '') === $huella->invoke(null, '02300174330', '2026-11-03', '09:34', '17341111', -121000.0));

// --- cuenta elegida en el modal ---
check('v3: cuenta elegida igual a la del archivo: ok', count($parse($ok, '02300174330')['movimientos']) === 3);
$mal = $parse($ok, '00000369');
check('v3: cuenta elegida distinta se rechaza', $mal['movimientos'] === [] && str_contains($mal['errores'][0] ?? '', '02300174330'));

// --- errores ---
$rota = $parse(xls(
    fila_v3(0, 1, '03/11/2026 09:00:00', 'D', 10.0, 0.0, 90.0, 'a', 'IVA', 'x'),
    fila_v3(1, 2, '03/11/2026 09:01:00', 'C', 0.0, 5.0, 999.0, 'b', 'DEPOSITO', 'y'),
));
check('v3: avisa si la cadena de saldos no cierra', ($rota['info']['cuadra'] ?? null) === false && count($rota['errores']) === 1);
$dc = $parse(xls(fila_v3(0, 1, '03/11/2026 09:00:00', 'D', 0.0, 10.0, 90.0, 'a', 'IVA', 'x')));
check('v3: D con abono se reporta como error de fila', $dc['movimientos'] === [] && count($dc['errores']) === 1);
$otro = $parse(rec(9, pack('vv', 2, 0x10)) . lab(0, 0, 'Fecha') . lab(0, 1, 'Hora') . rec(0x0A, ''));
check('v3: un BIFF2 con otro layout no se importa', $otro['movimientos'] === [] && $otro['errores'] !== []);

// --- llave natural: ignora la fecha (3 SPEI desfasados un día contra v1) ---
$llave = new ReflectionMethod(MovimientosBancariosModel::class, 'llave_natural');
$llave->setAccessible(true);
$a = $llave->invoke(null, 'BANKAOOL', '02300174330', '2026-11-02', null, 121000.0, 0, '09:34', 967.61, '17341111');
$b = $llave->invoke(null, 'BANKAOOL', '02300174330', '2026-11-03', null, '121000.00', null, '09:34:00', '967.61', '17341111');
check('llave Bankaool: misma con fecha desfasada y formatos distintos', $a !== null && $a === $b);
check('llave Bankaool: cambia con la referencia',
    $a !== $llave->invoke(null, 'BANKAOOL', '02300174330', '2026-11-02', null, 121000.0, 0, '09:34', 967.61, '999'));
check('llave Bankaool: sin saldo (layout v2) no hay llave',
    $llave->invoke(null, 'BANKAOOL', '02300174330', '2026-11-02', null, 5.0, 0, '09:34', null, 'x') === null);
check('llave: otros bancos siguen igual (Banorte sin secuencia => null)',
    $llave->invoke(null, 'BANORTE', '1', '2026-11-02', null, 1.0, 0) === null);

// --- el archivo real, si está a la mano ---
$real = (getenv('USERPROFILE') ?: '') . '/Downloads/VILLA1.xls';
if (is_file($real)) {
    $r = MovimientosBancariosModel::parse_bankaool_xlsx($real);
    check('VILLA1.xls: 154 movimientos', count($r['movimientos']) === 154);
    check('VILLA1.xls: sin errores y cadena de saldos cuadrada', $r['errores'] === [] && $r['info']['cuadra'] === true);
    check('VILLA1.xls: cuenta 02300174330', $r['info']['cuenta'] === '02300174330');
    check('VILLA1.xls: huellas únicas', count(array_unique(array_column($r['movimientos'], 'huella'))) === 154);
    check('VILLA1.xls: del 3 al 30 de noviembre', $r['info']['desde'] === '2026-11-03' && $r['info']['hasta'] === '2026-11-30');
    check('VILLA1.xls: acentos bien', in_array('COMISION MANEJO BANCA ELECTRÓNICA', array_column($r['movimientos'], 'concepto'), true));
} else {
    echo "omitido: no está $real\n";
}

@unlink($tmp);
exit($GLOBALS['failures'] ? 1 : 0);
