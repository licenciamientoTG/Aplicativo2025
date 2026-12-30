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
check('Ñ cuenta como 1 carácter: moral de 12', PldCumplimiento::tipoPersonaPorRfc('muñ800101ab1') === 'moral');
check('Ñ cuenta como 1 carácter: física de 13', PldCumplimiento::tipoPersonaPorRfc('MUÑO800101AB1') === 'fisica');
check('normalizarRfc pasa la ñ a mayúscula', PldCumplimiento::normalizarRfc(' muñ800101ab1 ') === 'MUÑ800101AB1');
check('rfcValido: 12 y 13 caracteres, con & y Ñ', PldCumplimiento::rfcValido('A&B010101AB1') && PldCumplimiento::rfcValido('MUÑO800101AB1') && PldCumplimiento::rfcValido('TRA150709IB0'));
check('rfcValido: vacío, 11, guiones y espacios internos no', !PldCumplimiento::rfcValido('') && !PldCumplimiento::rfcValido('ABC01010AB1') && !PldCumplimiento::rfcValido('ABC-010101-AB1'));
check('longitud rara => otro', PldCumplimiento::tipoPersonaPorRfc('ABC') === 'otro');
check('rfcGenerico XAXX', PldCumplimiento::rfcGenerico('xaxx010101000') === true);
check('rfcGenerico normal no', PldCumplimiento::rfcGenerico('TRA150709IB0') === false);

// --- Agrupar operaciones -----------------------------------------------------
$umbral = 75664.95;
$op = fn(string $rfc, int $cod, string $cli, string $fecha, int $nro, float $monto) => [
    'rfc' => $rfc, 'codcli' => $cod, 'cliente' => $cli, 'fecha' => $fecha,
    'codgas' => 1, 'tip' => 'A', 'nro' => $nro, 'uuid' => "U$nro", 'subtotal' => $monto, 'monto' => $monto,
];

// El umbral se mide SIN IVA: 81,000 con IVA (75,000 sin IVA) no entra; 81,718.15 (75,664.95 sin IVA) sí
$conIva = fn(float $sub, float $total) => array_merge($op('TRA150709IB0', 1, 'TRA', '2026-11-05', 1, $total), ['subtotal' => $sub]);
check('con IVA arriba pero subtotal abajo no entra', PldCumplimiento::agruparOperaciones([$conIva(75000.00, 81000.00)], $umbral) === []);
$g = PldCumplimiento::agruparOperaciones([$conIva(75664.95, 81718.15)], $umbral);
check('subtotal == umbral entra y reporta el total con IVA', count($g) === 1 && $g[0]['mayor'] === 81718.15);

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
// RFC vacío o mal formado: no se mezclan clientes distintos; cada cuenta es su propia fila marcada rfc_valido=false
$g = PldCumplimiento::agruparOperaciones([
    $op('', 31, 'SIN RFC UNO', '2026-11-05', 1, 90000.00),
    $op('  ', 32, 'SIN RFC DOS', '2026-11-06', 2, 95000.00),
    $op('ABC-010101-AB1', 33, 'GUIONES', '2026-11-07', 3, 80000.00),
    $op('TRA150709IB0', 34, 'BUENO', '2026-11-08', 4, 85000.00),
], $umbral);
check('RFC inválido: una fila por cuenta (3) + 1 válida', count($g) === 4);
$inval = array_values(array_filter($g, fn($f) => !$f['rfc_valido']));
check('3 filas con rfc_valido=false', count($inval) === 3);
check('cada inválida lleva su única cuenta', array_map(fn($f) => $f['cuentas'], $inval) === [[32], [31], [33]] || count(array_unique(array_merge(...array_map(fn($f) => $f['cuentas'], $inval)))) === 3);
check('la válida conserva rfc_valido=true', array_values(array_filter($g, fn($f) => $f['rfc_valido']))[0]['rfc'] === 'TRA150709IB0');
check('genérico sigue siendo válido (se marca, no se descarta)', PldCumplimiento::agruparOperaciones([$op('XAXX010101000', 5, 'M', '2026-11-06', 3, 100000.00)], $umbral)[0]['rfc_valido'] === true);
check('sin operaciones => vacío', PldCumplimiento::agruparOperaciones([], $umbral) === []);

// --- Matriz anual --------------------------------------------------------------
$umbrales = array_fill(1, 12, 75664.95);
$umbrales[1] = 72975.30;
$a = fn(int $emp, string $fecha, float $sub, float $total, string $rfc = 'TRA150709IB0') =>
    ['codemp' => $emp, 'entidad' => "E$emp", 'subtotal' => $sub] + $op($rfc, 1, 'TRA', $fecha, 1, $total);
$y = PldCumplimiento::resumenAnual([
    $a(1, '2026-01-05', 74000.00, 79920.00),
    $a(1, '2026-03-05', 40000.00, 43200.00),
    $a(1, '2026-03-06', 40000.00, 43200.00),
    $a(1, '2026-04-06', 80000.00, 86400.00),
    $a(2, '2026-04-06', 1000.00, 1080.00),
], $umbrales);
check('anual: una fila por razón social y cliente', count($y) === 2 && $y[0]['codemp'] === 1);
check('anual: depósitos y eventos por mes', $y[0]['dep'][2] === 86400.00 && $y[0]['ev'][2] === 2 && $y[0]['eventos'] === 4);
check('anual: la suma del mes genera aviso; el umbral es el de cada mes', array_column($y[0]['avisos'], 'mes') === [1, 3, 4]);
check('anual: el aviso lleva todas las operaciones del mes, total con IVA', $y[0]['avisos'][1]['n_ops'] === 2 && $y[0]['avisos'][1]['total'] === 86400.00 && $y[0]['avisos'][1]['subtotal'] === 80000.00);
check('anual: si la suma no llega no hay aviso', $y[1]['avisos'] === []);
$dos = [$a(1, '2026-11-05', 40000.00, 43200.00), $a(1, '2026-11-06', 40000.00, 43200.00)];
$g = PldCumplimiento::agruparOperaciones($dos, 75664.95);
check('mes: dos operaciones que sumadas llegan entran', count($g) === 1 && $g[0]['n_ops'] === 2 && $g[0]['suma'] === 86400.00);
check('mes: no se suman razones sociales distintas', PldCumplimiento::agruparOperaciones([$dos[0], $a(2, '2026-11-06', 40000.00, 43200.00)], 75664.95) === []);
check('estatus del aviso', PldCumplimiento::estatusAviso(null) === 'pendiente'
    && PldCumplimiento::estatusAviso(['fecha_envio' => '2026-05-01']) === 'enviado'
    && PldCumplimiento::estatusAviso(['fecha_envio' => '2026-05-01', 'folio_acuse' => 'X']) === 'presentado');

// --- Umbrales por año y vigencia ----------------------------------------------
$u = array_column(PldCumplimiento::tablaUmbrales(), null, 'anio');
check('umbrales 2021-2026 como el Excel', count($u) === 6 && $u[2021]['umbral'] === 57804.90 && $u[2026]['umbral'] === 75664.95 && $u[2026]['con_iva'] === 81718.15);
check('la UMA de BD tiene prioridad', array_column(PldCumplimiento::tablaUmbrales(['2026-02-01' => 120.0]), 'uma', 'anio')[2026] === 120.0);
$hoyV = new DateTimeImmutable('2026-12-21');
$sem = fn(string $subido) => PldCumplimiento::vigenciaExpediente([['subido_at' => "$subido 10:00:00"]], $hoyV)['semaforo'];
check('semáforo de vigencia', $sem('2026-06-01') === 'vigente' && $sem('2026-01-10') === 'por_vencer' && $sem('2025-12-01') === 'vencida'
    && PldCumplimiento::vigenciaExpediente([], $hoyV)['semaforo'] === 'sin_registro');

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

// --- Importes sin IVA para el selector de la pantalla -------------------------
$opsIva = [
    ['rfc' => 'ABC010101AB1', 'codcli' => 1, 'codemp' => 2, 'entidad' => 'E', 'cliente' => 'C', 'fecha' => '2026-03-02', 'codgas' => 0, 'tip' => 3, 'nro' => 1, 'subtotal' => 100000.0, 'monto' => 108000.0],
    ['rfc' => 'ABC010101AB1', 'codcli' => 1, 'codemp' => 2, 'entidad' => 'E', 'cliente' => 'C', 'fecha' => '2026-03-09', 'codgas' => 0, 'tip' => 3, 'nro' => 2, 'subtotal' => 50000.0, 'monto' => 54000.0],
];
$g = PldCumplimiento::agruparOperaciones($opsIva, 75664.95)[0];
check('mes: suma con y sin IVA', $g['suma'] === 162000.0 && $g['suma_sub'] === 150000.0);
$f = PldCumplimiento::resumenAnual($opsIva, array_fill(1, 12, 75664.95))[0];
check('año: depósitos con y sin IVA', $f['dep'][2] === 162000.0 && $f['dep_sub'][2] === 150000.0 && $f['total_sub'] === 150000.0);

// --- CSF y domicilio en la identificación (persona física, Anexo 3) ----------
$catF = array_merge($catalogo, [['codigo' => 'constancia_situacion_fiscal', 'nombre' => 'CSF', 'aplica_a' => 'fisica', 'obligatorio' => 0]]);
$pf = ['tipo_persona' => 'fisica'];
$base = ['subido_at' => '2026-10-01 00:00:00', 'fecha_vencimiento' => null];
$dF = ['identificacion' => $base, 'constancia_beneficiario' => $base];

$e = PldCumplimiento::estadoExpediente($pf, $catF, $dF, $hoy);
check('física sin CSF: pide CURP y domicilio, no la CSF', $e['faltan'] === ['curp_o_cedula', 'comprobante_domicilio'] && $e['no_aplica'] === []);

$e = PldCumplimiento::estadoExpediente($pf, $catF, $dF + ['constancia_situacion_fiscal' => $base], $hoy);
check('con CSF vigente no se piden CURP ni domicilio', $e['estado'] === 'completo' && array_keys($e['no_aplica']) === ['curp_o_cedula', 'comprobante_domicilio']);

$e = PldCumplimiento::estadoExpediente($pf, $catF, $dF + ['constancia_situacion_fiscal' => ['fecha_vencimiento' => '2026-12-02'] + $base], $hoy);
check('CSF vencida ya no cubre', $e['faltan'] === ['curp_o_cedula', 'comprobante_domicilio']);

$e = PldCumplimiento::estadoExpediente($pf + ['domicilio_coincide_id' => 1], $catF, $dF, $hoy);
check('domicilio en la identificación: solo falta la CURP', $e['faltan'] === ['curp_o_cedula'] && array_keys($e['no_aplica']) === ['comprobante_domicilio']);

$e = PldCumplimiento::estadoExpediente($expMoral + ['domicilio_coincide_id' => 1], $catalogo, $docs('2026-09-03 00:00:00', ['comprobante_domicilio']), $hoy);
check('en moral la casilla no aplica', $e['faltan'] === ['comprobante_domicilio']);

check('sin expediente', PldCumplimiento::estadoExpediente(null, $catalogo, [], $hoy)['estado'] === 'sin_expediente');
$e = PldCumplimiento::estadoExpediente(['tipo_persona' => 'otro'] + $expMoral, $catalogo, [], $hoy);
check('tipo otro => gestionado_fuera', $e['estado'] === 'gestionado_fuera');

$e = PldCumplimiento::estadoExpediente($expMoral, $catalogo, $docs('2026-09-03 10:00:00'), $hoy);
check('moral completa => completo', $e['estado'] === 'completo' && $e['faltan'] === [] && $e['por_actualizar'] === []);

$e = PldCumplimiento::estadoExpediente($expMoral, $catalogo, $docs('2025-12-02 00:00:00'), $hoy);
check('sin fecha capturada vale 12 meses desde la subida', $e['estado'] === 'por_actualizar' && in_array('acta_constitutiva', $e['por_actualizar'], true));
check('comprobante_domicilio también vence', in_array('comprobante_domicilio', $e['por_actualizar'], true));

$e = PldCumplimiento::estadoExpediente($expMoral, $catalogo, $docs('2025-12-03 00:00:00'), $hoy);
check('el último día de vigencia sigue completo', $e['estado'] === 'completo');

$d = $docs('2026-09-03 00:00:00');
$d['acta_constitutiva']['fecha_vencimiento'] = '2026-12-02';
$e = PldCumplimiento::estadoExpediente($expMoral, $catalogo, $d, $hoy);
check('manda la fecha capturada: vencida ayer => por_actualizar', $e['estado'] === 'por_actualizar' && $e['por_actualizar'] === ['acta_constitutiva']);

$d = $docs('2020-01-01 00:00:00');
foreach ($d as &$x) { $x['fecha_vencimiento'] = '2026-12-03'; }
unset($x);
$e = PldCumplimiento::estadoExpediente($expMoral, $catalogo, $d, $hoy);
check('fecha capturada vigente aunque la subida sea vieja', $e['estado'] === 'completo');

$v = PldCumplimiento::vigenciaExpediente([
    ['subido_at' => '2026-11-01 10:00:00', 'fecha_vencimiento' => '2027-11-01'],
    ['subido_at' => '2026-12-01 10:00:00', 'fecha_vencimiento' => '2026-12-10'],
], $hoy);
check('próxima = el documento que vence primero', $v['ultima'] === '2026-12-01' && $v['proxima'] === '2026-12-10' && $v['dias'] === 7 && $v['semaforo'] === 'por_vencer');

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

// Identificación vencida detectada por la fecha de vencimiento del documento (también personas físicas)
$d = [];
foreach (['identificacion', 'curp_o_cedula', 'comprobante_domicilio', 'constancia_beneficiario'] as $c) {
    $d[$c] = ['subido_at' => '2026-10-01 00:00:00', 'fecha_vencimiento' => null];
}
$d['identificacion']['fecha_vencimiento'] = '2022-05-01';
$e = PldCumplimiento::estadoExpediente($fisica, $catalogo, $d, $hoy);
check('física con INE vencida en 2022 => id_vencida e incompleto', $e['id_vencida'] === true && $e['estado'] === 'incompleto');
$d['identificacion']['fecha_vencimiento'] = '2026-01-01';
$e = PldCumplimiento::estadoExpediente($fisica, $catalogo, $d, $hoy);
check('física con INE vencida hace 11 meses => por_actualizar, aún no incompleto', $e['id_vencida'] === false && $e['estado'] === 'por_actualizar');
$d2 = $docs('2026-09-03 00:00:00');
$d2['identificacion_representante']['fecha_vencimiento'] = '2020-01-01';
$e = PldCumplimiento::estadoExpediente($expMoral, $catalogo, $d2, $hoy);
check('moral con ID del representante vencida en el documento => id_vencida', $e['id_vencida'] === true && $e['estado'] === 'incompleto');
// Datos de moral que quedaron en un expediente que ahora es física no cuentan
$fisicaConResto = $fisica + ['id_vencimiento' => '2019-01-01'];
$d3 = [];
foreach (['identificacion', 'curp_o_cedula', 'comprobante_domicilio', 'constancia_beneficiario'] as $c) {
    $d3[$c] = ['subido_at' => '2026-10-01 00:00:00', 'fecha_vencimiento' => null];
}
$e = PldCumplimiento::estadoExpediente($fisicaConResto, $catalogo, $d3, $hoy);
check('física: id_vencimiento sobrante de cuando era moral no cuenta', $e['id_vencida'] === false && $e['estado'] === 'completo');

$e = PldCumplimiento::estadoExpediente($expMoral, $catalogo, [], $hoy);
check('moral sin docs => incompleto con todos faltantes', $e['estado'] === 'incompleto' && count($e['faltan']) === 6);

// Datos de liquidación (plantilla SPPLD)
$hoy2 = new DateTimeImmutable('2026-12-22');
$pago = ['fecha_pago' => '2026-01-07', 'instrumento' => '8', 'moneda' => '1', 'monto' => '200000.00'];
$r = PldCumplimiento::validarLiquidacion([$pago], $hoy2);
check('liquidación: normaliza claves y monto', $r === [['fecha_pago' => '2026-01-07', 'instrumento' => 8, 'moneda' => 1, 'monto' => 200000.0]]);
check('liquidación: lista vacía borra la captura', PldCumplimiento::validarLiquidacion([], $hoy2) === []);
foreach (['fecha futura' => ['fecha_pago' => '2026-12-23'], 'fecha imposible' => ['fecha_pago' => '2026-02-30'],
          'sin instrumento' => ['instrumento' => ''], 'instrumento fuera de catálogo' => ['instrumento' => '15'],
          'moneda fuera de catálogo' => ['moneda' => '999'], 'monto cero' => ['monto' => '0']] as $nombre => $cambio) {
    $fallo = false;
    try {
        PldCumplimiento::validarLiquidacion([array_merge($pago, $cambio)], $hoy2);
    } catch (InvalidArgumentException $e) {
        $fallo = true;
    }
    check("liquidación: rechaza $nombre", $fallo);
}

// Tipo de persona: ControlGas, luego expediente en TG, luego RFC
$t = fn($rfc, $reg, $exp) => array_values(PldCumplimiento::tipoPersona($rfc, $reg, $exp));
check('persona: régimen de ControlGas manda', $t('TRA150709IB0', '601', null) === ['moral', 'cg', '']);
check('persona: 626 se resuelve con el RFC', $t('LOLA750925NB6', '626', null) === ['fisica', 'cg', '']);
check('persona: sin régimen usa el expediente de TG', $t('TRA150709IB0', '', 'moral') === ['moral', 'tg', '']);
check('persona: sin régimen ni expediente, por RFC', $t('TRA150709IB0', null, null) === ['moral', 'rfc', '']);
check('persona: régimen contrario al RFC avisa', PldCumplimiento::tipoPersona('TRA150709IB0', '612', null)['nota'] !== '');
check('persona: derecho público del expediente se respeta', $t('TRA150709IB0', '603', 'derecho_publico') === ['derecho_publico', 'tg', '']);
check('persona: RFC genérico sin dato', $t('XAXX010101000', '616', null) === ['', '', '']);

finish();
