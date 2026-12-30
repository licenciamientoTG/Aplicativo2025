<?php
declare(strict_types=1);
/**
 * Una existencia imposible se guarda como la marca de error; en ventas y compras
 * el número que no cabe se rechaza diciendo cuál es. No usa la base.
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
$existencia = static fn(string $v) => (new ReflectionMethod(VolumetricosModel::class, 'revisarNumeros'))
    ->invoke(null, 'producto', $diesel + ['existencia_final' => $v])['existencia_final'];
$marca = VolumetricosModel::EXISTENCIA_INVALIDA;
$tarifa = $revisar('producto', $diesel + ['transporte_tarifa' => '5E+30']);
$casos = [
    'existencia imposible queda marcada' => $existencia('-5070602400912917600000000000000.000') === $marca,
    'texto en lugar de número queda marcado' => $existencia('NaN') === $marca,
    'existencia normal no cambia' => $existencia('52713.695') === '52713.695',
    'existencia negativa que cabe no cambia' => $existencia('-12.500') === '-12.500',
    'otro número del producto se rechaza diciendo cuál' => str_contains($tarifa, 'Diesel Automotriz') && str_contains($tarifa, 'la tarifa de transporte'),
    'volumen imposible en un movimiento' => str_contains($revisar('movimiento', ['cfdi_uuid' => 'ABC', 'volumen' => '1e20']), 'ABC'),
];
foreach ($casos as $n => $ok) echo $ok ? 'ok    ' : 'MAL   ', $n, "\n";
exit(in_array(false, $casos, true) ? 1 : 0);
