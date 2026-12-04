<?php
declare(strict_types=1);

/**
 * Almacenamiento de documentos del expediente PLD en la NAS (aquí, una carpeta temporal):
 *
 *     php tests/PldArchivosTest.php
 *
 * Nunca escribe en la NAS real: setRaiz() apunta a una carpeta temporal.
 */
require __DIR__ . '/support.php';
require __DIR__ . '/../_assets/classes/PldArchivos.class.php';

function rrmdir(string $d): void
{
    if (!is_dir($d)) return;
    foreach (scandir($d) as $f) {
        if ($f === '.' || $f === '..') continue;
        is_dir("$d/$f") ? rrmdir("$d/$f") : @unlink("$d/$f");
    }
    @rmdir($d);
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

$base = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'pld_test_' . uniqid();
$raiz = $base . DIRECTORY_SEPARATOR . 'nas';
$orig = $base . DIRECTORY_SEPARATOR . 'origen';
mkdir($raiz, 0777, true);
mkdir($orig, 0777, true);
PldArchivos::setRaiz($raiz);

$pdf = $orig . DIRECTORY_SEPARATOR . 'acta.pdf';
file_put_contents($pdf, "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n");

check('disponible con la raíz temporal', PldArchivos::disponible() === true);

// --- Caso feliz --------------------------------------------------------------
$r = PldArchivos::guardar($pdf, 'TRA150709IB0', 'acta_constitutiva', 'Acta Constitutiva.PDF', false);
check('mime application/pdf', $r['mime'] === 'application/pdf');
check('sha256 coincide', $r['sha256'] === hash_file('sha256', $pdf));
check('tamaño coincide', $r['tamano'] === filesize($pdf));
check('nombre original conservado', $r['nombre_archivo'] === 'Acta Constitutiva.PDF');
check('ruta relativa <RFC>\\<tipo>\\<archivo>', (bool)preg_match('/^TRA150709IB0\\\\acta_constitutiva\\\\\d{8}-\d{6}_[0-9a-f]{8}\.pdf$/', $r['ruta_nas']));
$abs = PldArchivos::resolver($r['ruta_nas']);
check('resolver devuelve el archivo', $abs !== null && is_file($abs) && hash_file('sha256', $abs) === $r['sha256']);
check('no queda .tmp', glob(dirname($abs) . DIRECTORY_SEPARATOR . '*.tmp') === []);

// Mismo contenido dos veces: no se pisa
$r2 = PldArchivos::guardar($pdf, 'TRA150709IB0', 'acta_constitutiva', 'acta.pdf', false);
$r3 = PldArchivos::guardar($pdf, 'TRA150709IB0', 'acta_constitutiva', 'acta.pdf', false);
check('rutas distintas, nunca se pisa', count(array_unique([$r['ruta_nas'], $r2['ruta_nas'], $r3['ruta_nas']])) === 3);
check('los 3 archivos existen', PldArchivos::resolver($r['ruta_nas']) && PldArchivos::resolver($r2['ruta_nas']) && PldArchivos::resolver($r3['ruta_nas']));

// JPG y PNG válidos
$png = $orig . DIRECTORY_SEPARATOR . 'id.png';
file_put_contents($png, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));
$rp = PldArchivos::guardar($png, 'VIRM700522JZ8', 'identificacion', 'ine.png', false);
check('png válido', $rp['mime'] === 'image/png');

// --- Review Focus 3: rechazos antes de escribir ----------------------------
$texto = $orig . DIRECTORY_SEPARATOR . 'falso.pdf';
file_put_contents($texto, "esto es texto plano, no un PDF\n");
check('.pdf con contenido de texto => rechazado', lanza(fn() => PldArchivos::guardar($texto, 'ZZZ990101AAA', 'acta_constitutiva', 'falso.pdf', false), InvalidArgumentException::class));
check('y no se crea la carpeta del RFC', !is_dir($raiz . DIRECTORY_SEPARATOR . 'ZZZ990101AAA'));

check('extensión no permitida (.exe)', lanza(fn() => PldArchivos::guardar($pdf, 'ZZZ990101AAA', 'acta_constitutiva', 'virus.exe', false), InvalidArgumentException::class));
check('sin extensión', lanza(fn() => PldArchivos::guardar($pdf, 'ZZZ990101AAA', 'acta_constitutiva', 'acta', false), InvalidArgumentException::class));

$grande = $orig . DIRECTORY_SEPARATOR . 'grande.pdf';
$fh = fopen($grande, 'wb');
fwrite($fh, "%PDF-1.4\n");
ftruncate($fh, PldArchivos::MAX_BYTES + 1);
fclose($fh);
check('10 MB + 1 => rechazado', lanza(fn() => PldArchivos::guardar($grande, 'ZZZ990101AAA', 'acta_constitutiva', 'grande.pdf', false), InvalidArgumentException::class));

$vacio = $orig . DIRECTORY_SEPARATOR . 'vacio.pdf';
file_put_contents($vacio, '');
check('archivo vacío => rechazado', lanza(fn() => PldArchivos::guardar($vacio, 'ZZZ990101AAA', 'acta_constitutiva', 'vacio.pdf', false), InvalidArgumentException::class));

check('origen inexistente => rechazado', lanza(fn() => PldArchivos::guardar($orig . '/no_existe.pdf', 'ZZZ990101AAA', 'acta_constitutiva', 'x.pdf', false), InvalidArgumentException::class));
check('RFC con ..\\ rechazado', lanza(fn() => PldArchivos::guardar($pdf, '..\\X', 'acta_constitutiva', 'a.pdf', false), InvalidArgumentException::class));
check('RFC corto rechazado', lanza(fn() => PldArchivos::guardar($pdf, 'ABC', 'acta_constitutiva', 'a.pdf', false), InvalidArgumentException::class));
check('RFC en minúsculas rechazado (el llamador normaliza)', lanza(fn() => PldArchivos::guardar($pdf, 'tra150709ib0', 'acta_constitutiva', 'a.pdf', false), InvalidArgumentException::class));
check('tipo con ../ rechazado', lanza(fn() => PldArchivos::guardar($pdf, 'ZZZ990101AAA', '../x', 'a.pdf', false), InvalidArgumentException::class));
check('tipo con mayúsculas rechazado', lanza(fn() => PldArchivos::guardar($pdf, 'ZZZ990101AAA', 'Acta', 'a.pdf', false), InvalidArgumentException::class));
check('ninguna carpeta creada por los rechazos', !is_dir($raiz . DIRECTORY_SEPARATOR . 'ZZZ990101AAA') && !is_dir($raiz . DIRECTORY_SEPARATOR . '..'  . DIRECTORY_SEPARATOR . 'X'));

// --- resolver / borrarHuerfano ----------------------------------------------
check('resolver con ..\\ => null', PldArchivos::resolver('..\\..\\x') === null);
check('resolver con .. en medio => null', PldArchivos::resolver('TRA150709IB0\\..\\..\\x.pdf') === null);
check('resolver absoluta C:\\ => null', PldArchivos::resolver('C:\\x') === null);
check('resolver UNC => null', PldArchivos::resolver('\\\\otro\\share\\x.pdf') === null);
check('resolver inexistente => null', PldArchivos::resolver('TRA150709IB0\\acta_constitutiva\\no_existe.pdf') === null);
check('resolver vacío => null', PldArchivos::resolver('') === null);
check('resolver acepta barras /', PldArchivos::resolver(str_replace('\\', '/', $r['ruta_nas'])) !== null);

$fuera = $base . DIRECTORY_SEPARATOR . 'fuera.pdf';
file_put_contents($fuera, 'x');
PldArchivos::borrarHuerfano('..\\fuera.pdf');
PldArchivos::borrarHuerfano($fuera);
check('borrarHuerfano no borra fuera de la raíz', is_file($fuera));
PldArchivos::borrarHuerfano($r2['ruta_nas']);
check('borrarHuerfano borra dentro de la raíz', PldArchivos::resolver($r2['ruta_nas']) === null && PldArchivos::resolver($r['ruta_nas']) !== null);

// --- Review Focus 4: NAS caída ------------------------------------------------
$caida = $base . DIRECTORY_SEPARATOR . 'nas_caida';
PldArchivos::setRaiz($caida);
check('disponible() false si la raíz no existe', PldArchivos::disponible() === false);
check('NAS caída => RuntimeException', lanza(fn() => PldArchivos::guardar($pdf, 'ZZZ990101AAA', 'acta_constitutiva', 'a.pdf', false), RuntimeException::class));
check('NAS caída lanza PldNasException (el controlador responde 503)', lanza(fn() => PldArchivos::guardar($pdf, 'ZZZ990101AAA', 'acta_constitutiva', 'a.pdf', false), PldNasException::class));
check('NAS caída no crea nada', !file_exists($caida));

PldArchivos::setRaiz();
check('setRaiz() sin argumento restablece la raíz real', PldArchivos::raiz() === PldArchivos::RAIZ);

rrmdir($base);
check('carpeta temporal limpiada', !is_dir($base));

finish();
