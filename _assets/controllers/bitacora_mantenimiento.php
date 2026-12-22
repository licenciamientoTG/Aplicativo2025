<?php
class bitacora_mantenimiento
{
    private $twig;
    private BitacoraMantenimientoModel $model;
    public function __construct($twig) { $this->twig=$twig; $this->model=new BitacoraMantenimientoModel(); }
    private function uid(): int { return (int)($_SESSION['tg_user']['Id'] ?? 0); }
    private function fallo(string $mensaje,int $status=400): void { http_response_code($status); json_output(['success'=>false,'message'=>$mensaje]); }
    private function permiso(string $accion): bool { return $this->uid()>0 && $this->model->permiso($this->uid(),$accion); }
    private function puedeProgramar(): bool { return $this->permiso('administrar') || ($this->uid()>0 && $this->model->esSuperAdmin($this->uid())); }
    private function entrada(): array {
        $json=file_get_contents('php://input');
        $data=json_decode($json,true);
        return is_array($data) ? $data : $_POST;
    }
    private function acceso(array $d,string $accion,bool $escritura,bool $permitirEncargado=false,bool $permitirProgramador=false): ?int {
        
        $estacion=filter_var($d['estacion'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        $encargado=$estacion && $this->model->encargado($this->uid(),$estacion);
        $lecturaGlobal=!$escritura && $accion==='ver' && $this->uid()>0 && $this->model->esSuperAdmin($this->uid());
        $perfilPermitido=$encargado && $permitirEncargado;
        $programadorGlobal=$permitirProgramador && $this->puedeProgramar();
        $ejecutorGlobal=$permitirEncargado && $this->permiso('ejecutar');
        if (!$this->permiso($accion) && !$this->permiso('administrar') && !$perfilPermitido && !$ejecutorGlobal && !$lecturaGlobal && !$programadorGlobal) { $this->fallo('Sin permiso para esta acción.',403); return null; }
        if ($escritura) {
            if ($_SERVER['REQUEST_METHOD']!=='POST') { $this->fallo('Método no permitido.',405); return null; }
            $token=$_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($d['csrf_token'] ?? '');
            if (!is_string($token) || empty($_SESSION['tableros_csrf']) || !hash_equals($_SESSION['tableros_csrf'],$token)) { $this->fallo('Token de seguridad inválido.',403); return null; }
        } elseif ($_SERVER['REQUEST_METHOD']!=='GET') { $this->fallo('Método no permitido.',405); return null; }
        $estacion=filter_var($d['estacion'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if (!$estacion || !$this->model->estacionExiste($estacion) || (!$this->permiso('administrar') && !$ejecutorGlobal && !$encargado && !$lecturaGlobal && !$programadorGlobal)) { $this->fallo('No tiene acceso a esta estación.',403); return null; }
        return $estacion;
    }
    private function fecha($valor): ?string {
        if (!is_string($valor) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D',$valor)) return null;
        $f=DateTimeImmutable::createFromFormat('!Y-m-d',$valor);
        return $f && $f->format('Y-m-d')===$valor ? $valor : null;
    }
    private function texto($valor,int $max,bool $requerido=false): ?string {
        if (!is_string($valor)) return null;
        $valor=trim($valor);
        if ($valor==='' || mb_strlen($valor)>$max) return null;
        return $valor;
    }
    public function index(): void {
        $superAdmin=$this->uid()>0 && $this->model->esSuperAdmin($this->uid());
        if (!$superAdmin && !$this->permiso('ver') && !$this->permiso('administrar') && !$this->permiso('ejecutar') && !$this->model->estaciones($this->uid())) { http_response_code(403); echo 'Sin permiso para consultar la bitácora.'; return; }
        $puede_programar=$this->puedeProgramar();
        $puede_ejecutar=$this->permiso('ejecutar');
        $solo_consulta=$superAdmin && !$this->permiso('administrar') && !$puede_ejecutar;
        $estaciones=$this->model->estaciones($this->uid(),$superAdmin || $puede_programar || $puede_ejecutar);
        // La consulta no global solo devuelve estaciones de encargados activos.
        $es_encargado=!$superAdmin && !$puede_programar && !$puede_ejecutar && count($estaciones)>0;
        $super_admin=$superAdmin;
        $vista_previa_estacion=false;
        if ($superAdmin && isset($_GET['vista_estacion'])) {
            $codigo=filter_var($_GET['vista_estacion'],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            $coincidencias=array_values(array_filter($estaciones,static fn($estacion) => $codigo && (int)$estacion['Codigo']===$codigo));
            if (count($coincidencias)!==1) { http_response_code(400); echo 'Estación inválida.'; return; }
            $estaciones=$coincidencias;
            $es_encargado=true;
            $puede_programar=false;
            $solo_consulta=true;
            $vista_previa_estacion=true;
        }
        echo $this->twig->render('views/bitacora_mantenimiento/index.html',compact('estaciones','puede_programar','solo_consulta','es_encargado','super_admin','vista_previa_estacion'));
    }
    public function anual(): void {
        $superAdmin=$this->uid()>0 && $this->model->esSuperAdmin($this->uid());
        $global=$superAdmin || $this->puedeProgramar() || $this->permiso('ejecutar');
        $estaciones=$this->model->estaciones($this->uid(),$global);
        if (!$this->uid() || (!$global && !$estaciones)) { http_response_code(403); echo 'Sin permiso para consultar el programa anual.'; return; }
        $es_encargado=!$global;
        $vista_previa_estacion=false;
        if ($superAdmin && isset($_GET['vista_estacion'])) {
            $codigo=filter_var($_GET['vista_estacion'],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            $estaciones=array_values(array_filter($estaciones,static fn($e)=>$codigo && (int)$e['Codigo']===$codigo));
            if (count($estaciones)!==1) { http_response_code(400); echo 'Estación inválida.'; return; }
            $es_encargado=true;
            $vista_previa_estacion=true;
        }
        echo $this->twig->render('views/bitacora_mantenimiento/anual.html',compact('estaciones','es_encargado','vista_previa_estacion'));
    }
    public function programacion(): void {
        $puede_programar=$this->puedeProgramar();
        if (!$puede_programar) { http_response_code(403); echo 'Sin permiso para programar actividades.'; return; }
        $estaciones=$this->model->estaciones($this->uid(),true);
        echo $this->twig->render('views/bitacora_mantenimiento/programacion.html',compact('estaciones','puede_programar'));
    }
    public function listar(): void {
        $estacion=$this->acceso($_GET,'ver',false,true); if (!$estacion) return;
        json_output(['success'=>true]+$this->model->listar($estacion));
    }
    public function folios(): void {
        $d=$this->entrada();
        if (($_SERVER['REQUEST_METHOD'] ?? '')!=='POST') { $this->fallo('Método no permitido.',405); return; }
        $token=$_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($d['csrf_token'] ?? '');
        if (!is_string($token) || empty($_SESSION['tableros_csrf']) || !hash_equals($_SESSION['tableros_csrf'],$token)) { $this->fallo('Token de seguridad inválido.',403); return; }
        $estacion=filter_var($d['estacion'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if (!$this->uid() || !$estacion || !$this->model->estacionExiste($estacion) || !($this->permiso('administrar') || $this->permiso('ejecutar') || $this->model->esSuperAdmin($this->uid()) || $this->model->encargado($this->uid(),$estacion))) { $this->fallo('No tiene acceso a esta estación.',403); return; }
        $desde=$this->fecha($d['desde'] ?? null); $hasta=$this->fecha($d['hasta'] ?? null); $ids=$d['ids'] ?? null;
        if (!$desde || !$hasta || $desde>$hasta || !is_array($ids) || count($ids)>10000) { $this->fallo('Periodo o registros inválidos.'); return; }
        foreach ($ids as &$id) { $id=filter_var($id,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]); if (!$id) { $this->fallo('Identificadores inválidos.'); return; } } unset($id);
        if (count(array_unique($ids))!==count($ids)) { $this->fallo('Identificadores duplicados.'); return; }
        $anexos=$d['ids_anexos'] ?? [];
        if (!is_array($anexos) || count($anexos)>count($ids)) { $this->fallo('Anexos inválidos.'); return; }
        foreach ($anexos as &$id) { $id=filter_var($id,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]); if (!$id || !in_array($id,$ids,true)) { $this->fallo('Anexos inválidos.'); return; } } unset($id);
        if (count(array_unique($anexos))!==count($anexos)) { $this->fallo('Anexos duplicados.'); return; }
        try { $folios=$this->model->emitirFolios($estacion,$desde,$hasta,$ids,$anexos,$this->uid()); json_output(['success'=>true,'folios'=>$folios,'cantidad'=>count($folios)]); }
        catch (DomainException $e) { $this->fallo($e->getMessage(),409); }
        catch (Throwable $e) { error_log('Folios de bitácora: '.$e->getMessage()); $this->fallo('No fue posible emitir los folios.',500); }
    }
    public function responsables(): void {
        if (!$this->puedeProgramar()) { $this->fallo('Sin permiso para consultar responsables.',403); return; }
        $tipo=$_GET['tipo'] ?? '';
        if (!in_array($tipo,['mantenimiento','encargado'],true)) { $this->fallo('Tipo de responsable inválido.'); return; }
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') { $this->fallo('Método no permitido.',405); return; }
        $estacion=0;
        if ($tipo==='encargado') {
            $estacion=$this->acceso($_GET,'ver',false,false,true); if (!$estacion) return;
        }
        json_output(['success'=>true,'usuarios'=>$this->model->responsables($estacion,$tipo)]);
    }
    public function programar(): void {
        if (!$this->puedeProgramar()) { $this->fallo('Sin permiso para programar.',403); return; }
        $d=$this->entrada(); $estacion=$this->acceso($d,'capturar',true,false,true); if (!$estacion) return;
        $actividad=$this->texto($d['actividad'] ?? null,500,true); $fecha=$this->fecha($d['fecha_programada'] ?? null);
        $firmas=filter_var($d['firmas_requeridas'] ?? null,FILTER_VALIDATE_INT);
        $proveedor=$this->texto($d['proveedor'] ?? '',200);
        $tipo=$d['responsable_tipo'] ?? ($proveedor !== null ? 'proveedor' : 'mantenimiento');
        if (!in_array($tipo,['mantenimiento','encargado','proveedor'],true) || ($tipo==='proveedor') !== ($proveedor !== null) || !$actividad || !$fecha || !in_array($firmas,[1,2],true) || ($proveedor !== null && $firmas !== 1) || (int)(new DateTimeImmutable($fecha))->format('N')>5 || (isset($d['proveedor']) && mb_strlen(trim((string)$d['proveedor']))>200)) { $this->fallo('Datos inválidos: indique actividad, fecha programada de lunes a viernes y una o dos firmas.'); return; }
        $d['responsable_mantenimiento']=null;
        $d['responsable_encargado']=null;
        $responsableId=null;
        if ($tipo!=='proveedor') {
            $responsableId=filter_var($d['responsable_usuario_id'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            $responsable=null;
            foreach ($this->model->responsables($estacion,$tipo) as $usuario) if ((int)$usuario['Id']===$responsableId) { $responsable=$usuario; break; }
            if (!$responsable) { $this->fallo('Seleccione un responsable activo válido para la estación y el tipo de actividad.'); return; }
            if ($tipo==='mantenimiento') $d['responsable_mantenimiento']=$responsable['Nombre'];
            else $d['responsable_encargado']=$responsable['Nombre'];
        }
        $id=$this->model->programar(['estacion'=>$estacion,'actividad'=>$actividad,'fecha_programada'=>$fecha,'firmas_requeridas'=>$firmas,'proveedor'=>$proveedor,'responsable_tipo'=>$tipo,'responsable_usuario_id'=>$responsableId,'responsable_mantenimiento'=>$this->texto($d['responsable_mantenimiento'] ?? '',200),'responsable_encargado'=>$this->texto($d['responsable_encargado'] ?? '',200)],$this->uid()); json_output(['success'=>true,'id'=>$id]);
    }
    public function activar(): void {
        $d=$this->entrada(); $estacion=$this->acceso($d,'capturar',true); if (!$estacion) return;
        $id=filter_var($d['programacion_id'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if (!$id || !$this->model->activar($estacion,$id)) { $this->fallo('No se puede activar: revise la actividad y el mes programado.'); return; }
        json_output(['success'=>true]);
    }
    public function firmar(): void {
        $d=$this->entrada(); $estacion=$this->acceso($d,'capturar',true,true); if (!$estacion) return;
        $id=filter_var($d['programacion_id'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]); $fecha=$this->fecha($d['fecha_real'] ?? null); $proveedor=$this->texto($d['proveedor'] ?? '',200);
        if (!$id || !$fecha || $fecha>date('Y-m-d') || (isset($d['proveedor']) && mb_strlen(trim((string)$d['proveedor']))>200)) { $this->fallo('Indique una fecha real válida no futura y proveedor válido.'); return; }
        try { $this->model->firmar(['estacion'=>$estacion,'programacion_id'=>$id,'fecha_real'=>$fecha,'proveedor'=>$proveedor],$this->uid()); json_output(['success'=>true]); }
        catch (DomainException $e) { $this->fallo($e->getMessage()); }
        catch (Throwable $e) { error_log('Bitácora de mantenimiento: '.$e->getMessage()); $this->fallo('No fue posible guardar la firma.',500); }
    }
    public function manual(): void {
        $d=$this->entrada(); $estacion=$this->acceso($d,'capturar',true,true); if (!$estacion) return;
        $actividad=$this->texto($d['actividad'] ?? null,500,true); $fecha=$this->fecha($d['fecha_real'] ?? null); $proveedor=$this->texto($d['proveedor'] ?? '',200);
        if (!$actividad || !$fecha || (isset($d['proveedor']) && mb_strlen(trim((string)$d['proveedor']))>200)) { $this->fallo('Indique actividad, fecha válida y proveedor válido.'); return; }
        if ($proveedor !== null && !$this->model->encargado($this->uid(),$estacion)) { $this->fallo('Las actividades de proveedor solo las registra el encargado.',403); return; }
        try { $id=$this->model->manual(['estacion'=>$estacion,'actividad'=>$actividad,'fecha_real'=>$fecha,'proveedor'=>$proveedor],$this->uid()); json_output(['success'=>true,'id'=>$id]); }
        catch (DomainException $e) { $this->fallo($e->getMessage()); }
        catch (Throwable $e) { error_log('Bitácora de mantenimiento: '.$e->getMessage()); $this->fallo('No fue posible guardar el registro.',500); }
    }
}
