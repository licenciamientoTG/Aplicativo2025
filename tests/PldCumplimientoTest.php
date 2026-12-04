<?php
declare(strict_types=1);

/**
 * Lógica pura del módulo Cumplimiento LFPIORPI (sin BD ni disco):
 *
 *     php tests/PldCumplimientoTest.php
 */
require __DIR__ . '/support.php';
require __DIR__ . '/../_assets/classes/PldCumplimiento.class.php';

// --- Umbral y fechas ---------------------------------------------------------
check('umbral 2026 = 75,664.95', PldCumplimiento::umbralPesos(117.31) === 75664.95);
check('umbral 2025 = 72,975.30', PldCumplimiento::umbralPesos(113.14) === 72975.30);

$r = PldCumplimiento::rangoMes('2026-02');
check('rangoMes feb 2026', $r['desde'] === '2026-02-01' && $r['hasta'] === '2026-02-28');
check('rangoMes bisiesto', PldCumplimiento::rangoMes('2028-02')['hasta'] === '2028-02-29');
check('rangoMes 2026-13 inválido', throws(fn() => PldCumplimiento::rangoMes('2026-13')));
check('rangoMes 2026-2 inválido', throws(fn() => PldCumplimiento::rangoMes('2026-2')));
check('rangoMes vacío inválido', throws(fn() => PldCumplimiento::rangoMes('')));

check('limiteAviso nov => 17 dic', PldCumplimiento::limiteAviso('2026-11') === '2026-12-17');
check('limiteAviso dic => 17 ene', PldCumplimiento::limiteAviso('2026-12') === '2027-01-17');

// --- RFC ---------------------------------------------------------------------
check('normalizarRfc', PldCumplimiento::normalizarRfc(' hce 190101ab1 ') === 'HCE190101AB1');
check('moral 12', PldCumplimiento::tipoPersonaPorRfc('TRA150709IB0') === 'moral');
check('fisica 13', PldCumplimiento::tipoPersonaPorRfc('VIRM700522JZ8') === 'fisica');
check('genérico nacional => otro', PldCumplimiento::tipoPersonaPorRfc('XAXX010101000') === 'otro');
check('genérico 001 => otro', PldCumplimiento::tipoPersonaPorRfc('XAXX010101001') === 'otro');
check('extranjero => otro', PldCumplimiento::tipoPersonaPorRfc('XEXX010101000') === 'otro');
check('longitud rara => otro', PldCumplimiento::tipoPersonaPorRfc('ABC') === 'otro');
check('rfcGenerico XAXX', PldCumplimiento::rfcGenerico('xaxx010101000') === true);
check('rfcGenerico normal no', PldCumplimiento::rfcGenerico('TRA150709IB0') === false);

// --- Agrupar operaciones -----------------------------------------------------
$umbral = 75664.95;
$op = fn(string $rfc, int $cod, string $cli, string $fecha, int $nro, float $monto) => [
    'rfc' => $rfc, 'codcli' => $cod, 'cliente' => $cli, 'fecha' => $fecha,
    'codgas' => 1, 'tip' => 'A', 'nro' => $nro, 'uuid' => "U$nro", 'monto' => $monto,
];

// Review Focus 1: exactamente el umbral entra, un centavo menos no
$g = PldCumplimiento::agruparOperaciones([
    $op('TRA150709IB0', 1, 'TRA', '2026-11-05', 1, 75664.95),
    $op('VIRM700522JZ8', 2, 'VIRM', '2026-11-05', 2, 75664.94),
], $umbral);
check('monto == umbral entra', count($g) === 1 && $g[0]['rfc'] === 'TRA150709IB0');

// Review Focus 2: mismo RFC con distinta escritura y dos cuentas => una fila
$g = PldCumplimiento::agruparOperaciones([
    $op(' hce190101ab1 ', 10, 'HUMO Z', '2026-11-03', 5, 100000.00),
    $op('HCE190101AB1', 11, 'HUMO D', '2026-11-20', 6, 80000.00),
], $umbral);
check('mismo RFC => una fila', count($g) === 1);
check('dos cuentas', $g[0]['cuentas'] === [10, 11]);
check('n_ops 2', $g[0]['n_ops'] === 2);
check('suma 180000', $g[0]['suma'] === 180000.00);
check('mayor 100000', $g[0]['mayor'] === 100000.00);
check('razón social = operación más reciente', $g[0]['razon_social'] === 'HUMO D');
check('RFC normalizado', $g[0]['rfc'] === 'HCE190101AB1');
check('operaciones listadas', count($g[0]['operaciones']) === 2);

// Orden por mayor desc
$g = PldCumplimiento::agruparOperaciones([
    $op('TRA150709IB0', 1, 'A', '2026-11-05', 1, 80000.00),
    $op('VIRM700522JZ8', 2, 'B', '2026-11-05', 2, 90000.00),
], $umbral);
check('ordenado por mayor desc', $g[0]['rfc'] === 'VIRM700522JZ8');

// Cuentas de prueba excluidas; genérico se marca
$g = PldCumplimiento::agruparOperaciones([
    $op('XAXX010101001', 402300001, 'PRUEBA', '2026-11-05', 1, 500000.00),
    $op('XAXX010101001', 402300002, 'PRUEBA2', '2026-11-05', 2, 500000.00),
    $op('XAXX010101000', 777, 'MOSTRADOR', '2026-11-06', 3, 100000.00),
], $umbral);
check('codcli de prueba excluidos', count($g) === 1 && $g[0]['rfc'] === 'XAXX010101000');
check('RFC genérico marcado', $g[0]['rfc_generico'] === true);
check('sin operaciones => vacío', PldCumplimiento::agruparOperaciones([], $umbral) === []);

// --- Estado del expediente ---------------------------------------------------
$hoy = new DateTimeImmutable('2026-12-03');
$catalogo = [
    ['codigo' => 'acta_constitutiva', 'nombre' => 'Acta', 'aplica_a' => 'moral', 'obligatorio' => 1],
    ['codigo' => 'cedula_fiscal', 'nombre' => 'Cédula', 'aplica_a' => 'moral', 'obligatorio' => 1],
    ['codigo' => 'comprobante_domicilio', 'nombre' => 'Domicilio', 'aplica_a' => 'moral', 'obligatorio' => 1],
    ['codigo' => 'poderes', 'nombre' => 'Poderes', 'aplica_a' => 'moral', 'obligatorio' => 1],
    ['codigo' => 'identificacion_representante', 'nombre' => 'ID rep.', 'aplica_a' => 'moral', 'obligatorio' => 1],
    ['codigo' => 'constancia_beneficiario', 'nombre' => 'Beneficiario', 'aplica_a' => 'moral', 'obligatorio' => 1],
    ['codigo' => 'identificacion', 'nombre' => 'ID', 'aplica_a' => 'fisica', 'obligatorio' => 1],
    ['codigo' => 'curp_o_cedula', 'nombre' => 'CURP', 'aplica_a' => 'fisica', 'obligatorio' => 1],
    ['codigo' => 'comprobante_domicilio', 'nombre' => 'Domicilio', 'aplica_a' => 'fisica', 'obligatorio' => 1],
    ['codigo' => 'constancia_beneficiario', 'nombre' => 'Beneficiario', 'aplica_a' => 'fisica', 'obligatorio' => 1],
];
$expMoral = [
    'tipo_persona' => 'moral', 'poderes_en_acta' => 0,
    'representante_nombre' => 'Juan Pérez', 'representante_rfc_curp' => 'PEPJ700101HDFRRN01',
    'representante_fecha_nacimiento' => '1970-01-01',
    'id_tipo' => 'INE', 'id_autoridad' => 'INE', 'id_numero' => '123456', 'id_vencimiento' => '2030-01-01',
    'actividad' => 'Transporte',
];
$docs = function (string $subido, ?array $omitir = null) {
    $codigos = ['acta_constitutiva', 'cedula_fiscal', 'comprobante_domicilio', 'poderes', 'identificacion_representante', 'constancia_beneficiario'];
    $m = [];
    foreach ($codigos as $c) {
        if ($omitir && in_array($c, $omitir, true)) continue;
        $m[$c] = ['subido_at' => $subido, 'fecha_vencimiento' => null];
    }
    return $m;
};

check('sin expediente', PldCumplimiento::estadoExpediente(null, $catalogo, [], $hoy)['estado'] === 'sin_expediente');
$e = PldCumplimiento::estadoExpediente(['tipo_persona' => 'otro'] + $expMoral, $catalogo, [], $hoy);
check('tipo otro => gestionado_fuera', $e['estado'] === 'gestionado_fuera');

$e = PldCumplimiento::estadoExpediente($expMoral, $catalogo, $docs('2026-09-03 10:00:00'), $hoy);
check('moral completa => completo', $e['estado'] === 'completo' && $e['faltan'] === [] && $e['por_actualizar'] === []);

$e = PldCumplimiento::estadoExpediente($expMoral, $catalogo, $docs('2025-12-03 00:00:00'), $hoy);
check('doc de 12 meses exactos => por_actualizar', $e['estado'] === 'por_actualizar' && in_array('acta_constitutiva', $e['por_actualizar'], true));
check('comprobante_domicilio no alerta por antigüedad', !in_array('comprobante_domicilio', $e['por_actualizar'], true));

$e = PldCumplimiento::estadoExpediente($expMoral, $catalogo, $docs('2025-12-04 00:00:00'), $hoy);
check('doc de 11 meses 29 días => completo', $e['estado'] === 'completo');

$d = $docs('2026-09-03 00:00:00', ['cedula_fiscal']);
$d['acta_constitutiva']['subido_at'] = '2025-01-01 00:00:00';
$e = PldCumplimiento::estadoExpediente($expMoral, $catalogo, $d, $hoy);
check('falta doc => incompleto aunque otro esté viejo', $e['estado'] === 'incompleto' && $e['faltan'] === ['cedula_fiscal']);

$x = $expMoral; $x['id_numero'] = '';
$e = PldCumplimiento::estadoExpediente($x, $catalogo, $docs('2026-09-03 00:00:00'), $hoy);
check('moral sin id_numero => incompleto', $e['estado'] === 'incompleto' && $e['datos_faltantes'] === ['id_numero']);

$x = $expMoral; $x['id_vencimiento'] = '2024-12-02';
$e = PldCumplimiento::estadoExpediente($x, $catalogo, $docs('2026-09-03 00:00:00'), $hoy);
check('ID vencida hace 2 años y 1 día => id_vencida e incompleto', $e['id_vencida'] === true && $e['estado'] === 'incompleto');

$x = $expMoral; $x['id_vencimiento'] = '2025-01-03';
$e = PldCumplimiento::estadoExpediente($x, $catalogo, $docs('2026-09-03 00:00:00'), $hoy);
check('ID vencida hace 1 año 11 meses => no vencida', $e['id_vencida'] === false && $e['estado'] === 'completo');

$x = $expMoral; $x['poderes_en_acta'] = 1;
$e = PldCumplimiento::estadoExpediente($x, $catalogo, $docs('2026-09-03 00:00:00', ['poderes']), $hoy);
check('poderes_en_acta => no exige poderes', $e['estado'] === 'completo');

$fisica = ['tipo_persona' => 'fisica', 'poderes_en_acta' => 0, 'actividad' => 'Transporte'];
$d = [];
foreach (['identificacion', 'curp_o_cedula', 'comprobante_domicilio', 'constancia_beneficiario'] as $c) {
    $d[$c] = ['subido_at' => '2026-10-01 00:00:00', 'fecha_vencimiento' => null];
}
$e = PldCumplimiento::estadoExpediente($fisica, $catalogo, $d, $hoy);
check('física sin datos de representante => completo', $e['estado'] === 'completo' && $e['datos_faltantes'] === []);

$e = PldCumplimiento::estadoExpediente($expMoral, $catalogo, [], $hoy);
check('moral sin docs => incompleto con todos faltantes', $e['estado'] === 'incompleto' && count($e['faltan']) === 6);

finish();
