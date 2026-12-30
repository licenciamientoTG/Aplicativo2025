<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
/**
 * Genera un XML de volúmenes por día (mismo contenido que "Exportar XML" de /supply/bulkUpload),
 * a partir de lo ya guardado en devTotalGas. Solo lectura: no consulta estaciones ni modifica la BD.
 *
 *   php tools/generar_xml_volumenes.php [--desde=2025-01-01] [--hasta=ayer]
 *                                       [--rfc=DGA930823KD3] [--salida=CARPETA]
 *
 * Salida: CARPETA/AAAA-MM/RFC_AAAA-MM-DD.xml y CARPETA/resumen.xlsx (compras sin capturar).
 * Si ya hay un resumen.xlsx se renombra antes, para no perder las notas capturadas en él.
 * Requiere PHP con el driver sqlsrv (p. ej. el de Herd: .config\herd\bin\php83\php.exe).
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
$hasta = $opt['hasta'] ?? date('Y-m-d', strtotime('yesterday'));
$rfc   = strtoupper($opt['rfc'] ?? 'DGA930823KD3');
$salida = rtrim($opt['salida'] ?? (getenv('USERPROFILE') . '/Downloads/XML_' . $rfc), '/\\');

foreach ([$desde, $hasta] as $f) {
    $d = DateTime::createFromFormat('Y-m-d', $f);
    if (!$d || $d->format('Y-m-d') !== $f) exit("Fecha inválida: $f (formato AAAA-MM-DD)\n");
}
if (!preg_match('/^[A-ZÑ&0-9]{12,13}$/u', $rfc)) exit("RFC inválido: $rfc\n");

// Mismas exclusiones que la página: 17 (getStationsByCompany) y 18 desde que xml.php la omite.
const ESTACION_SIEMPRE_EXCLUIDA = 17;
const ESTACION_18_FUERA_DESDE = '2026-07-13';

$cabeceras   = new XsdReportesVolumenesModel();
$estaciones  = new XsdEstacionServicioVolumenModel();
$inventarios = new XsdEstacionServicioVolumenVendidoInventariosModel();
$compras     = new XsdEstacionServicioVolumenCompradoModel();

// Incluye estaciones hoy inactivas: en fechas pasadas pudieron haber reportado.
$lista = MySqlPdoHandler::getInstance()->select(
    'SELECT Codigo, Nombre FROM [TG].[dbo].[Estaciones] WHERE RFC = ? AND Codigo > 0 AND Codigo <> ? ORDER BY Codigo;',
    [$rfc, ESTACION_SIEMPRE_EXCLUIDA]
);
if (!$lista) exit("No hay estaciones para el RFC $rfc\n");
$nombres = array_column($lista, 'Nombre', 'Codigo');

// hoja => encabezados (se les agrega "Revisado" y "Notas" al escribir)
$hojas = [
    'Sin XML'              => ['Fecha', 'Motivo'],
    'Compras omitidas'     => ['Fecha', 'Estación', 'Permiso', 'Producto', 'Volumen', 'Precio', 'Proveedor', 'Transportista', 'Motivo', 'Id compra'],
    'Inventarios omitidos' => ['Fecha', 'Estación', 'Permiso', 'Producto', 'Inicial', 'Vendido', 'Final', 'Motivo'],
    'Sin compras'          => ['Fecha', 'Estaciones en el XML'],
    'Estación faltante'    => ['Fecha', 'Estación'],
    'No cuadra'            => ['Fecha', 'Estación', 'Permiso', 'Producto', 'Inicial', 'Compras', 'Vendido', 'Final', 'Diferencia', 'Diferencia sin signo'],
];
$datos = array_fill_keys(array_keys($hojas), []);
$productos = array_column(MySqlPdoHandler::getInstance()->select('SELECT cod, LTRIM(RTRIM(den)) AS den FROM [SG12].[dbo].[Productos] WHERE cod IN (SELECT DISTINCT controlGasProductId FROM [devTotalGas].[dbo].[creProductsByStations]);') ?: [], 'den', 'cod');
$producto = fn(array $r) => $productos[$r['controlGasProductId']] ?? ($r['productoId'] . '-' . $r['subProductoId']);
$presentes = [];   // codgas => [fecha => true]
$generadas = [];   // fechas con archivo
$comprasDia = [];  // fecha => compras incluidas en su XML
$fin = new DateTime($hasta);

for ($dia = new DateTime($desde); $dia <= $fin; $dia->modify('+1 day')) {
    $from = $dia->format('Y-m-d');
    $cabecera = $cabeceras->get_cabecera($from);
    if (!$cabecera) { $datos['Sin XML'][] = [$from, 'No hay reporte guardado']; continue; }

    $xml = new SimpleXMLElement('<?xml version="1.0" encoding="UTF-8"?><ReporteVolumenes/>');
    $xml->addAttribute('FechaReporteEstadistico', $cabecera['fechaReporteEstadistico']);
    $xml->addAttribute('Version', $cabecera['version'] . '.0');
    $nodoEstaciones = $xml->addChild('EstacionesServicioVolumen');
    $nEstaciones = 0;
    $nCompras = 0;

    foreach ($nombres as $codgas => $nombre) {
        if ($codgas == 18 && $from >= ESTACION_18_FUERA_DESDE) continue;

        $station = $estaciones->get_station($cabecera['id'], $codgas);
        if (!$station || empty($station['id'])) continue;   // sin datos ese día
        $rows = $inventarios->get_inventory($station['id']) ?: [];
        if (!$rows) continue;

        $faltan = [];
        if (empty($station['numeroPermisoCRE'])) $faltan[] = 'permiso CRE';
        if (trim((string)$station['rfc']) === '') $faltan[] = 'RFC';
        if (empty($station['imagenComercialId'])) $faltan[] = 'imagen comercial';
        if (empty($station['estatusESId'])) $faltan[] = 'estatus';
        if ($faltan) { echo "$from $nombre omitida: falta ", implode(', ', $faltan), "\n"; continue; }

        $presentes[$codgas][$from] = true;
        $nEstaciones++;
        $es = $nodoEstaciones->addChild('EstacionServicioVolumen');
        $es->addAttribute('numeroPermisoCRE', (string)$station['numeroPermisoCRE']);
        $es->addAttribute('RFC', trim($station['rfc']));
        $es->addAttribute('ImagenComercialId', $station['imagenComercialId']);
        $es->addAttribute('EstatusESId', $station['estatusESId']);

        $comprado = [];
        $nodoCompras = $es->addChild('EstacionServicioVolumenesComprados');
        foreach ($compras->get_purchases($cabecera['id'], $station['id']) ?: [] as $row) {
            $precio = round((float)$row['precioCompraSinDescuento'], 2);
            $volumen = $row['volumenComprado'];
            $problema = null;
            if ($row['permisoTransportistaCRE'] == '-------PENDIENTE-------') $problema = 'transportista pendiente';
            elseif (!is_numeric($volumen) || $volumen < 0 || $volumen > 999999999) $problema = 'volumen fuera de rango';
            elseif ($precio < 0 || $precio > 99.99) $problema = "precio fuera de rango ($precio)";
            if ($problema) {
                $datos['Compras omitidas'][] = [$from, $nombre, $station['numeroPermisoCRE'], $producto($row), $volumen, $precio,
                    $row['permisoProveedorCRE'], $row['permisoTransportistaCRE'], $problema, $row['id']];
                continue;
            }

            $c = $nodoCompras->addChild('EstacionServicioVolumenComprado');
            $c->addAttribute('ProductoId', (string)$row['productoId']);
            $c->addAttribute('SubProductoId', (string)$row['subProductoId']);
            $c->addAttribute('SubproductoMarcaId', (string)$row['subproductoMarcaId']);
            $c->addAttribute('TipoCompra', (string)$row['tipoCompra']);
            $c->addAttribute('TipoDocumento', (string)$row['tipoDocumento']);
            $c->addAttribute('PermisoProveedorCRE', (string)$row['permisoProveedorCRE']);
            $c->addAttribute('VolumenComprado', (string)$volumen);
            $c->addAttribute('PrecioCompraSinDescuento', (string)$precio);
            $c->addAttribute('RecibioDescuento', (string)$row['recibioDescuento']);
            if ($row['recibioDescuento'] == 1) {
                $c->addAttribute('TipoDescuentoId', (string)$row['tipoDescuentoId']);
                $c->addAttribute('PrecioCompraConDescuento', (string)$row['precioCompraConDescuento']);
            }
            $c->addAttribute('PagoServicioFlete', (string)$row['pagoServicioFlete']);
            if ($row['pagoServicioFlete'] == 1) $c->addAttribute('CostoFlete', (string)round((float)$row['costoFlete'], 2));
            $c->addAttribute('PermisoTransportistaCRE', (string)$row['permisoTransportistaCRE']);

            $clave = $row['productoId'] . '-' . $row['subProductoId'];
            $comprado[$clave] = ($comprado[$clave] ?? 0) + $volumen;
            $nCompras++;
        }

        $nodoInventarios = $es->addChild('EstacionServicioVolumenesVendidosInventarios');
        foreach ($rows as $row) {
            $malos = array_filter(['inventarioInicial', 'volumenVendido', 'inventarioFinal'],
                fn($k) => !is_numeric($row[$k] ?? null) || $row[$k] < 0 || $row[$k] > 999999999);
            if ($malos) {
                $datos['Inventarios omitidos'][] = [$from, $nombre, $station['numeroPermisoCRE'], $producto($row), $row['inventarioInicial'],
                    $row['volumenVendido'], $row['inventarioFinal'], 'Valor inválido en ' . implode(', ', $malos)];
                continue;
            }

            $i = $nodoInventarios->addChild('EstacionServicioVolumenVendidoInventarios');
            $i->addAttribute('ProductoId', (string)$row['productoId']);
            $i->addAttribute('SubProductoId', (string)$row['subProductoId']);
            $i->addAttribute('SubproductoMarcaId', (string)$row['subproductoMarcaId']);
            $i->addAttribute('InventarioInicial', (string)$row['inventarioInicial']);
            $i->addAttribute('VolumenVendido', (string)$row['volumenVendido']);
            $i->addAttribute('InventarioFinal', (string)$row['inventarioFinal']);
            $i->addAttribute('ExportaProducto', '0');

            $clave = $row['productoId'] . '-' . $row['subProductoId'];
            $entradas = $comprado[$clave] ?? 0;
            $dif = $row['inventarioFinal'] - ($row['inventarioInicial'] + $entradas - $row['volumenVendido']);
            $fila = [$from, $nombre, $station['numeroPermisoCRE'], $producto($row), $row['inventarioInicial'], $entradas, $row['volumenVendido'], $row['inventarioFinal']];
            // ±2 lts es el truncado de decimales
            if (abs($dif) > 2) $datos['No cuadra'][] = [...$fila, $dif, abs($dif)];
        }
    }

    if (!$nEstaciones) { $datos['Sin XML'][] = [$from, "Sin estaciones de $rfc"]; continue; }
    if (!$nCompras) $datos['Sin compras'][] = [$from, $nEstaciones];

    $carpeta = $salida . '/' . $dia->format('Y-m');
    if (!is_dir($carpeta) && !mkdir($carpeta, 0755, true)) exit("No se pudo crear $carpeta\n");
    if ($xml->asXML("$carpeta/{$rfc}_$from.xml") === false) exit("No se pudo escribir el XML de $from\n");
    $generadas[] = $from;
    $comprasDia[$from] = $nCompras;
    if ($dia->format('j') === '1') echo "$from ...\n";
}

// Estaciones ausentes en un día, entre su primer y último día con datos
foreach ($presentes as $codgas => $fechas) {
    $primero = min(array_keys($fechas));
    $ultimo = max(array_keys($fechas));
    foreach ($generadas as $f) {
        if ($f > $primero && $f < $ultimo && !isset($fechas[$f])) $datos['Estación faltante'][] = [$f, $nombres[$codgas]];
    }
}

if (!is_dir($salida)) mkdir($salida, 0755, true);

sort($datos['Estación faltante']);
usort($datos['No cuadra'], fn($a, $b) => [$b[9], $a[0]] <=> [$a[9], $b[0]]);   // las diferencias más grandes primero

// Una fila por día que necesita atención: sin XML, sin compras o con compras que quedaron fuera
$sinXml = array_column($datos['Sin XML'], 1, 0);
$omitidas = array_count_values(array_column($datos['Compras omitidas'], 0));
$pendientes = [];
for ($dia = new DateTime($desde); $dia <= $fin; $dia->modify('+1 day')) {
    $f = $dia->format('Y-m-d');
    $o = $omitidas[$f] ?? 0;
    $n = $comprasDia[$f] ?? 0;
    if (isset($sinXml[$f])) $situacion = 'Falta generar: no hay nada guardado';
    elseif (!$n) $situacion = $o ? 'XML sin compras: todas sin transportista' : 'XML sin compras: no hay compras capturadas';
    elseif ($o) $situacion = 'XML incompleto: compras sin transportista';
    else continue;
    $pendientes[] = [$f, $situacion, $n, $o, "http://localhost:8001/supply/bulkUpload?from=$f&company=$rfc"];
}
$hojas = ['Pendientes' => ['Fecha', 'Situación', 'Compras en el XML', 'Compras fuera del XML', 'Tablero (al abrirlo sobrescribe inventarios)']] + $hojas;
$datos['Pendientes'] = $pendientes;

// Combustible que entró a tanques (ControlGas de cada estación) contra lo capturado, por día, estación y producto
$capturado = [];   // fecha => codgas => producto => litros (incluye las que no tienen transportista)
foreach (MySqlPdoHandler::getInstance()->select(
    'SELECT CONVERT(char(10), r.fechaReporteEstadistico, 23) AS f, c.controlGasStationId AS e, c.controlGasProductId AS p, SUM(c.volumenComprado) AS lts
       FROM [devTotalGas].[dbo].[xsdEstacionServicioVolumenComprado] c
       JOIN [devTotalGas].[dbo].[xsdReportesVolumenes] r ON r.id = c.xsdReportesVolumenesId
      GROUP BY r.fechaReporteEstadistico, c.controlGasStationId, c.controlGasProductId;') ?: [] as $x) {
    $capturado[$x['f']][$x['e']][$x['p']] = (float)$x['lts'];
}
$modelo = new Model();   // aporta linked_server y short_databases
$recibido = [];          // fecha => codgas => producto => [litros, proveedores]
foreach ($nombres as $c => $nombre) {
    $c = (int)$c;
    if (!isset($modelo->linked_server[$c], $modelo->short_databases[$c])) continue;
    echo "Recepciones de $nombre ...\n";
    $srv = $modelo->linked_server[$c];
    $bd = $modelo->short_databases[$c];
    $rec = MySqlPdoHandler::getInstance()->select("SELECT * FROM OPENQUERY($srv, 'SELECT M.fchtrn, T.codprd, M.volrec, P.den AS proveedor
          FROM $bd.[MovimientosTan] M
          LEFT JOIN $bd.[Tanques] T ON M.codtan = T.cod AND M.codgas = T.codgas
          LEFT JOIN $bd.[DocumentosC] DC ON M.nrodoc = DC.nro AND M.codgas = DC.codgas AND DC.tip = 1
          LEFT JOIN $bd.[Proveedores] P ON DC.codopr = P.cod
         WHERE M.nroitm NOT IN (0,1,3,4) AND M.tiptrn = 3 AND M.codgas = $c AND M.fchtrn BETWEEN " . dateToInt($desde) . " AND " . dateToInt($hasta) . "');");
    if ($rec === false) { echo "  NO SE PUDO CONSULTAR $nombre\n"; continue; }
    foreach ($rec as $x) {
        $f = (new DateTime('1899-12-31'))->modify('+' . (int)$x['fchtrn'] . ' days')->format('Y-m-d');
        if ($c == 18 && $f >= ESTACION_18_FUERA_DESDE) continue;
        $r = &$recibido[$f][$c][$x['codprd']];
        $r ??= ['lts' => 0, 'prov' => []];
        $r['lts'] += $x['volrec'];
        if (trim((string)$x['proveedor']) !== '') $r['prov'][trim($x['proveedor'])] = true;
        unset($r);
    }
}
$noCapturadas = [];
foreach ($recibido as $f => $porEstacion) {
    foreach ($porEstacion as $c => $porProducto) {
        foreach ($porProducto as $p => $r) {
            $cap = $capturado[$f][$c][$p] ?? 0;
            $falta = $r['lts'] - $cap;
            if ($falta < 5000) continue;   // menos que eso es diferencia de medición, no una pipa
            $situacion = $cap ? 'Capturada incompleta' : 'No capturada';
            foreach (['-1 day', '+1 day'] as $salto) {
                $otro = date('Y-m-d', strtotime("$f $salto"));
                if (($capturado[$otro][$c][$p] ?? 0) - ($recibido[$otro][$c][$p]['lts'] ?? 0) >= $falta * 0.8) {
                    $situacion = 'Revisar: parece capturada el ' . date('d/m/Y', strtotime($otro));
                }
            }
            $noCapturadas[] = [$f, $nombres[$c], $productos[$p] ?? $p, round($r['lts']), round($cap), round($falta),
                implode(', ', array_keys($r['prov'])), $situacion, "http://localhost:8001/supply/bulkUpload?from=$f&company=$rfc"];
        }
    }
}
sort($noCapturadas);
$hojas = ['Compras sin capturar' => ['Fecha', 'Estación', 'Producto', 'Litros recibidos', 'Litros capturados', 'Litros que faltan', 'Proveedor', 'Situación', 'Tablero (al abrirlo sobrescribe inventarios)']] + $hojas;
$datos['Compras sin capturar'] = $noCapturadas;

$libro = new PhpOffice\PhpSpreadsheet\Spreadsheet();

// El resumen lleva solo esta hoja; los demás conteos salen en consola
foreach (['Compras sin capturar' => $hojas['Compras sin capturar']] as $titulo => $encabezados) {
    $encabezados = [...$encabezados, 'Revisado', 'Notas'];
    $filas = $datos[$titulo];

    $hoja = $libro->createSheet()->setTitle($titulo);
    foreach ($filas as &$f) $f[0] = PhpOffice\PhpSpreadsheet\Shared\Date::PHPToExcel($f[0]);
    unset($f);
    $hoja->fromArray([$encabezados]);
    if ($filas) $hoja->fromArray($filas, null, 'A2', true);
    $ultima = PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(count($encabezados));
    $hoja->getStyle('A2:A' . max(2, count($filas) + 1))->getNumberFormat()->setFormatCode('dd/mm/yyyy');
    $hoja->setAutoFilter("A1:$ultima" . (count($filas) + 1));
    foreach ($filas as $k => $f) {
        foreach ($f as $col => $valor) {
            if (!is_string($valor) || !str_starts_with($valor, 'http://')) continue;
            $celda = $hoja->getCell(PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($col + 1) . ($k + 2));
            $celda->getHyperlink()->setUrl($valor);
            $celda->setValue('Abrir tablero');
        }
    }
}

foreach ($libro->getAllSheets() as $hoja) {
    $hoja->freezePane('A2');
    $hoja->getStyle('A1:' . $hoja->getHighestColumn() . '1')->getFont()->setBold(true);
    foreach ($hoja->getColumnIterator() as $col) {
        $letra = $col->getColumnIndex();
        $ancho = max(10, mb_strlen((string)$hoja->getCell($letra . '1')->getValue()) + 4);
        if (in_array($hoja->getCell($letra . '1')->getValue(), ['Estación', 'Permiso', 'Producto', 'Proveedor', 'Transportista', 'Motivo', 'Notas', 'Hoja'], true)) $ancho = 26;
        if ($hoja->getCell($letra . '1')->getValue() === 'Situación') $ancho = 46;
        $hoja->getColumnDimension($letra)->setWidth($ancho);
    }
}
$libro->removeSheetByIndex(0);   // la hoja vacía inicial
$libro->setActiveSheetIndex(0);

$ruta = "$salida/resumen.xlsx";
if (is_file($ruta) && !rename($ruta, "$salida/resumen_anterior_" . date('Ymd_His') . '.xlsx')) {
    exit("No se pudo respaldar resumen.xlsx (¿abierto en Excel?)\n");
}
(new PhpOffice\PhpSpreadsheet\Writer\Xlsx($libro))->save($ruta);

echo count($generadas), " archivos en $salida\n";
foreach ($datos as $tipo => $filas) echo "  $tipo: ", count($filas), "\n";
