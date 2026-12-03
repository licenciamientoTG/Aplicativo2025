<?php
/**
 * Tg6RazonSocial — regla SQL que liga a cada cliente de TG6 con UNA razón social
 * según las estaciones donde consume.
 *
 * Razón del cliente = la única TG.dbo.Estaciones.codemp de todos sus despachos desde
 * la fecha dada. Si consume en 2 o más razones, no tiene despachos o alguna estación
 * no tiene empresa, queda NULL. Solo llena donde ClientesTG6.razon_social_cod es NULL:
 * nunca sobrescribe una asignación.
 * Spec: docs/superpowers/specs/2026-12-02-tg6-razon-social-cliente-design.md
 */
final class Tg6RazonSocial
{
    /** Los despachos anteriores a esta fecha no cuentan para la regla. */
    public const DESDE = '2024-01-01';

    /** UPDATE que llena razon_social_cod. $clientesSql = SELECT de una columna (cod) para limitar los clientes. */
    public static function updateSql(int $desdeInt, string $clientesSql = ''): string
    {
        return "UPDATE t SET t.razon_social_cod = x.emp\n"
            . "FROM [TGV2].[dbo].[ClientesTG6] t\n"
            . "JOIN (" . self::unicaRazon($desdeInt, $clientesSql) . ") x ON x.codcli = t.cod\n"
            . "WHERE t.razon_social_cod IS NULL";
    }

    /** SELECT con la cantidad de clientes que updateSql() llenaría (no escribe). */
    public static function previewSql(int $desdeInt, string $clientesSql = ''): string
    {
        return "SELECT COUNT(*) AS por_llenar\n"
            . "FROM [TGV2].[dbo].[ClientesTG6] t\n"
            . "JOIN (" . self::unicaRazon($desdeInt, $clientesSql) . ") x ON x.codcli = t.cod\n"
            . "WHERE t.razon_social_cod IS NULL";
    }

    /** Clientes (codcli) con exactamente una razón social en sus despachos, y esa razón (emp). */
    private static function unicaRazon(int $desdeInt, string $clientesSql): string
    {
        $in = $clientesSql !== '' ? "\n  AND d.codcli IN ($clientesSql)" : '';
        return "SELECT d.codcli, MIN(ISNULL(e.codemp, -1)) AS emp\n"
            . "  FROM [SG12].[dbo].[Despachos] d (NOLOCK)\n"
            . "  LEFT JOIN [TG].[dbo].[Estaciones] e ON e.Codigo = d.codgas\n"
            . "  WHERE d.fchtrn >= {$desdeInt}{$in}\n"
            . "  GROUP BY d.codcli\n"
            . "  HAVING COUNT(DISTINCT ISNULL(e.codemp, -1)) = 1 AND MIN(ISNULL(e.codemp, -1)) <> -1";
    }
}
