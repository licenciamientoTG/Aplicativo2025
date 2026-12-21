<?php
declare(strict_types=1);

// Prueba el contrato del controlador sin acceder a la base de datos.
class BitacoraMantenimientoModel {
    public bool $programador = true;
    public array $guardado = [];
    public function permiso(int $id, string $accion): bool { return $this->programador && $accion === 'administrar'; }
    public function esSuperAdmin(int $id): bool { return false; }
    public function encargado(int $id, int $estacion): bool { return false; }
    public function estacionExiste(int $estacion): bool { return $estacion === 7; }
    public function responsables(int $estacion, string $tipo): array {
        return $tipo === 'mantenimiento' ? [['Id'=>5,'Nombre'=>'Personal móvil']] : [['Id'=>8,'Nombre'=>'Encargado']];
    }
    public function programar(array $datos, int $usuario): int { $this->guardado = $datos; return 42; }
}
$resultado = null;
function json_output(array $data): void { global $resultado; $resultado = $data; }
require __DIR__ . '/../_assets/controllers/bitacora_mantenimiento.php';
$reflection = new ReflectionClass(bitacora_mantenimiento::class);
$controller = $reflection->newInstanceWithoutConstructor();
$model = new BitacoraMantenimientoModel();
$reflection->getProperty('model')->setValue($controller, $model);
$_SESSION = ['tg_user'=>['Id'=>1], 'tableros_csrf'=>'token'];
$_SERVER['REQUEST_METHOD'] = 'GET';
$_GET = ['tipo'=>'mantenimiento'];
$controller->responsables();
if (!($resultado['success'] ?? false) || ($resultado['usuarios'][0]['Id'] ?? null) !== 5) throw new RuntimeException('Mantenimiento debe poder consultarse sin estación.');
$_GET = ['tipo'=>'encargado'];
$controller->responsables();
if (($resultado['success'] ?? true) || http_response_code() !== 403) throw new RuntimeException('El encargado requiere una estación.');
http_response_code(200);
$_GET = ['tipo'=>'encargado', 'estacion'=>'7'];
$controller->responsables();
if (!($resultado['success'] ?? false) || ($resultado['usuarios'][0]['Id'] ?? null) !== 8) throw new RuntimeException('No se cargó el encargado de la estación.');
$model->programador = false;
$controller->responsables();
if (($resultado['success'] ?? true) || http_response_code() !== 403) throw new RuntimeException('La consulta requiere autorización.');
$model->programador = true;
http_response_code(200);
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = ['csrf_token'=>'token','estacion'=>'7','actividad'=>'Revisión','fecha_programada'=>'2026-12-15','firmas_requeridas'=>'1','responsable_tipo'=>'mantenimiento','responsable_usuario_id'=>'5','responsable_mantenimiento'=>'Nombre inventado','responsable_encargado'=>'Nombre inventado'];
$controller->programar();
if (!($resultado['success'] ?? false) || $model->guardado['responsable_mantenimiento'] !== 'Personal móvil' || $model->guardado['responsable_encargado'] !== null) throw new RuntimeException('El responsable debe provenir de la selección validada.');
echo "BitacoraResponsablesTest: OK\n";
