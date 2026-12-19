<?php
// Edición desde IT: cualquier usuario puede editarse y activarse, y el historial
// de Control de encargados queda consistente.
// php tests/UsuariosEditarEncargadoTest.php

class Model { public $sql; }
require __DIR__ . '/../_assets/models/UsuariosModel.php';

class SqlFalso {
    public array $escrituras = [];
    public string $fin = '';
    public function __construct(
        private bool $encargado,
        private array $estaciones = [5],
        private ?int $intervalo = null,          // estación del intervalo abierto
        private string $perfil = 'Encargado Estacion'
    ) {}
    public function select($query, $params = []) {
        if (str_contains($query, 'OBJECT_ID')) return [['id' => 1]];
        if (str_contains($query, 'tg_encargados_control')) return $this->encargado ? [['usuario_id' => 7]] : [];
        if (str_contains($query, 'tg_encargados_historial')) return $this->intervalo === null ? [] : [['estacion_id' => $this->intervalo]];
        if (str_contains($query, '[Perfil]')) return [['Nombre' => $this->perfil]];
        return array_map(fn($e) => ['IdEstacion' => $e], $this->estaciones);
    }
    private function escribir(string $query, array $params): bool {
        preg_match('/^\s*(UPDATE|INSERT INTO|DELETE FROM)\s+\[TG\]\.\[dbo\]\.\[(\w+)\]/i', $query, $m);
        $this->escrituras[] = [strtoupper(strtok($m[1], ' ')) . ' ' . $m[2], $params];
        if ($m[2] === 'UsuarioEstacion') $this->estaciones = str_starts_with($m[1], 'DELETE') ? [] : [(int)$params[1]];
        return true;
    }
    public function update($q, $p = []) { return $this->escribir($q, $p); }
    public function insert($q, $p = []) { return $this->escribir($q, $p); }
    public function delete($q, $p = []) { return $this->escribir($q, $p); }
    public function beginTransaction() {}
    public function commit() { $this->fin = 'commit'; }
    public function rollBack() { $this->fin = 'rollback'; }
}

function verificar(bool $condicion, string $mensaje): void {
    if (!$condicion) { fwrite(STDERR, "FALLA: $mensaje\n"); exit(1); }
}

// Guarda al usuario 7 (actor 1) y devuelve las escrituras hechas.
function guardar(SqlFalso $sql, int $estacion, int $estatus, int $perfil = 2): array {
    $m = new UsuariosModel();
    $m->sql = $sql;
    verificar($m->editUser('Ana', $perfil, 'a@x.mx', $estacion, $estatus, 7, '', null, 1) === true, 'no se pudo editar');
    verificar($sql->fin === 'commit', 'falta commit');
    return array_column($sql->escrituras, 0);
}

$u = 'UPDATE Usuario';
$cerrar = 'UPDATE tg_encargados_historial';
$abrir = 'INSERT tg_encargados_historial';
$borrarEst = 'DELETE UsuarioEstacion';
$ponerEst = 'INSERT UsuarioEstacion';
$salir = 'DELETE tg_encargados_control';

// Usuario normal
verificar(guardar(new SqlFalso(false), 5, 1) === [$u], 'sin cambios de estación no se toca UsuarioEstacion');
verificar(guardar(new SqlFalso(false, [5, 9]), 9, 1) === [$u], 'con varias estaciones no se deben pisar');
verificar(guardar(new SqlFalso(false), 8, 1) === [$u, $borrarEst, $ponerEst], 'cambio de estación');
verificar(guardar(new SqlFalso(false, []), 0, 1) === [$u], 'sin estación se queda sin estación');
verificar(guardar(new SqlFalso(false), 0, 1) === [$u, $borrarEst], 'quitar estación');

// Encargado
verificar(guardar(new SqlFalso(true, [5], 5), 5, 1) === [$u], 'editar datos no mueve el historial');
verificar(guardar(new SqlFalso(true, [5], null), 5, 1) === [$u, $abrir], 'activar abre intervalo');
verificar(guardar(new SqlFalso(true, [5], 5), 5, 0) === [$u, $cerrar], 'desactivar cierra intervalo');
verificar(guardar(new SqlFalso(true, [5], 5), 8, 1) === [$u, $borrarEst, $ponerEst, $cerrar, $abrir], 'cambio de estación mueve historial');
verificar(guardar(new SqlFalso(true, [5], 5, 'Administrador'), 5, 1) === [$u, $cerrar, $salir], 'otro perfil deja de ser encargado');
verificar(guardar(new SqlFalso(true, [5], 5), 0, 1) === [$u, $borrarEst, $cerrar, $salir], 'sin estación deja de ser encargado');

echo "OK\n";
