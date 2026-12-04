<?php
/**
 * Tarea programada: liga las remisiones leídas del correo con su factura de combustible y guarda el ligue
 * en TG.dbo.compras_remision_factura (remisión, UUID de la factura). Las reglas de coincidencia son las de ComprasRemisionCruce; qué se puede
 * tocar lo decide ComprasLigue (solo agrega enlaces: nunca pisa lo ya ligado ni lo manual).
 * Diseño: docs/superpowers/specs/2026-12-03-compras-ligue-remisiones-design.md
 *
 * Uso:
 *   php cron\ligar_remisiones.php [--aplicar] [--desde=AAAA-MM-DD] [--hasta=AAAA-MM-DD]
 *   Sin --aplicar solo imprime lo que haría (no escribe nada).
 *   --desde: default el mayor entre ComprasLigueModel::DESDE (el lector empezó el 2026-11-21; lo anterior no se reprocesa) y hoy menos
 *            VENTANA_DIAS (90) días, para que cada corrida cueste lo mismo con los meses.
 *   --hasta: default hoy.
 *   Salida: 0 ok, 1 error (SQL sin correr, BD caída), 2 otra corrida en curso.
 *
 * Tarea sya_ligar_remisiones en 192.168.0.3, cada 15 minutos:
 *   cmd.exe /d /c C:\php\php.exe cron\ligar_remisiones.php --aplicar >> logs\ligar_remisiones.log 2>&1
 *   Iniciar en: C:\inetpub\wwwroot\TG_PHP
 * (la ruta HTTP no sirve para el cron porque index.php exige sesión).
 */

$_SERVER['DOCUMENT_ROOT'] = dirname(__DIR__);
$_SERVER['REQUEST_URI']   = '/cron/ligar_remisiones';
chdir($_SERVER['DOCUMENT_ROOT']);

require '_assets/classes/header.class.php';
require '_assets/classes/php_functions.php';
require '_assets/classes/autoload.php';

function log_ligue(string $msg): void
{
    echo '[' . date('Y-m-d H:i:s') . '] ' . $msg . "\n";
}

// Por default no se mira más atrás de VENTANA_DIAS: el costo de cada corrida no crece con los meses (un relleno viejo se pide con --desde).
$opts = ['aplicar' => false, 'desde' => max(ComprasLigueModel::DESDE, date('Y-m-d', strtotime('-' . ComprasLigueModel::VENTANA_DIAS . ' days'))),
         'hasta' => date('Y-m-d'), 'espera' => 0];
foreach (array_slice($argv ?? [], 1) as $a) {
    if ($a === '--aplicar') {
        $opts['aplicar'] = true;
    } elseif (preg_match('/^--(desde|hasta)=(\d{4}-\d{2}-\d{2})$/', $a, $m)) {
        $opts[$m[1]] = $m[2];
    } elseif (preg_match('/^--espera=(\d{1,3})$/', $a, $m)) {
        $opts['espera'] = (int)$m[1]; // solo para probar el candado
    } else {
        log_ligue("Argumento no reconocido: $a");
        exit(1);
    }
}
foreach (['desde', 'hasta'] as $k) {
    $d = DateTime::createFromFormat('Y-m-d', $opts[$k]);
    if (!$d || $d->format('Y-m-d') !== $opts[$k]) {
        log_ligue("Fecha inválida en --$k: {$opts[$k]}");
        exit(1);
    }
}

register_shutdown_function(function () {
    $e = error_get_last();
    if ($e && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        log_ligue("FATAL: {$e['message']} en {$e['file']}:{$e['line']}");
    }
});

// Candado: dos corridas simultáneas no se pisan (la tarea cada 15 min y una corrida a mano).
$candado = fopen(sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'ligar_remisiones.lock', 'c');
if (!$candado || !flock($candado, LOCK_EX | LOCK_NB)) {
    log_ligue('Hay otra corrida en curso; salgo sin hacer nada.');
    exit(2);
}

try {
    $modo = $opts['aplicar'] ? 'APLICAR' : 'EN SECO (no escribe)';
    log_ligue("Ligue de remisiones $modo, desde {$opts['desde']} hasta {$opts['hasta']}");

    $ligue = new ComprasLigueModel();
    if (!$ligue->disponible()) {
        log_ligue('Falta correr docs/sql/compras_ligue_remisiones_2026-12-03.sql en TG. No se hace nada.');
        exit(1);
    }
    if ($opts['espera'] > 0) {
        sleep($opts['espera']);
    }

    $registro  = new ComprasRegistroModel();
    $facturas  = $registro->facturasParaLigar(date('Y-m-d', strtotime($opts['desde'] . ' -' . ComprasLigue::VENTANA_ANTES . ' days')), $opts['hasta']);
    $remisiones = $ligue->remisionesParaLigue($opts['desde']);
    $ligues     = $ligue->liguesParaLigue($opts['desde']);
    if ($facturas === false || $remisiones === false || $ligues === false) {
        log_ligue('No se pudieron leer facturas o remisiones de la BD.');
        exit(1);
    }
    $facturas = array_values(array_filter($facturas, fn($f) => ($f['origen'] ?? '') === 'factura'));

    $plan = ComprasLigue::planear($facturas, $remisiones, $ligues);
    $yaLigadas = count(array_unique(array_column(array_filter($ligues, fn($l) => $l['origen'] !== 'quitada'), 'remision_id')));
    $res = $plan['resumen'];
    log_ligue(sprintf('Facturas %d, remisiones válidas %d (con factura ya %d), enlaces guardados %d.',
        count($facturas), count($remisiones), $yaLigadas, count($ligues)));
    log_ligue(sprintf('Plan: %d enlaces nuevos (%d facturas, %d remisiones); varias candidatas %d; disputadas %d.',
        $res['ligues'], $res['facturas_ligadas'], $res['remisiones_ligadas'], $res['varias'], $res['disputadas']));
    foreach (array_slice($plan['ligar'], 0, 20) as $l) {
        echo "    {$l['uuid']} <- remisión {$l['remision_id']} ({$l['origen']})\n";
    }
    if (count($plan['ligar']) > 20) {
        echo '    ... y ' . (count($plan['ligar']) - 20) . " más\n";
    }
    if ($plan['disputadas']) {
        echo '    disputadas: ' . implode(',', $plan['disputadas']) . "\n";
    }

    if ($opts['aplicar']) {
        $n = $ligue->aplicarLigues($plan['ligar']);
        $ligue->marcar($plan['varias'], 'varias');
        $ligue->marcar($plan['disputadas'], 'disputada');
        $sueltas = $ligue->soltarMarcas(array_merge($plan['varias'], $plan['disputadas']), $opts['desde']);
        log_ligue("Aplicado: $n enlaces agregados (de " . count($plan['ligar']) . " planeados), marcas retiradas $sueltas.");
    } else {
        log_ligue('En seco: no se escribió nada. Usa --aplicar para guardar.');
    }
    exit(0);
} catch (Throwable $e) {
    log_ligue('ERROR: ' . $e->getMessage() . ' en ' . $e->getFile() . ':' . $e->getLine());
    exit(1);
}
