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

    /** Nombres cortos para mostrar en pantalla (cod de SG12.dbo.Empresas => nombre). La BD conserva el nombre completo. */
    private const NOMBRES_CORTOS = [
        10 => 'Custodia',        // ESTACION CUSTODIA
        11 => 'SYC',             // Servicio SYC S.A. de C.V.
        14 => 'Clara',           // DISTRIBUIDORA CLARA
        15 => 'Jarudo',          // SERVICIO EL JARUDO
        16 => 'Gasomex',         // DISTRIBUIDORA GASO MEX
        17 => 'VILLA AHUMADA',   // GASOLINERA VILLA AHUMADA
        18 => 'El Castaño',      // SERVICIOS GASOLINEROS EL CASTAÑO
        21 => 'TSA',             // GRUPO OPERADOR GASOLINERO TSA DEL CENTRO
        23 => 'Armandino',       // HECTOR ARMANDINO FIERRO HOLGUIN
    ];

    /** Nombre para mostrar de una razón social: el corto si existe, si no el de la BD; '' si no hay razón. */
    public static function nombreCorto(int|string|null $cod, ?string $den): string
    {
        return self::NOMBRES_CORTOS[(int)$cod] ?? trim((string)$den);
    }

    /**
     * UPDATE que llena razon_social_cod. $clientesSql = SELECT de una columna (cod) para limitar los clientes.
     * @internal $clientesSql se concatena tal cual: nunca debe armarse con datos del usuario.
     */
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

    /**
     * UPDATE para clientes que consumen en 2 o más razones: les da la de más litros desde $desdeInt
     * (empate: la de menor codemp; las estaciones sin empresa no cuentan). Solo llena donde es NULL.
     * @internal $clientesSql se concatena tal cual: nunca debe armarse con datos del usuario.
     */
    public static function updatePrincipalSql(int $desdeInt, string $clientesSql = ''): string
    {
        return "UPDATE t SET t.razon_social_cod = x.emp
"
            . "FROM [TGV2].[dbo].[ClientesTG6] t
"
            . "JOIN (" . self::principalRazon($desdeInt, $clientesSql) . ") x ON x.codcli = t.cod
"
            . "WHERE t.razon_social_cod IS NULL";
    }

    /** SELECT con la cantidad de clientes que updatePrincipalSql() llenaría (no escribe). */
    public static function previewPrincipalSql(int $desdeInt, string $clientesSql = ''): string
    {
        return "SELECT COUNT(*) AS por_llenar
"
            . "FROM [TGV2].[dbo].[ClientesTG6] t
"
            . "JOIN (" . self::principalRazon($desdeInt, $clientesSql) . ") x ON x.codcli = t.cod
"
            . "WHERE t.razon_social_cod IS NULL";
    }

    /**
     * Texto "dónde consume" de un cliente: razones con su % de litros, de mayor a menor.
     * $filas = [['emp' => cod, 'den' => nombre BD, 'litros' => n], …]. Vacío si no hay litros.
     */
    public static function dondeConsume(array $filas): string
    {
        $total = 0.0;
        foreach ($filas as $f) {
            $total += (float)$f['litros'];
        }
        if ($total <= 0) {
            return '';
        }
        usort($filas, fn($a, $b) => ((float)$b['litros'] <=> (float)$a['litros']) ?: ((int)$a['emp'] <=> (int)$b['emp']));
        $partes = [];
        foreach ($filas as $f) {
            $pct = (float)$f['litros'] * 100 / $total;
            $partes[] = self::nombreCorto($f['emp'], $f['den']) . ' ' . ($pct < 1 ? '<1' : (string)round($pct)) . ' %';
        }
        return implode(' · ', $partes);
    }

    /**
     * LEFT JOIN (alias k) a los clientes con consumo del tipo dado (28 crédito, 127 débito).
     * $cuentaCol = columna de la cuenta en la consulta que lo usa (ej. 's.cod').
     */
    public static function joinClientesDelTipo(int $tipo, string $cuentaCol): string
    {
        return "LEFT JOIN (SELECT DISTINCT cliente_id FROM [TGV2].[dbo].[ConsumoCreditoDebitoMensual] WHERE tipo_id = {$tipo}) k "
            . "ON k.cliente_id = {$cuentaCol}";
    }

    /**
     * Razón social de un RFC (agrupando sus cuentas, con t = ClientesTG6 y k = joinClientesDelTipo):
     * la de sus cuentas DEL TIPO si las asignadas son todas la misma; si difieren, NULL (sin asignar).
     * COUNT(DISTINCT) ignora las cuentas en NULL.
     */
    public static function razonRfcSql(): string
    {
        $c = 'CASE WHEN k.cliente_id IS NOT NULL THEN t.razon_social_cod END';
        return "CASE WHEN COUNT(DISTINCT {$c}) = 1 THEN MIN({$c}) END";
    }

    /** Por cliente (codcli) con 2 o más razones, la razón (emp) con más litros desde $desdeInt (n = cuántas razones tiene). */
    private static function principalRazon(int $desdeInt, string $clientesSql): string
    {
        $in = $clientesSql !== '' ? "
      AND d.codcli IN ($clientesSql)" : '';
        return "SELECT r.codcli, r.emp FROM (
"
            . "    SELECT d.codcli, e.codemp AS emp,
"
            . "           ROW_NUMBER() OVER (PARTITION BY d.codcli ORDER BY SUM(d.can) DESC, e.codemp) AS rn,
"
            . "           COUNT(*) OVER (PARTITION BY d.codcli) AS n
"
            . "    FROM [SG12].[dbo].[Despachos] d (NOLOCK)
"
            . "    JOIN [TG].[dbo].[Estaciones] e ON e.Codigo = d.codgas
"
            . "    WHERE d.fchtrn >= {$desdeInt} AND e.codemp IS NOT NULL{$in}
"
            . "    GROUP BY d.codcli, e.codemp
"
            . "  ) r WHERE rn = 1 AND n >= 2";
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
