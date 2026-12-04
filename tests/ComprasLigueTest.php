<?php
declare(strict_types=1);

/**
 * Planeador del ligue remisión <-> factura (qué remisión va a qué factura), sin base de datos:
 *
 *     php tests/ComprasLigueTest.php
 */
require __DIR__ . '/support.php';
require __DIR__ . '/../_assets/classes/ComprasRemisionCruce.class.php';
require __DIR__ . '/../_assets/classes/ComprasLigue.class.php';

const TESORO   = 'TMS1611162N5';
const MGC      = 'MME141110IJ9';
const PETROTAL = 'PET180213L66';

function fact(array $o): array
{
    return $o + [
        'uuid' => 'AAA', 'fecha' => '2026-11-28', 'proveedor_rfc' => TESORO, 'remision' => null,
        'no_pedido' => null, 'est_codgas' => 7, 'origen' => 'factura',
    ];
}

function rem(array $o): array
{
    return $o + [
        'id' => 1, 'codgas' => 7, 'tipo' => 'carta_porte_pemex', 'estado' => 'leida', 'bol' => null,
        'bol_candidatos' => '', 'bol_asunto' => null, 'pedido' => null, 'remision_rp' => null,
        'placas' => null, 'transportista' => null, 'correo_fecha' => '2026-11-30 10:00:00', 'ruta' => 'x',
        'uuid_factura' => null, 'liga_origen' => null,
    ];
}

function ids(array $plan): array
{
    $v = array_map(fn($l) => $l['remision_id'], $plan['ligar']);
    sort($v);
    return $v;
}

// ---- Ligue básico
$p = ComprasLigue::planear([fact(['remision' => '1267929'])], [rem(['id' => 1, 'bol' => '1267929'])]);
check('libre liga a la factura por BOL (Tesoro)', $p['ligar'] === [['uuid' => 'AAA', 'remision_id' => 1, 'origen' => 'exacta']]);

$p = ComprasLigue::planear([fact(['remision' => '1267929'])], [
    rem(['id' => 1, 'bol' => '1267929']),
    rem(['id' => 2, 'bol' => '1267929', 'tipo' => 'remision_proveedor']),
]);
check('carta porte y remisión con el mismo BOL ligan las dos', ids($p) === [1, 2]);

// ---- Lo ya ligado o manual no se toca
$p = ComprasLigue::planear([fact(['remision' => '1267929'])], [rem(['id' => 1, 'bol' => '1267929', 'uuid_factura' => 'ZZZ', 'liga_origen' => 'exacta'])]);
check('remisión ya ligada (uuid_factura) no se toca', $p['ligar'] === [] && $p['disputadas'] === []);

$p = ComprasLigue::planear([fact(['remision' => '1267929'])], [rem(['id' => 1, 'bol' => '1267929', 'liga_origen' => 'manual_sin'])]);
check('liga_origen manual_sin no se toca', $p['ligar'] === []);

$p = ComprasLigue::planear([fact(['remision' => '1267929'])], [rem(['id' => 1, 'bol' => '1267929', 'liga_origen' => 'manual'])]);
check('liga_origen manual (sin uuid) no se toca', $p['ligar'] === []);

$p = ComprasLigue::planear([fact(['remision' => '1267929'])], [
    rem(['id' => 1, 'bol' => '5555555', 'uuid_factura' => 'AAA', 'liga_origen' => 'manual']),
    rem(['id' => 2, 'bol' => '1267929']),
]);
check('factura con ligue manual no recibe automáticas', $p['ligar'] === []);

$p = ComprasLigue::planear([fact(['remision' => '1267929'])], [
    rem(['id' => 1, 'bol' => '1267929', 'uuid_factura' => 'AAA', 'liga_origen' => 'exacta']),
    rem(['id' => 2, 'bol' => '1267929', 'tipo' => 'remision_proveedor']),
]);
check('factura con ligue automático previo recibe la libre nueva', ids($p) === [2]);

$p = ComprasLigue::planear([fact(['remision' => '1267929'])], [
    rem(['id' => 1, 'bol' => '1267929', 'uuid_factura' => 'AAA', 'liga_origen' => 'exacta']),
    rem(['id' => 2, 'bol' => '7777777', 'bol_candidatos' => '1267929,7777777']),
]);
check('ligue previo con otro BOL: la libre distinta no se agrega (no se adivina)', $p['ligar'] === []);

// ---- Estación y ventana
$p = ComprasLigue::planear([fact(['remision' => '1267929'])], [rem(['id' => 1, 'bol' => '1267929', 'codgas' => 9])]);
check('otra estación no liga', $p['ligar'] === []);

$p = ComprasLigue::planear([fact(['remision' => '1267929'])], [rem(['id' => 1, 'bol' => '1267929', 'correo_fecha' => '2026-12-30 10:00:00'])]);
check('correo muy posterior a la factura no liga', $p['ligar'] === []);

$p = ComprasLigue::planear([fact(['remision' => '1267929'])], [rem(['id' => 1, 'bol' => '1267929', 'correo_fecha' => '2026-11-10 10:00:00'])]);
check('correo muy anterior a la factura no liga', $p['ligar'] === []);

$p = ComprasLigue::planear([fact(['remision' => '1267929'])], [rem(['id' => 1, 'bol' => '1267929', 'correo_fecha' => '2026-11-21 00:00:00'])]);
check('correo justo 7 días antes liga (borde de la ventana)', ids($p) === [1]);

$p = ComprasLigue::planear([fact(['remision' => '1267929'])], [rem(['id' => 1, 'bol' => '1267929', 'correo_fecha' => '2026-12-19 23:59:59'])]);
check('correo justo 21 días después liga (borde de la ventana)', ids($p) === [1]);

// ---- MGC
$p = ComprasLigue::planear(
    [fact(['proveedor_rfc' => MGC, 'remision' => 'RP-617-65750-30/11/2026-860042'])],
    [rem(['id' => 1, 'codgas' => 9, 'remision_rp' => '617-65750-30/11/2026-860042'])]
);
check('MGC liga por RP aunque la estación difiera', $p['ligar'] === [['uuid' => 'AAA', 'remision_id' => 1, 'origen' => 'rp']]);

$p = ComprasLigue::planear(
    [fact(['proveedor_rfc' => MGC, 'remision' => 'RP-612-65750-21/11/2026-1267929'])],
    [rem(['id' => 1, 'bol' => '1267929'])]
);
check('MGC liga por consecutivo del RP = BOL (rp_bol)', $p['ligar'] === [['uuid' => 'AAA', 'remision_id' => 1, 'origen' => 'rp_bol']]);

$p = ComprasLigue::planear([fact(['proveedor_rfc' => PETROTAL, 'remision' => 'H/22730/COM/2019'])], [rem(['id' => 1, 'bol' => '1267929'])]);
check('Petrotal no liga', $p['ligar'] === []);

// ---- Disputas y ambigüedad
$p = ComprasLigue::planear(
    [fact(['uuid' => 'AAA', 'remision' => '1267929']), fact(['uuid' => 'BBB', 'remision' => '1267929'])],
    [rem(['id' => 1, 'bol' => '1267929'])]
);
check('dos facturas reclaman la misma remisión: no se liga y queda disputada', $p['ligar'] === [] && $p['disputadas'] === [1]);

$p = ComprasLigue::planear(
    [fact(['uuid' => 'AAA', 'remision' => '1267929']), fact(['uuid' => 'BBB', 'remision' => '8888888'])],
    [rem(['id' => 1, 'bol' => '1267929']), rem(['id' => 2, 'bol' => '8888888'])]
);
check('facturas distintas con remisiones distintas: cada una la suya', $p['disputadas'] === [] && count($p['ligar']) === 2);

$p = ComprasLigue::planear([fact(['remision' => '1267929'])], [
    rem(['id' => 1, 'bol' => '1267929', 'bol_candidatos' => '1267929,7777777']),
    rem(['id' => 2, 'bol' => '7777777', 'bol_candidatos' => '1267929,7777777', 'tipo' => 'remision_proveedor']),
]);
// BOL exacto manda sobre el candidato: solo la 1 liga (la 2 solo lista el BOL como candidato)
check('BOL primario exacto manda sobre candidatos', ids($p) === [1]);

$p = ComprasLigue::planear([fact(['proveedor_rfc' => MGC, 'remision' => 'RP-612-65750-21/11/2026-1267929'])], [
    rem(['id' => 1, 'bol' => '1267929']),
    rem(['id' => 2, 'bol' => '1267929', 'correo_fecha' => '2026-11-25 10:00:00']),
    rem(['id' => 3, 'bol' => '1267929']),
]);
check('mismo BOL repetido en tres documentos: ligan los tres (una remisión)', ids($p) === [1, 2, 3]);

$p = ComprasLigue::planear(
    [fact(['proveedor_rfc' => MGC, 'no_pedido' => '4513001'])],
    [rem(['id' => 1, 'bol' => '1111111', 'pedido' => '4513001']), rem(['id' => 2, 'bol' => '2222222', 'pedido' => '4513001'])]
);
check('varias candidatas: no liga y las marca', $p['ligar'] === [] && $p['varias'] === [1, 2]);

$p = ComprasLigue::planear([fact(['remision' => '1267929'])], [rem(['id' => 1, 'bol' => '1267929', 'liga_origen' => 'varias'])]);
check("remisión con liga_origen 'varias' sigue siendo candidata libre", ids($p) === [1]);

$p = ComprasLigue::planear([fact(['remision' => '1267929'])], [rem(['id' => 1, 'bol' => '1267929', 'liga_origen' => 'disputada'])]);
check("remisión con liga_origen 'disputada' sigue siendo candidata libre", ids($p) === [1]);

// ---- Resumen
$p = ComprasLigue::planear(
    [fact(['uuid' => 'AAA', 'remision' => '1267929']), fact(['uuid' => 'BBB', 'remision' => '8888888'])],
    [rem(['id' => 1, 'bol' => '1267929', 'tipo' => 'carta_porte_pemex']), rem(['id' => 2, 'bol' => '1267929', 'tipo' => 'remision_proveedor']), rem(['id' => 3, 'bol' => '8888888'])]
);
check('resumen cuenta facturas y remisiones ligadas',
    $p['resumen'] === ['facturas_ligadas' => 2, 'remisiones_ligadas' => 3, 'varias' => 0, 'disputadas' => 0]);

// ---- Facturas que no son del registro de combustible
$p = ComprasLigue::planear([fact(['origen' => 'recepcion', 'remision' => '1267929'])], [rem(['id' => 1, 'bol' => '1267929'])]);
check('solo se ligan facturas con origen factura', $p['ligar'] === []);
$p = ComprasLigue::planear([fact(['uuid' => '', 'remision' => '1267929'])], [rem(['id' => 1, 'bol' => '1267929'])]);
check('factura sin uuid no liga', $p['ligar'] === []);
$p = ComprasLigue::planear([], []);
check('sin datos: plan vacío', $p['ligar'] === [] && $p['varias'] === [] && $p['disputadas'] === []);

// ---- causa() para el panel
check('causa: manual_sin gana', ComprasLigue::causa(rem(['liga_origen' => 'manual_sin', 'estado' => 'sin_leer'])) === 'manual_sin');
check('causa: disputada', ComprasLigue::causa(rem(['liga_origen' => 'disputada'])) === 'disputada');
check('causa: varias', ComprasLigue::causa(rem(['liga_origen' => 'varias'])) === 'varias');
check('causa: sin_leer', ComprasLigue::causa(rem(['estado' => 'sin_leer'])) === 'sin_leer');
check('causa: por_revisar', ComprasLigue::causa(rem(['estado' => 'por_revisar'])) === 'por_revisar');
check('causa: otro documento', ComprasLigue::causa(rem(['tipo' => 'otro'])) === 'otro_documento');
check('causa: tipo vacío es otro documento', ComprasLigue::causa(rem(['tipo' => ''])) === 'otro_documento');
check('causa: leída con tipo válido sin factura', ComprasLigue::causa(rem([])) === 'sin_factura');

// ---- estadoSinLigue(): estado de una factura sin remisión ligada
check('estadoSinLigue: Petrotal es no_aplica', ComprasLigue::estadoSinLigue(fact(['proveedor_rfc' => PETROTAL])) === 'no_aplica');
check('estadoSinLigue: sin BOL es sin_llave', ComprasLigue::estadoSinLigue(fact(['remision' => null])) === 'sin_llave');
check('estadoSinLigue: con BOL es ninguna', ComprasLigue::estadoSinLigue(fact(['remision' => '1267929'])) === 'ninguna');

// ---- Rendimiento: 3,000 facturas x 6,000 remisiones deben planearse en pocos segundos
$fs = [];
$rs = [];
for ($i = 1; $i <= 3000; $i++) {
    $fs[] = fact(['uuid' => 'U' . $i, 'remision' => (string)(1000000 + $i), 'est_codgas' => 1 + ($i % 40)]);
    $rs[] = rem(['id' => $i, 'bol' => (string)(1000000 + $i), 'codgas' => 1 + ($i % 40)]);
    $rs[] = rem(['id' => 10000 + $i, 'bol' => (string)(2000000 + $i), 'codgas' => 1 + ($i % 40)]);
}
$t = microtime(true);
$p = ComprasLigue::planear($fs, $rs);
check('3,000 facturas ligan sin recorrer todo contra todo (< 3 s)', count($p['ligar']) === 3000 && (microtime(true) - $t) < 3.0);

finish();
