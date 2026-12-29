<?php
// Uso: php tests/ComprobantePagoParserTest.php
require __DIR__ . '/../_assets/classes/ComprobantePagoParser.class.php';

$fallos = 0;
function igual(string $caso, $esperado, $real): void
{
    global $fallos;
    if ($esperado === $real) return;
    $fallos++;
    echo "FALLA {$caso}: esperado " . var_export($esperado, true) . ', obtenido ' . var_export($real, true) . "\n";
}

// Banorte "Reporte Traspasos SPEI": texto tal como lo entrega smalot/pdfparser
// (parte palabras, ej. "NOR TE"). Datos ficticios.
$traspasos = implode("\n", [
    'Reporte Traspasos SPEI',
    'BANCO MERCANTIL DEL NOR TE S.A.',
    "Cuenta/ CLABE Ordenante\t0123456789",
    "Nombre del Ordenante\tEMPRESA DE PRUEBA SA DE CV",
    "RFC o CURP del Ordenante\tAAA010101AAA",
    "Nombre del Beneficiario\tPROVEEDOR DE PRUEBA S.A. DE C.V.",
    "Cuenta/ CLABE Beneficiario\t014180000000000001",
    "RFC Beneficiario\tBBB010101BBB",
    "Importe a Transferir\t$1,450.29",
    "Fecha Aplicación\t29/dic./2026",
    "Clave de Rastreo\t8846APR1000000000000000001",
]);

$r = ComprobantePagoParser::parseTexto($traspasos);
igual('traspasos banco', 'Banorte', $r['banco']);
igual('traspasos ok', true, $r['raw_ok']);
igual('traspasos rfc ordenante', 'AAA010101AAA', $r['rfc_ordenante']);
igual('traspasos rfc beneficiario', 'BBB010101BBB', $r['rfc_beneficiario']);
igual('traspasos cuenta cargo', '0123456789', $r['cuenta_cargo']);
igual('traspasos cuenta abono', '014180000000000001', $r['cuenta_abono']);
igual('traspasos importe', 1450.29, $r['importe']);
igual('traspasos fecha', '29/12/2026', $r['fecha']);
igual('traspasos referencia', '8846APR1000000000000000001', $r['referencia']);

// Formato que ya se soportaba: no debe cambiar.
$transferencia = implode("\n", [
    'Reporte de Transferencia a Nacionales SPEI',
    "RFC o CURP del Ordenante\tAAA010101AAA",
    "Cuenta/CLABE/Celular\t014180000000000002",
    "Importe a Transferir\t$100.00",
    "Fecha Aplicación\t05/01/2026",
]);
$r = ComprobantePagoParser::parseTexto($transferencia);
igual('transferencia banco', 'Banorte', $r['banco']);
igual('transferencia cuenta abono', '014180000000000002', $r['cuenta_abono']);
igual('transferencia fecha', '05/01/2026', $r['fecha']);

echo $fallos ? "{$fallos} fallo(s)\n" : "OK\n";
exit($fallos ? 1 : 0);
