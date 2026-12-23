<?php
// Programar precios (Supply::send_prices): validación, producto por estación,
// fallas parciales y bitácora. No toca la base de datos.
// php tests/ProgramarPreciosTest.php
require __DIR__ . '/support.php';
ob_start(); // http_response_code() necesita que no haya salida previa
$_SERVER['DOCUMENT_ROOT'] = dirname(__DIR__);
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SESSION = ['tg_user' => ['Id' => 1]];

class Respuesta extends Exception { public function __construct(public array $json) { parent::__construct(); } }
function authorized($id) { return $GLOBALS['permiso']; }
function json_output($json) { throw new Respuesta($json); }
function dateToInt($date) { return 46000; }
function binnacle_register_prices(...$args) { $GLOBALS['bitacora'][] = $args[2]; }

class Model { public $sql; public $databases = [2 => 'E2', 33 => 'E33', 39 => 'E39', 5 => 'E5', 6 => 'E6']; }
class TVariasModel { public function get_ieps() { return [['abr' => 7.0], ['abr' => 5.0], ['abr' => 6.0]]; } }
class EstacionesModel { public function get_iva($c) { return 16; } }
class GasolinerasModel {
    public function get_station_servers_TG() { return array_map(fn($c) => ['Codigo' => $c, 'Servidor' => "s$c"], [2, 33, 39, 5, 6]); }
    public function is_station_online($s) { return !in_array($s, $GLOBALS['caidas']); }
}
class SqlFalso {
    public array $filas = [];
    public function insert($q, $p) {
        $destino = str_contains($q, '[SG12]') ? 'SG12' : 'estacion';
        if (in_array("$destino:{$p[1]}", $GLOBALS['fallan'])) throw new Exception('falla');
        $this->filas[] = [$destino, $p[1], $p[0]];
        return true;
    }
}
require __DIR__ . '/../_assets/models/PreciosModel.php';
require __DIR__ . '/../_assets/controllers/supply.php';

function programar(array $post = [], array $caidas = [], array $fallan = [], bool $permiso = true): array {
    [$GLOBALS['caidas'], $GLOBALS['fallan'], $GLOBALS['permiso'], $GLOBALS['bitacora']] = [$caidas, $fallan, $permiso, []];
    $_POST = $post + ['product' => '179', 'from' => date('Y-m-d'), 'hour' => '22:00', 'pre' => '23.99', 'codgas' => ['2', '33', '5']];
    $s = (new ReflectionClass(Supply::class))->newInstanceWithoutConstructor();
    $s->gasolinerasModel = new GasolinerasModel; $s->tvariasModel = new TVariasModel; $s->estacionesModel = new EstacionesModel;
    $s->preciosModel = new PreciosModel; $s->preciosModel->sql = $sql = new SqlFalso;
    try { $s->send_prices(); } catch (Respuesta $r) { return [$r->json, $sql->filas]; }
    return [[], $sql->filas];
}
$estados = fn(array $json) => array_column($json['results'] ?? [], 'status', 'codgas');

[$json, $filas] = programar();
check('todas ok', $estados($json) === [2 => 'ok', 33 => 'ok', 5 => 'ok']);
check('solo la 33 cambia a 192; la 5 conserva 179', array_column(array_filter($filas, fn($f) => $f[0] === 'SG12'), 2, 1) === [2 => 179, 33 => 192, 5 => 179]);
check('una entrada de bitácora por estación', count($bitacora) === 3);

foreach (['179' => 192, '180' => 193, '181' => 181] as $pedido => $guardado) {
    [, $filas] = programar(['product' => (string) $pedido, 'codgas' => ['39']]);
    check("Gabriela Mistral (39) sola: $pedido se guarda como $guardado", array_column($filas, 2, 0) === ['SG12' => $guardado, 'estacion' => $guardado]);
}
[, $filas] = programar(['codgas' => ['39', '5']]);
check('la estación que sigue a la 39 conserva 179', array_column($filas, 2, 1) === [39 => 192, 5 => 179]);

[$json, $filas] = programar(caidas: ['s2']);
check('sin conexión no guarda y sigue con las demás', $estados($json) === [2 => 'sin_conexion', 33 => 'ok', 5 => 'ok'] && !in_array(2, array_column($filas, 1)));

[$json, $filas] = programar(fallan: ['SG12:2', 'estacion:33']);
check('falla central = error, falla estación = parcial', $estados($json) === [2 => 'error', 33 => 'parcial', 5 => 'ok']);
check('si falla la central no se escribe en la estación', !in_array(2, array_column($filas, 1)));
check('la bitácora marca el guardado parcial', count($bitacora) === 2 && str_contains($bitacora[0], 'no en la estación'));

foreach (['precio cero' => ['pre' => '0'], 'precio alto' => ['pre' => '239.9'], 'precio texto' => ['pre' => 'abc'], 'fecha pasada' => ['from' => '2020-01-01'],
          'fecha inválida' => ['from' => '2027-02-31'], 'hora inválida' => ['hour' => '25:00'], 'producto' => ['product' => '1'], 'sin estaciones' => ['codgas' => []]] as $caso => $post) {
    [$json, $filas] = programar($post);
    check("rechaza $caso sin guardar", isset($json['error']) && !$filas);
}
[$json, $filas] = programar(permiso: false);
check('sin permiso no guarda', isset($json['error']) && !$filas);
[$json] = programar(['codgas' => ['99']]);
check('estación inexistente = error', $estados($json) === [99 => 'error']);
finish();
