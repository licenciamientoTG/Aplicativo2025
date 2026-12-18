<?php
/** Gestión transaccional de encargados dados de alta desde este módulo. */
class StationManagersModel extends Model {
    private const PERMISSIONS = [19,20,21,13,14,15,37,38,84,86,96,100,95];

    public function allowedStations(int $actor): array {
        return $this->sql->select("SELECT e.Codigo,e.Nombre FROM [TG].[dbo].[Estaciones] e WHERE EXISTS (SELECT 1 FROM [TG].[dbo].[Usuario] u JOIN [TG].[dbo].[Perfil] p ON p.Id=u.IdPerfil WHERE u.Id=? AND u.Estatus=1 AND ((p.Nombre='Super Administrador' AND p.SuperUser=1) OR EXISTS (SELECT 1 FROM [TG].[dbo].[tg_jefes_zona] z WHERE z.usuario_id=u.Id AND z.zona=e.Zona AND e.Zona>0)))",[$actor]) ?: [];
    }
    private function requireStation(PDO $db, int $actor, int $station): void {
        $q=$db->prepare("SELECT e.Codigo FROM [TG].[dbo].[Estaciones] e WITH (HOLDLOCK) JOIN [TG].[dbo].[Usuario] u WITH (HOLDLOCK) ON u.Id=? AND u.Estatus=1 JOIN [TG].[dbo].[Perfil] p ON p.Id=u.IdPerfil WHERE e.Codigo=? AND ((p.Nombre='Super Administrador' AND p.SuperUser=1) OR EXISTS (SELECT 1 FROM [TG].[dbo].[tg_jefes_zona] z WITH (HOLDLOCK) WHERE z.usuario_id=u.Id AND z.zona=e.Zona AND e.Zona>0))");
        $q->execute([$actor,$station]); if (!$q->fetchColumn()) throw new InvalidArgumentException('No tiene acceso a la estación.');
    }

    public function listManagers(bool $active): array {
        return $this->sql->select('SELECT u.Id, u.Nombre, u.Usuario, u.Correo, u.Estatus, ue.IdEstacion, e.Nombre AS Estacion
            FROM [TG].[dbo].[tg_encargados_control] c JOIN [TG].[dbo].[Usuario] u ON u.Id=c.usuario_id
            LEFT JOIN [TG].[dbo].[UsuarioEstacion] ue ON ue.IdUsuario=u.Id
            LEFT JOIN [TG].[dbo].[Estaciones] e ON e.Codigo=ue.IdEstacion
            WHERE u.Estatus=? ORDER BY u.Nombre, u.Id', [$active ? 1 : 0]) ?: [];
    }

    public function history(int $id): array {
        return $this->sql->select('SELECT h.estacion_id, e.Nombre AS estacion, h.inicio, h.fin, ai.Nombre AS actor_inicio, af.Nombre AS actor_fin
            FROM [TG].[dbo].[tg_encargados_historial] h LEFT JOIN [TG].[dbo].[Estaciones] e ON e.Codigo=h.estacion_id
            LEFT JOIN [TG].[dbo].[Usuario] ai ON ai.Id=h.actor_inicio_id LEFT JOIN [TG].[dbo].[Usuario] af ON af.Id=h.actor_fin_id
            WHERE h.usuario_id=? ORDER BY h.inicio DESC, h.id DESC', [$id]) ?: [];
    }

    /** Intervalos que se solapan con el día solicitado, incluyendo bajas durante ese día. */
    public function historyAt(int $station, string $date): array {
        return $this->sql->select('SELECT u.Nombre, u.Usuario, h.inicio, h.fin, ai.Nombre AS actor_inicio, af.Nombre AS actor_fin
            FROM [TG].[dbo].[tg_encargados_historial] h JOIN [TG].[dbo].[Usuario] u ON u.Id=h.usuario_id
            LEFT JOIN [TG].[dbo].[Usuario] ai ON ai.Id=h.actor_inicio_id LEFT JOIN [TG].[dbo].[Usuario] af ON af.Id=h.actor_fin_id
            WHERE h.estacion_id=? AND h.inicio < DATEADD(day,1,CAST(? AS date)) AND (h.fin IS NULL OR h.fin > CAST(? AS date)) ORDER BY h.inicio,u.Nombre', [$station,$date,$date]) ?: [];
    }

    public function historyStations(): array {
        return $this->sql->select('SELECT DISTINCT e.Codigo,e.Nombre FROM [TG].[dbo].[tg_encargados_historial] h JOIN [TG].[dbo].[Estaciones] e ON e.Codigo=h.estacion_id ORDER BY e.Nombre') ?: [];
    }

    public function candidates(): array {
        return $this->sql->select("SELECT u.Id, u.Nombre, u.Usuario, MAX(ue.IdEstacion) AS IdEstacion FROM [TG].[dbo].[Usuario] u JOIN [TG].[dbo].[Perfil] p ON p.Id=u.IdPerfil JOIN [TG].[dbo].[UsuarioEstacion] ue ON ue.IdUsuario=u.Id WHERE u.Estatus=1 AND p.Nombre='Encargado Estacion' AND NOT EXISTS (SELECT 1 FROM [TG].[dbo].[tg_encargados_control] c WHERE c.usuario_id=u.Id) GROUP BY u.Id,u.Nombre,u.Usuario HAVING COUNT(*)=1 ORDER BY u.Nombre") ?: [];
    }

    public function incorporate(int $id, int $actor): void {
        if ($id<1 || $actor<1) throw new InvalidArgumentException('Seleccione un encargado válido.');
        $db=$this->sql->getConnection(); $db->beginTransaction();
        try {
            $q=$db->prepare("SELECT ue.IdEstacion FROM [TG].[dbo].[Usuario] u WITH (UPDLOCK,HOLDLOCK) JOIN [TG].[dbo].[Perfil] p ON p.Id=u.IdPerfil JOIN [TG].[dbo].[UsuarioEstacion] ue WITH (UPDLOCK,HOLDLOCK) ON ue.IdUsuario=u.Id WHERE u.Id=? AND u.Estatus=1 AND p.Nombre='Encargado Estacion'");
            $q->execute([$id]); $stations=$q->fetchAll(PDO::FETCH_COLUMN);
            if (count($stations)!==1) throw new InvalidArgumentException('El encargado debe estar activo y tener una sola estación.');
            $this->requireStation($db,$actor,(int)$stations[0]);
            $q=$db->prepare('INSERT INTO [TG].[dbo].[tg_encargados_control] (usuario_id) VALUES (?)'); $q->execute([$id]);
            $this->openInterval($db,$id,(int)$stations[0],$actor); $db->commit();
        } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
    }

    public function create(string $name, string $username, string $email, string $password, int $station, int $actor): void {
        $name=trim($name); $username=trim($username); $email=trim($email);
        if ($name==='' || $username==='' || ($email!=='' && !filter_var($email, FILTER_VALIDATE_EMAIL)) || $password==='' || $actor<1) throw new InvalidArgumentException('Revise los datos del encargado.');
        $db=$this->sql->getConnection(); $db->beginTransaction();
        try {
            $this->validateStation($db,$station);
            $this->requireStation($db,$actor,$station);
            $q=$db->prepare('SELECT Id FROM [TG].[dbo].[Usuario] WITH (UPDLOCK,HOLDLOCK) WHERE Usuario=? OR (? <> \'\' AND Correo=?)'); $q->execute([$username,$email,$email]);
            if ($q->fetch()) throw new InvalidArgumentException('El usuario o correo ya existe.');
            $q=$db->query("SELECT Id FROM [TG].[dbo].[Perfil] WHERE Nombre='Encargado Estacion'"); $profiles=$q->fetchAll(PDO::FETCH_COLUMN);
            if (count($profiles)!==1) throw new RuntimeException('No hay un perfil único de encargado.');
            $q=$db->prepare('INSERT INTO [TG].[dbo].[Usuario] (Usuario,Nombre,Password,Estatus,IdPerfil,Correo,FechaRegistro) OUTPUT INSERTED.Id VALUES (?,?,ENCRYPTBYPASSPHRASE(?,?),1,?,?,GETDATE())');
            $q->execute([$username,$name,$password,$password,$profiles[0],$email]); $id=(int)$q->fetchColumn();
            $q=$db->prepare('INSERT INTO [TG].[dbo].[tg_encargados_control] (usuario_id) VALUES (?)'); $q->execute([$id]);
            $q=$db->prepare('INSERT INTO [TG].[dbo].[UsuarioEstacion] (IdUsuario,IdEstacion,FechaRegistro) VALUES (?,?,GETDATE())'); $q->execute([$id,$station]);
            $q=$db->prepare('INSERT INTO [TG].[dbo].[tg_permissions_users] (user_id,permission_id,updated_at,created_at) VALUES (?,?,GETDATE(),GETDATE())');
            foreach (self::PERMISSIONS as $permission) $q->execute([$id,$permission]);
            $this->openInterval($db,$id,$station,$actor); $db->commit();
        } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
    }

    public function change(int $id, string $action, ?int $station, int $actor): void {
        if ($id<1 || $actor<1 || !in_array($action,['move','deactivate','reactivate'],true)) throw new InvalidArgumentException('Operación inválida.');
        $db=$this->sql->getConnection(); $db->beginTransaction();
        try {
            $q=$db->prepare('SELECT u.Estatus, ue.IdEstacion FROM [TG].[dbo].[tg_encargados_control] c WITH (UPDLOCK,HOLDLOCK) JOIN [TG].[dbo].[Usuario] u WITH (UPDLOCK,HOLDLOCK) ON u.Id=c.usuario_id JOIN [TG].[dbo].[UsuarioEstacion] ue WITH (UPDLOCK,HOLDLOCK) ON ue.IdUsuario=u.Id WHERE u.Id=?');
            $q->execute([$id]); $rows=$q->fetchAll(PDO::FETCH_ASSOC);
            if (count($rows)!==1) throw new InvalidArgumentException('El encargado no tiene una asignación única.');
            $this->requireStation($db,$actor,(int)$rows[0]['IdEstacion']);
            $active=(int)$rows[0]['Estatus']===1;
            if (($action==='reactivate' && $active) || ($action!=='reactivate' && !$active)) throw new InvalidArgumentException('El estado del encargado cambió.');
            if ($action!=='deactivate') { $this->validateStation($db,(int)$station); $this->requireStation($db,$actor,(int)$station); if ($action==='move' && (int)$rows[0]['IdEstacion']===$station) throw new InvalidArgumentException('Ya está asignado a esa estación.'); }
            if ($active) {
                $q=$db->prepare('UPDATE [TG].[dbo].[tg_encargados_historial] SET fin=SYSDATETIME(),actor_fin_id=? WHERE usuario_id=? AND fin IS NULL'); $q->execute([$actor,$id]);
                if ($q->rowCount()!==1) throw new RuntimeException('El historial de asignación es inconsistente.');
            }
            if ($action==='deactivate') { $q=$db->prepare('UPDATE [TG].[dbo].[Usuario] SET Estatus=0 WHERE Id=?'); $q->execute([$id]); }
            else {
                $q=$db->prepare('UPDATE [TG].[dbo].[UsuarioEstacion] SET IdEstacion=? WHERE IdUsuario=?'); $q->execute([$station,$id]);
                if ($action==='reactivate') { $q=$db->prepare('UPDATE [TG].[dbo].[Usuario] SET Estatus=1 WHERE Id=?'); $q->execute([$id]); }
                $this->openInterval($db,$id,(int)$station,$actor);
            }
            $db->commit();
        } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
    }

    private function validateStation(PDO $db, int $station): void {
        $q=$db->prepare('SELECT Codigo FROM [TG].[dbo].[Estaciones] WHERE Codigo=? AND activa=1 AND Codigo NOT IN (0,4,20)'); $q->execute([$station]);
        if (!$q->fetchColumn()) throw new InvalidArgumentException('Seleccione una estación activa.');
    }
    private function openInterval(PDO $db, int $id, int $station, int $actor): void {
        $q=$db->prepare('INSERT INTO [TG].[dbo].[tg_encargados_historial] (usuario_id,estacion_id,inicio,actor_inicio_id) VALUES (?,?,SYSDATETIME(),?)'); $q->execute([$id,$station,$actor]);
    }
}
