<?php
// Edición desde IT de un usuario dado de alta en Control de encargados.
// php tests/UsuariosEditarEncargadoTest.php

class Model { public $sql; }
require __DIR__ . '/../_assets/models/UsuariosModel.php';

class SqlFalso {
    public array $escrituras = [];
    public function __construct(private bool $encargado) {}
    public function select($query, $params = []) {
        if (str_contains($query, 'OBJECT_ID')) return [['id' => 1]];
        if (str_contains($query, 'tg_encargados_control')) return $this->encargado ? [['usuario_id' => 7]] : false;
        return [['IdUsuario' => 7]];
    }
    public function update($query, $params = []) { $this->escrituras[] = [$query, $params]; return true; }
    public function insert($query, $params = []) { $this->escrituras[] = [$query, $params]; return true; }
    public function delete($query, $params = []) { $this->escrituras[] = [$query, $params]; return true; }
}

function verificar(bool $condicion, string $mensaje): void {
    if (!$condicion) { fwrite(STDERR, "FALLA: $mensaje\n"); exit(1); }
}

function modelo(bool $encargado): UsuariosModel {
    $modelo = new UsuariosModel();
    $modelo->sql = new SqlFalso($encargado);
    return $modelo;
}

// Encargado: se guardan los datos generales, no perfil, estatus ni estación.
$m = modelo(true);
verificar($m->editUser('Ana', null, 'ana@x.mx', null, null, 7, '3', 'ana') === true, 'el encargado no se pudo editar');
verificar(count($m->sql->escrituras) === 1, 'solo debe escribirse Usuario');
[$query, $params] = $m->sql->escrituras[0];
verificar(!preg_match('/Estatus|IdPerfil|UsuarioEstacion/', $query), 'no debe tocar estatus, perfil ni estación');
verificar($params === ['Ana', 'ana@x.mx', 3, 'ana', 7], 'parámetros incorrectos');

// Usuario normal: sigue actualizando todo.
$m = modelo(false);
verificar($m->editUser('Luis', 2, 'l@x.mx', 5, 1, 7, '', null) === true, 'el usuario normal no se pudo editar');
verificar(count($m->sql->escrituras) === 2, 'debe escribirse Usuario y UsuarioEstacion');
verificar($m->sql->escrituras[0][1] === ['Luis', 1, 2, 'l@x.mx', null, null, 7], 'parámetros del usuario normal');

echo "OK\n";
