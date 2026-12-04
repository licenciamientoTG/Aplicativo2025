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
        'liga_marca' => null,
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
function lig(int $rem, string $uuid, string $origen): array
{
    return ['remision_id' => $rem, 'uuid' => $uuid, 'origen' => $origen];
}

$p = ComprasLigue::planear([fact(['remision' => '1267929'])], [rem(['id' => 1, 'bol' => '1267929'])], [lig(1, 'AAA', 'exacta')]);
check('par ya ligado no se vuelve a proponer', $p['ligar'] === []);

$p = ComprasLigue::planear([fact(['remision' => '1267929'])], [rem(['id' => 1, 'bol' => '1267929', 'liga_marca' => 'manual_sin'])]);
check('remisión descartada a mano (manual_sin) no se liga', $p['ligar'] === []);

$p = ComprasLigue::planear([fact(['remision' => '1267929'])], [rem(['id' => 1, 'bol' => '1267929'])], [lig(1, 'ZZZ', 'manual')]);
check('remisión ligada a mano a otra factura no recibe automáticas', $p['ligar'] === []);

$p = ComprasLigue::planear([fact(['remision' => '1267929'])], [
    rem(['id' => 1, 'bol' => '5555555']),
    rem(['id' => 2, 'bol' => '1267929']),
], [lig(1, 'AAA', 'manual')]);
check('factura con ligue manual no recibe automáticas', $p['ligar'] === []);

$p = ComprasLigue::planear([fact(['remision' => '1267929'])], [
    rem(['id' => 1, 'bol' => '1267929']),
    rem(['id' => 2, 'bol' => '1267929', 'tipo' => 'remision_proveedor']),
], [lig(1, 'AAA', 'exacta')]);
check('factura con ligue automático previo recibe la libre nueva', ids($p) === [2] && $p['ligar'][0]['uuid'] === 'AAA');

$p = ComprasLigue::planear([fact(['remision' => '1267929'])], [
    rem(['id' => 1, 'bol' => '1267929']),
    rem(['id' => 2, 'bol' => '7777777', 'bol_candidatos' => '1267929,7777777']),
], [lig(1, 'AAA', 'exacta')]);
check('ligue previo con otro BOL: la libre distinta no se agrega (no se adivina)', $p['ligar'] === []);

$p = ComprasLigue::planear([fact(['remision' => '1267929'])], [rem(['id' => 1, 'bol' => '1267929'])], [lig(1, 'AAA', 'quitada')]);
check('par quitado a mano no se vuelve a ligar', $p['ligar'] === [] && $p['varias'] === []);

$p = ComprasLigue::planear([fact(['remision' => '1267929'])], [
    rem(['id' => 1, 'bol' => '1267929']),
    rem(['id' => 2, 'bol' => '1267929', 'tipo' => 'remision_proveedor']),
], [lig(1, 'AAA', 'quitada')]);
check('factura que el usuario tocó (par quitado) no recibe más automáticas', $p['ligar'] === []);

// ---- Una pipa facturada en dos facturas (mismo BOL exacto): la remisión se comparte
$p = ComprasLigue::planear(
    [fact(['uuid' => 'AAA', 'remision' => '1267929']), fact(['uuid' => 'BBB', 'remision' => '1267929'])],
    [rem(['id' => 1, 'bol' => '1267929'])]
);
check('dos facturas con el mismo BOL exacto comparten la remisión (no hay disputa)',
    $p['disputadas'] === [] && count($p['ligar']) === 2 && array_column($p['ligar'], 'uuid') === ['AAA', 'BBB']);

$p = ComprasLigue::planear(
    [fact(['uuid' => 'BBB', 'remision' => '1267929'])],
    [rem(['id' => 1, 'bol' => '1267929'])],
    [lig(1, 'AAA', 'exacta')]
);
check('la segunda factura llega después y comparte la remisión ya ligada', $p['ligar'] === [['uuid' => 'BBB', 'remision_id' => 1, 'origen' => 'exacta']]);

// ---- Llave débil contra fuerte (caso Premier: el correo lista el BOL de otra pipa como candidato)
$p = ComprasLigue::planear(
    [fact(['uuid' => 'AAA', 'remision' => '1270494']), fact(['uuid' => 'BBB', 'remision' => '1270491'])],
    [rem(['id' => 1, 'bol' => '1270494', 'bol_candidatos' => '1270491,1270494'])]
);
check('exacta gana al candidato: solo liga la exacta y no queda disputa', $p['ligar'] === [['uuid' => 'AAA', 'remision_id' => 1, 'origen' => 'exacta']] && $p['disputadas'] === []);

$p = ComprasLigue::planear(
    [fact(['uuid' => 'BBB', 'remision' => '1270491'])],
    [rem(['id' => 1, 'bol' => '1270494', 'bol_candidatos' => '1270491,1270494'])],
    [lig(1, 'AAA', 'exacta')]
);
check('candidato no se agrega a una remisión que ya tiene factura', $p['ligar'] === []);

$p = ComprasLigue::planear(
    [
        fact(['uuid' => 'AAA', 'proveedor_rfc' => MGC, 'remision' => 'RP-617-65750-27/11/2026-859562', 'no_pedido' => '55446']),
        fact(['uuid' => 'BBB', 'proveedor_rfc' => MGC, 'remision' => 'RP-617-65750-27/11/2026-859559', 'no_pedido' => '55447']),
    ],
    [rem(['id' => 1, 'bol' => '388049', 'remision_rp' => 'RP-617-65750-27/11/2026-859562', 'pedido' => '55447'])]
);
check('RP completo gana al pedido', $p['ligar'] === [['uuid' => 'AAA', 'remision_id' => 1, 'origen' => 'rp']] && $p['disputadas'] === []);

$p = ComprasLigue::planear(
    [
        fact(['uuid' => 'AAA', 'proveedor_rfc' => MGC, 'no_pedido' => '55447']),
        fact(['uuid' => 'BBB', 'proveedor_rfc' => MGC, 'no_pedido' => '55447']),
    ],
    [rem(['id' => 1, 'bol' => '388049', 'pedido' => '55447'])]
);
check('dos facturas solo con pedido reclaman la misma remisión: no se liga y queda disputada', $p['ligar'] === [] && $p['disputadas'] === [1]);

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

$p = ComprasLigue::planear([fact(['remision' => '1267929'])], [rem(['id' => 1, 'bol' => '1267929', 'liga_marca' => 'varias'])]);
check("remisión con liga_marca 'varias' sigue siendo candidata libre", ids($p) === [1]);

$p = ComprasLigue::planear([fact(['remision' => '1267929'])], [rem(['id' => 1, 'bol' => '1267929', 'liga_marca' => 'disputada'])]);
check("remisión con liga_marca 'disputada' sigue siendo candidata libre", ids($p) === [1]);

// ---- Resumen
$p = ComprasLigue::planear(
    [fact(['uuid' => 'AAA', 'remision' => '1267929']), fact(['uuid' => 'BBB', 'remision' => '8888888'])],
    [rem(['id' => 1, 'bol' => '1267929', 'tipo' => 'carta_porte_pemex']), rem(['id' => 2, 'bol' => '1267929', 'tipo' => 'remision_proveedor']), rem(['id' => 3, 'bol' => '8888888'])]
);
check('resumen cuenta facturas y remisiones ligadas',
    $p['resumen'] === ['facturas_ligadas' => 2, 'remisiones_ligadas' => 3, 'ligues' => 3, 'varias' => 0, 'disputadas' => 0]);

// ---- Facturas que no son del registro de combustible
$p = ComprasLigue::planear([fact(['origen' => 'recepcion', 'remision' => '1267929'])], [rem(['id' => 1, 'bol' => '1267929'])]);
check('solo se ligan facturas con origen factura', $p['ligar'] === []);
$p = ComprasLigue::planear([fact(['uuid' => '', 'remision' => '1267929'])], [rem(['id' => 1, 'bol' => '1267929'])]);
check('factura sin uuid no liga', $p['ligar'] === []);
$p = ComprasLigue::planear([], []);
check('sin datos: plan vacío', $p['ligar'] === [] && $p['varias'] === [] && $p['disputadas'] === []);

// ---- causa() para el panel
check('causa: manual_sin gana', ComprasLigue::causa(rem(['liga_marca' => 'manual_sin', 'estado' => 'sin_leer'])) === 'manual_sin');
check('causa: disputada', ComprasLigue::causa(rem(['liga_marca' => 'disputada'])) === 'disputada');
check('causa: varias', ComprasLigue::causa(rem(['liga_marca' => 'varias'])) === 'varias');
check('causa: sin_leer', ComprasLigue::causa(rem(['estado' => 'sin_leer'])) === 'sin_leer');
check('causa: por_revisar', ComprasLigue::causa(rem(['estado' => 'por_revisar'])) === 'por_revisar');
check('causa: otro documento', ComprasLigue::causa(rem(['tipo' => 'otro'])) === 'otro_documento');
check('causa: tipo vacío es otro documento', ComprasLigue::causa(rem(['tipo' => ''])) === 'otro_documento');
check('causa: leída con tipo válido sin factura', ComprasLigue::causa(rem([])) === 'sin_factura');

// ---- estadoSinLigue(): estado de una factura sin remisión ligada
check('estadoSinLigue: Petrotal es no_aplica', ComprasLigue::estadoSinLigue(fact(['proveedor_rfc' => PETROTAL])) === 'no_aplica');
check('estadoSinLigue: sin BOL es sin_llave', ComprasLigue::estadoSinLigue(fact(['remision' => null])) === 'sin_llave');
check('estadoSinLigue: con BOL es ninguna', ComprasLigue::estadoSinLigue(fact(['remision' => '1267929'])) === 'ninguna');

check('CAUSAS lista todas las causas que devuelve causa()', ComprasLigue::CAUSAS === ['sin_factura', 'varias', 'disputada', 'por_revisar', 'sin_leer', 'otro_documento', 'manual_sin']);
foreach ([rem(['liga_marca' => 'manual_sin']), rem(['liga_marca' => 'disputada']), rem(['liga_marca' => 'varias']), rem(['estado' => 'sin_leer']),
          rem(['estado' => 'por_revisar']), rem(['tipo' => 'tira_estacion']), rem([])] as $caso) {
    check('causa ' . ComprasLigue::causa($caso) . ' está en CAUSAS', in_array(ComprasLigue::causa($caso), ComprasLigue::CAUSAS, true));
}

// ---- diferenciaManual(): qué enlaces agregar y quitar cuando el usuario guarda el selector de remisiones de una factura
$d = ComprasLigue::diferenciaManual([1, 2], [2, 3], [1, 2, 3]);
check('diferenciaManual: agrega lo nuevo y quita lo desmarcado', $d === ['agregar' => [3], 'quitar' => [1]]);
$d = ComprasLigue::diferenciaManual([1, 2], [], [1, 2]);
check('diferenciaManual: sin selección quita todo lo mostrado', $d === ['agregar' => [], 'quitar' => [1, 2]]);
$d = ComprasLigue::diferenciaManual([], ['5', 5, 7, 0, -1, 'x'], [5, 7]);
check('diferenciaManual: ids como texto, repetidos, cero o negativos se normalizan', $d === ['agregar' => [5, 7], 'quitar' => []]);
$d = ComprasLigue::diferenciaManual([4], [4], [4]);
check('diferenciaManual: sin cambios no hace nada', $d === ['agregar' => [], 'quitar' => []]);

// ---- diferenciaManual con lo mostrado: solo se quita lo que el usuario pudo ver y desmarcar
$d = ComprasLigue::diferenciaManual([1, 2, 9], [2, 3], [1, 2, 3]);
check('diferenciaManual: un enlace que no se mostró (9) no se quita', $d === ['agregar' => [3], 'quitar' => [1]]);
$d = ComprasLigue::diferenciaManual([1, 2], [], []);
check('diferenciaManual: si no se mostró nada, no hay cambios (lista cargando o con error)', $d === ['agregar' => [], 'quitar' => []]);
$d = ComprasLigue::diferenciaManual([1], [1, 7], [1]);
check('diferenciaManual: no se agrega lo que no se mostró', $d === ['agregar' => [], 'quitar' => []]);
$d = ComprasLigue::diferenciaManual([], [[1], '2x', '3'], [1, 2, 3]);
check('diferenciaManual: solo enteros en texto o número (arreglos y basura se ignoran)', $d === ['agregar' => [3], 'quitar' => []]);

// ---- resumirEnlaces: manual > llave fuerte > llave débil > tipo > correo
$cpDebil = ['id' => 10, 'tipo' => 'carta_porte_pemex', 'origen' => 'candidato', 'correo_fecha' => '2026-11-30 10:00:00'];
$rpFuerte = ['id' => 11, 'tipo' => 'remision_proveedor', 'origen' => 'exacta', 'correo_fecha' => '2026-11-29 10:00:00'];
check('resumirEnlaces: la llave fuerte gana a la débil aunque la débil sea carta porte', ComprasLigue::resumirEnlaces([$cpDebil, $rpFuerte])['principal']['id'] === 11);
check('resumirEnlaces: origen del principal fuerte', ComprasLigue::resumirEnlaces([$cpDebil, $rpFuerte])['origen'] === 'exacta');

// ---- estadoSinEnlace: ambigua en vez de «sin remisión» roja
$amb = [rem(['id' => 1, 'bol' => '1111111', 'pedido' => '4513001', 'liga_marca' => 'varias']), rem(['id' => 2, 'bol' => '2222222', 'pedido' => '4513001', 'liga_marca' => 'varias'])];
$fm = fact(['proveedor_rfc' => MGC, 'remision' => null, 'no_pedido' => '4513001']);
check('estadoSinEnlace: varias remisiones marcadas que cruzan = varias', ComprasLigue::estadoSinEnlace($fm, $amb) === 'varias');
check('estadoSinEnlace: una sola marcada que cruza (disputada) = varias', ComprasLigue::estadoSinEnlace($fm, [rem(['id' => 1, 'bol' => '1111111', 'pedido' => '4513001', 'liga_marca' => 'disputada'])]) === 'varias');
check('estadoSinEnlace: sin ambiguas cae a ninguna', ComprasLigue::estadoSinEnlace($fm, []) === 'ninguna');
check('estadoSinEnlace: ambigua de otra estación no cuenta', ComprasLigue::estadoSinEnlace($fm, [rem(['id' => 1, 'codgas' => 9, 'bol' => '1111111', 'pedido' => '4513001'])]) === 'ninguna');
check('estadoSinEnlace: ambigua fuera de la ventana no cuenta', ComprasLigue::estadoSinEnlace($fm, [rem(['id' => 1, 'bol' => '1111111', 'pedido' => '4513001', 'correo_fecha' => '2026-10-01 10:00:00'])]) === 'ninguna');
check('estadoSinEnlace: Petrotal sigue no_aplica', ComprasLigue::estadoSinEnlace(fact(['proveedor_rfc' => PETROTAL]), $amb) === 'no_aplica');

// ---- resumirEnlaces(): qué remisión se muestra en la fila de la factura
check('resumirEnlaces: sin filas es null', ComprasLigue::resumirEnlaces([]) === null);
$cp = ['id' => 5, 'tipo' => 'carta_porte_pemex', 'origen' => 'exacta', 'correo_fecha' => '2026-11-30 10:00:00'];
$rp = ['id' => 6, 'tipo' => 'remision_proveedor', 'origen' => 'exacta', 'correo_fecha' => '2026-11-30 11:00:00'];
$x = ComprasLigue::resumirEnlaces([$rp, $cp]);
check('resumirEnlaces: carta porte antes que remisión del proveedor', $x['principal']['id'] === 5 && $x['ids'] === [5, 6] && $x['manual'] === false && $x['origen'] === 'exacta');
$cp2 = ['id' => 7, 'tipo' => 'carta_porte_pemex', 'origen' => 'exacta', 'correo_fecha' => '2026-12-01 10:00:00'];
check('resumirEnlaces: entre dos cartas porte, el correo más reciente', ComprasLigue::resumirEnlaces([$cp, $cp2])['principal']['id'] === 7);
$man = ['id' => 8, 'tipo' => 'remision_proveedor', 'origen' => 'manual', 'correo_fecha' => '2026-11-01 10:00:00'];
$x = ComprasLigue::resumirEnlaces([$cp, $man]);
check('resumirEnlaces: lo ligado a mano gana y marca manual', $x['principal']['id'] === 8 && $x['manual'] === true && $x['origen'] === 'manual');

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
