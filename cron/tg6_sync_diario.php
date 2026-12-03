<?php
/**
 * Tarea programada: sincroniza el consumo de TG6 (ConsumoCreditoDebitoMensual, crédito y débito) igual que
 * el botón "Sincronizar" de /direction/tg6, y de paso llena la razón social de los clientes nuevos que consumen
 * en una sola razón (CreDebMensualModel::sync_month). El mes en curso va solo hasta AYER; los primeros 3 días
 * del mes se repasa también el mes anterior (Tg6Sync::mesesNocturnos).
 *
 * Tarea sya_tg6_sync_diario en 192.168.0.3, diaria a las 07:00 hora local (el último corte del día se cierra a las 06:00;
 * a las 08:00 corre la foto de clientes, así no se empalman):
 *   cmd.exe /d /c C:\php\php.exe cron\tg6_sync_diario.php >> logs\tg6_sync_diario.log 2>&1
 *   Iniciar en: C:\inetpub\wwwroot\TG_PHP
 *
 *   php cron/tg6_sync_diario.php --solo-ver   Muestra qué meses sincronizaría y no escribe nada
 *
 * Termina con código 1 si algún mes falla (la tarea queda con resultado distinto de 0).
 * Nota: la ruta HTTP /direction/sync_consumption no sirve para el cron: index.php exige sesión.
 */

$_SERVER['DOCUMENT_ROOT'] = dirname(__DIR__);
$_SERVER['REQUEST_URI']   = '/cron/tg6_sync_diario';
chdir($_SERVER['DOCUMENT_ROOT']);

require '_assets/classes/header.class.php';
require '_assets/classes/php_functions.php';
require_once '_assets/classes/Tg6Sync.class.php';
require_once '_assets/models/Model.php';
require_once '_assets/models/CreDebMensualModel.php';

set_time_limit(0);
$soloVer = in_array('--solo-ver', $argv ?? [], true);
$hoy     = new DateTimeImmutable('today');
$meses   = Tg6Sync::mesesNocturnos($hoy);
$log     = static fn (string $m) => print('[' . date('Y-m-d H:i:s') . "] $m\n");

$log('TG6 sync diario' . ($soloVer ? ' (solo ver)' : '') . ': ' . ($meses ? implode(', ', array_map(fn($m) => $m->format('Y-m'), $meses)) : 'nada que sincronizar'));
if ($soloVer || !$meses) {
    exit(0);
}

$model  = new CreDebMensualModel();
$fallas = 0;
foreach ($meses as $mes) {
    $hasta = Tg6Sync::hasta($mes, $hoy);
    if ($hasta === null) {
        continue;
    }
    $t = microtime(true);
    try {
        $filas = $model->sync_month(
            dateToInt($mes->format('Y-m-d')),
            dateToInt($hasta->format('Y-m-d')),
            (int)$mes->format('Y'),
            (int)$mes->format('n')
        );
        $log(sprintf('%s: %d filas, hasta %s, %.0f s', $mes->format('Y-m'), $filas, $hasta->format('Y-m-d'), microtime(true) - $t));
    } catch (Throwable $e) {
        $fallas++;
        $log('ERROR ' . $mes->format('Y-m') . ': ' . $e->getMessage());
    }
}
exit($fallas ? 1 : 0);
