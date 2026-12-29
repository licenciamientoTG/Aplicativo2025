<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
/**
 * Reconstruye, consultando las estaciones, los XML de los días que no tienen reporte guardado.
 * Solo lectura: no escribe en devTotalGas ni en las estaciones.
 *
 * Los XML salen SIN COMPRAS: el precio y el transportista de ControlGas no coinciden con lo que
 * se captura en el reporte. Las recepciones se listan en recepciones.xlsx para capturarlas.
 *
 *   php tools/reconstruir_xml_volumenes.php [--desde=2025-01-01] [--hasta=2026-11-30]
 *                                           [--rfc=DGA930823KD3] [--salida=CARPETA]
 *
 * Salida: CARPETA/reconstruidos_sin_compras/AAAA-MM/RFC_AAAA-MM-DD.xml y recepciones.xlsx
 */
$opt = getopt('', ['desde:', 'hasta:', 'rfc:', 'salida:']);

$_SERVER['DOCUMENT_ROOT'] = dirname(__DIR__);
$_SERVER['REQUEST_URI'] = '/';
require $_SERVER['DOCUMENT_ROOT'] . '/_assets/classes/header.class.php';
require $_SERVER['DOCUMENT_ROOT'] . '/_assets/classes/php_functions.php';
spl_autoload_register(function ($class) {
    if (file_exists(CLASSES . $class . '.class.php')) require CLASSES . $class . '.class.php';
    if (file_exists(MODELS . $class . '.php')) require MODELS . $class . '.php';
});

$desde = $opt['desde'] ?? '2025-01-01';
$hasta = $opt['hasta'] ?? '2026-11-30';
$rfc   = strtoupper($opt['rfc'] ?? 'DGA930823KD3');
$salida = rtrim($opt['salida'] ?? (getenv('USERPROFILE') . '/Downloads/XML_' . $rfc), '/\\') . '/reconstruidos_sin_compras';
foreach ([$desde, $hasta] as $f) {
    $d = DateTime::createFromFormat('Y-m-d', $f);
    if (!$d || $d->format('Y-m-d') !== $f) exit("Fecha inválida: $f (formato AAAA-MM-DD)\n");
}
if (!preg_match('/^[A-ZÑ&0-9]{12,13}$/u', $rfc)) exit("RFC inválido: $rfc\n");

$modelo = new Model();   // aporta linked_server y short_databases
$db = MySqlPdoHandler::getInstance();

// Días del rango sin ningún inventario guardado para el RFC
$guardados = array_column($db->select(
    'SELECT DISTINCT CONVERT(char(10), r.fechaReporteEstadistico, 23) AS f
       FROM [devTotalGas].[dbo].[xsdReportesVolumenes] r
       JOIN [devTotalGas].[dbo].[xsdEstacionServicioVolumenVendidoInventarios] i ON i.xsdReportesVolumenesId = r.id
       JOIN [TG].[dbo].[Estaciones] e ON e.Codigo = i.controlGasStationId
      WHERE e.RFC = ? AND r.fechaReporteEstadistico BETWEEN ? AND ?;', [$rfc, $desde, $hasta]) ?: [], 'f');
$fechas = [];   // fch de ControlGas => Y-m-d
for ($d = new DateTime($desde); $d <= new DateTime($hasta); $d->modify('+1 day')) {
    $f = $d->format('Y-m-d');
    if (!in_array($f, $guardados, true)) $fechas[dateToInt($f)] = $f;
}
if (!$fechas) exit("No hay días sin reporte en el rango.\n");
$in = implode(',', array_keys($fechas));

$estaciones = $db->select('SELECT Codigo, Nombre, PermisoCRE FROM [TG].[dbo].[Estaciones] WHERE RFC = ? AND Codigo > 0 AND Codigo <> 17 ORDER BY Codigo;', [$rfc]) ?: [];
$claves = [];
foreach ($db->select('SELECT * FROM [devTotalGas].[dbo].[creProductsByStations];') ?: [] as $p) {
    $claves[$p['controlGasStationId']][$p['controlGasProductId']] = $p;
}
$nombresProducto = array_column($db->select('SELECT cod, LTRIM(RTRIM(den)) AS den FROM [SG12].[dbo].[Productos] WHERE cod IN (SELECT DISTINCT controlGasProductId FROM [devTotalGas].[dbo].[creProductsByStations]);') ?: [], 'den', 'cod');

$inventarios = [];   // fecha => codgas => filas de vw_ventas_resumen
$recepciones = [];
$avisos = [];
foreach ($estaciones as $e) {
    $c = (int)$e['Codigo'];
    if (!isset($modelo->linked_server[$c], $modelo->short_databases[$c], $claves[$c])) continue;   // p. ej. estaciones que ya no existen
    if (!$e['PermisoCRE']) { $avisos[] = [$e['Nombre'], 'Sin permiso CRE en el catálogo']; continue; }
    $srv = $modelo->linked_server[$c];
    $bd = $modelo->short_databases[$c];
    echo $e['Nombre'], " ...\n";

    $filas = $db->select("SELECT * FROM OPENQUERY($srv, 'SELECT * FROM $bd.[vw_ventas_resumen] WHERE codgas = $c AND fch IN ($in)');");
    if ($filas === false) { $avisos[] = [$e['Nombre'], 'No se pudo consultar la estación']; continue; }
    foreach ($filas as $x) $inventarios[$fechas[$x['fch']]][$c][] = $x;

    $rec = $db->select("SELECT * FROM OPENQUERY($srv, 'SELECT M.fchtrn, M.nrodoc, M.nrotrn, T.codprd, M.volrec, D.can, D.pre, DC.satdat, P.nropcc, P.den AS proveedor
          FROM $bd.[MovimientosTan] M
          LEFT JOIN $bd.[Tanques] T ON M.codtan = T.cod AND M.codgas = T.codgas
          LEFT JOIN $bd.[Documentos] D ON M.nrodoc = D.nro AND M.codgas = D.codgas AND D.tip = 1 AND D.nroitm = 1
          LEFT JOIN $bd.[DocumentosC] DC ON M.nrodoc = DC.nro AND M.codgas = DC.codgas AND DC.tip = 1
          LEFT JOIN $bd.[Proveedores] P ON DC.codopr = P.cod
         WHERE M.nroitm NOT IN (0,1,3,4) AND M.tiptrn = 3 AND M.codgas = $c AND M.fchtrn IN ($in)');") ?: [];
    // Una factura puede entrar en varios tanques: se suman los litros recibidos y se cuenta una vez lo facturado
    $porDocumento = [];
    foreach ($rec as $x) {
        $k = $x['fchtrn'] . '-' . $x['codprd'] . '-' . ($x['nrodoc'] ?: 't' . $x['nrotrn']);
        if (isset($porDocumento[$k])) { $porDocumento[$k]['volrec'] += $x['volrec']; continue; }
        $porDocumento[$k] = $x;
    }
    foreach ($porDocumento as $x) {
        preg_match('/@t:([^@]*)/', (string)$x['satdat'], $m);
        $recepciones[] = [$fechas[$x['fchtrn']], $e['Nombre'], $e['PermisoCRE'], $nombresProducto[$x['codprd']] ?? $x['codprd'],
            $x['can'] === null ? null : round($x['can']), round($x['volrec']), $x['pre'] === null ? null : round($x['pre'], 4),
            trim((string)$x['nropcc']), trim((string)$x['proveedor']), trim($m[1] ?? ''), $x['nrodoc']];
    }
}

$generados = 0;
foreach ($fechas as $f) {
    $xml = new SimpleXMLElement('<?xml version="1.0" encoding="UTF-8"?><ReporteVolumenes/>');
    $xml->addAttribute('FechaReporteEstadistico', (new DateTime($f))->format('d/m/Y'));
    $xml->addAttribute('Version', '5.0');
    $nodo = $xml->addChild('EstacionesServicioVolumen');
    $n = 0;

    foreach ($estaciones as $e) {
        $c = (int)$e['Codigo'];
        if ($c == 18 && $f >= '2026-07-13') continue;   // igual que generar_xml_volumenes.php
        $filas = array_filter($inventarios[$f][$c] ?? [], fn($x) => isset($claves[$c][$x['codprd']]));
        if (!$filas) continue;

        $es = $nodo->addChild('EstacionServicioVolumen');
        $es->addAttribute('numeroPermisoCRE', $e['PermisoCRE']);
        $es->addAttribute('RFC', $rfc);
        $es->addAttribute('ImagenComercialId', '26');   // mismos valores fijos que usa la página
        $es->addAttribute('EstatusESId', '2');
        $es->addChild('EstacionServicioVolumenesComprados');
        $nodoInv = $es->addChild('EstacionServicioVolumenesVendidosInventarios');
        foreach ($filas as $x) {
            $p = $claves[$c][$x['codprd']];
            foreach (['SaldoInicial', 'Ventas', 'SaldoFinal'] as $campo) {
                if ($x[$campo] < 0) $avisos[] = [$e['Nombre'], "$f: $campo negativo ({$x[$campo]}), se puso 0"];
            }
            $i = $nodoInv->addChild('EstacionServicioVolumenVendidoInventarios');
            $i->addAttribute('ProductoId', (string)$p['creProductId']);
            $i->addAttribute('SubProductoId', (string)$p['creSubProductId']);
            $i->addAttribute('SubproductoMarcaId', (string)$p['creSubProductBrandId']);
            $i->addAttribute('InventarioInicial', (string)max(0, (int)$x['SaldoInicial']));
            $i->addAttribute('VolumenVendido', (string)max(0, (int)$x['Ventas']));
            $i->addAttribute('InventarioFinal', (string)max(0, (int)$x['SaldoFinal']));
            $i->addAttribute('ExportaProducto', '0');
        }
        $n++;
    }

    if (!$n) { $avisos[] = ['', "$f: ninguna estación tiene datos, no se generó"]; continue; }
    $carpeta = $salida . '/' . substr($f, 0, 7);
    if (!is_dir($carpeta) && !mkdir($carpeta, 0755, true)) exit("No se pudo crear $carpeta\n");
    if ($xml->asXML("$carpeta/{$rfc}_$f.xml") === false) exit("No se pudo escribir el XML de $f\n");
    echo "$f: $n estaciones\n";
    $generados++;
}

if (!is_dir($salida)) mkdir($salida, 0755, true);
sort($recepciones);
$libro = new PhpOffice\PhpSpreadsheet\Spreadsheet();
$hojas = [
    'Recepciones' => [['Fecha', 'Estación', 'Permiso', 'Producto', 'Litros facturados', 'Litros recibidos', 'Precio ControlGas (sin impuestos)',
        'Permiso proveedor', 'Proveedor', 'Transportista ControlGas', 'Documento'], $recepciones],
    'Avisos' => [['Estación', 'Aviso'], $avisos],
];
foreach (array_keys($hojas) as $k => $titulo) {
    [$encabezados, $filas] = $hojas[$titulo];
    $hoja = $k === 0 ? $libro->getActiveSheet() : $libro->createSheet();
    $hoja->setTitle($titulo)->fromArray([$encabezados]);
    if ($filas) $hoja->fromArray($filas, null, 'A2', true);
    $hoja->freezePane('A2');
    $hoja->setAutoFilter('A1:' . $hoja->getHighestColumn() . $hoja->getHighestRow());
    $hoja->getStyle('A1:' . $hoja->getHighestColumn() . '1')->getFont()->setBold(true);
    foreach ($hoja->getColumnIterator() as $col) $hoja->getColumnDimension($col->getColumnIndex())->setWidth($titulo === 'Avisos' ? 50 : 20);
}
$libro->setActiveSheetIndex(0);
(new PhpOffice\PhpSpreadsheet\Writer\Xlsx($libro))->save("$salida/recepciones.xlsx");

echo "\n$generados de ", count($fechas), " días generados en $salida\n";
echo count($recepciones), " recepciones listadas, ", count($avisos), " avisos\n";
foreach ($avisos as $a) echo '  ', implode(' ', $a), "\n";
