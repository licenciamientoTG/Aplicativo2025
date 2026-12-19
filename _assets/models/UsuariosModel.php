<?php
class UsuariosModel extends Model{
    public $Id;
    public $Usuario;
    public $Nombre;
    public $Password;
    public $Estatus;
    public $IdPerfil;
    public $Correo;
    public $FechaRegistro;
    public function get_users() : array|false {
        $query = 'SELECT
                        t1.Id, t1.Usuario, t1.Nombre, t1.Estatus, t1.IdPerfil, t1.Correo, t1.FechaRegistro, t2.Nombre Perfil, t4.Nombre Estacion, t5.Permissions
                    FROM
                        [TG].[dbo].[Usuario] t1
                        LEFT JOIN [TG].[dbo].[Perfil] t2 ON t1.IdPerfil = t2.Id
                        OUTER APPLY (SELECT TOP (1) ue.IdEstacion FROM [TG].[dbo].[UsuarioEstacion] ue WHERE ue.IdUsuario = t1.Id ORDER BY ue.FechaRegistro DESC, ue.IdEstacion DESC) t3
                        LEFT JOIN [TG].[dbo].[Estaciones] t4 ON t3.IdEstacion = t4.Codigo
                        LEFT JOIN (SELECT user_id,
                                STUFF((SELECT \',\' + CONVERT(VARCHAR(255), permission_id)
                                       FROM [TG].[dbo].[tg_permissions_users] AS t2
                                       WHERE t2.user_id = t1.user_id
                                       FOR XML PATH(\'\')), 1, 1, \'\') AS Permissions
                            FROM [TG].[dbo].[tg_permissions_users] AS t1
                            GROUP BY user_id) t5 ON t1.Id = t5.user_id
                    ;';
        $params = [];
        return $this->sql->select($query, $params) ?: false;
    }

    /**
     * @param $id
     * @return array|false
     * @throws Exception
     */
    public function get_user($id) : array|false {
        $query = 'SELECT
                        t1.Id, t1.Usuario, t1.Nombre, t1.Estatus, t1.IdPerfil, t1.Correo, t1.FechaRegistro,
                        t1.IdDepartamento,
                        t2.Nombre Perfil,
                        t3.IdEstacion,
                        t4.Nombre Estacion,
                        t6.Nombre Departamento
                    FROM
                        [TG].[dbo].[Usuario] t1
                        LEFT JOIN [TG].[dbo].[Perfil] t2 ON t1.IdPerfil = t2.Id
                        OUTER APPLY (SELECT TOP (1) ue.IdEstacion FROM [TG].[dbo].[UsuarioEstacion] ue WHERE ue.IdUsuario = t1.Id ORDER BY ue.FechaRegistro DESC, ue.IdEstacion DESC) t3
                        LEFT JOIN [TG].[dbo].[Estaciones] t4 ON t3.IdEstacion = t4.Codigo
                        LEFT JOIN [TG].[dbo].[Departamentos] t6 ON t1.IdDepartamento = t6.Id
                    WHERE t1.Id = ?;
                    ;';
        $params = [$id];
        return $this->sql->select($query, $params)[0] ?: false;
    }

    /**
     * @param $name
     * @param $username
     * @param $password
     * @param $profile_id
     * @param $email
     * @return int
     * @throws Exception
     */
    function add($name, $username, $password, $profile_id, $email) : int {
        if ($this->sql->select('SELECT TOP (1) * FROM [TG].[dbo].[Usuario] WHERE Usuario = ? AND Correo = ?;', [$username, $email])) {
            return 2; // Código para usuario duplicado
        } else {
            $query = 'INSERT INTO [TG].[dbo].[Usuario] (
                            Usuario,
                            Nombre,
                            Password,
                            Estatus,
                            IdPerfil,
                            Correo,
                            FechaRegistro
                        )
                        VALUES (?, ?, ENCRYPTBYPASSPHRASE(?, ?), 1, ?, ?, GETDATE());';
            $params = [$username, $name, $password, $password, $profile_id, $email];
            return ($this->sql->insert($query, $params)) ? 1 : 0 ;
        }
    }

    /**
     * @param $name
     * @param $profile_id
     * @param $email
     * @param $IdEstacion
     * @param $status
     * @param $id
     * @param $department_id ID de Departamentos, o null/vacío para dejarlo sin asignar
     * @param $actor_id Quién hace el cambio (queda en el historial de encargados)
     * @return bool
     * @throws Exception
     */
    function editUser($name, $profile_id, $email, $IdEstacion, $status, $id, $department_id = null, $username = null, $actor_id = 0) : bool {
        $department_id = ($department_id === '' || $department_id === null) ? null : (int)$department_id;
        $query = 'UPDATE [TG].[dbo].[Usuario] SET
                    [Nombre] = ?,[Estatus] = ?,[IdPerfil] = ?,[Correo] = ?,[IdDepartamento] = ?,[Usuario] = ISNULL(?, [Usuario])
                WHERE
                    [Id] = ?;';
        $this->sql->beginTransaction();
        try {
            if (!$this->sql->update($query, [$name, $status, $profile_id, $email, $department_id, $username, $id])) {
                $this->sql->rollBack();
                return false;
            }
            $this->asignarEstacion($id, (int)$IdEstacion);
            if ($this->esEncargadoControlado($id)) {
                $this->sincronizarEncargado($id, $profile_id, (int)$status, (int)$actor_id);
            }
            $this->sql->commit();
            return true;
        } catch (Throwable $e) {
            $this->sql->rollBack();
            throw $e;
        }
    }

    private function estacionesDe($id) : array {
        $rows = $this->sql->select('SELECT IdEstacion FROM [TG].[dbo].[UsuarioEstacion] WHERE IdUsuario = ? ORDER BY FechaRegistro DESC, IdEstacion DESC', [$id]) ?: [];
        return array_map('intval', array_column($rows, 'IdEstacion'));
    }

    /** Solo escribe si la estación elegida no es ya una de las del usuario. */
    private function asignarEstacion($id, int $estacion) : void {
        $actuales = $this->estacionesDe($id);
        if (in_array($estacion, $actuales, true) || (!$estacion && !$actuales)) {
            return;
        }
        if ($actuales) {
            $this->sql->delete('DELETE FROM [TG].[dbo].[UsuarioEstacion] WHERE IdUsuario = ?', [$id]);
        }
        if ($estacion) {
            $this->sql->insert('INSERT INTO [TG].[dbo].[UsuarioEstacion] ([IdUsuario],[IdEstacion],[FechaRegistro]) VALUES (?,?,GETDATE());', [$id, $estacion]);
        }
    }

    /**
     * Deja el historial de Control de encargados acorde a lo guardado. Sin un
     * intervalo abierto en su estación, un encargado activo no puede usar el sistema.
     * Si ya no tiene perfil de encargado o estación, sale del control (el historial se conserva).
     */
    private function sincronizarEncargado($id, $profile_id, int $status, int $actor) : void {
        $perfil = $this->sql->select('SELECT Nombre FROM [TG].[dbo].[Perfil] WHERE Id = ?', [$profile_id]);
        $estacion = $this->estacionesDe($id)[0] ?? 0;
        $sigue = ($perfil[0]['Nombre'] ?? '') === 'Encargado Estacion' && $estacion;
        $abierto = $this->sql->select('SELECT estacion_id FROM [TG].[dbo].[tg_encargados_historial] WHERE usuario_id = ? AND fin IS NULL', [$id]);
        $debeAbrir = $sigue && $status === 1;
        $correcto = $debeAbrir && $abierto && (int)$abierto[0]['estacion_id'] === $estacion;

        if ($abierto && !$correcto) {
            $this->sql->update('UPDATE [TG].[dbo].[tg_encargados_historial] SET fin = SYSDATETIME(), actor_fin_id = ? WHERE usuario_id = ? AND fin IS NULL', [$actor, $id]);
        }
        if ($debeAbrir && !$correcto) {
            $this->sql->insert('INSERT INTO [TG].[dbo].[tg_encargados_historial] (usuario_id,estacion_id,inicio,actor_inicio_id) VALUES (?,?,SYSDATETIME(),?)', [$id, $estacion, $actor]);
        }
        if (!$sigue) {
            $this->sql->delete('DELETE FROM [TG].[dbo].[tg_encargados_control] WHERE usuario_id = ?', [$id]);
        }
    }

    /**
     * Indica si el usuario está dado de alta en Control de encargados
     * @throws Exception
     */
    function esEncargadoControlado($id) : bool {
        $controlTable = $this->sql->select("SELECT OBJECT_ID('[TG].[dbo].[tg_encargados_control]', 'U') AS id");
        return !empty($controlTable[0]['id']) && $this->sql->select('SELECT usuario_id FROM [TG].[dbo].[tg_encargados_control] WHERE usuario_id = ?', [$id]);
    }

    /**
     * Indica si otro usuario (distinto de $id) ya usa ese nombre de usuario
     * @throws Exception
     */
    function usernameTaken($username, $id) : bool {
        return (bool)$this->sql->select('SELECT TOP (1) Id FROM [TG].[dbo].[Usuario] WHERE Usuario = ? AND Id <> ?;', [$username, $id]);
    }

    /**
     * @param $id
     * @param $password
     * @return bool
     * @throws Exception
     */
    function changePassword($id, $password) : bool {
        $query = "UPDATE [TG].[dbo].Usuario SET [Password] = ENCRYPTBYPASSPHRASE(?, ?) WHERE Id = ?;";
        return (bool)$this->sql->update($query, [$password, $password, $id]);
    }

    /**
     * Obtener usuarios que tienen un permiso específico
     * 
     * @param int $permission_id ID del permiso a buscar
     * @return array Lista de usuarios con ese permiso
     */
    public function get_users_by_permission($permission_id, bool $require_email = true) : array {
        try {
            $filtro_correo = $require_email
                ? "AND t1.Correo IS NOT NULL
                    AND t1.Correo != ''"
                : "";
            $query = "
                SELECT DISTINCT
                    t1.Id,
                    t1.Usuario,
                    t1.Nombre,
                    t1.Correo,
                    t1.Estatus,
                    t2.Nombre as Perfil
                FROM [TG].[dbo].[Usuario] t1
                INNER JOIN [TG].[dbo].[tg_permissions_users] t3 ON t1.Id = t3.user_id
                LEFT JOIN [TG].[dbo].[Perfil] t2 ON t1.IdPerfil = t2.Id
                WHERE t3.permission_id = ?
                    AND t1.Estatus = 1
                    {$filtro_correo}
            ";

            $params = [$permission_id];
            $result = $this->sql->select($query, $params);
            
            return $result ?: [];
            
        } catch (Exception $e) {
            error_log("Error en get_users_by_permission: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Obtener correos de usuarios con un permiso específico
     * 
     * @param int $permission_id ID del permiso
     * @return array Lista de correos electrónicos
     */
    public function get_emails_by_permission($permission_id) : array {
        $users = $this->get_users_by_permission($permission_id);
        
        $emails = array_filter(
            array_map(function($user) {
                return trim($user['Correo'] ?? '');
            }, $users),
            function($email) {
                return !empty($email) && filter_var($email, FILTER_VALIDATE_EMAIL);
            }
        );
        
        return array_values(array_unique($emails));
    }
}
