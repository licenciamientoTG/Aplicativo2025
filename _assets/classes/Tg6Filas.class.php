<?php
/**
 * Tg6Filas — qué filas de las tablas de consumo de TG6 se ocultan en pantalla.
 *
 * Un cliente sin razón social y con consumo 0 en todos los meses solo aparece en la tabla por movimientos de vales:
 * no consume y no hay despachos con los que decidir su razón, así que no aporta (y salía como "Sin asignar").
 * Si alguien le asignó razón a mano, se queda. El Excel de TG6 no usa esto: sigue completo.
 */
final class Tg6Filas
{
    /** Columnas de mes de una fila: claves "AAAA_M" (ej. 2026_12). */
    private static function mesesDe(array $fila): array
    {
        return array_filter($fila, static fn ($k) => preg_match('/^\d{4}_\d{1,2}$/', (string)$k) === 1, ARRAY_FILTER_USE_KEY);
    }

    /** true si la fila no tiene razón social y todos sus meses valen 0. Sin columnas de mes no decide: false. */
    public static function sinActividad(array $fila): bool
    {
        if (isset($fila['razon_social_cod']) && $fila['razon_social_cod'] !== null) {
            return false;
        }
        $meses = self::mesesDe($fila);
        if (!$meses) {
            return false;
        }
        foreach ($meses as $valor) {
            if (abs((float)$valor) > 1e-9) {
                return false;
            }
        }
        return true;
    }

    /** Las filas sin las que no tienen actividad (índices reiniciados). */
    public static function sinInactivos(array $filas): array
    {
        return array_values(array_filter($filas, static fn ($f) => !self::sinActividad($f)));
    }
}
