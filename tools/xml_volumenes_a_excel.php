<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
/**
 * Pasa los XML diarios de volúmenes (CARPETA/AAAA-MM/*.xml) a CARPETA/analisis.xlsx.
 * La BD solo se lee para poner nombres de estación y producto. No toca resumen.xlsx.
 *
 *   php tools/xml_volumenes_a_excel.php [--carpeta=C:/ruta]
 */
ini_set('memory_limit', '-1');
$opt = getopt('', ['carpeta:']);
$carpeta = rtrim($opt['carpeta'] ?? (getenv('USERPROFILE') . '/Desktop/sat'), '/\\');

$_SERVER['DOCUMENT_ROOT'] = dirname(__DIR__);
$_SERVER['REQUEST_URI'] = '/';
require $_SERVER['DOCUMENT_ROOT'] . '/_assets/classes/header.class.php';
require $_SERVER['DOCUMENT_ROOT'] . '/_assets/classes/php_functions.php';
spl_autoload_register(function ($class) {
    if (file_exists(CLASSES . $class . '.class.php')) require CLASSES . $class . '.class.php';
    if (file_exists(MODELS . $class . '.php')) require MODELS . $class . '.php';
});

$archivos = glob("$carpeta/20??-??/*.xml");
if (!$archivos) exit("No hay XML en $carpeta\n");
sort($archivos);

$db = MySqlPdoHandler::getInstance();
$estaciones = array_column($db->select('SELECT PermisoCRE, Nombre FROM [TG].[dbo].[Estaciones] WHERE Codigo > 0 AND PermisoCRE IS NOT NULL;') ?: [], 'Nombre', 'PermisoCRE');
$productos = [];   // permiso|producto|subproducto => nombre
foreach ($db->select('SELECT DISTINCT e.PermisoCRE, c.creProductId, c.creSubProductId, LTRIM(RTRIM(p.den)) AS den
      FROM [devTotalGas].[dbo].[creProductsByStations] c
      JOIN [TG].[dbo].[Estaciones] e ON e.Codigo = c.controlGasStationId
      JOIN [SG12].[dbo].[Productos] p ON p.cod = c.controlGasProductId;') ?: [] as $p) {
    // el mismo combustible tiene otro nombre en algunas estaciones
    $productos["{$p['PermisoCRE']}|{$p['creProductId']}|{$p['creSubProductId']}"] = strtr($p['den'], [
        'Gasolina Regular Menor a 91 Octanos' => 'T-Maxima Regular',
        'Gasolina Premium Mayor o Igual a 91 Octanos' => 'T-Super Premium',
    ]);
}

const REPORTE_XML = ['FechaReporteEstadistico', 'Version'];
const ESTACION_XML = ['RFC', 'ImagenComercialId', 'EstatusESId'];
const INVENTARIO_XML = ['ProductoId', 'SubProductoId', 'SubproductoMarcaId', 'ExportaProducto'];
const COMPRA_XML = ['ProductoId', 'SubProductoId', 'SubproductoMarcaId', 'TipoCompra', 'TipoDocumento', 'RecibioDescuento',
    'TipoDescuentoId', 'PrecioCompraConDescuento', 'PagoServicioFlete'];
$atributos = fn(SimpleXMLElement $n, array $lista) => array_map(fn($a) => isset($n[$a]) ? (string)$n[$a] : null, $lista);

$inventarios = [];
$compras = [];
foreach ($archivos as $ruta) {
    if (!preg_match('/_(\d{4}-\d{2}-\d{2})\.xml$/', $ruta, $m)) continue;
    $xml = simplexml_load_file($ruta);
    if (!$xml) exit("XML ilegible: $ruta\n");
    $fecha = PhpOffice\PhpSpreadsheet\Shared\Date::PHPToExcel($m[1]);
    $mes = substr($m[1], 0, 7);

    foreach ($xml->EstacionesServicioVolumen->EstacionServicioVolumen as $es) {
        $permiso = (string)$es['numeroPermisoCRE'];
        $nombre = $estaciones[$permiso] ?? $permiso;
        $producto = fn($n) => $productos["$permiso|{$n['ProductoId']}|{$n['SubProductoId']}"] ?? "{$n['ProductoId']}-{$n['SubProductoId']}";
        $comprado = [];

        foreach ($es->EstacionServicioVolumenesComprados->EstacionServicioVolumenComprado as $c) {
            $litros = (float)$c['VolumenComprado'];
            $precio = (float)$c['PrecioCompraSinDescuento'];
            $p = $producto($c);
            $comprado[$p] = ($comprado[$p] ?? 0) + $litros;
            $compras[] = [$fecha, $mes, $nombre, $permiso, $p, $litros, $precio, round($litros * $precio, 2), $precio == 0 ? 'Sí' : 'No',
                (string)$c['PermisoProveedorCRE'], isset($c['CostoFlete']) ? (float)$c['CostoFlete'] : null, (string)$c['PermisoTransportistaCRE'],
                ...$atributos($c, COMPRA_XML), ...$atributos($es, ESTACION_XML), ...$atributos($xml, REPORTE_XML)];
        }

        foreach ($es->EstacionServicioVolumenesVendidosInventarios->EstacionServicioVolumenVendidoInventarios as $i) {
            $p = $producto($i);
            $inicial = (float)$i['InventarioInicial'];
            $vendido = (float)$i['VolumenVendido'];
            $final = (float)$i['InventarioFinal'];
            $entradas = $comprado[$p] ?? 0;
            $inventarios[] = [$fecha, $mes, $nombre, $permiso, $p, $inicial, $entradas, $vendido, $final, $final - ($inicial + $entradas - $vendido),
                ...$atributos($i, INVENTARIO_XML), ...$atributos($es, ESTACION_XML), ...$atributos($xml, REPORTE_XML)];
        }
    }
}

$libro = new PhpOffice\PhpSpreadsheet\Spreadsheet();
$hojas = [
    'Inventarios' => [['Fecha', 'Mes', 'Estación', 'Permiso', 'Producto', 'Inicial', 'Compras', 'Vendido', 'Final', 'Diferencia', ...INVENTARIO_XML, ...ESTACION_XML, ...REPORTE_XML], $inventarios],
    'Compras' => [['Fecha', 'Mes', 'Estación', 'Permiso', 'Producto', 'Litros', 'Precio', 'Importe', 'Precio en 0', 'Permiso proveedor', 'Costo flete', 'Permiso transportista', ...COMPRA_XML, ...ESTACION_XML, ...REPORTE_XML], $compras],
];
foreach (array_keys($hojas) as $k => $titulo) {
    [$encabezados, $filas] = $hojas[$titulo];
    $hoja = $k === 0 ? $libro->getActiveSheet() : $libro->createSheet();
    $hoja->setTitle($titulo)->fromArray([$encabezados]);
    if ($filas) $hoja->fromArray($filas, null, 'A2', true);
    $ultima = PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(count($encabezados));
    $fin = count($filas) + 1;
    $hoja->freezePane('A2');
    $hoja->setAutoFilter("A1:$ultima$fin");
    $hoja->getStyle("A1:{$ultima}1")->getFont()->setBold(true);
    $hoja->getStyle("A2:A$fin")->getNumberFormat()->setFormatCode('dd/mm/yyyy');
    for ($c = 1; $c <= count($encabezados); $c++) $hoja->getColumnDimensionByColumn($c)->setWidth(22);
}
$libro->setActiveSheetIndex(0);
(new PhpOffice\PhpSpreadsheet\Writer\Xlsx($libro))->setPreCalculateFormulas(false)->save("$carpeta/analisis.xlsx");

echo count($archivos), " XML => ", count($inventarios), " inventarios, ", count($compras), " compras en $carpeta/analisis.xlsx\n";
