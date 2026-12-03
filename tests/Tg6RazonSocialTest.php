<?php
declare(strict_types=1);

/**
 * Pruebas de Tg6RazonSocial (regla SQL: razón social única por cliente):
 *
 *     php tests/Tg6RazonSocialTest.php
 *
 * No necesita base de datos. Termina con código 1 si alguna prueba falla.
 */
require __DIR__ . '/support.php';
require __DIR__ . '/../_assets/classes/Tg6RazonSocial.class.php';

$squash = static fn (string $s): string => preg_replace('/\s+/', ' ', trim($s));
$sql = $squash(Tg6RazonSocial::updateSql(45291));

check('desde es 2024-01-01', Tg6RazonSocial::DESDE === '2024-01-01');
check('actualiza ClientesTG6 y asigna la razón',
    str_contains($sql, 'UPDATE t SET t.razon_social_cod = x.emp FROM [TGV2].[dbo].[ClientesTG6] t'));
check('solo llena donde es NULL (nunca sobrescribe)', str_contains($sql, 'WHERE t.razon_social_cod IS NULL'));
check('ventana desde la fecha dada', str_contains($sql, 'd.fchtrn >= 45291'));
check('estación fuera de TG.Estaciones también cuenta (LEFT JOIN)',
    str_contains($sql, 'LEFT JOIN [TG].[dbo].[Estaciones] e ON e.Codigo = d.codgas'));
check('una sola razón y ninguna estación sin empresa',
    str_contains($sql, 'HAVING COUNT(DISTINCT ISNULL(e.codemp, -1)) = 1 AND MIN(ISNULL(e.codemp, -1)) <> -1'));
check('sin lista de clientes no filtra por codcli', !str_contains($sql, 'd.codcli IN'));
check('con lista de clientes filtra por codcli',
    str_contains($squash(Tg6RazonSocial::updateSql(45291, 'SELECT 7 AS cod')), 'd.codcli IN (SELECT 7 AS cod)'));

$prev = $squash(Tg6RazonSocial::previewSql(45291));
check('vista previa cuenta lo que se llenaría', str_contains($prev, 'COUNT(*) AS por_llenar'));
check('vista previa no escribe', !str_contains($prev, 'UPDATE'));
check('vista previa usa la misma regla',
    str_contains($prev, 'HAVING COUNT(DISTINCT ISNULL(e.codemp, -1)) = 1') && str_contains($prev, 't.razon_social_cod IS NULL'));

// --- razón del RFC: solo cuentas del tipo de la tabla (crédito 28 / débito 127) ---
$j28 = $squash(Tg6RazonSocial::joinClientesDelTipo(28, 's.cod'));
check('join de RFC filtra por el tipo pedido (28)',
    str_contains($j28, 'WHERE tipo_id = 28') && str_contains($j28, 'ON k.cliente_id = s.cod'));
check('join de RFC filtra por el tipo pedido (127)',
    str_contains($squash(Tg6RazonSocial::joinClientesDelTipo(127, 's.cod')), 'WHERE tipo_id = 127'));
$expr = $squash(Tg6RazonSocial::razonRfcSql());
check('razón del RFC solo cuenta cuentas del tipo (k)',
    substr_count($expr, 'CASE WHEN k.cliente_id IS NOT NULL THEN t.razon_social_cod END') === 2);
check('razón del RFC exige una sola razón distinta', str_contains($expr, 'COUNT(DISTINCT CASE WHEN k.cliente_id IS NOT NULL THEN t.razon_social_cod END) = 1'));

// --- nombres cortos (solo visual; la BD conserva el nombre completo) ---
check('TSA (cod 21)', Tg6RazonSocial::nombreCorto(21, 'GRUPO OPERADOR GASOLINERO TSA DEL CENTRO') === 'TSA');
check('Armandino (cod 23)', Tg6RazonSocial::nombreCorto(23, 'HECTOR ARMANDINO FIERRO HOLGUIN') === 'Armandino');
check('VILLA AHUMADA (cod 17)', Tg6RazonSocial::nombreCorto(17, 'GASOLINERA VILLA AHUMADA') === 'VILLA AHUMADA');
check('El Castaño (cod 18)', Tg6RazonSocial::nombreCorto(18, 'SERVICIOS GASOLINEROS EL CASTAÑO') === 'El Castaño');
check('Gasomex (cod 16)', Tg6RazonSocial::nombreCorto(16, 'DISTRIBUIDORA GASO MEX') === 'Gasomex');
check('Clara (cod 14)', Tg6RazonSocial::nombreCorto(14, 'DISTRIBUIDORA CLARA') === 'Clara');
check('Jarudo (cod 15)', Tg6RazonSocial::nombreCorto(15, 'SERVICIO EL JARUDO') === 'Jarudo');
check('SYC (cod 11)', Tg6RazonSocial::nombreCorto(11, 'Servicio SYC S.A. de C.V.') === 'SYC');
check('Custodia (cod 10)', Tg6RazonSocial::nombreCorto(10, 'ESTACION CUSTODIA') === 'Custodia');
check('sin nombre corto devuelve el de la BD', Tg6RazonSocial::nombreCorto(1, 'DIAZ GAS') === 'DIAZ GAS');
check('código como texto también (llega así de la BD)', Tg6RazonSocial::nombreCorto('21', 'x') === 'TSA');
check('sin razón devuelve vacío', Tg6RazonSocial::nombreCorto(null, null) === '');

// --- razón principal de los mixtos: la de más litros ---
$pr = $squash(Tg6RazonSocial::updatePrincipalSql(45291));
check('principal: solo llena NULL', str_contains($pr, 'WHERE t.razon_social_cod IS NULL'));
check('principal: la razón con más litros (desempate: menor codemp)',
    str_contains($pr, 'ROW_NUMBER() OVER (PARTITION BY d.codcli ORDER BY SUM(d.can) DESC, e.codemp)') && str_contains($pr, 'WHERE rn = 1'));
check('principal: las estaciones sin empresa no cuentan', str_contains($pr, 'e.codemp IS NOT NULL'));
check('principal: ventana desde la fecha', str_contains($pr, 'd.fchtrn >= 45291'));
check('principal: sin lista no filtra por codcli', !str_contains($pr, 'd.codcli IN'));
check('principal: con lista filtra por codcli',
    str_contains($squash(Tg6RazonSocial::updatePrincipalSql(45291, 'SELECT 7 AS cod')), 'd.codcli IN (SELECT 7 AS cod)'));
$pp = $squash(Tg6RazonSocial::previewPrincipalSql(45291));
check('principal: solo clientes con 2 o más razones (no a los de una sola)',
    str_contains($pr, 'COUNT(*) OVER (PARTITION BY d.codcli) AS n') && str_contains($pr, 'WHERE rn = 1 AND n >= 2'));
check('principal: la vista previa usa la misma condición de 2 o más razones',
    str_contains($squash(Tg6RazonSocial::previewPrincipalSql(45291)), 'WHERE rn = 1 AND n >= 2'));
check('principal: vista previa cuenta y no escribe', str_contains($pp, 'COUNT(*) AS por_llenar') && !str_contains($pp, 'UPDATE'));

// --- "dónde consume" ---
check('dondeConsume: 70/30 con nombres cortos y orden por litros',
    Tg6RazonSocial::dondeConsume([
        ['emp' => 16, 'den' => 'DISTRIBUIDORA GASO MEX', 'litros' => 300.0],
        ['emp' => 1, 'den' => 'DIAZ GAS', 'litros' => 700.0],
    ]) === 'DIAZ GAS 70 % · Gasomex 30 %');
check('dondeConsume: menos de 1 % se muestra <1 %',
    Tg6RazonSocial::dondeConsume([
        ['emp' => 1, 'den' => 'DIAZ GAS', 'litros' => 9990.0],
        ['emp' => 21, 'den' => 'GRUPO OPERADOR GASOLINERO TSA DEL CENTRO', 'litros' => 10.0],
    ]) === 'DIAZ GAS 100 % · TSA <1 %');
check('dondeConsume: sin despachos es vacío', Tg6RazonSocial::dondeConsume([]) === '');
check('dondeConsume: litros en cero es vacío', Tg6RazonSocial::dondeConsume([['emp' => 1, 'den' => 'DIAZ GAS', 'litros' => 0.0]]) === '');
check('dondeConsume: litros como texto (así llegan de la BD)',
    Tg6RazonSocial::dondeConsume([['emp' => '1', 'den' => 'DIAZ GAS', 'litros' => '50.5']]) === 'DIAZ GAS 100 %');

exit($GLOBALS['failures'] ? 1 : 0);
