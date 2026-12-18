<?php
class MantenimientoPersonalModel extends Model {
    public function autorizado(int $id): bool {
        return (bool)$this->sql->select("SELECT u.Id FROM TG.dbo.Usuario u JOIN TG.dbo.Perfil p ON p.Id=u.IdPerfil WHERE u.Id=? AND u.Estatus=1 AND p.Nombre='Jefe mantenimiento'",[$id]);
    }
    public function puedeConsultar(int $id): bool {
        return (bool)$this->sql->select("SELECT u.Id FROM TG.dbo.Usuario u JOIN TG.dbo.Perfil p ON p.Id=u.IdPerfil WHERE u.Id=? AND u.Estatus=1 AND (p.Nombre='Jefe mantenimiento' OR (p.Nombre='Super Administrador' AND p.SuperUser=1))",[$id]);
    }
    public function usuarios(): array {
        return $this->sql->select("SELECT u.Id,u.Nombre,u.Usuario,ue.IdEstacion,e.Nombre Estacion FROM TG.dbo.Usuario u JOIN TG.dbo.Perfil p ON p.Id=u.IdPerfil JOIN (SELECT IdUsuario,MAX(IdEstacion) IdEstacion FROM TG.dbo.UsuarioEstacion GROUP BY IdUsuario HAVING COUNT(*)=1) ue ON ue.IdUsuario=u.Id LEFT JOIN TG.dbo.Estaciones e ON e.Codigo=ue.IdEstacion WHERE u.Estatus=1 AND p.Nombre='mantenimiento' ORDER BY u.Nombre,u.Id") ?: [];
    }
    public function estaciones(): array { return $this->sql->select('SELECT Codigo,Nombre FROM TG.dbo.Estaciones WHERE activa=1 AND Codigo NOT IN (0,4,20) ORDER BY Nombre') ?: []; }
    public function historial(): array {
        return $this->sql->select('SELECT TOP 200 h.*,u.Nombre UsuarioNombre,a.Nombre ActorNombre,o.Nombre OrigenNombre,d.Nombre DestinoNombre FROM TG.dbo.MantenimientoCambioEstacion h LEFT JOIN TG.dbo.Usuario u ON u.Id=h.UsuarioId LEFT JOIN TG.dbo.Usuario a ON a.Id=h.ActorId LEFT JOIN TG.dbo.Estaciones o ON o.Codigo=h.Origen LEFT JOIN TG.dbo.Estaciones d ON d.Codigo=h.Destino ORDER BY h.Id DESC') ?: [];
    }
    public function cambiar(int $actor,int $usuario,int $destino): void {
        $db=$this->sql->getConnection(); $db->beginTransaction();
        try {
            $q=$db->prepare("SELECT u.Id FROM TG.dbo.Usuario u WITH (UPDLOCK,HOLDLOCK) JOIN TG.dbo.Perfil p ON p.Id=u.IdPerfil WHERE u.Id=? AND u.Estatus=1 AND p.Nombre='Jefe mantenimiento'"); $q->execute([$actor]);
            if (!$q->fetchColumn()) throw new DomainException('Sin autorización para cambiar estaciones.');
            $q=$db->prepare("SELECT ue.IdEstacion FROM TG.dbo.Usuario u WITH (UPDLOCK,HOLDLOCK) JOIN TG.dbo.Perfil p ON p.Id=u.IdPerfil JOIN TG.dbo.UsuarioEstacion ue WITH (UPDLOCK,HOLDLOCK) ON ue.IdUsuario=u.Id WHERE u.Id=? AND u.Estatus=1 AND p.Nombre='mantenimiento'"); $q->execute([$usuario]); $rows=$q->fetchAll(PDO::FETCH_COLUMN);
            if(count($rows)!==1) throw new DomainException('El usuario debe estar activo y tener exactamente una estación asignada.');
            $origen=(int)$rows[0]; if($origen===$destino) throw new DomainException('La estación de destino debe ser diferente.');
            $q=$db->prepare('SELECT Codigo FROM TG.dbo.Estaciones WITH (UPDLOCK,HOLDLOCK) WHERE Codigo=? AND activa=1 AND Codigo NOT IN (0,4,20)');$q->execute([$destino]);if(!$q->fetchColumn()) throw new DomainException('La estación de destino no está disponible.');
            $q=$db->prepare('UPDATE TG.dbo.UsuarioEstacion SET IdEstacion=? WHERE IdUsuario=? AND IdEstacion=?');$q->execute([$destino,$usuario,$origen]);if($q->rowCount()!==1)throw new RuntimeException('No fue posible actualizar la asignación.');
            $q=$db->prepare('INSERT INTO TG.dbo.MantenimientoCambioEstacion (UsuarioId,Origen,Destino,ActorId) VALUES (?,?,?,?)');$q->execute([$usuario,$origen,$destino,$actor]);$db->commit();
        } catch(Throwable $e) {if($db->inTransaction())$db->rollBack();throw $e;}
    }
}
