<?php
declare(strict_types=1);
/**
 * Guardar en PostgreSQL y reconstruir da los mismos datos del XML.
 *   php tests/VolumetricosModelTest.php a.xml.gz b.xml ...
 * Usa la base configurada, pero todo va en una transacción que se revierte.
 */
require __DIR__ . '/../_assets/classes/VolumetricoXml.class.php';
require __DIR__ . '/../_assets/models/VolumetricosModel.php';

$mal = 0;
$prueba = static function (string $nombre, callable $f) use (&$mal): void {
    $t = microtime(true);
    try { $ok = $f(); $error = ''; } catch (Throwable $e) { $ok = false; $error = ': ' . $e->getMessage(); }
    printf("%s %s (%.1f s)%s\n", $ok ? 'ok    ' : 'MAL   ', $nombre, microtime(true) - $t, $error);
    if (!$ok) $mal++;
};
/** Todo lo leído, en orden, con los decimales a 3 (coordenadas a 7) como en la base. */
$datos = static function (string $ruta): array {
    $out = [];
    foreach (VolumetricoXml::leer($ruta) as [$clase, $d]) {
        foreach ($d as $c => $v) {
            if (in_array($c, ['latitud', 'longitud'], true)) $d[$c] = number_format((float) $v, 7, '.', '');
            elseif (preg_match('/^(existencia_final|volumen|(rec|ent)_(volumen|importe)|precio_.*|transporte_tarifa)$/', $c)) $d[$c] = number_format((float) $v, 3, '.', '');
        }
        ksort($d);
        $out[] = md5($clase . json_encode(array_map('strval', $d)));
    }
    return $out;
};

$db = (new ReflectionMethod(VolumetricosModel::class, 'conectar'))->invoke(null);
$antes = $db->query('SELECT count(*) FROM reporte')->fetchColumn();
$db->beginTransaction();
$modelo = new VolumetricosModel($db);
$tmps = [];
try {
    foreach (array_slice($argv, 1) as $i => $f) {
        $xml = $tmps[] = tempnam(sys_get_temp_dir(), 'vol');
        copy((str_ends_with($f, '.gz') ? 'compress.zlib://' : '') . $f, $xml);
        $sha = hash_file('sha256', $xml);
        $nombre = preg_replace('/\.gz$/', '', basename($f));
        $r = null;
        $prueba("guardar $nombre", static function () use ($modelo, $xml, $sha, $nombre, &$r) {
            $r = $modelo->guardar($xml, $sha, $nombre, 1, [], static fn() => 'prueba.xml.gz');
            echo '       ', json_encode($r), "\n";
            return $r['vigente'] && $modelo->buscarPorHuella($sha)['id'] === $r['id'];
        });
        if (!$r) break;
        $prueba('  reconstruir', static function () use ($modelo, $xml, $r, $datos, &$tmps) {
            $sal = $tmps[] = tempnam(sys_get_temp_dir(), 'vol');
            $fh = fopen($sal, 'wb');
            $modelo->escribirXml($r['id'], $fh);
            fclose($fh);
            return $datos($xml) === $datos($sal);
        });
        $prueba('  tablero y compras', static function () use ($modelo, $r) {
            $f = array_values(array_filter($modelo->reportesDelAnio((int) substr($r['periodo'], 0, 4)), static fn($x) => $x['id'] === $r['id']));
            $c = $modelo->compras($r['id']);
            echo '       ', json_encode(['generado' => $f[0]['generado'], 'subido' => $f[0]['subido_en'], 'mes' => $f[0]['mes'], 'productos' => count($f[0]['productos']), 'compras' => count($c), 'primera' => $c[0]['fecha'] ?? null]), "\n";
            return count($f) === 1 && count($f[0]['productos']) === $r['productos'];
        });
        if ($i === 0) $prueba('  versión anterior del mes queda sin vigencia', static function () use ($modelo, $db, $xml, $sha, $nombre, $r) {
            $viejo = $xml . '.v';
            file_put_contents($viejo, preg_replace('~(<Covol:FechaYHoraReporteMes>)\d{4}~', '${1}2001', file_get_contents($xml), 1));
            try { $v = $modelo->guardar($viejo, str_repeat('0', 64), $nombre, 1, [], static fn() => 'x'); } finally { unlink($viejo); }
            $st = $db->query("SELECT reemplazado_por FROM reporte WHERE id = {$v['id']} AND NOT vigente");
            return $v['vigente'] === false && $st->fetchColumn() === $r['id'];
        });
    }
} finally {
    $db->rollBack();
    foreach ($tmps as $t) @unlink($t);
}
$prueba('no quedó nada de la prueba', static fn() => $db->query('SELECT count(*) FROM reporte')->fetchColumn() === $antes);
echo $mal ? "\n$mal con problemas\n" : "\nTodo bien\n";
exit($mal ? 1 : 0);
