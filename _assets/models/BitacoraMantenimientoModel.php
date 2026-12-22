<?php
class BitacoraMantenimientoModel extends Model {
    public function esSuperAdmin(int $usuario): bool {
        return (bool)$this->sql->select("SELECT TOP 1 u.Id FROM TG.dbo.Usuario u JOIN TG.dbo.Perfil p ON p.Id=u.IdPerfil WHERE u.Id=? AND u.Estatus=1 AND p.Nombre='Super Administrador' AND p.SuperUser=1",[$usuario]);
    }
    public function permiso(int $usuario,string $accion): bool {
        if ($accion==='administrar' || $accion==='ejecutar') {
            $perfiles=$accion==='administrar' ? ['Jefe mantenimiento'] : ['Jefe mantenimiento','mantenimiento'];
            $marcadores=implode(',',array_fill(0,count($perfiles),'?'));
            return (bool)$this->sql->select("SELECT TOP 1 u.Id FROM TG.dbo.Usuario u JOIN TG.dbo.Perfil p ON p.Id=u.IdPerfil WHERE u.Id=? AND u.Estatus=1 AND p.Nombre IN ($marcadores)",array_merge([$usuario],$perfiles));
        }
        $permisos=[
            'ver'=>['read','Operaciones','Bitacora mantenimiento - consultar'],
            'capturar'=>['create','Operaciones','Bitacora mantenimiento - capturar'],
        ];
        if (!isset($permisos[$accion])) return false;
        [$action,$departamento,$descripcion]=$permisos[$accion];
        return (bool)$this->sql->select('SELECT TOP 1 p.id FROM TG.dbo.tg_permissions p JOIN TG.dbo.tg_permissions_users pu ON pu.permission_id=p.id JOIN TG.dbo.Usuario u ON u.Id=pu.user_id AND u.Estatus=1 WHERE pu.user_id=? AND p.action=? AND p.department=? AND p.description=? AND p.status=1',[$usuario,$action,$departamento,$descripcion]);
    }
    public function estacionExiste(int $estacion): bool { return (bool)$this->sql->select('SELECT TOP 1 Codigo FROM TG.dbo.Estaciones WHERE Codigo=? AND Codigo NOT IN (0,4,20)',[$estacion]); }
    public function encargado(int $usuario,int $estacion): bool {
        return (bool)$this->sql->select("SELECT TOP 1 ue.IdUsuario FROM TG.dbo.UsuarioEstacion ue JOIN TG.dbo.Usuario u ON u.Id=ue.IdUsuario JOIN TG.dbo.Perfil p ON p.Id=u.IdPerfil WHERE ue.IdUsuario=? AND ue.IdEstacion=? AND u.Estatus=1 AND p.Nombre='Encargado Estacion'",[$usuario,$estacion]);
    }
    public function estaciones(int $usuario,bool $global=false): array {
        if ($global) return $this->sql->select('SELECT Codigo,Nombre,Denominacion,Estacion,PermisoCRE,Domicilio,Ciudad FROM TG.dbo.Estaciones WHERE Codigo NOT IN (0,4,20) ORDER BY Nombre') ?: [];
        return $this->sql->select("SELECT e.Codigo,e.Nombre,e.Denominacion,e.Estacion,e.PermisoCRE,e.Domicilio,e.Ciudad FROM TG.dbo.Estaciones e JOIN TG.dbo.UsuarioEstacion ue ON ue.IdEstacion=e.Codigo JOIN TG.dbo.Usuario u ON u.Id=ue.IdUsuario JOIN TG.dbo.Perfil p ON p.Id=u.IdPerfil WHERE ue.IdUsuario=? AND u.Estatus=1 AND p.Nombre='Encargado Estacion' ORDER BY e.Nombre",[$usuario]) ?: [];
    }
    public function responsables(int $estacion,string $tipo): array {
        if ($tipo==='mantenimiento') return $this->sql->select("SELECT u.Id,u.Nombre FROM TG.dbo.Usuario u JOIN TG.dbo.Perfil p ON p.Id=u.IdPerfil WHERE u.Estatus=1 AND p.Nombre IN ('Jefe mantenimiento','mantenimiento') ORDER BY u.Nombre",[]) ?: [];
        if ($tipo==='encargado') return $this->sql->select("SELECT DISTINCT u.Id,u.Nombre FROM TG.dbo.Usuario u JOIN TG.dbo.UsuarioEstacion ue ON ue.IdUsuario=u.Id JOIN TG.dbo.Perfil p ON p.Id=u.IdPerfil WHERE u.Estatus=1 AND p.Nombre='Encargado Estacion' AND ue.IdEstacion=? ORDER BY u.Nombre",[$estacion]) ?: [];
        return [];
    }
    public function listar(int $estacion): array {
        return ['programaciones'=>$this->sql->select('SELECT p.*, (SELECT COUNT(*) FROM TG.dbo.BitacoraMantenimientoFirma f WHERE f.ProgramaId=p.Id) FirmasActuales, r.Id RegistroId FROM TG.dbo.BitacoraMantenimientoPrograma p LEFT JOIN TG.dbo.BitacoraMantenimientoRegistro r ON r.ProgramaId=p.Id WHERE p.Estacion=? ORDER BY p.FechaProgramada DESC,p.Id DESC',[$estacion]) ?: [], 'registros'=>$this->sql->select('SELECT r.*,r.NombreCapturado CapturadoPorNombre FROM TG.dbo.BitacoraMantenimientoRegistro r WHERE r.Estacion=? ORDER BY r.FechaBitacora DESC,r.Id DESC',[$estacion]) ?: [], 'firmas'=>$this->sql->select('SELECT f.*,f.NombreUsuario UsuarioNombre FROM TG.dbo.BitacoraMantenimientoFirma f JOIN TG.dbo.BitacoraMantenimientoPrograma p ON p.Id=f.ProgramaId WHERE p.Estacion=? ORDER BY f.Id',[$estacion]) ?: []];
    }
    public function emitirFolios(int $estacion,string $desde,string $hasta,array $ids,array $anexos,int $uid): array {
        $db=$this->sql->getConnection(); $db->beginTransaction();
        try {
            $st=$db->prepare("SELECT TOP 1 u.Id FROM TG.dbo.Usuario u WITH (HOLDLOCK) JOIN TG.dbo.Perfil p WITH (HOLDLOCK) ON p.Id=u.IdPerfil WHERE u.Id=? AND u.Estatus=1 AND ((p.Nombre='Super Administrador' AND p.SuperUser=1) OR p.Nombre IN ('Jefe mantenimiento','mantenimiento') OR (p.Nombre='Encargado Estacion' AND EXISTS (SELECT 1 FROM TG.dbo.UsuarioEstacion ue WITH (HOLDLOCK) WHERE ue.IdUsuario=u.Id AND ue.IdEstacion=?)))");
            $st->execute([$uid,$estacion]); $autorizado=$st->fetchColumn(); $st->closeCursor();
            if (!$autorizado) throw new DomainException('El acceso a la estación cambió; actualice la consulta.');
            $st=$db->prepare('SELECT Id FROM TG.dbo.BitacoraMantenimientoRegistro WITH (HOLDLOCK,INDEX(IX_BitacoraRegistro_Folios)) WHERE Estacion=? AND FechaBitacora>=? AND FechaBitacora<=? ORDER BY FechaBitacora DESC,Id DESC');
            $st->execute([$estacion,$desde,$hasta]); $actual=array_map('intval',$st->fetchAll(PDO::FETCH_COLUMN)); $st->closeCursor();
            if ($actual!==$ids) throw new DomainException('Los registros cambiaron; actualice la consulta antes de imprimir.');
            $principales=max(1,(int)ceil(count($actual)/15)); $n=$principales+count($anexos);
            $st=$db->prepare('SELECT UltimoFolio FROM TG.dbo.BitacoraMantenimientoFolioSecuencia WITH (UPDLOCK,HOLDLOCK) WHERE Estacion=?'); $st->execute([$estacion]); $ultimo=$st->fetchColumn(); $st->closeCursor();
            if ($ultimo===false) { $ultimo=0; $st=$db->prepare('INSERT INTO TG.dbo.BitacoraMantenimientoFolioSecuencia (Estacion,UltimoFolio) VALUES (?,?)'); $st->execute([$estacion,$n]); }
            else { $st=$db->prepare('UPDATE TG.dbo.BitacoraMantenimientoFolioSecuencia SET UltimoFolio=UltimoFolio+? WHERE Estacion=?'); $st->execute([$n,$estacion]); }
            $st=$db->prepare('INSERT INTO TG.dbo.BitacoraMantenimientoEmision (Estacion,FechaDesde,FechaHasta,UsuarioId,PrimerFolio,UltimoFolio,CantidadRegistros) OUTPUT INSERTED.Id VALUES (?,?,?,?,?,?,?)');
            $st->execute([$estacion,$desde,$hasta,$uid,(int)$ultimo+1,(int)$ultimo+$n,count($actual)]); $emision=$st->fetchColumn(); $st->closeCursor();
            $st=$db->prepare('INSERT INTO TG.dbo.BitacoraMantenimientoFolioPagina (EmisionId,Folio,Tipo,RegistroId) VALUES (?,?,?,?)');
            for ($i=0;$i<$n;$i++) $st->execute([$emision,(int)$ultimo+$i+1,$i<$principales?'principal':'anexo',$i<$principales?null:$anexos[$i-$principales]]);
            $st=$db->prepare('INSERT INTO TG.dbo.BitacoraMantenimientoFolioDetalle (EmisionId,Folio,RegistroId,Orden) VALUES (?,?,?,?)');
            foreach ($actual as $i=>$id) $st->execute([$emision,(int)$ultimo+1+intdiv($i,15),$id,($i%15)+1]);
            foreach ($anexos as $i=>$id) $st->execute([$emision,(int)$ultimo+1+$principales+$i,$id,1]);
            $db->commit(); return range((int)$ultimo+1,(int)$ultimo+$n);
        } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
    }
    public function programar(array $d,int $uid): mixed {
        return $this->sql->insert('INSERT INTO TG.dbo.BitacoraMantenimientoPrograma (Estacion,Actividad,FechaProgramada,FechaOriginal,FirmasRequeridas,Proveedor,ResponsableTipo,ResponsableUsuarioId,ResponsableMantenimiento,ResponsableEncargado,CreadoPor,ActivadoEn) VALUES (?,?,?,?,?,?,?,?,?,?,?,CASE WHEN ? < DATEADD(month,1,DATEFROMPARTS(YEAR(GETDATE()),MONTH(GETDATE()),1)) THEN SYSDATETIME() ELSE NULL END)',[$d['estacion'],$d['actividad'],$d['fecha_programada'],$d['fecha_programada'],$d['firmas_requeridas'],$d['proveedor'],$d['responsable_tipo'],$d['responsable_usuario_id'],$d['responsable_mantenimiento'],$d['responsable_encargado'],$uid,$d['fecha_programada']]);
    }
    public function activar(int $estacion,int $id): bool {
        return $this->sql->updateSafe('UPDATE TG.dbo.BitacoraMantenimientoPrograma SET ActivadoEn=SYSDATETIME() WHERE Id=? AND Estacion=? AND ActivadoEn IS NULL AND FechaProgramada < DATEADD(month,1,DATEFROMPARTS(YEAR(GETDATE()),MONTH(GETDATE()),1))',[$id,$estacion]) === 1;
    }
    public function activarMes(): int|false {
        return $this->sql->updateSafe('UPDATE TG.dbo.BitacoraMantenimientoPrograma SET ActivadoEn=SYSDATETIME() WHERE ActivadoEn IS NULL AND FechaProgramada < DATEADD(month,1,DATEFROMPARTS(YEAR(GETDATE()),MONTH(GETDATE()),1)) AND ?=1',[1]);
    }
    private function nombreUsuario(PDO $db,int $uid): string {
        $st=$db->prepare('SELECT Nombre FROM TG.dbo.Usuario WITH (HOLDLOCK) WHERE Id=? AND Estatus=1');
        $st->execute([$uid]);
        $nombre=$st->fetchColumn();
        if (!is_string($nombre) || trim($nombre)==='' || mb_strlen($nombre)>500) throw new DomainException('El usuario activo debe tener un nombre válido para registrar su firma.');
        return trim($nombre);
    }
    public function manual(array $d,int $uid): mixed {
        $db=$this->sql->getConnection();
        $db->beginTransaction();
        try {
            $nombre=$this->nombreUsuario($db,$uid);
            $st=$db->prepare('INSERT INTO TG.dbo.BitacoraMantenimientoRegistro (Estacion,Actividad,FechaBitacora,FechaReal,Proveedor,CapturadoPor,NombreCapturado) OUTPUT INSERTED.Id VALUES (?,?,?,?,?,?,?)');
            $st->execute([$d['estacion'],$d['actividad'],$d['fecha_real'],$d['fecha_real'],$d['proveedor'],$uid,$nombre]);
            $id=$st->fetchColumn();
            if (!$id) throw new RuntimeException('No se obtuvo el identificador del registro.');
            $st->closeCursor();
            $db->commit();
            return (int)$id;
        } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
    }
    public function firmar(array $d,int $uid): void {
        $db=$this->sql->getConnection();
        $run=static function(string $sql,array $params) use ($db): PDOStatement { $st=$db->prepare($sql); $st->execute($params); return $st; };
        $db->beginTransaction();
        try {
            $nombre=$this->nombreUsuario($db,$uid);
            $p=$run('SELECT * FROM TG.dbo.BitacoraMantenimientoPrograma WITH (UPDLOCK,HOLDLOCK) WHERE Id=? AND Estacion=?',[$d['programacion_id'],$d['estacion']])->fetch(PDO::FETCH_ASSOC);
            if (!$p || !$p['ActivadoEn']) throw new DomainException('La programación no está activada.');
            if (($d['proveedor'] ?? '')!==($p['Proveedor'] ?? '')) throw new DomainException('El proveedor debe coincidir con el programado.');
            if (!empty($p['Proveedor'])) {
                $esEncargado=$run("SELECT TOP 1 ue.IdUsuario FROM TG.dbo.UsuarioEstacion ue JOIN TG.dbo.Usuario u ON u.Id=ue.IdUsuario JOIN TG.dbo.Perfil p ON p.Id=u.IdPerfil WHERE ue.IdUsuario=? AND ue.IdEstacion=? AND u.Estatus=1 AND p.Nombre='Encargado Estacion'",[$uid,$d['estacion']])->fetch(PDO::FETCH_ASSOC);
                if (!$esEncargado) throw new DomainException('La actividad de proveedor solo la firma el encargado de estación.');
                if (($d['proveedor'] ?? '')!==$p['Proveedor'] || (int)$p['FirmasRequeridas']!==1) throw new DomainException('Proveedor o número de firmas inválido.');
            }
            if ($run('SELECT Id FROM TG.dbo.BitacoraMantenimientoRegistro WHERE ProgramaId=?',[$p['Id']])->fetch(PDO::FETCH_ASSOC)) throw new DomainException('La actividad ya está registrada.');
            $firmas=$run('SELECT UsuarioId,FechaReal,Proveedor FROM TG.dbo.BitacoraMantenimientoFirma WHERE ProgramaId=?',[$p['Id']])->fetchAll(PDO::FETCH_ASSOC);
            foreach ($firmas as $f) {
                if ((int)$f['UsuarioId']===$uid) throw new DomainException('El usuario ya firmó esta actividad.');
                if (substr((string)$f['FechaReal'],0,10)!==$d['fecha_real'] || ($f['Proveedor'] ?? '')!==($d['proveedor'] ?? '')) throw new DomainException('La fecha y proveedor deben coincidir con la primera firma.');
            }
            if (!$firmas) {
                if ($p['ResponsableTipo']!=='proveedor' && (int)$p['ResponsableUsuarioId']!==$uid) throw new DomainException('Solo el responsable designado puede firmar como ejecutor.');
                if ($p['ResponsableTipo']==='mantenimiento') {
                    $ejecutor=$run("SELECT TOP 1 u.Id FROM TG.dbo.Usuario u JOIN TG.dbo.Perfil p ON p.Id=u.IdPerfil WHERE u.Id=? AND u.Estatus=1 AND p.Nombre IN ('Jefe mantenimiento','mantenimiento')",[$uid])->fetch(PDO::FETCH_ASSOC);
                    if (!$ejecutor) throw new DomainException('La primera firma corresponde a Mantenimiento.');
                } else {
                    $ejecutor=$run("SELECT TOP 1 ue.IdUsuario FROM TG.dbo.UsuarioEstacion ue JOIN TG.dbo.Usuario u ON u.Id=ue.IdUsuario JOIN TG.dbo.Perfil p ON p.Id=u.IdPerfil WHERE ue.IdUsuario=? AND ue.IdEstacion=? AND u.Estatus=1 AND p.Nombre='Encargado Estacion'",[$uid,$d['estacion']])->fetch(PDO::FETCH_ASSOC);
                    if (!$ejecutor) throw new DomainException('La primera firma corresponde al encargado de la estación.');
                }
            } else {
                $acepta=$run("SELECT TOP 1 ue.IdUsuario FROM TG.dbo.UsuarioEstacion ue JOIN TG.dbo.Usuario u ON u.Id=ue.IdUsuario JOIN TG.dbo.Perfil p ON p.Id=u.IdPerfil WHERE ue.IdUsuario=? AND ue.IdEstacion=? AND u.Estatus=1 AND p.Nombre='Encargado Estacion'",[$uid,$d['estacion']])->fetch(PDO::FETCH_ASSOC);
                if (!$acepta) throw new DomainException('La segunda firma corresponde a un encargado de la estación.');
            }
            $programada=substr((string)$p['FechaOriginal'],0,10);
            if ($d['fecha_real'] < substr($programada,0,7).'-01') throw new DomainException('La fecha real no puede ser anterior al mes programado.');
            $mismoMes=substr($d['fecha_real'],0,7)===substr($programada,0,7);
            if ((int)(new DateTimeImmutable($d['fecha_real']))->format('N')>5) throw new DomainException('La fecha real debe ser de lunes a viernes.');
            $run('INSERT INTO TG.dbo.BitacoraMantenimientoFirma (ProgramaId,UsuarioId,NombreUsuario,FechaReal,Proveedor) VALUES (?,?,?,?,?)',[$p['Id'],$uid,$nombre,$d['fecha_real'],$d['proveedor']]);
            if (count($firmas)+1 >= (int)$p['FirmasRequeridas']) {
                $fecha=$mismoMes ? $d['fecha_real'] : $programada;
                $run('UPDATE TG.dbo.BitacoraMantenimientoPrograma SET FechaProgramada=? WHERE Id=?',[$fecha,$p['Id']]);
                $run('INSERT INTO TG.dbo.BitacoraMantenimientoRegistro (Estacion,ProgramaId,Actividad,FechaBitacora,FechaReal,Proveedor,CapturadoPor,NombreCapturado) VALUES (?,?,?,?,?,?,?,?)',[$d['estacion'],$p['Id'],$p['Actividad'],$fecha,$d['fecha_real'],$d['proveedor'],$uid,$nombre]);
            }
            $db->commit();
        } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
    }
}
