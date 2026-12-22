<?php
/**
 * Modelo del módulo Cumplimiento LFPIORPI. Pega contra la BD real:
 * lecturas de SG12/TG y TODA escritura dentro de una transacción con rollBack
 * (RFC ficticio ZZZ990101AAA; archivos en una carpeta temporal, nunca en la NAS).
 *     php tests/PldExpedientesModelTest.php
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$_SERVER['DOCUMENT_ROOT'] = __DIR__ . '/..';
$_SERVER['REQUEST_URI'] = '/';
chdir($_SERVER['DOCUMENT_ROOT']);
require $_SERVER['DOCUMENT_ROOT'] . '/_assets/classes/header.class.php';
require $_SERVER['DOCUMENT_ROOT'] . '/_assets/classes/php_functions.php';
spl_autoload_register(function ($class) {
    if (file_exists(CLASSES . $class . '.class.php')) require CLASSES . $class . '.class.php';
    if (file_exists(MODELS . $class . '.php')) require MODELS . $class . '.php';
});
require __DIR__ . '/support.php';

function lanza(callable $fn, string $clase): bool
{
    try { $fn(); } catch (Throwable $e) { return $e instanceof $clase; }
    return false;
}
function rrmdir(string $d): void
{
    if (!is_dir($d)) return;
    foreach (scandir($d) as $f) {
        if ($f === '.' || $f === '..') continue;
        is_dir("$d/$f") ? rrmdir("$d/$f") : @unlink("$d/$f");
    }
    @rmdir($d);
}

$m = new PldExpedientesModel();
$db = MySqlPdoHandler::getInstance();
$RFC = 'ZZZ990101AAA';

// --- UMA (solo lectura) ------------------------------------------------------
check('UMA 2026-11 = 117.31', $m->umaDelMes('2026-11') === 117.31);
check('UMA 2026-02 = 117.31 (primer día de vigencia)', $m->umaDelMes('2026-02') === 117.31);
check('UMA 2026-01 = 113.14 (aún la de 2025)', $m->umaDelMes('2026-01') === 113.14);
check('UMA 2025-03 = 113.14', $m->umaDelMes('2025-03') === 113.14);
check('Review Focus 6: mes sin UMA => RuntimeException', lanza(fn() => $m->umaDelMes('2024-01'), RuntimeException::class));
check('mes inválido => InvalidArgumentException', lanza(fn() => $m->umaDelMes('2026-13'), InvalidArgumentException::class));

// --- Catálogo ----------------------------------------------------------------
$cat = $m->catalogoDocumentos();
check('catálogo con 14 documentos', count($cat) === 14);
check('catálogo trae codigo/nombre/aplica_a/obligatorio', isset($cat[0]['codigo'], $cat[0]['nombre'], $cat[0]['aplica_a'], $cat[0]['obligatorio']));

// --- Operaciones del mes (solo lectura; valores medidos el 2026-12-21, umbral sin IVA) --------
$umbral = PldCumplimiento::umbralPesos($m->umaDelMes('2026-11'));
check('umbral nov-2026 = 75,664.95', $umbral === 75664.95);
$ops = $m->operacionesMes('2026-11', $umbral);
$todasMayores = $ops !== [];
foreach ($ops as $o) { if ($o['subtotal'] < $umbral) $todasMayores = false; }
check('operacionesMes: hay filas y todas >= umbral', $todasMayores);
check('operacionesMes trae las columnas esperadas', isset($ops[0]['rfc'], $ops[0]['codcli'], $ops[0]['cliente'], $ops[0]['fecha'], $ops[0]['codgas'], $ops[0]['estacion'], $ops[0]['tip'], $ops[0]['nro'], $ops[0]['uuid'], $ops[0]['monto']));
check('fecha dentro de noviembre', (bool)preg_match('/^2026-11-\d{2}$/', (string)$ops[0]['fecha']));
$g = PldCumplimiento::agruparOperaciones($ops, $umbral);
$nOps = array_sum(array_column($g, 'n_ops'));
$suma = round(array_sum(array_column($g, 'suma')), 2);
echo "      (nov-2026: " . count($g) . " clientes, $nOps operaciones, suma $suma)\n";
$cuentas = count(array_unique(array_merge(...array_column($g, 'cuentas'))));
check('nov-2026: 17 cuentas (codcli) distintas', $cuentas === 17);
check('nov-2026: 16 RFC (dos cuentas HUMO comparten RFC HCE240920BV9)', count($g) === 16);
check('nov-2026: 49 operaciones', $nOps === 49);
check('nov-2026: suma ≈ 14,311,821', abs($suma - 14311821.00) < 1.0);
$cuentasHumo = $m->cuentasPorRfc('hce240920bv9');
check('cuentasPorRfc agrupa las cuentas de un RFC (HUMO: 3, incluye 1714546 y 1714547)', count($cuentasHumo) === 3 && array_column($cuentasHumo, 'codcli') === [1714237, 1714546, 1714547] && $cuentasHumo[0]['cliente'] !== '');
check('cuentasPorRfc RFC inexistente => []', $m->cuentasPorRfc('ZZZ000000ZZZ') === []);
check('mes sin datos (1999-01) => vacío', $m->operacionesMes('1999-01', $umbral) === []);

// --- Escritura dentro de transacción + rollBack ------------------------------
$base = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'pld_model_' . uniqid();
$raiz = $base . DIRECTORY_SEPARATOR . 'nas';
mkdir($raiz, 0777, true);
PldArchivos::setRaiz($raiz);
$pdf = $base . DIRECTORY_SEPARATOR . 'a.pdf';
file_put_contents($pdf, "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n");
$USER = 999999;

$db->beginTransaction();
try {
    check('expedientePorRfc inexistente => null', $m->expedientePorRfc($RFC) === null);

    $id = $m->crearExpediente([
        'rfc' => $RFC, 'razon_social' => 'PRUEBA SA DE CV', 'tipo_persona' => 'moral', 'poderes_en_acta' => 0,
        'representante_nombre' => 'Juan Pérez', 'actividad' => 'Transporte',
    ], $USER);
    check('crearExpediente devuelve id', $id > 0);
    $e = $m->expedientePorRfc($RFC);
    check('expedientePorId lo encuentra', ($m->expedientePorId($id)['rfc'] ?? null) === $RFC);
    check('expedientePorId inexistente => null', $m->expedientePorId(2000000000) === null);
    check('expedientePorRfc lo encuentra', $e !== null && $e['rfc'] === $RFC && $e['tipo_persona'] === 'moral');
    check('RFC duplicado => excepción', lanza(fn() => $m->crearExpediente(['rfc' => $RFC, 'tipo_persona' => 'moral'], $USER), Exception::class));
    check('tipo_persona inválido => InvalidArgumentException', lanza(fn() => $m->crearExpediente(['rfc' => 'ZZZ990101AAB', 'tipo_persona' => 'marciano'], $USER), InvalidArgumentException::class));

    $m->actualizarExpediente($id, ['id_numero' => '123', 'id_vencimiento' => '2030-01-01', 'poderes_en_acta' => 1, 'tipo_persona' => 'moral', 'razon_social' => 'PRUEBA SA'], $USER);
    $e = $m->expedientePorRfc($RFC);
    check('actualizarExpediente guarda', $e['id_numero'] === '123' && (int)$e['poderes_en_acta'] === 1 && $e['razon_social'] === 'PRUEBA SA');
    check('expedientes() lo incluye', in_array($RFC, array_column($m->expedientes(), 'rfc'), true));

    // Subir y reemplazar dos veces => 3 versiones, 1 vigente, 3 rutas distintas (Review Focus 5)
    $a1 = PldArchivos::guardar($pdf, $RFC, 'acta_constitutiva', 'acta v1.pdf', false);
    $d1 = $m->agregarDocumento($id, 'acta_constitutiva', $a1, ['fecha_emision' => '2020-01-01', 'fecha_vencimiento' => null], $USER, null);
    $a2 = PldArchivos::guardar($pdf, $RFC, 'acta_constitutiva', 'acta v2.pdf', false);
    $d2 = $m->agregarDocumento($id, 'acta_constitutiva', $a2, [], $USER, 'Actualización anual');
    $a3 = PldArchivos::guardar($pdf, $RFC, 'acta_constitutiva', 'acta v3.pdf', false);
    $d3 = $m->agregarDocumento($id, 'acta_constitutiva', $a3, [], $USER, 'Otra actualización');
    $h = $m->historialDocumento($id, 'acta_constitutiva');
    check('3 versiones en el historial', count($h) === 3);
    check('más nueva primero', (int)$h[0]['id'] === $d3 && (int)$h[2]['id'] === $d1);
    check('una sola vigente (la última)', array_sum(array_map(fn($x) => (int)$x['vigente'], $h)) === 1 && (int)$h[0]['vigente'] === 1);
    check('3 rutas distintas', count(array_unique(array_column($h, 'ruta_nas'))) === 3);
    check('versión reemplazada guarda motivo y fecha', $h[1]['motivo_reemplazo'] === 'Otra actualización' && $h[1]['reemplazado_at'] !== null && (int)$h[1]['reemplazado_por'] === $USER);
    check('los 3 archivos siguen en la NAS (nada se borra)', PldArchivos::resolver($a1['ruta_nas']) && PldArchivos::resolver($a2['ruta_nas']) && PldArchivos::resolver($a3['ruta_nas']));

    $v = $m->documentosVigentes($id);
    check('documentosVigentes: mapa por código', isset($v['acta_constitutiva']) && (int)$v['acta_constitutiva']['id'] === $d3 && $v['acta_constitutiva']['nombre_archivo'] === 'acta v3.pdf');
    check('documentosVigentes trae subido_at', !empty($v['acta_constitutiva']['subido_at']));
    $doc = $m->documentoPorId($d3);
    check('documentoPorId', $doc !== null && $doc['sha256'] === $a3['sha256'] && (int)$doc['expediente_id'] === $id);
    check('documentoPorId inexistente => null', $m->documentoPorId(2000000000) === null);

    // Baja: sin vigentes, sin borrar filas
    $m->bajaDocumento($d3, 'Documento equivocado', $USER);
    check('baja: 0 vigentes', $m->documentosVigentes($id) === []);
    check('baja: las 3 filas siguen', count($m->historialDocumento($id, 'acta_constitutiva')) === 3);

    // Bitácora
    $m->registrarAcceso($USER, $d1, 'descarga_documento');
    check('registrarAcceso con acción inválida => InvalidArgumentException', lanza(fn() => $m->registrarAcceso($USER, $d1, 'borra_todo'), InvalidArgumentException::class));
    $acciones = array_column($db->select("SELECT accion FROM [TG].dbo.pld_bitacora WHERE expediente_id = ? OR documento_id = ?", [$id, $d1]), 'accion');
    foreach (['alta_expediente', 'edita_expediente', 'sube_documento', 'reemplaza_documento', 'baja_documento', 'descarga_documento'] as $acc) {
        check("bitácora registra $acc", in_array($acc, $acciones, true));
    }

    // Falla del insert (tipo_codigo de 41 caracteres) => se revierte y el archivo huérfano se borra (Review Focus 4)
    $a4 = PldArchivos::guardar($pdf, $RFC, 'acta_constitutiva', 'huerfano.pdf', false);
    check('antes del fallo el archivo existe', PldArchivos::resolver($a4['ruta_nas']) !== null);
    $antes = count($m->historialDocumento($id, 'acta_constitutiva'));
    check('insert fallido => excepción', lanza(fn() => $m->agregarDocumento($id, str_repeat('x', 41), $a4, [], $USER, null), Exception::class));
    check('insert fallido => archivo huérfano borrado', PldArchivos::resolver($a4['ruta_nas']) === null);
    check('insert fallido => no cambia el historial', count($m->historialDocumento($id, 'acta_constitutiva')) === $antes);
    // Falla real del INSERT (FK: expediente inexistente) con tipo válido => también se revierte y borra el huérfano
    $a5 = PldArchivos::guardar($pdf, $RFC, 'acta_constitutiva', 'huerfano2.pdf', false);
    check('FK inválida => excepción', lanza(fn() => $m->agregarDocumento(2000000000, 'acta_constitutiva', $a5, [], $USER, null), Exception::class));
    check('FK inválida => archivo huérfano borrado', PldArchivos::resolver($a5['ruta_nas']) === null);
    check('FK inválida => no cambia el historial', count($m->historialDocumento($id, 'acta_constitutiva')) === $antes);
    check('insert fallido => la transacción externa sigue usable', $m->expedientePorRfc($RFC) !== null);
} finally {
    $db->rollBack();
    PldArchivos::setRaiz();
    rrmdir($base);
}

$n = $db->select("SELECT COUNT(*) n FROM [TG].dbo.pld_expedientes WHERE rfc = ?", [$RFC])[0]['n'];
check('rollback efectivo: 0 expedientes de prueba', (int)$n === 0);
$n = $db->select("SELECT COUNT(*) n FROM [TG].dbo.pld_bitacora WHERE usuario_id = ?", [$USER])[0]['n'];
check('rollback efectivo: 0 filas de bitácora de prueba', (int)$n === 0);

finish();
