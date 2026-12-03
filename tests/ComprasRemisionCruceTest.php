<?php
declare(strict_types=1);

/**
 * Cruce remisión <-> factura del registro de compras (R3), sin base de datos:
 *
 *     php tests/ComprasRemisionCruceTest.php
 */
require __DIR__ . '/support.php';
require __DIR__ . '/../_assets/classes/ComprasRemisionCruce.class.php';

const TESORO   = 'TMS1611162N5';
const PREMIER  = 'PRE190706416';
const MGC      = 'MME141110IJ9';
const PETROTAL = 'PET180213L66';

function fact(array $o): array
{
    return $o + ['proveedor_rfc' => TESORO, 'remision' => null, 'no_pedido' => null, 'est_codgas' => 7];
}

function rem(array $o): array
{
    return $o + [
        'id' => 1, 'codgas' => 7, 'tipo' => 'carta_porte_pemex', 'estado' => 'leida', 'bol' => null,
        'bol_candidatos' => '', 'bol_asunto' => null, 'pedido' => null, 'remision_rp' => null,
        'placas' => null, 'transportista' => null, 'correo_fecha' => '2026-11-30 10:00:00', 'ruta' => 'x',
    ];
}

// Normalización de llaves
check('bol: Premier RP-1270652', ComprasRemisionCruce::normalizarBol('RP-1270652') === '1270652');
check('bol: Tesoro limpio', ComprasRemisionCruce::normalizarBol('451322236') === '451322236');
check('bol: permiso de Petrotal no es BOL', ComprasRemisionCruce::normalizarBol('H/22730/COM/2019') === null);
check('bol: RP completo de MGC no es BOL', ComprasRemisionCruce::normalizarBol('RP-617-65750-30/11/2026-860042') === null);
check('bol: vacío y null', ComprasRemisionCruce::normalizarBol('') === null && ComprasRemisionCruce::normalizarBol(null) === null);
check('rp: con prefijo ignora el segmento del medio', ComprasRemisionCruce::normalizarRp('RP-617-65750-30/11/2026-860042') === '617-30/11/2026-860042');
check('rp: sin prefijo (No. ORDEN del encabezado)', ComprasRemisionCruce::normalizarRp('617-65750-30/11/2026-860042') === '617-30/11/2026-860042');
check('rp: OCR con el medio mal leído da la misma llave', ComprasRemisionCruce::normalizarRp('RP-617-68750-30/11/2026-860042') === '617-30/11/2026-860042');
check('rp: Premier no es un RP de Pemex', ComprasRemisionCruce::normalizarRp('RP-1270652') === null);

// Tesoro / Premier / AEMSA: BOL + misma estación
$r = ComprasRemisionCruce::cruzar(fact(['remision' => '451322236']), [rem(['bol' => '451322236', 'placas' => '67FA3E'])]);
check('tesoro: liga por BOL y estación', $r['estado'] === 'ligada' && $r['remision']['placas'] === '67FA3E' && $r['por'] === 'exacta');
$r = ComprasRemisionCruce::cruzar(fact(['proveedor_rfc' => PREMIER, 'remision' => 'RP-1270652']), [rem(['bol' => '99999999', 'bol_candidatos' => '1270652,99999999'])]);
check('premier: liga por candidato del correo, marcada como candidato', $r['estado'] === 'ligada' && $r['por'] === 'candidato');
$r = ComprasRemisionCruce::cruzar(fact(['remision' => '451322236']), [rem(['bol' => '451322236', 'codgas' => 9])]);
check('mismo BOL en otra estación no liga', $r['estado'] === 'ninguna' && $r['remision'] === null);
$r = ComprasRemisionCruce::cruzar(fact(['remision' => '451322236', 'est_codgas' => null]), [rem(['bol' => '451322236'])]);
check('factura sin estación con llave BOL: sin_llave (no es aviso)', $r['estado'] === 'sin_llave' && $r['remision'] === null);
$r = ComprasRemisionCruce::cruzar(fact(['remision' => '451322236']), [rem(['bol' => '451322236', 'tipo' => 'captura_controlgas'])]);
check('captura de ControlGas no es llave', $r['estado'] === 'ninguna');
$r = ComprasRemisionCruce::cruzar(fact(['remision' => '451322236']), [rem(['bol' => '451322236', 'tipo' => 'tira_estacion'])]);
check('tira de estación no es llave', $r['estado'] === 'ninguna');
$r = ComprasRemisionCruce::cruzar(fact(['remision' => '451322236']), [rem(['bol' => null, 'bol_candidatos' => '', 'bol_asunto' => null, 'estado' => 'por_revisar'])]);
check('remisión por_revisar sin BOL no es llave', $r['estado'] === 'ninguna');
$r = ComprasRemisionCruce::cruzar(fact(['remision' => null]), [rem(['bol' => '451322236'])]);
check('factura sin Remision: sin_llave', $r['estado'] === 'sin_llave');

// Un correo con dos archivos de la misma pipa = una sola remisión
$r = ComprasRemisionCruce::cruzar(fact(['remision' => '451322236']), [
    rem(['id' => 1, 'bol' => '451322236', 'tipo' => 'remision_proveedor']),
    rem(['id' => 2, 'bol' => '451322236', 'tipo' => 'carta_porte_pemex']),
]);
check('dos archivos con el mismo BOL ligan, 1 candidata y los dos ids', $r['estado'] === 'ligada' && $r['candidatas'] === 1 && $r['ids'] === [1, 2]);
check('elige la carta porte sobre la remisión de proveedor', $r['remision']['id'] === 2);
$r = ComprasRemisionCruce::cruzar(fact(['remision' => '451322236']), [
    rem(['id' => 1, 'bol' => '451322001', 'bol_candidatos' => '451322001,451322236', 'correo_fecha' => '2026-11-30 09:00:00']),
    rem(['id' => 2, 'bol' => '451322999', 'bol_candidatos' => '451322999,451322236', 'correo_fecha' => '2026-11-30 11:00:00']),
]);
check('sin BOL primario exacto y dos candidatas distintas = varias, no se liga', $r['estado'] === 'varias' && $r['remision'] === null && $r['candidatas'] === 2);
$r = ComprasRemisionCruce::cruzar(fact(['proveedor_rfc' => MGC, 'no_pedido' => '56667', 'est_codgas' => 5]), [
    rem(['id' => 1, 'codgas' => 5, 'bol' => '388529', 'pedido' => '56667']),
    rem(['id' => 2, 'codgas' => 5, 'bol' => '388530', 'pedido' => '56667']),
]);
check('mgc: mismo pedido con dos BOL distintos = varias', $r['estado'] === 'varias' && $r['remision'] === null);
$r = ComprasRemisionCruce::cruzar(fact(['remision' => '451322236']), [
    rem(['id' => 1, 'bol' => '451322236', 'correo_fecha' => '2026-11-30 09:00:00']),
    rem(['id' => 2, 'bol' => '451322236', 'correo_fecha' => '2026-11-30 11:00:00']),
]);
check('mismo tipo y BOL: gana la más reciente', $r['estado'] === 'ligada' && $r['remision']['id'] === 2);

// Un correo con dos BOL: cada remisión lista el BOL del otro como candidato (datos reales AEMSA est 39, 26/11)
$dos = [
    rem(['id' => 439, 'bol' => '1483446', 'bol_candidatos' => '1483446,1483445', 'bol_asunto' => '1483446', 'tipo' => 'remision_proveedor']),
    rem(['id' => 440, 'bol' => '1483445', 'bol_candidatos' => '1483446,1483445', 'bol_asunto' => '1483446', 'tipo' => 'remision_proveedor']),
];
$r = ComprasRemisionCruce::cruzar(fact(['remision' => '1483445']), $dos);
check('dos BOL en el correo: gana el BOL primario exacto', $r['estado'] === 'ligada' && $r['remision']['id'] === 440 && $r['ids'] === [440]);
$r = ComprasRemisionCruce::cruzar(fact(['remision' => '1483446']), $dos);
check('dos BOL en el correo: la otra factura toma la otra remisión', $r['estado'] === 'ligada' && $r['remision']['id'] === 439);
$r = ComprasRemisionCruce::cruzar(fact(['remision' => '451321486']), [
    rem(['id' => 747, 'bol' => '451321486', 'bol_candidatos' => '451321486', 'tipo' => 'remision_proveedor']),
    rem(['id' => 745, 'bol' => '014939', 'bol_candidatos' => '451321486,014939', 'tipo' => 'carta_porte_pemex']),
]);
check('carta porte con folio distinto en el mismo correo: gana la exacta', $r['estado'] === 'ligada' && $r['remision']['id'] === 747);

// MGC: RP (único, sin estación) y luego pedido + estación
$f = fact(['proveedor_rfc' => MGC, 'remision' => 'RP-617-65750-30/11/2026-860042', 'no_pedido' => '56667', 'est_codgas' => 5]);
$r = ComprasRemisionCruce::cruzar($f, [rem(['codgas' => 12, 'bol' => '388529', 'remision_rp' => 'RP-617-68750-30/11/2026-860042'])]);
check('mgc: liga por RP aunque difiera la estación y el medio del RP', $r['estado'] === 'ligada' && $r['por'] === 'rp');
$r = ComprasRemisionCruce::cruzar(fact(['proveedor_rfc' => MGC, 'remision' => null, 'no_pedido' => '56667', 'est_codgas' => 5]),
    [rem(['codgas' => 5, 'bol' => '388529', 'pedido' => '56667'])]);
check('mgc: sin RP liga por pedido y estación', $r['estado'] === 'ligada' && $r['por'] === 'pedido');
$r = ComprasRemisionCruce::cruzar(fact(['proveedor_rfc' => MGC, 'remision' => null, 'no_pedido' => '56667', 'est_codgas' => 5]),
    [rem(['codgas' => 6, 'bol' => '388529', 'pedido' => '56667'])]);
check('mgc: pedido en otra estación no liga', $r['estado'] === 'ninguna');
$r = ComprasRemisionCruce::cruzar(fact(['proveedor_rfc' => MGC, 'remision' => null, 'no_pedido' => null, 'est_codgas' => 5]), [rem(['pedido' => '56667'])]);
check('mgc: sin RP ni pedido: sin_llave, sin error', $r['estado'] === 'sin_llave');
$r = ComprasRemisionCruce::cruzar(fact(['proveedor_rfc' => MGC, 'no_pedido' => '56667', 'est_codgas' => null]), [rem(['pedido' => '56667'])]);
check('mgc: pedido pero sin estación: sin_llave', $r['estado'] === 'sin_llave');
$r = ComprasRemisionCruce::cruzar($f, [
    rem(['id' => 1, 'bol' => '388529', 'remision_rp' => 'RP-617-65750-30/11/2026-860042', 'tipo' => 'carta_porte_pemex']),
    rem(['id' => 2, 'bol' => null, 'pedido' => '56667', 'tipo' => 'remision_proveedor']),
]);
check('mgc: carta porte y su remisión del mismo correo = ligada', $r['estado'] === 'ligada' && $r['remision']['id'] === 1);

// MGC: consecutivo del RP == BOL de la carta porte de la misma estación (el lector no sacó el RP completo)
$fb = fact(['proveedor_rfc' => MGC, 'remision' => 'RP-612-65750-21/11/2026-1267929', 'no_pedido' => null, 'est_codgas' => 5]);
check('consecutivoRp: saca el consecutivo', ComprasRemisionCruce::consecutivoRp('RP-612-65750-21/11/2026-1267929') === '1267929');
check('consecutivoRp: no es RP = null', ComprasRemisionCruce::consecutivoRp('1267929') === null && ComprasRemisionCruce::consecutivoRp(null) === null);
check('consecutivoRp: consecutivo muy corto = null', ComprasRemisionCruce::consecutivoRp('RP-612-65750-21/11/2026-123') === null);
$r = ComprasRemisionCruce::cruzar($fb, [rem(['id' => 7, 'codgas' => 5, 'bol' => '1267929', 'remision_rp' => null])]);
check('mgc: liga por consecutivo del RP = BOL en la misma estación', $r['estado'] === 'ligada' && $r['por'] === 'rp_bol' && $r['remision']['id'] === 7);
$r = ComprasRemisionCruce::cruzar($fb, [rem(['id' => 7, 'codgas' => 6, 'bol' => '1267929', 'remision_rp' => null])]);
check('mgc: consecutivo = BOL en otra estación no liga', $r['estado'] === 'ninguna');
$r = ComprasRemisionCruce::cruzar($fb, [rem(['id' => 7, 'codgas' => 5, 'bol' => '999999', 'bol_candidatos' => '1267929', 'bol_asunto' => '1267929'])]);
check('mgc: el consecutivo no se busca en los candidatos del asunto', $r['estado'] === 'ninguna');
$r = ComprasRemisionCruce::cruzar($fb, [
    rem(['id' => 1, 'codgas' => 5, 'bol' => '1267929', 'tipo' => 'carta_porte_pemex']),
    rem(['id' => 2, 'codgas' => 5, 'bol' => '1267929', 'tipo' => 'remision_proveedor']),
]);
check('mgc: carta porte y remisión con el mismo BOL = ligada a la carta porte', $r['estado'] === 'ligada' && $r['remision']['id'] === 1);
$r = ComprasRemisionCruce::cruzar($fb, [
    rem(['id' => 1, 'codgas' => 5, 'bol' => '1267929', 'tipo' => 'carta_porte_pemex']),
    rem(['id' => 2, 'codgas' => 5, 'bol' => '1267930', 'pedido' => null, 'tipo' => 'carta_porte_pemex']),
]);
check('mgc: otro BOL en la misma estación no estorba', $r['estado'] === 'ligada' && $r['ids'] === [1]);
$fp = fact(['proveedor_rfc' => MGC, 'remision' => 'RP-612-65750-21/11/2026-1267929', 'no_pedido' => '56667', 'est_codgas' => 5]);
$r = ComprasRemisionCruce::cruzar($fp, [rem(['id' => 3, 'codgas' => 5, 'bol' => '1267929', 'remision_rp' => 'RP-612-65750-21/11/2026-1267929'])]);
check('mgc: el RP completo sigue ganando sobre el consecutivo', $r['por'] === 'rp');

// Petrotal
$r = ComprasRemisionCruce::cruzar(fact(['proveedor_rfc' => PETROTAL, 'remision' => 'H/22730/COM/2019']), [rem(['bol' => '22730'])]);
check('petrotal: no aplica', $r['estado'] === 'no_aplica' && $r['remision'] === null);

// La factura 1483446 existe pero la 1483445 todavía no: la remisión 440 (BOL 1483445) NO debe darse por reclamada
$r = ComprasRemisionCruce::cruzar(fact(['remision' => '1483446']), $dos);
check('sin-factura: solo la remisión exacta queda reclamada', $r['ids'] === [439]);

// Aviso «factura sin remisión»: solo con llave, sin remisión, pasados los días y desde que existe la descarga de remisiones
$av = fn(string $estado, string $fecha) => ComprasRemisionCruce::avisoSinRemision($estado, $fecha, '2026-12-01', 3, '2026-11-01');
check('aviso: ninguna pasados 3 días', $av('ninguna', '2026-11-20') === true);
check('aviso: sin_llave nunca avisa', $av('sin_llave', '2026-11-20') === false);
check('aviso: ligada, varias y no_aplica no avisan', !$av('ligada', '2026-11-20') && !$av('varias', '2026-11-20') && !$av('no_aplica', '2026-11-20'));
check('aviso: descarga reciente aún no avisa', $av('ninguna', '2026-11-30') === false);
check('aviso: antes de que existiera la descarga de remisiones no avisa', $av('ninguna', '2026-10-15') === false);

finish();
