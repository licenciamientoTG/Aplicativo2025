<?php
class Stationmanagers {
    private $twig;
    private StationManagersModel $model;
    public function __construct($twig) { $this->twig=$twig; $this->model=new StationManagersModel(); }

    private function checkAccess(): void {
        $id=(int)($_SESSION['tg_user']['Id'] ?? 0);
        if ($id<1) { http_response_code(403); exit('Sin autorización.'); }
        $rows=$this->model->sql->select("SELECT u.Id FROM [TG].[dbo].[Usuario] u JOIN [TG].[dbo].[Perfil] p ON p.Id=u.IdPerfil WHERE u.Id=? AND u.Estatus=1 AND ((p.Nombre='Super Administrador' AND p.SuperUser=1) OR EXISTS (SELECT 1 FROM [TG].[dbo].[tg_jefes_zona] z WHERE z.usuario_id=u.Id))",[$id]);
        if (!$rows) { http_response_code(403); exit('Sin autorización.'); }
    }

    public function index(): void {
        $this->checkAccess();
        if (empty($_SESSION['station_managers_csrf'])) $_SESSION['station_managers_csrf']=bin2hex(random_bytes(32));
        try {
            $inactive=($_GET['status'] ?? '')==='inactive';
            $historyId=filter_var($_GET['history'] ?? null,FILTER_VALIDATE_INT);
            $transfer=new StationTransferModel();
            $allowed=array_fill_keys(array_map('intval',array_column($this->model->allowedStations((int)$_SESSION['tg_user']['Id']),'Codigo')),true);
            $visible=static fn($row,$key) => isset($allowed[(int)($row[$key] ?? 0)]);
            $filterStation=filter_var($_GET['history_station'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            $filterDate=(string)($_GET['history_date'] ?? '');
            $parsed=DateTimeImmutable::createFromFormat('!Y-m-d',$filterDate);
            $validFilter=$filterStation && isset($allowed[(int)$filterStation]) && $parsed && $parsed->format('Y-m-d')===$filterDate;
            echo $this->twig->render('views/operations/station_managers.html', ['users'=>array_values(array_filter($this->model->listManagers(!$inactive),fn($r)=>$visible($r,'IdEstacion'))),'candidates'=>array_values(array_filter($this->model->candidates(),fn($r)=>$visible($r,'IdEstacion'))),'inactive'=>$inactive,'stations'=>array_values(array_filter($transfer->activeStations(),fn($r)=>$visible($r,'Codigo'))),'historyStations'=>array_values(array_filter($this->model->historyStations(),fn($r)=>$visible($r,'Codigo'))),'history'=>$historyId ? array_values(array_filter($this->model->history((int)$historyId),fn($r)=>$visible($r,'estacion_id'))) : [],'historyId'=>$historyId,'filterStation'=>$filterStation,'filterDate'=>$filterDate,'filteredHistory'=>$validFilter ? $this->model->historyAt((int)$filterStation,$filterDate) : [],'validFilter'=>$validFilter,'csrf'=>$_SESSION['station_managers_csrf'],'message'=>$_SESSION['station_managers_message'] ?? '']);
            unset($_SESSION['station_managers_message']);
        } catch (Throwable $e) { error_log('Encargados: '.$e->getMessage()); http_response_code(500); echo 'No fue posible cargar encargados.'; }
    }

    public function save(): void {
        $this->checkAccess();
        if (($_SERVER['REQUEST_METHOD'] ?? '')!=='POST') { http_response_code(405); exit; }
        $token=(string)($_POST['csrf'] ?? '');
        if ($token==='' || !hash_equals((string)($_SESSION['station_managers_csrf'] ?? ''),$token)) { http_response_code(403); exit('Sesión del formulario vencida.'); }
        $actor=(int)$_SESSION['tg_user']['Id']; $action=(string)($_POST['action'] ?? '');
        try {
            if ($action==='create') {
                $password=$_POST['password'] ?? null; $confirmation=$_POST['password_confirmation'] ?? null;
                if (!is_string($password) || !is_string($confirmation) || $password==='' || !hash_equals($password,$confirmation)) throw new InvalidArgumentException('Las contraseñas deben coincidir.');
                $this->model->create((string)($_POST['name'] ?? ''),(string)($_POST['username'] ?? ''),(string)($_POST['email'] ?? ''),$password,(int)($_POST['station'] ?? 0),$actor);
            }
            elseif ($action==='incorporate') $this->model->incorporate((int)($_POST['id'] ?? 0),$actor);
            else $this->model->change((int)($_POST['id'] ?? 0),$action,isset($_POST['station']) ? (int)$_POST['station'] : null,$actor);
            $_SESSION['station_managers_message']='Cambio guardado.';
        } catch (InvalidArgumentException $e) { $_SESSION['station_managers_message']=$e->getMessage(); }
        catch (Throwable $e) { error_log('Encargados: '.$e->getMessage()); $_SESSION['station_managers_message']='No fue posible guardar el cambio.'; }
        header('Location: /stationmanagers/index'.($action==='reactivate' ? '?status=inactive' : '')); exit;
    }
}
