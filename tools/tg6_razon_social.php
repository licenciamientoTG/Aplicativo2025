<?php
/**
 * TG6: carga de la razón social por cliente (ClientesTG6.razon_social_cod).
 *
 *   php tools/tg6_razon_social.php                        Vista previa: clientes con UNA sola razón (no escribe)
 *   php tools/tg6_razon_social.php --aplicar              Los llena
 *   php tools/tg6_razon_social.php --principal            Vista previa: clientes con 2+ razones, a los que se
 *                                                         les daría la de más litros (no escribe)
 *   php tools/tg6_razon_social.php --principal --aplicar  Les asigna esa razón principal
 *
 * --principal se limita a los clientes con consumo este año o el anterior (los de las tablas de TG6).
 * Requiere haber corrido antes docs/sql/clientes_tg6_razon_social.sql (agrega la columna).
 * Solo llena donde la columna es NULL: nunca sobrescribe una asignación.
 * Spec: docs/superpowers/specs/2026-12-02-tg6-razon-social-cliente-design.md
 */

$_SERVER['DOCUMENT_ROOT'] = dirname(__DIR__);
$_SERVER['REQUEST_URI']   = '/tools/tg6_razon_social';
chdir($_SERVER['DOCUMENT_ROOT']);

require '_assets/classes/header.class.php';
require '_assets/classes/php_functions.php';
require_once '_assets/models/Model.php';
require_once '_assets/models/CreDebMensualModel.php';

$aplicar   = in_array('--aplicar', $argv ?? [], true);
$principal = in_array('--principal', $argv ?? [], true);
$model = new CreDebMensualModel();

if ($principal) {
    $anio = (int)date('Y');
    $clientes = "SELECT DISTINCT cliente_id FROM [TGV2].[dbo].[ConsumoCreditoDebitoMensual] WHERE [año] IN ({$anio}, " . ($anio - 1) . ")";
    $porLlenar = $model->preview_principal_razon_social($clientes);
    echo "Se les daría su razón principal (la de más litros desde " . Tg6RazonSocial::DESDE . ") a {$porLlenar} clientes con 2 o más razones.\n";
    if ($aplicar) {
        $model->fill_principal_razon_social($clientes);
        echo "Llenados: {$porLlenar}\n";
    } else {
        echo "Vista previa: no se escribió nada. Usa --principal --aplicar para llenar.\n";
    }
} else {
    $porLlenar = $model->preview_razon_social();
    echo "Se llenarían {$porLlenar} clientes (consumen en una sola razón social desde " . Tg6RazonSocial::DESDE . ").\n";
    if ($aplicar) {
        $model->fill_razon_social();
        echo "Llenados: {$porLlenar}\n";
    } else {
        echo "Vista previa: no se escribió nada. Usa --aplicar para llenar.\n";
    }
}

echo "\nClientes por razón social asignada:\n";
$reparto = $model->sql->select(
    "SELECT ISNULL(e.den, '(sin asignar)') AS razon, COUNT(*) AS clientes
     FROM [TGV2].[dbo].[ClientesTG6] t
     LEFT JOIN [SG12].[dbo].[Empresas] e ON e.cod = t.razon_social_cod
     GROUP BY e.den ORDER BY 2 DESC", []) ?: [];
foreach ($reparto as $r) {
    printf("  %-45s %6d\n", $r['razon'], $r['clientes']);
}
