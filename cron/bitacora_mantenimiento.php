<?php
// Programar diariamente a las 00:05 en Windows Task Scheduler. El proceso es
// idempotente y recupera meses pendientes si no se ejecutó el primer día.
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
$_SERVER['DOCUMENT_ROOT']=dirname(__DIR__);
$_SERVER['REQUEST_URI']='/cron/bitacora_mantenimiento';
chdir($_SERVER['DOCUMENT_ROOT']);
require '_assets/classes/header.class.php';
require '_assets/classes/autoload.php';
try {
    $total=(new BitacoraMantenimientoModel())->activarMes();
    if ($total===false) throw new RuntimeException('No se pudieron activar las actividades.');
    echo date('c')." Actividades activadas: $total\n";
} catch (Throwable $e) { fwrite(STDERR,date('c').' Error: '.$e->getMessage()."\n"); exit(1); }
