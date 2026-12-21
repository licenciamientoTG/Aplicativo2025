<?php
class mantenimiento_personal {
    private $twig; private MantenimientoPersonalModel $model;
    public function __construct($twig) {$this->twig=$twig;$this->model=new MantenimientoPersonalModel();}
    private function actor(): int {$id=(int)($_SESSION['tg_user']['Id'] ?? 0);if(!$id || !$this->model->autorizado($id)){http_response_code(403);exit('Sin autorización.');}return $id;}
    public function index(): void {
        $id=(int)($_SESSION['tg_user']['Id'] ?? 0); if(!$id || !$this->model->puedeConsultar($id)){http_response_code(403);exit('Sin autorización.');}
        try {$usuarios=$this->model->usuarios();$historial=$this->model->historial();echo $this->twig->render('views/mantenimiento_personal/index.html',compact('usuarios','historial'));}
        catch(Throwable $e){error_log('Personal mantenimiento: '.$e->getMessage());http_response_code(500);echo 'No fue posible cargar el personal.';}
    }
    public function guardar(): void {
        $this->actor();
        http_response_code(410);
        echo 'El personal de mantenimiento no requiere una estación fija.';
    }
}
