<?php
class Zonemanagers {
    private $twig;
    private ZoneManagersModel $model;
    public function __construct($twig) { $this->twig=$twig; $this->model=new ZoneManagersModel(); }
    private function requireSuperAdmin(): int {
        $id=(int)($_SESSION['tg_user']['Id'] ?? 0);
        if ($id<1 || !$this->model->isSuperAdmin($id)) { http_response_code(403); exit('Sin autorización.'); }
        return $id;
    }
    public function index(): void {
        $this->requireSuperAdmin();
        if (empty($_SESSION['zone_managers_csrf'])) $_SESSION['zone_managers_csrf']=bin2hex(random_bytes(32));
        try {
            echo $this->twig->render('views/operations/zone_managers.html',['users'=>$this->model->users(),'zones'=>$this->model->zones(),'assignments'=>$this->model->assignments(),'csrf'=>$_SESSION['zone_managers_csrf'],'message'=>$_SESSION['zone_managers_message'] ?? '']);
            unset($_SESSION['zone_managers_message']);
        } catch (Throwable $e) { error_log('Jefes de zona: '.$e->getMessage()); http_response_code(500); echo 'No fue posible cargar las asignaciones.'; }
    }
    public function save(): void {
        $actor=$this->requireSuperAdmin();
        if (($_SERVER['REQUEST_METHOD'] ?? '')!=='POST') { http_response_code(405); exit; }
        $token=$_POST['csrf'] ?? null;
        if (!is_string($token) || $token==='' || !hash_equals((string)($_SESSION['zone_managers_csrf'] ?? ''),$token)) { http_response_code(403); exit('Sesión del formulario vencida.'); }
        $user=filter_var($_POST['user'] ?? null,FILTER_VALIDATE_INT); $zone=filter_var($_POST['zone'] ?? null,FILTER_VALIDATE_INT); $action=$_POST['action'] ?? '';
        try {
            if (!$user || !$zone || !in_array($action,['assign','remove'],true)) throw new InvalidArgumentException('Datos inválidos.');
            if ($action==='assign') $this->model->assign($user,$zone,$actor); else $this->model->remove($user,$zone,$actor);
            $_SESSION['zone_managers_message']='Asignación actualizada.';
        } catch (InvalidArgumentException $e) { $_SESSION['zone_managers_message']=$e->getMessage(); }
        catch (Throwable $e) { error_log('Jefes de zona: '.$e->getMessage()); $_SESSION['zone_managers_message']='No fue posible actualizar la asignación.'; }
        header('Location: /zonemanagers/index'); exit;
    }
}
