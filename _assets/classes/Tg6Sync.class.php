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
}
