<?php
/**
 * Tg6Sync — hasta qué día se sincroniza un mes de ConsumoCreditoDebitoMensual.
 *
 * El mes en curso se sincroniza solo hasta AYER: así el consumo guardado cubre días completos y
 * coincide con los "días cerrados" con los que TG6 proyecta el cierre (hoy está a medias y lo inflaba).
 */
final class Tg6Sync
{
    /**
     * Último día a sincronizar del mes de $mes (cualquier día de ese mes), visto desde $hoy.
     * Mes pasado: su último día. Mes en curso: ayer. null si el mes es futuro o si aún no hay días cerrados (día 1).
     */
    public static function hasta(DateTimeInterface $mes, DateTimeInterface $hoy): ?DateTimeImmutable
    {
        $hoy = DateTimeImmutable::createFromInterface($hoy)->setTime(0, 0);
        $inicio = DateTimeImmutable::createFromInterface($mes)->modify('first day of this month')->setTime(0, 0);
        if ($inicio > $hoy) {
            return null;
        }
        $finMes = $inicio->modify('last day of this month');
        $ayer = $hoy->modify('-1 day');
        $hasta = $finMes < $ayer ? $finMes : $ayer;
        return $hasta < $inicio ? null : $hasta;
    }

    /**
     * Meses (primer día de cada uno) que la tarea nocturna vuelve a sincronizar, vistos desde $hoy.
     * El mes en curso, desde que tiene días cerrados (del día 2). Los primeros 3 días del mes también se
     * repasa el mes anterior, para recoger lo que se capturó con fecha atrasada después de su cierre.
     * @return DateTimeImmutable[] en orden cronológico
     */
    public static function mesesNocturnos(DateTimeInterface $hoy): array
    {
        $hoy = DateTimeImmutable::createFromInterface($hoy)->setTime(0, 0);
        $actual = $hoy->modify('first day of this month');
        $meses = [];
        if ((int)$hoy->format('j') <= 3) {
            $meses[] = $actual->modify('-1 month');
        }
        if (self::hasta($actual, $hoy) !== null) {
            $meses[] = $actual;
        }
        return $meses;
    }
}
