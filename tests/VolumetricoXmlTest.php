<?php
declare(strict_types=1);
/**
 * Leer y volver a escribir un XML mensual da los mismos datos.
 *   php tests/VolumetricoXmlTest.php                 XML mínimo con ACLARACION
 *   php tests/VolumetricoXmlTest.php a.xml b.xml ... además, archivos reales
 */
require __DIR__ . '/../_assets/classes/VolumetricoXml.class.php';

/** Lee $ruta, la reescribe y compara las dos lecturas. Regresa los productos. */
function idaYVuelta(string $ruta): array
{
    $datos = static function (string $r): array {
        $d = ['encabezado' => [], 'producto' => [], 'bitacora' => [], 'movimiento' => []];
        $movs = [];
        foreach (VolumetricoXml::leer($r) as [$clase, $x]) {
            if ($clase === 'movimiento') { $movs[] = $x; continue; }
            if ($clase === 'producto') {
                $d['movimiento'][] = $movs;
                $movs = [];
                $x['id'] = count($d['producto']);
            }
            $d[$clase][] = $x;
        }
        return $d;
    };
    $a = $datos($ruta);
    $tmp = tempnam(sys_get_temp_dir(), 'vol');
    try {
        $fh = fopen($tmp, 'wb');
        VolumetricoXml::escribir($fh, $a['encabezado'][0], $a['producto'],
            static fn(int $id, string $tipo) => array_filter($a['movimiento'][$id], static fn($m) => $m['tipo'] === $tipo), $a['bitacora']);
        fclose($fh);
        // == y no ===: el orden de las llaves puede cambiar.
        if ($a != $datos($tmp)) throw new RuntimeException('los datos cambiaron');
        foreach (['ACLARACION', 'TERMINALALMYDIST'] as $e) {
            $n = static fn(string $f) => preg_match_all("~<exp:$e/?>~", file_get_contents($f));
            if ($n($ruta) !== $n($tmp)) throw new RuntimeException("cambió el número de $e");
        }
    } finally {
        @unlink($tmp);
    }
    return $a['producto'];
}

$mal = 0;
$prueba = static function (string $nombre, callable $f) use (&$mal): void {
    try { $ok = $f(); $error = ''; } catch (Throwable $e) { $ok = false; $error = ': ' . $e->getMessage(); }
    echo $ok ? 'ok    ' : 'MAL   ', $nombre, $error, "\n";
    if (!$ok) $mal++;
};

$seccion = static fn(string $s, string $texto) => "<Covol:$s><Covol:Complemento><Covol:Complemento_Expendio><exp:ACLARACION><exp:Aclaracion>$texto</exp:Aclaracion></exp:ACLARACION></Covol:Complemento_Expendio></Covol:Complemento></Covol:$s>";
$xml = '<Covol:ControlesVolumetricos xmlns:Covol="https://repositorio.cloudb.sat.gob.mx/Covol/xml/Mensuales" xmlns:exp="Complemento_Expendio">'
    . '<Covol:RfcContribuyente>AAA010101AAA</Covol:RfcContribuyente><Covol:Caracter><Covol:NumPermiso>PL/1/EXP/ES/2016</Covol:NumPermiso></Covol:Caracter>'
    . '<Covol:FechaYHoraReporteMes>2024-05-31T23:59:59-06:00</Covol:FechaYHoraReporteMes>'
    . '<Covol:PRODUCTO><Covol:ClaveProducto>PR03</Covol:ClaveProducto><Covol:REPORTEDEVOLUMENMENSUAL>'
    . $seccion('RECEPCIONES', 'Sin Recepciones') . $seccion('ENTREGAS', 'Sin Entregas')
    . '</Covol:REPORTEDEVOLUMENMENSUAL></Covol:PRODUCTO></Covol:ControlesVolumetricos>';
$min = tempnam(sys_get_temp_dir(), 'vol');
file_put_contents($min, $xml);
$prueba('ACLARACION se lee y se reescribe', static function () use ($min) {
    $p = idaYVuelta($min)[0];
    return $p['rec_aclaracion'] === 'Sin Recepciones' && $p['ent_aclaracion'] === 'Sin Entregas';
});
// Bloque opcional: terminal de donde salió el producto, antes del transporte.
file_put_contents($min, str_replace($seccion('RECEPCIONES', 'Sin Recepciones'),
    '<Covol:RECEPCIONES><Covol:Complemento><Covol:Complemento_Expendio><exp:TERMINALALMYDIST>'
    . '<exp:Almacenamiento><exp:TerminalAlmYDist>612 CD. JUAREZ</exp:TerminalAlmYDist><exp:PermisoAlmYDist>PL/11072/ALM/2015</exp:PermisoAlmYDist></exp:Almacenamiento>'
    . '<exp:Transporte><exp:PermisoTransporte>PL/10514/TRA/OM/2015</exp:PermisoTransporte></exp:Transporte>'
    . '</exp:TERMINALALMYDIST></Covol:Complemento_Expendio></Covol:Complemento></Covol:RECEPCIONES>', $xml));
$prueba('Almacenamiento se lee y se reescribe', static function () use ($min) {
    $p = idaYVuelta($min)[0];
    return $p['almacen_terminal'] === '612 CD. JUAREZ' && $p['almacen_permiso'] === 'PL/11072/ALM/2015' && $p['transporte_permiso'] === 'PL/10514/TRA/OM/2015';
});
unlink($min);
foreach (array_slice($argv, 1) as $f) $prueba(basename($f), static fn() => (bool) idaYVuelta($f));

echo $mal ? "\n$mal con problemas\n" : "\nTodo bien\n";
exit($mal ? 1 : 0);
