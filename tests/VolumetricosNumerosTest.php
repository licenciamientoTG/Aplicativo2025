<?php
declare(strict_types=1);
/**
 * Un número que no cabe en la base se rechaza diciendo cuál es. No usa la base.
 *   php tests/VolumetricosNumerosTest.php
 */
require __DIR__ . '/../_assets/models/VolumetricosModel.php';

$revisar = static function (string $clase, array $d): string {
    try {
        (new ReflectionMethod(VolumetricosModel::class, 'revisarNumeros'))->invoke(null, $clase, $d);
        return '';
    } catch (RuntimeException $e) {
        return $e->getMessage();
    }
};
$diesel = ['clave_producto' => 'PR03', 'marca_comercial' => 'Diesel Automotriz'];
$malo = $revisar('producto', $diesel + ['existencia_final' => '-5070602400912917600000000000000.000']);
$casos = [
    'existencia imposible: dice producto, dato y valor' => str_contains($malo, 'Diesel Automotriz')
        && str_contains($malo, 'existencia final') && str_contains($malo, '-5070602400912917600000000000000.000'),
    'existencia normal pasa' => $revisar('producto', $diesel + ['existencia_final' => '52713.695', 'rec_volumen' => '451232.570']) === '',
    'existencia negativa que cabe pasa' => $revisar('producto', $diesel + ['existencia_final' => '-12.500']) === '',
    'texto en lugar de número se rechaza' => $revisar('producto', $diesel + ['existencia_final' => 'NaN']) !== '',
    'volumen imposible en un movimiento' => str_contains($revisar('movimiento', ['cfdi_uuid' => 'ABC', 'volumen' => '1e20']), 'ABC'),
];
foreach ($casos as $n => $ok) echo $ok ? 'ok    ' : 'MAL   ', $n, "\n";
exit(in_array(false, $casos, true) ? 1 : 0);
