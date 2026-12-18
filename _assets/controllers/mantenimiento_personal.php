<?php
class mantenimiento_personal {
    private $twig; private MantenimientoPersonalModel $model;
    public function __construct($twig) {$this->twig=$twig;$this->model=new MantenimientoPersonalModel();}
    private function actor(): int {$id=(int)($_SESSION['tg_user']['Id'] ?? 0);if(!$id || !$this->model->autorizado($id)){http_response_code(403);exit('Sin autorización.');}return $id;}
    public function index(): void {
        $id=(int)($_SESSION['tg_user']['Id'] ?? 0); if(!$id || !$this->model->puedeConsultar($id)){http_response_code(403);exit('Sin autorización.');}
        $puede_editar=$this->model->autorizado($id); if(empty($_SESSION['mantenimiento_personal_csrf']))$_SESSION['mantenimiento_personal_csrf']=bin2hex(random_bytes(32));
        try {$usuarios=$this->model->usuarios();$estaciones=$this->model->estaciones();$historial=$this->model->historial();$csrf=$_SESSION['mantenimiento_personal_csrf'];$mensaje=$_SESSION['mantenimiento_personal_mensaje'] ?? '';unset($_SESSION['mantenimiento_personal_mensaje']);echo $this->twig->render('views/mantenimiento_personal/index.html',compact('usuarios','estaciones','historial','csrf','mensaje','puede_editar'));}
        catch(Throwable $e){error_log('Personal mantenimiento: '.$e->getMessage());http_response_code(500);echo 'No fue posible cargar el personal.';}
    }
    public function guardar(): void {
        $actor=$this->actor(); if(($_SERVER['REQUEST_METHOD'] ?? '')!=='POST'){http_response_code(405);exit;}
        $token=$_POST['csrf'] ?? '';if(!is_string($token)||empty($_SESSION['mantenimiento_personal_csrf'])||!hash_equals($_SESSION['mantenimiento_personal_csrf'],$token)){http_response_code(403);exit('Sesión del formulario vencida.');}
        $usuario=filter_var($_POST['usuario'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);$destino=filter_var($_POST['destino'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        try {if(!$usuario||!$destino)throw new DomainException('Selecciona el usuario y la estación de destino.');$this->model->cambiar($actor,$usuario,$destino);$_SESSION['mantenimiento_personal_mensaje']='Estación actualizada.';}
        catch(DomainException $e){$_SESSION['mantenimiento_personal_mensaje']=$e->getMessage();}catch(Throwable $e){error_log('Personal mantenimiento: '.$e->getMessage());$_SESSION['mantenimiento_personal_mensaje']='No fue posible guardar el cambio.';}
        header('Location: /mantenimiento_personal/index');exit;
    }
}
