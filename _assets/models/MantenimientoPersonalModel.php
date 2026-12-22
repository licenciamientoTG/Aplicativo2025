<?php
class MantenimientoPersonalModel extends Model {
    public function autorizado(int $id): bool {
        return (bool)$this->sql->select("SELECT u.Id FROM TG.dbo.Usuario u JOIN TG.dbo.Perfil p ON p.Id=u.IdPerfil WHERE u.Id=? AND u.Estatus=1 AND p.Nombre='Jefe mantenimiento'",[$id]);
    }
    public function puedeConsultar(int $id): bool {
        return (bool)$this->sql->select("SELECT u.Id FROM TG.dbo.Usuario u JOIN TG.dbo.Perfil p ON p.Id=u.IdPerfil WHERE u.Id=? AND u.Estatus=1 AND (p.Nombre='Jefe mantenimiento' OR (p.Nombre='Super Administrador' AND p.SuperUser=1))",[$id]);
    }
    public function usuarios(): array {
        return $this->sql->select("SELECT u.Id,u.Nombre,u.Usuario,p.Nombre AS Perfil FROM TG.dbo.Usuario u JOIN TG.dbo.Perfil p ON p.Id=u.IdPerfil WHERE u.Estatus=1 AND p.Nombre IN ('mantenimiento','Jefe mantenimiento') ORDER BY u.Nombre,u.Id") ?: [];
    }
    public function historial(): array {
        return $this->sql->select('SELECT TOP 200 h.*,u.Nombre UsuarioNombre,a.Nombre ActorNombre,o.Nombre OrigenNombre,d.Nombre DestinoNombre FROM TG.dbo.MantenimientoCambioEstacion h LEFT JOIN TG.dbo.Usuario u ON u.Id=h.UsuarioId LEFT JOIN TG.dbo.Usuario a ON a.Id=h.ActorId LEFT JOIN TG.dbo.Estaciones o ON o.Codigo=h.Origen LEFT JOIN TG.dbo.Estaciones d ON d.Codigo=h.Destino ORDER BY h.Id DESC') ?: [];
    }
}
