<?php
declare(strict_types=1);

/**
 * XML originales de Volumétricos en la NAS (aquí, una carpeta temporal):
 *
 *     php tests/VolumetricoArchivosTest.php
 *
 * Nunca escribe en la NAS real: setRaiz() apunta a una carpeta temporal.
 */
require __DIR__ . '/support.php';
require __DIR__ . '/../_assets/classes/VolumetricoArchivos.class.php';

function rrmdir(string $d): void
{
    if (!is_dir($d)) return;
    foreach (scandir($d) as $f) {
        if ($f === '.' || $f === '..') continue;
        is_dir("$d/$f") ? rrmdir("$d/$f") : unlink("$d/$f");
    }
    rmdir($d);
}

function lanza(callable $fn, string $clase): bool
{
    try {
        $fn();
    } catch (Throwable $e) {
        return $e instanceof $clase;
    }
    return false;
}

$base = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'vol_test_' . uniqid();
$raiz = $base . DIRECTORY_SEPARATOR . 'nas';
mkdir($raiz, 0777, true);
VolumetricoArchivos::setRaiz($raiz);
$archivos = static fn() => array_values(array_diff(scandir("$raiz/2025/16 Aeronáutica"), ['.', '..']));

// ~35 MB, como un reporte real; con CRLF, acentos y bytes que no son UTF-8.
$xml = "$base/a.xml";
$bloque = '';
for ($i = 0; $i < 5000; $i++) $bloque .= "\r\n\t<exp:CFDI>" . md5((string) $i) . "</exp:CFDI>\xE9ñ";
$fh = fopen($xml, 'wb');
for ($i = 0; $i < 140; $i++) fwrite($fh, $bloque);
fclose($fh);
$sha = hash_file('sha256', $xml);
$nombre = 'M_0A1B_XX_2025-09-30_EDS-0015_EXO_XML.xml';
$estacion = '16 Aeronáutica';

$ruta = VolumetricoArchivos::guardar($xml, $sha, $nombre, 2025, $estacion);
check('ruta <año>\<estación>\<nombre>.xml.gz', $ruta === '2025\\16 Aeronáutica\\M_0A1B_XX_2025-09-30_EDS-0015_EXO_XML.xml.gz');
check('queda comprimido', filesize("$raiz\\$ruta") < filesize($xml) / 2);
check('es un gzip normal', file_get_contents("$raiz\\$ruta", false, null, 0, 2) === "\x1F\x8B");
check('integro()', VolumetricoArchivos::integro($ruta, $sha));
check('no quedan temporales', count($archivos()) === 1);

$sal = "$base/sal.xml";
check('extraer()', VolumetricoArchivos::extraer($ruta, $sal, $sha));
check('sale idéntico byte por byte', filesize($sal) === filesize($xml) && hash_file('sha256', $sal) === $sha);

check('el mismo XML regresa la misma ruta', VolumetricoArchivos::guardar($xml, $sha, $nombre, 2025, $estacion) === $ruta && count($archivos()) === 1);

$otro = "$base/b.xml";
file_put_contents($otro, 'otro contenido');
$shaOtro = hash_file('sha256', $otro);
$ruta2 = VolumetricoArchivos::guardar($otro, $shaOtro, $nombre, 2025, $estacion);
check('mismo nombre, otro contenido => otra ruta', $ruta2 !== $ruta && str_contains($ruta2, substr($shaOtro, 0, 8)));
check('el primero no se pisó', VolumetricoArchivos::integro($ruta, $sha) && VolumetricoArchivos::integro($ruta2, $shaOtro));

check('huella equivocada => no guarda', lanza(fn() => VolumetricoArchivos::guardar($otro, $sha, 'x.xml', 2025, $estacion), VolumetricoNasException::class) && count($archivos()) === 2);

$gz = file_get_contents("$raiz\\$ruta");
file_put_contents("$raiz\\$ruta", substr($gz, 0, intdiv(strlen($gz), 2)));
check('archivo truncado => integro() y extraer() false', !VolumetricoArchivos::integro($ruta, $sha) && !VolumetricoArchivos::extraer($ruta, $sal, $sha));

foreach (['', '2025\\..\\a.xml.gz', '2025\\a.xml.gz', '..\\2025\\a.xml.gz', 'PL-1\\2025\\..\\..\\a.xml.gz', 'PL-1/2025/a.xml.gz', 'C:\\a.xml.gz', 'PL-1\\2025\\a.txt'] as $mala) {
    check("ruta no válida: '$mala'", !VolumetricoArchivos::integro($mala, $sha));
}
foreach (['..\\a.xml', 'a/b.xml', 'a.txt', "a\n.xml"] as $malo) {
    check('nombre no válido: ' . json_encode($malo), lanza(fn() => VolumetricoArchivos::guardar($otro, $shaOtro, $malo, 2025, $estacion), InvalidArgumentException::class));
}
check('permiso como carpeta', VolumetricoArchivos::guardar($otro, $shaOtro, 'a.xml', 2025, 'PL/1/EXP/ES/2015') === '2025\\PL-1-EXP-ES-2015\\a.xml.gz');
mkdir("$raiz/PL-9-EXP-ES-2015/2023", 0777, true);
copy("$raiz\\$ruta2", "$raiz/PL-9-EXP-ES-2015/2023/v.xml.gz");
check('sigue leyendo el acomodo anterior', VolumetricoArchivos::integro('PL-9-EXP-ES-2015\\2023\\v.xml.gz', $shaOtro));
check('estación vacía', lanza(fn() => VolumetricoArchivos::guardar($otro, $shaOtro, 'a.xml', 2025, '//'), InvalidArgumentException::class));

VolumetricoArchivos::setRaiz("$base/no_existe");
check('NAS caída => VolumetricoNasException sin crear nada', !VolumetricoArchivos::disponible()
    && lanza(fn() => VolumetricoArchivos::guardar($otro, $shaOtro, 'a.xml', 2025, $estacion), VolumetricoNasException::class)
    && !file_exists("$base/no_existe"));
VolumetricoArchivos::setRaiz();
check('setRaiz() restablece la real', VolumetricoArchivos::raiz() === VolumetricoArchivos::RAIZ);

rrmdir($base);
finish();
