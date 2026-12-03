<?php
declare(strict_types=1);

/**
 * Pruebas de ComparativoApi (validaciones y cliente HTTP del ApiER para la pestaña Comparativo).
 * No necesita base de datos ni red:
 *
 *     php tests/ComparativoApiTest.php
 *
 * Termina con código 1 si alguna prueba falla.
 */
require __DIR__ . '/../_assets/classes/ComparativoApi.class.php';

$failures = 0;
function check(string $name, bool $condition): void
{
    global $failures;
    echo ($condition ? 'ok    ' : 'FALLA ') . $name . "\n";
    if (!$condition) {
        $failures++;
    }
}

$base = ['from' => '2026-11-01', 'until' => '2026-11-07', 'codgas' => '2', 'modo' => 'todo'];
$con = static fn (array $cambios): array => array_merge($base, $cambios);

check('parámetros válidos', ComparativoApi::validarParametros($base) === ['from' => '2026-11-01', 'until' => '2026-11-07', 'codgas' => 2, 'modo' => 'todo']);
check('codgas 0 = todas', ComparativoApi::validarParametros($con(['codgas' => '0']))['codgas'] === 0);
check('sin codgas = todas', ComparativoApi::validarParametros(array_diff_key($base, ['codgas' => 1]))['codgas'] === 0);
check('fecha inexistente', ComparativoApi::validarParametros($con(['from' => '2026-02-30'])) === null);
check('fecha en otro formato', ComparativoApi::validarParametros($con(['from' => '01/11/2026'])) === null);
check('fecha vacía o ausente', ComparativoApi::validarParametros($con(['until' => ''])) === null && ComparativoApi::validarParametros(['modo' => 'todo']) === null);
check('fecha como arreglo', ComparativoApi::validarParametros($con(['from' => ['2026-11-01']])) === null);
check('rango invertido', ComparativoApi::validarParametros($con(['until' => '2026-10-31'])) === null);
check('92 días se aceptan', ComparativoApi::validarParametros($con(['from' => '2026-10-01', 'until' => '2026-12-31'])) !== null);
check('93 días se rechazan', ComparativoApi::validarParametros($con(['from' => '2026-10-01', 'until' => '2027-01-01'])) === null);
foreach (['-1', 'abc', '1.5', '', ' 2', '2;DROP'] as $malo) {
    check("codgas '$malo' se rechaza", ComparativoApi::validarParametros($con(['codgas' => $malo])) === null);
}
foreach (['facturado', 'no_facturado', 'todo'] as $modo) {
    check("modo $modo", ComparativoApi::validarParametros($con(['modo' => $modo]))['modo'] === $modo);
}
check('modo desconocido', ComparativoApi::validarParametros($con(['modo' => 'x'])) === null);

check('job_id válido', ComparativoApi::jobIdValido(str_repeat('a', 32)) && ComparativoApi::jobIdValido('0123456789abcdef0123456789abcdef'));
check('job_id con ../', !ComparativoApi::jobIdValido('../etc/passwd'));
check('job_id corto, largo o en mayúsculas', !ComparativoApi::jobIdValido('abc') && !ComparativoApi::jobIdValido(str_repeat('a', 33)) && !ComparativoApi::jobIdValido(str_repeat('A', 32)));

check('URL base del ApiER', ComparativoApi::URL_BASE === 'http://192.168.0.109:82/api/comparativo/');
$r = ComparativoApi::llamar('GET', 'estado/x/', [], 2, 'http://127.0.0.1:1/');
check('fallo de red = status 0 sin excepción', $r['status'] === 0 && $r['body'] === '');

exit($failures === 0 ? 0 : 1);
