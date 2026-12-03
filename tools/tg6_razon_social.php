<?php
/**
 * TG6: carga inicial de la razón social por cliente (ClientesTG6.razon_social_cod).
 *
 *   php tools/tg6_razon_social.php            Vista previa: cuántos clientes se llenarían (no escribe)
 *   php tools/tg6_razon_social.php --aplicar  Llena los que consumen en una sola razón social
 *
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

$aplicar = in_array('--aplicar', $argv ?? [], true);
$model = new CreDebMensualModel();

$porLlenar = $model->preview_razon_social();
echo "Se llenarían {$porLlenar} clientes (consumen en una sola razón social desde " . Tg6RazonSocial::DESDE . ").\n";

if ($aplicar) {
    $llenados = $model->fill_razon_social();
    echo "Llenados: {$llenados}\n";
} else {
    echo "Vista previa: no se escribió nada. Usa --aplicar para llenar.\n";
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
