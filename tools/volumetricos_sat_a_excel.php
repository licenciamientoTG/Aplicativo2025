<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
/**
 * Pasa los volumétricos SAT (PostgreSQL del módulo /volumetricos, versiones vigentes) a
 * CARPETA/analisis_sat.xlsx: totales mensuales declarados y recepciones una por una. Solo lectura.
 *
 *   php -c php.ini tools/volumetricos_sat_a_excel.php [--carpeta=C:/ruta] [--rfc=DGA930823KD3]
 */
ini_set('memory_limit', '-1');
$opt = getopt('', ['carpeta:', 'rfc:']);
$carpeta = rtrim($opt['carpeta'] ?? (getenv('USERPROFILE') . '/Desktop/sat'), '/\\');
$rfc = strtoupper($opt['rfc'] ?? 'DGA930823KD3');

$_SERVER['DOCUMENT_ROOT'] = dirname(__DIR__);
$_SERVER['REQUEST_URI'] = '/';
require $_SERVER['DOCUMENT_ROOT'] . '/_assets/classes/header.class.php';
require $_SERVER['DOCUMENT_ROOT'] . '/_assets/classes/php_functions.php';
spl_autoload_register(function ($class) {
    if (file_exists(CLASSES . $class . '.class.php')) require CLASSES . $class . '.class.php';
    if (file_exists(MODELS . $class . '.php')) require MODELS . $class . '.php';
});

// Mismos nombres de estación que analisis.xlsx, para poder cruzarlos
$nombres = array_column(MySqlPdoHandler::getInstance()->select('SELECT PermisoCRE, Nombre FROM [TG].[dbo].[Estaciones] WHERE Codigo > 0 AND PermisoCRE IS NOT NULL;') ?: [], 'Nombre', 'PermisoCRE');

$c = require CLASSES . 'volumetricos_local_config.php';
$pg = new PDO("pgsql:host={$c['host']};port={$c['port']};dbname={$c['database']};sslmode=require;connect_timeout=10",
    $c['username'], $c['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$pg->exec('SET default_transaction_read_only = on');
$consulta = function (string $sql) use ($pg, $rfc) { $s = $pg->prepare($sql); $s->execute([$rfc]); return $s; };
$num = fn($v) => $v === null ? null : (float)$v;
$excel = fn($f) => $f === null ? null : PhpOffice\PhpSpreadsheet\Shared\Date::PHPToExcel(new DateTime($f));

$mensual = [];
foreach ($consulta("SELECT r.periodo, r.anio, r.mes, r.num_permiso, r.clave_instalacion, rp.marca_comercial, rp.existencia_final,
        rp.ent_volumen, rp.rec_volumen, rp.ent_importe, rp.rec_importe, rp.ent_total, rp.rec_total, d.e_n, d.e_lts, d.r_n, d.r_lts
      FROM reporte r
      JOIN reporte_producto rp ON rp.reporte_id = r.id
      LEFT JOIN (SELECT reporte_producto_id AS id,
                        count(*) FILTER (WHERE tipo = 'E') AS e_n, sum(volumen) FILTER (WHERE tipo = 'E') AS e_lts,
                        count(*) FILTER (WHERE tipo = 'R') AS r_n, sum(volumen) FILTER (WHERE tipo = 'R') AS r_lts
                   FROM movimiento GROUP BY 1) d ON d.id = rp.id
     WHERE r.vigente AND r.rfc_contribuyente = ?
     ORDER BY r.periodo, r.clave_instalacion, rp.marca_comercial") as $x) {
    $invalida = $x['existencia_final'] >= 999999999999999;   // VolumetricosModel::EXISTENCIA_INVALIDA
    $mensual[] = [$excel($x['periodo']), (int)$x['anio'], (int)$x['mes'], $nombres[$x['num_permiso']] ?? $x['num_permiso'], $x['num_permiso'],
        $x['clave_instalacion'], $x['marca_comercial'], $num($x['ent_volumen']), $num($x['rec_volumen']),
        $invalida ? null : $num($x['existencia_final']), $invalida ? 'Sí' : 'No', $num($x['ent_importe']), $num($x['rec_importe']),
        (int)$x['ent_total'], (int)$x['e_n'], (float)$x['e_lts'], (int)$x['rec_total'], (int)$x['r_n'], (float)$x['r_lts']];
}

$recepciones = [];
foreach ($consulta("SELECT to_char((m.fecha_transaccion AT TIME ZONE 'UTC') + m.fecha_transaccion_zona * interval '1 minute', 'YYYY-MM-DD HH24:MI:SS') AS fecha,
        to_char(r.periodo, 'YYYY-MM') AS periodo, r.num_permiso, rp.marca_comercial, m.volumen, m.importe, m.rfc, m.nombre,
        m.permiso_proveedor, m.cfdi_uuid, m.tipo_cfdi
      FROM movimiento m
      JOIN reporte r ON r.id = m.reporte_id
      JOIN reporte_producto rp ON rp.id = m.reporte_producto_id
     WHERE m.tipo = 'R' AND r.vigente AND r.rfc_contribuyente = ?
     ORDER BY m.fecha_transaccion, r.num_permiso") as $x) {
    $recepciones[] = [$excel($x['fecha']), $x['periodo'], $nombres[$x['num_permiso']] ?? $x['num_permiso'], $x['num_permiso'], $x['marca_comercial'],
        $num($x['volumen']), $num($x['importe']), $x['volumen'] > 0 ? round($x['importe'] / $x['volumen'], 4) : null,
        $x['rfc'], $x['nombre'], $x['permiso_proveedor'], $x['cfdi_uuid'], $x['tipo_cfdi']];
}
if (!$mensual) exit("No hay reportes vigentes de $rfc\n");

$libro = new PhpOffice\PhpSpreadsheet\Spreadsheet();
$hojas = [
    'Mensual' => [['Periodo', 'Año', 'Mes', 'Estación', 'Permiso', 'EDS', 'Producto', 'Ventas declaradas', 'Compras declaradas', 'Existencia final',
        'Existencia con error', 'Importe ventas', 'Importe compras', 'Núm. ventas declarado', 'Núm. ventas en detalle', 'Litros ventas en detalle',
        'Núm. compras declarado', 'Núm. compras en detalle', 'Litros compras en detalle'], $mensual, 'mm/yyyy'],
    'Recepciones' => [['Fecha y hora', 'Mes del reporte', 'Estación', 'Permiso', 'Producto', 'Litros', 'Importe', 'Precio por litro', 'RFC proveedor',
        'Proveedor', 'Permiso proveedor', 'CFDI', 'Tipo CFDI'], $recepciones, 'dd/mm/yyyy hh:mm'],
];
foreach (array_keys($hojas) as $k => $titulo) {
    [$encabezados, $filas, $formato] = $hojas[$titulo];
    $hoja = $k === 0 ? $libro->getActiveSheet() : $libro->createSheet();
    $hoja->setTitle($titulo)->fromArray([$encabezados]);
    if ($filas) $hoja->fromArray($filas, null, 'A2', true);
    $ultima = PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(count($encabezados));
    $fin = count($filas) + 1;
    $hoja->freezePane('A2');
    $hoja->setAutoFilter("A1:$ultima$fin");
    $hoja->getStyle("A1:{$ultima}1")->getFont()->setBold(true);
    $hoja->getStyle("A2:A$fin")->getNumberFormat()->setFormatCode($formato);
    for ($i = 1; $i <= count($encabezados); $i++) $hoja->getColumnDimensionByColumn($i)->setWidth(22);
}
$libro->setActiveSheetIndex(0);
(new PhpOffice\PhpSpreadsheet\Writer\Xlsx($libro))->setPreCalculateFormulas(false)->save("$carpeta/analisis_sat.xlsx");

foreach (['Mensual' => $mensual, 'Recepciones' => $recepciones] as $t => $f) echo "$t: ", count($f), "\n";
echo 'Ventas declaradas: ', number_format(array_sum(array_column($mensual, 7))), "\n";
echo 'Compras declaradas: ', number_format(array_sum(array_column($mensual, 8))), "\n";
echo 'Litros en Recepciones: ', number_format(array_sum(array_column($recepciones, 5))), "\n";
