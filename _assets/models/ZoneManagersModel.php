<?php
class ZoneManagersModel extends Model {
    private function lockSuperAdmin(PDO $db, int $actor): void {
        $q=$db->prepare("SELECT u.Id FROM [TG].[dbo].[Usuario] u WITH (UPDLOCK,HOLDLOCK) JOIN [TG].[dbo].[Perfil] p WITH (HOLDLOCK) ON p.Id=u.IdPerfil WHERE u.Id=? AND u.Estatus=1 AND p.Nombre='Super Administrador' AND p.SuperUser=1");
        $q->execute([$actor]);
        if (!$q->fetchColumn()) throw new InvalidArgumentException('Sin autorización.');
        $q->closeCursor();
    }
    public function isSuperAdmin(int $id): bool {
        return (bool)$this->sql->select("SELECT u.Id FROM [TG].[dbo].[Usuario] u JOIN [TG].[dbo].[Perfil] p ON p.Id=u.IdPerfil WHERE u.Id=? AND u.Estatus=1 AND p.Nombre='Super Administrador' AND p.SuperUser=1",[$id]);
    }
    public function users(): array {
        return $this->sql->select('SELECT Id,Nombre,Usuario FROM [TG].[dbo].[Usuario] WHERE Estatus=1 ORDER BY Nombre,Id') ?: [];
    }
    public function zones(): array {
        return $this->sql->select('SELECT DISTINCT Zona FROM [TG].[dbo].[Estaciones] WHERE Zona BETWEEN 1 AND 99 ORDER BY Zona') ?: [];
    }
    public function assignments(): array {
        return $this->sql->select('SELECT z.usuario_id,z.zona,z.asignado_en,u.Nombre,u.Usuario,a.Nombre AS actor FROM [TG].[dbo].[tg_jefes_zona] z JOIN [TG].[dbo].[Usuario] u ON u.Id=z.usuario_id LEFT JOIN [TG].[dbo].[Usuario] a ON a.Id=z.asignado_por ORDER BY z.zona,u.Nombre') ?: [];
    }
    public function assign(int $user, int $zone, int $actor): void {
        if ($user<1 || $zone<1 || $zone>99) throw new InvalidArgumentException('Seleccione un usuario y una zona entre 1 y 99.');
        $db=$this->sql->getConnection(); $db->beginTransaction();
        try {
            $this->lockSuperAdmin($db,$actor);
            $q=$db->prepare('SELECT Id FROM [TG].[dbo].[Usuario] WITH (UPDLOCK,HOLDLOCK) WHERE Id=? AND Estatus=1'); $q->execute([$user]);
            if (!$q->fetchColumn()) throw new InvalidArgumentException('El usuario no está activo.');
            $q=$db->prepare('SELECT TOP 1 Codigo FROM [TG].[dbo].[Estaciones] WITH (HOLDLOCK) WHERE Zona=?'); $q->execute([$zone]);
            if (!$q->fetchColumn()) throw new InvalidArgumentException('La zona no existe en estaciones.');
            $q=$db->prepare('SELECT usuario_id FROM [TG].[dbo].[tg_jefes_zona] WITH (UPDLOCK,HOLDLOCK) WHERE usuario_id=? AND zona=?'); $q->execute([$user,$zone]);
            if ($q->fetch()) throw new InvalidArgumentException('La asignación ya existe.');
            $q=$db->prepare('INSERT INTO [TG].[dbo].[tg_jefes_zona] (usuario_id,zona,asignado_por) VALUES (?,?,?)'); $q->execute([$user,$zone,$actor]); $db->commit();
        } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
    }
    public function remove(int $user, int $zone, int $actor): void {
        if ($user<1 || $zone<1 || $zone>99) throw new InvalidArgumentException('Asignación inválida.');
        $db=$this->sql->getConnection(); $db->beginTransaction();
        try {
            $this->lockSuperAdmin($db,$actor);
            $q=$db->prepare('DELETE FROM [TG].[dbo].[tg_jefes_zona] WHERE usuario_id=? AND zona=?'); $q->execute([$user,$zone]);
            if ($q->rowCount()!==1) throw new InvalidArgumentException('La asignación ya no existe.');
            $db->commit();
        } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
    }
}
